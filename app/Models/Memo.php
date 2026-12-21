<?php

namespace App\Models;

use App\Enums\MemoStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Memo extends Model
{
    protected $fillable = [
        'memo_number', 'submitter_id', 'on_behalf_of_id', 'division_id', 'branch_id',
        'subject', 'opening_paragraph', 'total_amount',
        'memo_kind', 'ppn_enabled', 'pameran_details', 'payment_selections',
        'payment_location', 'payment_location_selected_by', 'payment_location_selected_at',
        'bank_name', 'account_number', 'account_holder',
        'memo_date', 'approver_ids', 'status', 'current_step', 'round',
        'submitted_at', 'approved_at', 'disbursed_at', 'disbursed_by', 'completed_at',
    ];

    protected $casts = [
        'status' => MemoStatus::class,
        'pameran_details' => 'array',
        'ppn_enabled' => 'boolean',
        'payment_selections' => 'array',
        'payment_location_selected_at' => 'datetime',
        'approver_ids' => 'array',
        'memo_date' => 'date',
        'total_amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'disbursed_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_id');
    }

    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** Admin Keuangan yang mencairkan dana. */
    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MemoItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MemoAttachment::class);
    }

    public function paymentNotes(): HasMany
    {
        return $this->hasMany(PaymentNote::class);
    }

    /**
     * @return array{revision: int, approval_round: ?int, requires_reapproval: bool, submitted_at: string, submitted_by: int, total: float, items: array<int, array{memo_item_id: int, name: string, description: ?string, quantity: ?int, amount: float}>}|null
     */
    public function latestPaymentSelection(): ?array
    {
        $selections = $this->payment_selections ?? [];

        if ($selections === []) {
            return null;
        }

        return collect($selections)->sortByDesc('revision')->first();
    }

    public function hasPaymentSelection(): bool
    {
        return $this->latestPaymentSelection() !== null;
    }

    public function hasPaymentSelectionForApprovalRound(int $round): bool
    {
        return collect($this->payment_selections ?? [])
            ->contains(fn (array $selection): bool => ($selection['approval_round'] ?? null) === $round);
    }

    /** Semua riwayat approval (semua ronde). */
    public function approvals(): HasMany
    {
        return $this->hasMany(MemoApproval::class)->orderBy('round')->orderBy('step_order');
    }

    /** Approval ronde yang sedang berjalan. */
    public function currentApprovals(): HasMany
    {
        return $this->approvals()->where('round', $this->round);
    }

    /**
     * Memo yang boleh dilihat user:
     * Administrator sees all memos, supervisors see their division, and other
     * users see their own memos plus memos assigned to them for approval.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role?->slug) {
            'administrator' => $query,
            'spv' => $query->where(fn ($visibleMemos) => $visibleMemos
                ->where(fn ($nonDraftMemos) => $nonDraftMemos
                    ->where('status', '!=', 'draft')
                    ->where(fn ($divisionMemos) => $divisionMemos
                        ->where('division_id', $user->division_id)
                        ->orWhereHas('approvals', fn ($approvals) => $approvals->where(function ($approvalQuery) use ($user) {
                            $approvalQuery->where('assigned_approver_id', $user->id)
                                ->orWhere(fn ($legacyApprovals) => $legacyApprovals
                                    ->whereNull('assigned_approver_id')
                                    ->where('approver_role_id', $user->role_id)
                                    ->whereHas('memo', fn ($memoQuery) => $memoQuery->where('on_behalf_of_id', $user->id)));
                        })))
                )
                ->orWhere(fn ($ownDrafts) => $ownDrafts
                    ->where('status', 'draft')
                    ->where('submitter_id', $user->id))),
            default => $query->where(fn ($visibleMemos) => $visibleMemos
                ->where('submitter_id', $user->id)
                ->orWhere(fn ($approverMemos) => $approverMemos
                    ->where('status', '!=', 'draft')
                    ->whereHas('approvals', fn ($a) => $a->where(function ($approvals) use ($user) {
                        $approvals->where('assigned_approver_id', $user->id)
                            ->orWhere(fn ($legacyApprovals) => $legacyApprovals
                                ->whereNull('assigned_approver_id')
                                ->where('approver_role_id', $user->role_id));
                    })))),
        };
    }
}
