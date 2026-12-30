<?php

namespace App\Http\Controllers;

use App\Models\Memo;
use App\Services\ApprovalService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MemoActionController extends Controller
{
    public function __construct(private ApprovalService $service) {}

    public function submit(Request $request, Memo $memo)
    {
        Gate::authorize('submit', $memo);

        return $this->run($memo, fn () => $this->service->submit($memo, $request->user()), 'Memo berhasil diajukan.');
    }

    public function approve(Request $request, Memo $memo)
    {
        Gate::authorize('act', $memo);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);

        return $this->run($memo, fn () => $this->service->approve($memo, $request->user(), $data['comment'] ?? null), 'Memo disetujui.');
    }

    public function deny(Request $request, Memo $memo)
    {
        Gate::authorize('act', $memo);
        $data = $request->validate(['comment' => ['required', 'string', 'max:1000']]);

        return $this->run($memo, fn () => $this->service->deny($memo, $request->user(), $data['comment']), 'Memo ditolak dan dikembalikan ke pengaju.');
    }

    public function disburse(Request $request, Memo $memo)
    {
        if ($request->exists('payment_location')) {
            Gate::authorize('selectPaymentLocation', $memo);
        } else {
            Gate::authorize('disburse', $memo);
        }

        $data = $request->validate([
            'payment_location' => ['sometimes', 'string', 'in:head_office'],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'mimes:jpg,jpeg', 'max:5120'],
        ]);

        if (isset($data['payment_location'])) {
            if ($memo->disbursed_at !== null) {
                return redirect()->route('payments.show', $memo)
                    ->with('error', 'Lokasi pembayaran tidak dapat diubah setelah dicairkan.');
            }

            $memo->update([
                'payment_location' => $data['payment_location'],
                'payment_location_selected_by' => $request->user()->id,
                'payment_location_selected_at' => now(),
            ]);
            $memo->refresh();
        }

        Gate::authorize('disburse', $memo);
        Gate::authorize('uploadPaymentProof', $memo);

        try {
            $memo = $this->service->disburse($memo, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('payments.show', $memo)->with('error', $e->getMessage());
        }

        if (! empty($data['files'])) {
            $this->service->attach($memo, $data['files'], 'payment_proof', $request->user());
        }

        if ($memo->payment_location === 'head_office') {
            $this->service->notifyAdhOfPaymentLocation($memo);
        }

        return redirect()->route('payments.show', $memo)
            ->with('success', 'Pembayaran berhasil dicatat dan memo ditandai sudah dicairkan.');
    }

    public function realization(Request $request, Memo $memo)
    {
        Gate::authorize('uploadRealization', $memo);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'mimes:jpg,jpeg', 'max:5120'],
        ], [], ['files' => 'Bukti invoice atau kwitansi', 'files.*' => 'Bukti invoice atau kwitansi']);

        return $this->run($memo, fn () => $this->service->storeRealization($memo, $request->user(), $data['files']), 'Bukti barang berhasil diunggah.');
    }

    private function run(Memo $memo, callable $action, string $success)
    {
        try {
            $action();
        } catch (DomainException $e) {
            return redirect()->route('memos.show', $memo)->with('error', $e->getMessage());
        }

        return redirect()->route('memos.show', $memo)->with('success', $success);
    }
}
