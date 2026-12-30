@php
    $paymentAttachments = $memo->attachments->whereIn('type', ['payment_proof', 'payment_document']);
    $latestPaymentProof = $paymentAttachments
        ->where('type', 'payment_proof')
        ->sortByDesc('created_at')
        ->first();
@endphp

<section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="Bukti Pembayaran">
    <div class="flex items-start justify-between gap-3">
        <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
            </span>
            Bukti Pembayaran
        </h2>
        @if($latestPaymentProof)
            <p class="shrink-0 text-right text-[9px] text-slate-500">
                <span class="block">Tanggal upload payment</span>
                <time datetime="{{ $latestPaymentProof->created_at->toIso8601String() }}" class="mt-0.5 block font-semibold text-slate-700">
                    {{ $latestPaymentProof->created_at->format('d M Y') }}
                </time>
            </p>
        @endif
    </div>

    @if($memo->payment_location === 'head_office' && auth()->user()->isAdh())
        <div class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-[10px] leading-relaxed text-emerald-800">
            <p class="font-semibold">Pembayaran HO oleh Finance HO</p>
            <p class="mt-0.5">ADH cabang tidak perlu mengunggah bukti pembayaran.</p>
        </div>
    @endif

    <div class="mt-4 border-t border-slate-100 pt-4">
        <h3 class="mb-2 text-xs font-bold text-slate-800">Dokumen Tersimpan</h3>
        <div class="space-y-2">
            @forelse($paymentAttachments as $attachment)
                @php
                    $extension = strtoupper(pathinfo($attachment->original_name, PATHINFO_EXTENSION) ?: 'FILE');
                @endphp
                <div class="flex items-center gap-2.5 rounded-lg border border-slate-100 px-2.5 py-2">
                    <span class="flex h-8 w-7 shrink-0 items-center justify-center rounded bg-rose-50 text-[8px] font-extrabold text-rose-700">{{ $extension }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[11px] font-semibold text-slate-800" title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</p>
                        <p class="mt-0.5 truncate text-[9px] text-slate-500">
                            {{ $attachment->type === 'payment_proof' ? 'Bukti transfer' : 'Berkas pengaju' }}
                            · {{ $attachment->uploader->name }}
                            · {{ $attachment->created_at->format('d M Y H:i') }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <a href="{{ route('memos.attachments.preview', [$memo, $attachment]) }}" target="_blank" rel="noopener" aria-label="Lihat {{ $attachment->original_name }}" title="Lihat" class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 px-2 text-[10px] font-semibold text-rose-700 transition hover:bg-rose-50">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                            Lihat
                        </a>
                        <a href="{{ route('memos.attachments.download', [$memo, $attachment]) }}" aria-label="Unduh {{ $attachment->original_name }}" title="Unduh" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                        </a>
                    </div>
                </div>
            @empty
                <p class="rounded-lg bg-slate-50 px-3 py-4 text-center text-xs text-slate-500">Belum ada bukti pembayaran.</p>
            @endforelse
        </div>
    </div>
</section>

@if($memo->attachments->where('type', 'realization')->isNotEmpty())
    <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="Bukti Kwitansi">
        <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
            </span>
            Bukti Barang
        </h2>

        <div class="mt-4 border-t border-slate-100 pt-4">
            <h3 class="mb-2 text-xs font-bold text-slate-800">Dokumen Tersimpan</h3>
            <div class="space-y-2">
                @forelse($memo->attachments->where('type', 'realization') as $attachment)
                    @php
                        $extension = strtoupper(pathinfo($attachment->original_name, PATHINFO_EXTENSION) ?: 'FILE');
                    @endphp
                    <div class="flex items-center gap-2.5 rounded-lg border border-slate-100 px-2.5 py-2">
                        <span class="flex h-8 w-7 shrink-0 items-center justify-center rounded bg-rose-50 text-[8px] font-extrabold text-rose-700">{{ $extension }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[11px] font-semibold text-slate-800" title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</p>
                            <p class="mt-0.5 truncate text-[9px] text-slate-500">
                                Bukti invoice/kwitansi
                                · {{ $attachment->uploader->name }}
                                · {{ $attachment->created_at->format('d M Y H:i') }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <a href="{{ route('memos.attachments.preview', [$memo, $attachment]) }}" target="_blank" rel="noopener" aria-label="Lihat {{ $attachment->original_name }}" title="Lihat" class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 px-2 text-[10px] font-semibold text-rose-700 transition hover:bg-rose-50">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                                Lihat
                            </a>
                            <a href="{{ route('memos.attachments.download', [$memo, $attachment]) }}" aria-label="Unduh {{ $attachment->original_name }}" title="Unduh" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                            </a>
                        </div>
                    </div>
                @empty
                    <p class="rounded-lg bg-slate-50 px-3 py-4 text-center text-xs text-slate-500">Belum ada bukti kwitansi.</p>
                @endforelse
            </div>
        </div>
    </section>
@endif
