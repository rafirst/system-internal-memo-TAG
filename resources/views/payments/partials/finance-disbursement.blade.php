@can('selectPaymentLocation', $memo)
    <section
        x-data="{
            paymentLocation: {{ \Illuminate\Support\Js::from(old('payment_location', $memo->payment_location_selected_by !== null ? $memo->payment_location : '')) }},
            editingLocation: {{ old('payment_location') !== null || $memo->payment_location_selected_by === null || $memo->payment_location !== 'branch' ? 'true' : 'false' }}
        }"
        class="overflow-hidden rounded-xl border border-emerald-100 bg-white shadow-sm"
        aria-label="Lokasi Pembayaran"
    >
        <div x-show="!editingLocation" x-cloak class="flex items-center justify-between gap-3 px-3 py-3 sm:px-4">
            <div>
                <h2 class="text-xs font-bold text-slate-800">Sudah diteruskan</h2>
                <p class="mt-1 text-[10px] leading-relaxed text-slate-600">
                    Menunggu ADH {{ $memo->branch?->name ?? 'cabang' }}
                </p>
            </div>
            <button type="button" @click="editingLocation = true" class="text-xs font-semibold text-blue-600 hover:text-blue-700">
                Ubah
            </button>
        </div>

        <div x-show="editingLocation" x-cloak>
            <div class="px-3 py-3 sm:px-4">
                <h2 class="text-xs font-bold text-slate-800">Lokasi Pembayaran</h2>
                <p class="mt-1 text-[10px] leading-relaxed text-slate-500">Tentukan siapa yang melakukan pencairan dan mengunggah bukti pembayaran.</p>
            </div>

            <div class="border-t border-slate-100 p-3 sm:px-4">
                <fieldset>
                    <legend class="sr-only">Pilih lokasi pembayaran</legend>
                    <div class="grid grid-cols-2 rounded-lg border border-slate-200 bg-slate-50 p-1">
                        <label class="cursor-pointer">
                            <input type="radio" name="payment_location_choice" value="head_office" x-model="paymentLocation" class="peer sr-only">
                            <span class="block rounded-md px-3 py-2 text-center text-xs font-semibold text-slate-500 peer-checked:bg-white peer-checked:text-emerald-700 peer-checked:shadow-sm">Pembayaran HO</span>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="payment_location_choice" value="branch" x-model="paymentLocation" class="peer sr-only">
                            <span class="block rounded-md px-3 py-2 text-center text-xs font-semibold text-slate-500 peer-checked:bg-white peer-checked:text-emerald-700 peer-checked:shadow-sm">Pembayaran Cabang</span>
                        </label>
                    </div>
                </fieldset>

                <p x-show="!paymentLocation" class="mt-3 text-xs text-slate-500">Pilih dulu siapa yang membayar.</p>

                <div x-show="paymentLocation === 'head_office'" x-cloak>
                    <form method="POST" action="{{ route('memos.disburse', $memo) }}" enctype="multipart/form-data" onsubmit="return confirm('Catat pembayaran sesuai nominal yang telah diverifikasi pengaju?')" class="mt-3">
                        @csrf
                        <input type="hidden" name="payment_location" value="head_office">
                        <label for="payment-proof-files" x-data="{ paymentProofNames: [] }" class="relative block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition hover:border-emerald-300 hover:bg-emerald-50/40">
                            <svg class="mx-auto mb-2 h-8 w-8 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3"/></svg>
                            <span class="mb-1 block text-sm font-semibold text-slate-700" x-text="paymentProofNames.length ? 'File siap diunggah' : 'Pilih bukti pembayaran'"></span>
                            <span class="block text-[10px] text-slate-500" x-text="paymentProofNames.length ? paymentProofNames.join(', ') : 'Wajib mengunggah minimal satu file.'"></span>
                            <input id="payment-proof-files" type="file" name="files[]" multiple required accept=".jpg,.jpeg,image/jpeg" @change="paymentProofNames = Array.from($event.target.files).map(file => file.name)" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
                        </label>
                        <p class="mt-1 text-[10px] text-slate-500">JPG, JPEG · Maksimal 5 MB per file</p>
                        <button type="submit" class="mt-3 w-full rounded-lg bg-emerald-600 px-3 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700">
                            Upload Pembayaran
                        </button>
                    </form>
                </div>

                <div x-show="paymentLocation === 'branch'" x-cloak class="mt-3">
                    <p class="text-xs leading-relaxed text-slate-700">
                        ADH {{ $memo->branch?->name ?? 'cabang' }} yang akan membayar dan mengunggah bukti.
                    </p>
                    <form method="POST" action="{{ route('payments.location.store', $memo) }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="payment_location" value="branch">
                        <button type="submit" class="w-full rounded-lg bg-emerald-600 px-3 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700">
                            Teruskan ke ADH {{ $memo->branch?->name ?? 'cabang' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>
@endcan

@cannot('selectPaymentLocation', $memo)
    @if($memo->payment_location_selected_by !== null)
        <section class="overflow-hidden rounded-xl border border-emerald-100 bg-white shadow-sm">
            <div class="px-3 py-3 sm:px-4">
                <h2 class="text-xs font-bold text-slate-800">Lokasi Pembayaran</h2>
                <p class="mt-1 text-[10px] leading-relaxed text-slate-500">
                    {{ $memo->payment_location === 'head_office' ? 'Pembayaran HO' : 'Pembayaran Cabang · '.($memo->branch?->name ?? 'Cabang') }}
                </p>
            </div>
        </section>
    @endif
@endcannot

@if($memo->payment_location_selected_by !== null && $memo->payment_location === 'branch')
    @can('disburse', $memo)
        <form method="POST" action="{{ route('memos.disburse', $memo) }}" enctype="multipart/form-data" onsubmit="return confirm('Catat pembayaran cabang sesuai bukti yang akan diunggah?')" class="mt-3 overflow-hidden rounded-xl border border-emerald-100 bg-white shadow-sm">
            @csrf
            <div class="px-3 py-3 sm:px-4">
                <h2 class="text-xs font-bold text-slate-800">Pembayaran Cabang</h2>
                <p class="mt-1 text-[10px] leading-relaxed text-slate-500">Unggah bukti pembayaran untuk mencatat pencairan pada memo cabang ini.</p>
            </div>
            <div class="border-t border-slate-100 px-3 py-3 sm:px-4">
                <label for="branch-payment-proof-files" x-data="{ paymentProofNames: [] }" class="relative block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition hover:border-emerald-300 hover:bg-emerald-50/40">
                    <svg class="mx-auto mb-2 h-8 w-8 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3"/></svg>
                    <span class="mb-1 block text-sm font-semibold text-slate-700" x-text="paymentProofNames.length ? 'File siap diunggah' : 'Pilih bukti pembayaran'"></span>
                    <span class="block text-[10px] text-slate-500" x-text="paymentProofNames.length ? paymentProofNames.join(', ') : 'Wajib mengunggah minimal satu file.'"></span>
                    <input id="branch-payment-proof-files" type="file" name="files[]" multiple required accept=".jpg,.jpeg,image/jpeg" @change="paymentProofNames = Array.from($event.target.files).map(file => file.name)" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
                </label>
                <p class="mt-1 text-[10px] text-slate-500">JPG, JPEG · Maksimal 5 MB per file</p>
            </div>
            <div class="border-t border-slate-100 p-3 sm:px-4">
                <button type="submit" class="w-full rounded-lg bg-emerald-600 px-3 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700">Upload &amp; Catat Pembayaran</button>
            </div>
        </form>
    @endcan
@endif
