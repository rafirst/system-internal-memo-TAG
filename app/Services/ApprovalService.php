<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\MemoKind;
use App\Enums\MemoStatus;
use App\Models\Memo;
use App\Models\MemoApproval;
use App\Models\MemoAttachment;
use App\Models\MemoItemPayment;
use App\Models\User;
use App\Notifications\MemoNotification;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Seluruh aturan alur memo ada di sini:
 * submit -> approve/deny -> verifikasi pengaju -> disburse -> realization.
 * Semua pelanggaran aturan dilempar sebagai DomainException (pesan siap tampil ke user).
 */
class ApprovalService
{
    public function __construct(private MemoNumberGenerator $numbers) {}

    // ------------------------------------------------------------------ SUBMIT

    /** Ajukan memo (dari Draft) atau ajukan ulang (dari Denied -> ronde baru). */
    public function submit(Memo $memo, User $actor): Memo
    {
        $this->ensureActiveActor($actor);

        $memo = DB::transaction(function () use ($memo, $actor) {
            $memo = Memo::with(['items', 'submitter', 'division'])->lockForUpdate()->findOrFail($memo->id);

            if ($memo->submitter_id !== $actor->id) {
                throw new DomainException('Hanya pengaju yang dapat mengajukan memo ini.');
            }
            if (! in_array($memo->status, [MemoStatus::Draft, MemoStatus::Denied], true)) {
                throw new DomainException('Memo ini tidak dapat diajukan pada status saat ini.');
            }
            if ($memo->items->isEmpty() || (float) $memo->total_amount <= 0) {
                throw new DomainException('Rincian item belum lengkap atau total masih 0.');
            }

            $approvers = $this->selectedApprovers($memo);
            $round = $memo->status === MemoStatus::Denied ? $memo->round + 1 : $memo->round;

            // Nomor dibuat sekali saja, saat pertama kali diajukan (tidak berubah saat revisi).
            if (! $memo->memo_number) {
                $memo->memo_number = $this->numbers->generate($memo->division, $memo->memo_date);
            }

            foreach ($approvers as $index => $approver) {
                MemoApproval::create([
                    'memo_id' => $memo->id,
                    'round' => $round,
                    'step_order' => $index + 1,
                    'assigned_approver_id' => $approver->id,
                    'approver_role_id' => $approver->role_id,
                    'status' => $index === 0 ? ApprovalStatus::Pending : ApprovalStatus::Waiting,
                ]);
            }

            $memo->update([
                'memo_number' => $memo->memo_number,
                'status' => MemoStatus::Pending,
                'current_step' => 1,
                'round' => $round,
                'submitted_at' => now(),
                'approved_at' => null,
            ]);

            return $memo;
        });

        $this->notifyCurrentApprovers($memo);

        return $memo;
    }

