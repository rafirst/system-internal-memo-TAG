<form
    method="POST"
    action="{{ route('memos.disburse', $memo) }}"
    enctype="multipart/form-data"
    onsubmit="return confirm('Catat pembayaran sesuai nominal yang telah diverifikasi pengaju?')"
    class="overflow-hidden rounded-xl border border-emerald-100 bg-white shadow-sm"
>
    @csrf
    <div class="px-3 py-3 sm:px-4">
        <h2 class="text-xs font-bold text-slate-800">Pembayaran Admin Keuangan</h2>
        <p class="mt-1 text-[10px] leading-relaxed text-slate-500">Nominal dan item sudah ditentukan oleh pengaju. Setelah pembayaran dilakukan, unggah bukti pembayaran dan simpan.</p>
    </div>
    @can('uploadPaymentProof', $memo)
        <div class="border-t border-slate-100 px-3 py-3 sm:px-4">
            <label for="payment-proof-files" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Bukti Pembayaran <span class="font-normal text-slate-500">(opsional)</span></label>
            <label for="payment-proof-files" x-data="{ paymentProofNames: [] }" class="relative block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition hover:border-rose-300 hover:bg-rose-50/40">
                <svg class="mx-auto mb-2 h-8 w-8 text-rose-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3" />
                </svg>
                <span class="mb-1 block text-sm font-semibold text-slate-700" x-text="paymentProofNames.length ? 'File siap diunggah' : 'Pilih file untuk diunggah'"></span>
                <span class="block text-[11px] text-slate-500" x-text="paymentProofNames.length ? paymentProofNames.join(', ') : 'Bisa memilih beberapa file sekaligus.'"></span>
                <input id="payment-proof-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,image/jpeg" @change="paymentProofNames = Array.from($event.target.files).map(file => file.name)" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
            </label>
            <p class="mt-1 text-[10px] text-slate-500">JPG, JPEG · Maksimal 5 MB per file</p>
        </div>
    @endcan
    <div class="border-t border-slate-100 p-3 sm:px-4">
        <button type="submit" class="w-full rounded-lg bg-emerald-600 px-3 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700">
            Catat Pembayaran
        </button>
    </div>
</form>
