<?php

namespace App\Http\Controllers;

use App\Enums\MemoStatus;
use App\Models\Division;
use App\Models\Memo;
use App\Services\ApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function __construct(private ApprovalService $service) {}

    public function index(Request $request): View
    {
        $dateToRules = ['nullable', 'date'];
        if ($request->filled('date_from')) {
            $dateToRules[] = 'after_or_equal:date_from';
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'status' => ['nullable', 'string', 'in:'.implode(',', [
                MemoStatus::Approved->value,
                MemoStatus::Disbursed->value,
            ])],
            'date_from' => ['nullable', 'date'],
            'date_to' => $dateToRules,
        ]);

        $user = $request->user();
        $memos = Memo::query()
            ->whereIn('status', [MemoStatus::Approved, MemoStatus::Disbursed, MemoStatus::LegacyCompleted])
            ->when(
                $user->isFinance(),
                fn ($query) => $query->where(function ($approvedQuery): void {
                    $approvedQuery->whereIn('status', [MemoStatus::Disbursed, MemoStatus::LegacyCompleted])
                        ->orWhere(fn ($query) => $query
                            ->where('status', MemoStatus::Approved)
                            ->whereJsonLength('payment_selections', '>', 0));
                }),
            )
            ->when(
                $user->isAdh(),
                fn ($query) => $query
                    ->where('branch_id', $user->branch_id)
                    ->where(fn ($branchQuery) => $branchQuery
                        ->where(fn ($approvedQuery) => $approvedQuery
                            ->where('status', MemoStatus::Approved)
                            ->where('payment_location', 'branch')
                            ->whereNotNull('payment_location_selected_by'))
                        ->orWhereIn('status', [MemoStatus::Disbursed, MemoStatus::LegacyCompleted])),
            )
            ->when(
                ! $user->hasRole('administrator') && ! $user->isFinance() && ! $user->isAdh(),
                fn ($query) => $query->where('submitter_id', $user->id),
            )
            ->when($filters['division_id'] ?? null, fn ($query, $divisionId) => $query->where('division_id', $divisionId))
            ->when($filters['status'] ?? null, function ($query, $status): void {
                $statuses = $status === MemoStatus::Disbursed->value
                    ? [MemoStatus::Disbursed, MemoStatus::LegacyCompleted]
                    : [$status];

                $query->whereIn('status', $statuses);
            })
            ->when(
                ($filters['date_from'] ?? null) || ($filters['date_to'] ?? null),
                function ($query) use ($filters): void {
                    $query->where(function ($dateQuery) use ($filters): void {
                        $dateQuery
                            ->where(function ($approvedQuery) use ($filters): void {
                                $approvedQuery->where('status', MemoStatus::Approved)
                                    ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('approved_at', '>=', $date))
                                    ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('approved_at', '<=', $date));
                            })
                            ->orWhere(function ($disbursedQuery) use ($filters): void {
                                $disbursedQuery->whereIn('status', [MemoStatus::Disbursed, MemoStatus::LegacyCompleted])
                                    ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('disbursed_at', '>=', $date))
                                    ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('disbursed_at', '<=', $date));
                            });
                    });
                },
            )
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(
                fn ($searchQuery) => $searchQuery
                    ->where('memo_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('submitter', fn ($submitterQuery) => $submitterQuery->where('name', 'like', "%{$search}%"))
            ))
            ->with(['submitter', 'division'])
            ->orderByRaw('COALESCE(disbursed_at, approved_at) DESC')
            ->paginate(15)
            ->withQueryString();

        return view('payments.index', [
            'memos' => $memos,
            'divisions' => Division::orderBy('name')->get(['id', 'name']),
            'statuses' => [MemoStatus::Approved, MemoStatus::Disbursed],
        ]);
    }

    public function show(Memo $memo): View
    {
        Gate::authorize('viewPayment', $memo);

        $memo->load([
            'submitter',
            'onBehalfOf',
            'division',
            'branch',
            'disbursedBy',
            'items.payments.user',
            'attachments.uploader',
            'approvals.approverRole',
            'approvals.assignedApprover',
            'approvals.actor',
            'paymentNotes.author',
        ]);

        return view('memos.show', [
            'memo' => $memo,
            'paymentPage' => true,
        ]);
    }

    public function storeSelection(Request $request, Memo $memo): RedirectResponse
    {
        Gate::authorize('selectPaymentItems', $memo);
        $data = $request->validate([
            'selected_items' => ['required', 'array', 'min:1'],
            'selected_items.*' => ['required', 'integer', 'distinct'],
            'quantities' => ['sometimes', 'array'],
            'quantities.*' => ['required', 'integer', 'min:1'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['required', 'numeric', 'min:1', 'max:9999999999999.99'],
            'invoice' => ['required', 'file', 'mimes:jpg,jpeg', 'max:5120'],
        ], [], ['invoice' => 'Invoice atau kwitansi']);

        try {
            $memo = $this->service->submitPaymentSelection(
                $memo,
                $request->user(),
                $data['selected_items'],
                $data['quantities'] ?? [],
                $data['amounts'],
                $data['invoice'],
            );
        } catch (\DomainException $e) {
            return redirect()->route('memos.show', $memo)->with('error', $e->getMessage());
        }

        if ($memo->status === MemoStatus::Pending) {
            return redirect()->route('memos.show', $memo)
                ->with('danger', 'Nominal melebihi memo awal. INTERNAL MEMO REVISI telah diajukan kembali untuk approval.');
        }

        return redirect()->route('payments.show', $memo)
            ->with('success', 'Verifikasi nominal tersimpan dan diteruskan ke Admin Keuangan.');
    }

    public function storeLocation(Request $request, Memo $memo): RedirectResponse
    {
        Gate::authorize('selectPaymentLocation', $memo);

        $data = $request->validate([
            'payment_location' => ['required', 'string', 'in:branch'],
        ]);

        if ($memo->disbursed_at !== null) {
            return redirect()->route('payments.show', $memo)
                ->with('error', 'Lokasi pembayaran tidak dapat diubah setelah dicairkan.');
        }

        $memo->update([
            'payment_location' => $data['payment_location'],
            'payment_location_selected_by' => $request->user()->id,
            'payment_location_selected_at' => now(),
        ]);
        $this->service->notifyAdhOfPaymentLocation($memo);

        return redirect()->route('payments.show', $memo)
            ->with('success', 'Lokasi pembayaran berhasil diteruskan ke ADH.');
    }

    public function storeNote(Request $request, Memo $memo): RedirectResponse
    {
        Gate::authorize('createPaymentNote', $memo);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $memo->paymentNotes()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        return redirect()->route('payments.show', $memo)->with('success', 'Catatan berhasil dikirim ke pengaju.');
    }
}