    /**
     * Rebuild an unstarted pending sequence when the submitter changes approvers.
     */
    public function syncPendingApprovers(Memo $memo): bool
    {
        return DB::transaction(function () use ($memo) {
            $memo = Memo::lockForUpdate()->findOrFail($memo->id);

            if ($memo->status !== MemoStatus::Pending) {
                throw new DomainException('Approver hanya dapat diubah sebelum persetujuan pertama.');
            }

            if ($memo->currentApprovals()->whereNotIn('status', [
                ApprovalStatus::Pending->value,
                ApprovalStatus::Waiting->value,
            ])->exists()) {
                throw new DomainException('Urutan approver tidak dapat diubah setelah approval dimulai.');
            }

            $approvers = $this->selectedApprovers($memo);
            $currentApproverIds = $memo->currentApprovals()
                ->orderBy('step_order')
                ->pluck('assigned_approver_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $selectedApproverIds = $approvers->pluck('id')->map(fn ($id) => (int) $id)->all();

            if ($currentApproverIds === $selectedApproverIds) {
                return false;
            }

            $memo->currentApprovals()->delete();

            foreach ($approvers as $index => $approver) {
                MemoApproval::create([
                    'memo_id' => $memo->id,
                    'round' => $memo->round,
                    'step_order' => $index + 1,
                    'assigned_approver_id' => $approver->id,
                    'approver_role_id' => $approver->role_id,
                    'status' => $index === 0 ? ApprovalStatus::Pending : ApprovalStatus::Waiting,
                ]);
            }

            $memo->update(['current_step' => 1]);

            return true;
        });
    }

    // ------------------------------------------------------- APPROVE / DENY

    public function approve(Memo $memo, User $actor, ?string $comment = null): Memo
    {
        $this->ensureActiveActor($actor);

        $memo = DB::transaction(function () use ($memo, $actor, $comment) {
            $memo = Memo::lockForUpdate()->findOrFail($memo->id);
            $approval = $this->pendingApprovalFor($memo, $actor);

            $approval->update([
                'status' => ApprovalStatus::Approved,
                'acted_by' => $actor->id,
                'comment' => $comment,
                'acted_at' => now(),
            ]);

            $next = MemoApproval::where('memo_id', $memo->id)
                ->where('round', $memo->round)
                ->where('step_order', '>', $approval->step_order)
                ->orderBy('step_order')
                ->first();

            if ($next) {
                $next->update(['status' => ApprovalStatus::Pending]);
                $memo->update(['current_step' => $next->step_order]);
            } else {
                $memo->update([
                    'status' => MemoStatus::Approved,
                    'current_step' => null,
                    'approved_at' => now(),
                ]);
            }

            return $memo;
        });

        if ($memo->status === MemoStatus::Approved) {
            $this->send(
                $this->recipients($memo),
                $memo,
                'Memo disetujui seluruhnya',
                $memo->hasPaymentSelection()
                    ? "Memo {$memo->memo_number} telah disetujui seluruhnya dan siap diproses oleh Admin Keuangan."
                    : "Memo {$memo->memo_number} telah disetujui seluruhnya. Silakan verifikasi item dan nominal pembayaran."
            );
            if ($memo->hasPaymentSelection()) {
                $this->send(
                    $this->financeUsers(),
                    $memo,
                    'Memo siap dibayar',
                    "Memo {$memo->memo_number} sudah disetujui seluruhnya dan siap untuk dibayar."
                );
            }
        } else {
            $this->sendInApp(
                $this->recipients($memo)->reject(fn (User $recipient) => $recipient->is($actor)),
                $memo,
                'Persetujuan memo diperbarui',
                "Memo {$memo->memo_number} telah disetujui oleh {$actor->name} dan diteruskan ke tahap persetujuan berikutnya."
            );
            $this->notifyCurrentApprovers($memo);
        }

        return $memo;
    }

    public function deny(Memo $memo, User $actor, ?string $comment): Memo
    {
        $this->ensureActiveActor($actor);

        if (blank($comment)) {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        $memo = DB::transaction(function () use ($memo, $actor, $comment) {
            $memo = Memo::lockForUpdate()->findOrFail($memo->id);
            $approval = $this->pendingApprovalFor($memo, $actor);

            $approval->update([
                'status' => ApprovalStatus::Denied,
                'acted_by' => $actor->id,
                'comment' => $comment,
                'acted_at' => now(),
            ]);

            // Langkah setelahnya tetap 'waiting' di ronde ini sebagai riwayat.
            $memo->update(['status' => MemoStatus::Denied, 'current_step' => null]);

            return $memo;
        });

        $this->send(
            $this->recipients($memo),
            $memo,
            'Memo ditolak',
            "Memo {$memo->memo_number} ditolak oleh {$actor->name}. Alasan: {$comment}. Silakan revisi lalu ajukan ulang.",
            "Memo {$memo->memo_number} ditolak oleh {$actor->name}. Silakan masuk ke sistem untuk melihat alasan dan merevisi memo."
        );

        return $memo;
    }

    private function ensureActiveActor(User $actor): void
    {
        $freshActor = User::query()->find($actor->getKey());

        if (! $freshActor || ! $freshActor->is_active) {
            throw new DomainException('Akun Anda telah dinonaktifkan.');
        }
    }

    private function pendingApprovalFor(Memo $memo, User $actor): MemoApproval
    {
        $this->ensureActiveActor($actor);

        if ($memo->status !== MemoStatus::Pending) {
            throw new DomainException('Memo ini tidak sedang menunggu persetujuan.');
        }

        $approval = $memo->currentApprovals()
            ->where('step_order', $memo->current_step)
            ->where('status', ApprovalStatus::Pending->value)
            ->where(fn ($query) => $query
                ->where('assigned_approver_id', $actor->id)
                ->orWhere(fn ($legacyQuery) => $legacyQuery
                    ->whereNull('assigned_approver_id')
                    ->where('approver_role_id', $actor->role_id)))
            ->first();

        if (! $approval) {
            throw new DomainException('Saat ini bukan giliran Anda untuk memproses memo ini.');
        }
        if (
            ! $approval->assigned_approver_id
            && $approval->approverRole->slug === 'spv'
            && $memo->on_behalf_of_id !== $actor->id
        ) {
            throw new DomainException('Persetujuan supervisor hanya dapat dilakukan oleh supervisor yang tercantum pada memo.');
        }

        return $approval;
    }

    /**
     * @param  array<int, int|string>  $selectedItemIds
     * @param  array<int|string, int|string>  $quantities
     * @param  array<int|string, int|string|float>  $amounts
     */
    public function submitPaymentSelection(
        Memo $memo,
        User $actor,
        array $selectedItemIds,
        array $quantities,
        array $amounts,
        UploadedFile $invoice,
    ): Memo {
        $this->ensureActiveActor($actor);

        $memo = DB::transaction(function () use ($memo, $actor, $selectedItemIds, $quantities, $amounts, $invoice) {
            $memo = Memo::with('items')->lockForUpdate()->findOrFail($memo->id);

            if ($memo->submitter_id !== $actor->id) {
                throw new DomainException('Hanya pengaju yang dapat mengirim verifikasi pembayaran.');
            }
            if ($memo->items()->whereHas('payments')->exists()) {
                throw new DomainException('Verifikasi pembayaran tidak dapat diubah setelah pembayaran dicatat.');
            }

            $latestSelection = $memo->latestPaymentSelection();
            $isRejectedPaymentRevision = $memo->status === MemoStatus::Denied
                && $latestSelection !== null
                && ($latestSelection['approval_round'] ?? null) === $memo->round;
            $isInitialPaymentSelection = $memo->status === MemoStatus::Approved
                && ! $memo->hasPaymentSelection();
            if (! $isInitialPaymentSelection && ! $isRejectedPaymentRevision) {
                throw new DomainException('Memo ini belum dapat diverifikasi untuk pembayaran.');
            }

            $items = $memo->items->keyBy('id');
            $selectedIds = array_values(array_unique(array_map('intval', $selectedItemIds)));
            if ($selectedIds === []) {
                throw new DomainException('Pilih minimal satu item untuk dibayar.');
            }

            $selectionItems = [];
            $total = 0.0;
            foreach ($selectedIds as $itemId) {
                $item = $items->get($itemId);
                if (! $item) {
                    throw new DomainException('Item yang dipilih tidak termasuk dalam memo ini.');
                }

                $quantity = null;
                if ($item->qty !== null) {
                    if (! array_key_exists($itemId, $quantities)) {
                        throw new DomainException("Masukkan jumlah untuk item {$item->name}.");
                    }

                    $quantity = (int) $quantities[$itemId];
                    if ($quantity < 1 || $quantity > (int) $item->qty) {
                        throw new DomainException("Jumlah item {$item->name} melebihi jumlah pada memo awal.");
                    }
                }

                if (! array_key_exists($itemId, $amounts)) {
                    throw new DomainException("Masukkan nominal final untuk item {$item->name}.");
                }

                $amount = round((float) $amounts[$itemId], 2);
                if ($amount < 1) {
                    throw new DomainException("Nominal final item {$item->name} harus lebih dari 0.");
                }

                $selectionItems[] = [
                    'memo_item_id' => $item->id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'quantity' => $quantity,
                    'amount' => $amount,
                ];
                $total += $amount;
            }

            $total = round($total, 2);
            $requiresReapproval = $total > (float) $memo->total_amount;
            $revision = collect($memo->payment_selections ?? [])
                ->max('revision') + 1;
            $nextApprovalRound = $requiresReapproval ? $memo->round + 1 : null;
            $selections = $memo->payment_selections ?? [];
            $selections[] = [
                'revision' => $revision,
                'approval_round' => $nextApprovalRound,
                'requires_reapproval' => $requiresReapproval,
                'submitted_at' => now()->toIso8601String(),
                'submitted_by' => $actor->id,
                'total' => $total,
                'items' => $selectionItems,
            ];

            $attributes = [
                'payment_selections' => $selections,
                'payment_location' => null,
                'payment_location_selected_by' => null,
                'payment_location_selected_at' => null,
                'status' => MemoStatus::Approved,
                'current_step' => null,
                'approved_at' => now(),
            ];

            if ($requiresReapproval) {
                $approvers = $this->selectedApprovers($memo);
                foreach ($approvers as $index => $approver) {
                    MemoApproval::create([
                        'memo_id' => $memo->id,
                        'round' => $nextApprovalRound,
                        'step_order' => $index + 1,
                        'assigned_approver_id' => $approver->id,
                        'approver_role_id' => $approver->role_id,
                        'status' => $index === 0 ? ApprovalStatus::Pending : ApprovalStatus::Waiting,
                    ]);
                }

                $attributes = [
                    ...$attributes,
                    'status' => MemoStatus::Pending,
                    'current_step' => 1,
                    'round' => $nextApprovalRound,
                    'submitted_at' => now(),
                    'approved_at' => null,
                ];
            }

            $memo->update($attributes);
            $this->attach($memo, [$invoice], 'payment_invoice', $actor);

            return $memo;
        });

        if ($memo->status === MemoStatus::Pending) {
            $this->notifyCurrentApprovers($memo);
        } else {
            $this->send(
                $this->financeUsers(),
                $memo,
                'Verifikasi pembayaran siap diproses',
                "Pengaju telah mengirim nominal pembayaran untuk memo {$memo->memo_number}. Silakan proses pembayaran."
            );
        }

        return $memo;
    }

    // ------------------------------------------------- PENCAIRAN & REALISASI

    /**
     * Catat seluruh pembayaran yang sudah diverifikasi pengaju.
     */
    public function disburse(Memo $memo, User $actor): Memo
    {
        $this->ensureActiveActor($actor);

        $memo = DB::transaction(function () use ($memo, $actor) {
            $memo = Memo::with('items')->lockForUpdate()->findOrFail($memo->id);

            if ($memo->payment_location_selected_by === null) {
                throw new DomainException('Finance harus memilih lokasi pembayaran sebelum pencairan.');
            }

            if ($memo->payment_location === 'branch') {
                if (! $actor->isAdh() || $actor->branch_id !== $memo->branch_id) {
                    throw new DomainException('Hanya ADH cabang yang sesuai yang dapat mencairkan pembayaran cabang.');
                }
            } elseif ($memo->payment_location !== 'head_office' || ! $actor->isFinance()) {
                throw new DomainException('Hanya Finance yang dapat mencairkan dana HO.');
            }
            if ($memo->status !== MemoStatus::Approved) {
                throw new DomainException('Pembayaran hanya dapat dicatat pada memo berstatus Approved.');
            }

            $selection = $memo->latestPaymentSelection();
            if ($selection === null) {
                throw new DomainException('Pengaju belum mengirim verifikasi nominal pembayaran.');
            }
            if ($memo->items()->whereHas('payments')->exists()) {
                throw new DomainException('Pembayaran untuk memo ini sudah pernah dicatat.');
            }

            $itemsById = $memo->items->keyBy('id');
            foreach ($selection['items'] as $selectedItem) {
                $item = $itemsById->get($selectedItem['memo_item_id']);
                if (! $item) {
                    throw new DomainException('Rincian pembayaran tidak lagi sesuai dengan item memo.');
                }

                MemoItemPayment::create([
                    'memo_item_id' => $item->id,
                    'user_id' => $actor->id,
                    'quantity' => $selectedItem['quantity'],
                    'amount' => $selectedItem['amount'],
                ]);
            }

            $memo->update([
                'status' => MemoStatus::Disbursed,
                'disbursed_at' => now(),
                'disbursed_by' => $actor->id,
            ]);

            return $memo;
        });

        $this->send(
            $this->recipients($memo),
            $memo,
            'Dana telah dicairkan',
            "Dana untuk memo {$memo->memo_number} sudah dicairkan. Silakan unggah bukti realisasi (invoice/foto)."
        );

        return $memo;
    }

    public function notifyAdhOfPaymentLocation(Memo $memo): void
    {
        $adhUsers = User::whereHas('role', fn ($query) => $query->where('slug', 'adh'))
            ->where('branch_id', $memo->branch_id)
            ->where('is_active', true)
            ->get();

        if ($memo->payment_location === 'head_office') {
            $title = 'Pembayaran ditangani Finance HO';
            $message = "Pembayaran memo {$memo->memo_number} telah dicatat oleh Finance HO. ADH cabang tidak perlu mengunggah bukti pembayaran.";
        } elseif ($memo->payment_location === 'branch') {
            $title = 'Pembayaran diteruskan ke ADH cabang';
            $message = "Pembayaran memo {$memo->memo_number} diteruskan kepada ADH cabang untuk dibayarkan dan diunggah bukti pembayarannya.";
        } else {
            throw new DomainException('Lokasi pembayaran memo belum ditentukan.');
        }

        $this->sendInApp($adhUsers, $memo, $title, $message);
    }

    /** @param  array<int, UploadedFile>  $files */
    public function storeRealization(Memo $memo, User $actor, array $files): Memo
    {
        $this->ensureActiveActor($actor);

        $memo = DB::transaction(function () use ($memo, $actor, $files) {
            $memo = Memo::lockForUpdate()->findOrFail($memo->id);

            if ($memo->submitter_id !== $actor->id) {
                throw new DomainException('Hanya pengaju yang dapat mengunggah bukti realisasi.');
            }
            if ($memo->status !== MemoStatus::Disbursed) {
                throw new DomainException('Bukti realisasi hanya dapat diunggah setelah dana dicairkan.');
            }
            if (count($files) === 0) {
                throw new DomainException('Minimal satu file bukti realisasi harus diunggah.');
            }
            if ($memo->attachments()->where('type', 'realization')->exists()) {
                throw new DomainException('Bukti realisasi sudah diunggah.');
            }

            $this->attach($memo, $files, 'realization', $actor);
            $memo->update(['completed_at' => now()]);

            return $memo;
        });

        $memo->loadMissing(['submitter', 'onBehalfOf']);
        if ($memo->disbursed_by) {
            $this->send(
                User::whereKey($memo->disbursed_by)->get(),
                $memo,
                'Bukti realisasi diunggah',
                "{$memo->submitter->name} telah mengunggah bukti realisasi untuk memo {$memo->memo_number}."
            );
        }

        return $memo;
    }

    // ------------------------------------------------------------ LAMPIRAN

    /** @param  array<int, UploadedFile>  $files */
    public function attach(Memo $memo, array $files, string $type, User $actor): void
    {
        $this->ensureActiveActor($actor);

        foreach ($files as $file) {
            MemoAttachment::create([
                'memo_id' => $memo->id,
                'type' => $type,
                'original_name' => $file->getClientOriginalName(),
                'path' => $file->store("memos/{$memo->id}/{$type}", 'local'),
                'uploaded_by' => $actor->id,
            ]);
        }
    }

    public function deleteAttachment(MemoAttachment $attachment): void
    {
        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();
    }

    // ---------------------------------------------------------- NOTIFIKASI

    public function notifyCurrentApprovers(Memo $memo): void
    {
        $pending = $memo->currentApprovals()->where('status', ApprovalStatus::Pending->value)->first();
        if (! $pending) {
            return;
        }

        $memo->loadMissing(['submitter', 'onBehalfOf']);
        $pending->loadMissing(['approverRole', 'assignedApprover']);
        $recipients = $pending->assignedApprover
            ? collect([$pending->assignedApprover])
            : $this->usersWithRole($pending->approverRole->slug);

        $this->send(
            $recipients,
            $memo,
            'Memo menunggu persetujuan Anda',
            "Memo {$memo->memo_number} \"{$memo->subject}\" dari {$memo->submitter->name} menunggu approval Anda.",
            emailAdministrator: true,
        );
    }

    /** Pengaju + Spv yang namanya tercetak di memo. */
    private function recipients(Memo $memo): Collection
    {
        $memo->loadMissing(['submitter', 'onBehalfOf']);

        return collect([$memo->submitter, $memo->onBehalfOf])->filter()->unique('id');
    }

    private function usersWithRole(string $slug): Collection
    {
        return User::whereHas('role', fn ($q) => $q->where('slug', $slug))->where('is_active', true)->get();
    }

    private function financeUsers(): Collection
    {
        return User::whereHas('role', fn ($q) => $q->whereIn('slug', ['admin_keuangan', 'admin_finance', 'finance', 'finance_ho']))
            ->where('is_active', true)
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    private function selectedApprovers(Memo $memo): Collection
    {
        $approverIds = array_map('intval', $memo->approver_ids ?? []);
        $memo->loadMissing('submitter.branch');
        $usersById = User::with(['role', 'division'])
            ->whereIn('id', $approverIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        if ($approverIds === [] || count(array_unique($approverIds)) !== count($approverIds) || $usersById->count() !== count($approverIds)) {
            throw new DomainException('Pilih minimal satu approver aktif yang valid sebelum mengajukan memo.');
        }

        $approvers = collect();
        foreach ($approverIds as $approverId) {
            $approver = $usersById->get($approverId);
            if (! $approver || ! $approver->role || $approver->hasRole('staff') || $approver->id === $memo->submitter_id) {
                throw new DomainException('Daftar approver tidak valid. Pilih user aktif selain Staff dan pengaju.');
            }

            $approvers->push($approver);
        }

        $requiredLabels = $memo->submitter
            ? MemoKind::approverLabelsForSubmitter(
                (string) $memo->memo_kind,
                $memo->submitter,
                data_get($memo->pameran_details, 'activity_type'),
            )
            : MemoKind::approverLabelsFor((string) $memo->memo_kind);
        if ($requiredLabels === []) {
            if ($memo->memo_kind === MemoKind::Pameran->value) {
                throw new DomainException('Jenis Aktivitas Marketing tidak valid untuk pengaju memo ini.');
            }

            return $approvers;
        }

        $matchedLabels = [];
        foreach ($approvers as $approver) {
            foreach (MemoKind::approverLabelsForUser($approver) as $label) {
                if (in_array($label, $requiredLabels, true) && ! in_array($label, $matchedLabels, true)) {
                    if (
                        $memo->submitter?->branch_id !== null
                        && MemoKind::isBranchScopedApproverLabel($label)
                        && $approver->branch_id !== $memo->submitter->branch_id
                    ) {
                        throw new DomainException('Approver cabang harus berasal dari cabang akun Anda.');
                    }

                    $matchedLabels[] = $label;
                    break;
                }
            }
        }
        if ($memo->memo_kind !== MemoKind::Pameran->value) {
            sort($requiredLabels);
            sort($matchedLabels);
        }

        if ($requiredLabels === [] || $matchedLabels !== $requiredLabels || $approvers->count() !== count($requiredLabels)) {
            throw new DomainException('Daftar approver tidak sesuai dengan kategori memo.');
        }

        return $approvers;
    }

    /** Gagal kirim notifikasi/email tidak boleh menggagalkan proses approval. */
    private function send(
        iterable $users,
        Memo $memo,
        string $title,
        string $message,
        ?string $mailMessage = null,
        bool $emailAdministrator = false,
    ): void {
        foreach ($users as $user) {
            try {
                Notification::send($user, new MemoNotification(
                    $memo,
                    $title,
                    $message,
                    $mailMessage,
                    emailAdministrator: $emailAdministrator,
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function sendInApp(iterable $users, Memo $memo, string $title, string $message): void
    {
        foreach ($users as $user) {
            try {
                Notification::send($user, new MemoNotification($memo, $title, $message, null, true));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
