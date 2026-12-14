@php
    $latestSelection = $memo->latestPaymentSelection();
    $savedItems = collect(data_get($latestSelection, 'items', []))->keyBy('memo_item_id');
    $selectedItemIds = old('selected_items', $savedItems->keys()->all());
    $baseSubtotal = (float) $memo->items->sum('subtotal');
    $ppnTotal = $memo->memo_kind !== 'pameran' && $memo->ppn_enabled
        ? round($baseSubtotal * 0.11, 2)
        : 0;
@endphp

<section class="overflow-hidden rounded-xl border border-amber-200 bg-white shadow-sm" aria-label="Verifikasi nominal pembayaran">
    <div class="border-b border-amber-100 bg-amber-50 px-3 py-3 sm:px-4">
        <h2 class="text-xs font-bold text-amber-900">Verifikasi Nominal Pembayaran</h2>
        <p class="mt-1 text-[10px] leading-relaxed text-amber-800">
            Pilih item dan jumlahnya, lalu isi nominal final yang akan dibayarkan untuk setiap item.
            Jika total melebihi memo awal {{ \App\Support\Format::rupiah($memo->total_amount) }}, memo revisi akan kembali ke approver pertama.
        </p>
    </div>

    <form
        method="POST"
        action="{{ route('payments.selection.store', $memo) }}"
        enctype="multipart/form-data"
        class="p-3 sm:p-4"
        x-data="{
            total: 0,
            calculate(form) {
                this.total = Array.from(form.querySelectorAll('input[name=&quot;selected_items[]&quot;]:checked'))
                    .reduce((sum, checkbox) => {
                        const amount = checkbox.closest('tr').querySelector('input[name^=&quot;amounts[&quot;]')
                        return sum + (Number(amount.value) || 0)
                    }, 0)
            },
            format(amount) {
                return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(amount || 0)) + ',-'
            }
        }"
        x-init="calculate($el)"
        @input="calculate($el)"
        @change="calculate($el)"
    >
        @csrf
        <div class="overflow-x-auto">
            <table class="memo-detail-table w-full min-w-[640px] text-left text-xs">
                <thead>
                    <tr>
                        <th class="w-12 px-3 py-2 text-center">Pilih</th>
                        <th class="px-3 py-2">Item</th>
                        <th class="px-3 py-2">Keterangan</th>
                        <th class="w-24 px-3 py-2 text-right">Jumlah</th>
                        <th class="w-44 px-3 py-2 text-right">Nominal Final</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($memo->items as $item)
                        @php
                            $savedItem = $savedItems->get($item->id, []);
                            $isSelected = in_array($item->id, array_map('intval', $selectedItemIds), true);
                            $defaultAmount = (float) $item->subtotal;
                            if ($baseSubtotal > 0 && $ppnTotal > 0) {
                                $allocatedPpn = $memo->items->take($loop->index)->sum(
                                    fn ($previousItem) => round($ppnTotal * (float) $previousItem->subtotal / $baseSubtotal, 2),
                                );
                                $itemPpn = $loop->last
                                    ? $ppnTotal - $allocatedPpn
                                    : round($ppnTotal * (float) $item->subtotal / $baseSubtotal, 2);
                                $defaultAmount += $itemPpn;
                            }
                        @endphp
                        <tr>
                            <td class="px-3 py-2 text-center">
                                <input
                                    type="checkbox"
                                    name="selected_items[]"
                                    value="{{ $item->id }}"
                                    @checked($isSelected)
                                    aria-label="Pilih {{ $item->name }}"
                                    class="rounded border-slate-300 text-rose-700 focus:ring-rose-500"
                                >
                            </td>
                            <td class="px-3 py-2 font-medium text-slate-700">{{ $item->name }}</td>
                            <td class="whitespace-pre-line px-3 py-2 text-slate-500">{{ $item->description ?: '-' }}</td>
                            <td class="px-3 py-2">
                                @if($item->qty !== null)
                                    <label for="selection-quantity-{{ $item->id }}" class="sr-only">Jumlah {{ $item->name }}</label>
                                    <input
                                        id="selection-quantity-{{ $item->id }}"
                                        type="number"
                                        name="quantities[{{ $item->id }}]"
                                        value="{{ old('quantities.'.$item->id, $savedItem['quantity'] ?? $item->qty) }}"
                                        min="1"
                                        max="{{ $item->qty }}"
                                        class="w-full rounded-md border border-slate-200 px-2 py-1.5 text-right text-xs"
                                    >
                                @else
                                    <span class="block text-right text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <label for="selection-amount-{{ $item->id }}" class="sr-only">Nominal final {{ $item->name }}</label>
                                <input
                                    id="selection-amount-{{ $item->id }}"
                                    type="number"
                                    name="amounts[{{ $item->id }}]"
                                    value="{{ old('amounts.'.$item->id, $savedItem['amount'] ?? $defaultAmount) }}"
                                    min="1"
                                    max="9999999999999.99"
                                    step="0.01"
                                    required
                                    class="w-full rounded-md border border-slate-200 px-2 py-1.5 text-right text-xs"
                                >
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4 border-t border-slate-100 pt-4">
            <label for="payment-invoice" class="mb-1.5 block text-[11px] font-semibold text-slate-700">
                Invoice atau Kwitansi
            </label>
            <label for="payment-invoice" x-data="{ invoiceName: '' }" class="relative block cursor-pointer rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-center transition hover:border-rose-300 hover:bg-rose-50/40">
                <svg class="mx-auto mb-2 h-7 w-7 text-rose-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3" />
                </svg>
                <span class="mb-1 block text-xs font-semibold text-slate-700" x-text="invoiceName || 'Pilih satu file invoice atau kwitansi'"></span>
                <span class="block text-[10px] text-slate-500">JPG atau JPEG · Maksimal 5 MB</span>
                <input
                    id="payment-invoice"
                    type="file"
                    name="invoice"
                    required
                    accept=".jpg,.jpeg,image/jpeg"
                    @change="invoiceName = $event.target.files.length ? $event.target.files[0].name : ''"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                >
            </label>
        </div>

        @if($errors->any())
            <p class="mt-2 text-xs text-rose-700" role="alert">{{ $errors->first() }}</p>
        @endif

        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <div class="text-[10px] text-slate-500">
                <p>Nominal final per item termasuk PPN bila berlaku.</p>
                <p class="mt-1 font-semibold text-slate-700">Total dipilih: <span x-text="format(total)">Rp 0,-</span></p>
            </div>
            <button type="submit" class="rounded-lg bg-rose-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-800">
                Verifikasi
            </button>
        </div>
    </form>
</section>
