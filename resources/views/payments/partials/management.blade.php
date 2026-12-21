  {{-- 
<section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="Catatan Keuangan">
  <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H5V3h2Zm7 0v5h5M8 13h8m-8 4h8"/></svg>
        </span>
        Catatan Keuangan
    </h2>

    <div class="mt-3 space-y-3">
        @forelse($memo->paymentNotes as $note)
            <article class="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-slate-800">{{ $note->author->name }}</p>
                    <time class="text-[10px] text-slate-500">{{ $note->created_at->format('d M Y H:i') }}</time>
                </div>
                <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ $note->body }}</p>
            </article>
        @empty
            <div class="flex items-center justify-center gap-2 rounded-lg bg-slate-50 px-3 py-4 text-center text-xs text-slate-500">
                <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5h14v11H9l-4 4V5Z"/><path stroke-linecap="round" d="M8 9h8m-8 3h5"/></svg>
                Belum ada catatan dari keuangan.
            </div>
        @endforelse
    </div> --}}

    {{--
    @can('createPaymentNote', $memo)
        <form method="POST" action="{{ route('payments.notes.store', $memo) }}" class="mt-4 border-t border-slate-100 pt-3">
            @csrf
            <label for="payment-note" class="mb-2 block text-xs font-semibold text-slate-800">Kirim catatan kepada pengaju</label>
            <textarea id="payment-note" name="body" rows="3" required maxlength="5000" placeholder="Tuliskan berkas atau lampiran yang perlu dilengkapi..." class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-xs outline-none transition focus:border-rose-400 focus:ring-2 focus:ring-rose-100">{{ old('body') }}</textarea>
            <div class="mt-2 flex items-center justify-between gap-2">
                <a href="{{ route('payments.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-4 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                    Kembali
                </a>
                <button class="inline-flex items-center gap-2 rounded-lg bg-rose-700 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-rose-800">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/></svg>
                    Kirim Catatan
                </button>
            </div>
        </form>
    @endcan
    
</section>
--}}
