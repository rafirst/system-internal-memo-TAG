<section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="Bukti Pembayaran">
    <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
        </span>
        Bukti Pembayaran
    </h2>

    @can('uploadPaymentDocuments', $memo)
        @cannot('uploadRealization', $memo)
            @if($memo->status !== \App\Enums\MemoStatus::Completed)
            <form method="POST" action="{{ route('payments.documents.store', $memo) }}" enctype="multipart/form-data" class="mt-3">
            @csrf
            <label for="payment-document-files" class="block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50/50 px-3 py-4 text-center transition hover:border-rose-300 hover:bg-rose-50/30">
                <svg class="mx-auto h-7 w-7 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
                <span class="mt-1 block text-xs font-semibold text-slate-800">Upload Berkas yang Diminta</span>
                <span class="mt-1 block text-[10px] text-slate-500">JPG, JPEG · Maksimal 5 MB per file</span>
                <input id="payment-document-files" type="file" name="files[]" multiple required accept=".jpg,.jpeg,image/jpeg" class="mx-auto mt-3 block w-full max-w-[250px] text-[10px] text-slate-500 file:mr-2 file:rounded-md file:border-0 file:bg-white file:px-2 file:py-1 file:text-[10px] file:font-semibold file:text-slate-700">
            </label>
            <button class="mt-2 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-rose-700 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-rose-800">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
                Kirim Berkas
            </button>
            </form>
            @endif
        @endcannot
    @endcan

    <div class="mt-4 border-t border-slate-100 pt-4">
        <h3 class="mb-2 text-xs font-bold text-slate-800">Dokumen Tersimpan</h3>
        <div class="space-y-2">
            @forelse($memo->attachments->whereIn('type', ['payment_proof', 'payment_document']) as $attachment)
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

@if($memo->attachments->where('type', 'realization')->isNotEmpty() || auth()->user()->can('uploadRealization', $memo))
    <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="Bukti Kwitansi">
        <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/></svg>
            </span>
            Bukti Kwitansi
        </h2>

        @can('uploadRealization', $memo)
            <form method="POST" action="{{ route('memos.realization', $memo) }}" enctype="multipart/form-data" class="mt-3">
                @csrf
                <label for="realization-proof-files" x-data="{ realizationProofNames: [] }" class="relative block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition hover:border-rose-300 hover:bg-rose-50/40">
                    <svg class="mx-auto mb-2 h-8 w-8 text-rose-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3" />
                    </svg>
                    <span class="mb-1 block text-sm font-semibold text-slate-700" x-text="realizationProofNames.length ? 'File siap diunggah' : 'Pilih file untuk diunggah'"></span>
                    <span class="block text-[11px] text-slate-500" x-text="realizationProofNames.length ? realizationProofNames.join(', ') : 'Bisa memilih beberapa file sekaligus.'"></span>
                    <input id="realization-proof-files" type="file" name="files[]" multiple required accept=".jpg,.jpeg,image/jpeg" @change="realizationProofNames = Array.from($event.target.files).map(file => file.name)" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
                </label>
                <p class="mt-1 text-[10px] text-slate-500">JPG, JPEG · Maksimal 5 MB per file</p>
                <button class="mt-2 w-full rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">Unggah &amp; Selesaikan</button>
            </form>
        @endcan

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
