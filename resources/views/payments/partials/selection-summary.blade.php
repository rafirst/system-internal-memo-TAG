@php
    $selection = $memo->latestPaymentSelection();
    $selectionItems = collect(data_get($selection, 'items', []));
    $isPaid = in_array($memo->status, [\App\Enums\MemoStatus::Disbursed, \App\Enums\MemoStatus::LegacyCompleted], true);
@endphp

@if($selection)
    <section class="overflow-hidden rounded-xl border border-slate-100 bg-white shadow-sm" aria-label="Nominal pembayaran terverifikasi">
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-3 sm:px-4">
            <div>
                @if($isPaid)
                    <h2 class="text-xs font-bold text-slate-800">Rincian Pembayaran</h2>
                @elseif($selection['requires_reapproval'])
                    <p class="text-[9px] font-bold uppercase tracking-[.12em] text-rose-700">INTERNAL MEMO REVISI</p>
                    <h2 class="mt-1 text-xs font-bold text-slate-800">Rincian Nominal Revisi</h2>
                @else
                    <h2 class="text-xs font-bold text-slate-800">Nominal Pembayaran Terverifikasi</h2>
                @endif
                <p class="mt-1 text-[10px] text-slate-500">
                    {{ $isPaid ? 'Nominal yang dicatat Admin Keuangan' : 'Verifikasi ke-'.$selection['revision'] }}
                    · Nominal final termasuk PPN bila berlaku
                </p>
            </div>
            @if($memo->status === \App\Enums\MemoStatus::Pending && $selection['requires_reapproval'])
                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[9px] font-semibold text-amber-800">Menunggu approval revisi</span>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="memo-detail-table w-full min-w-[520px] text-left text-xs">
                <thead>
                    <tr>
                        <th class="w-12 px-3 py-2 text-center">No.</th>
                        <th class="px-3 py-2">Item</th>
                        <th class="px-3 py-2">Keterangan</th>
                        <th class="w-24 px-3 py-2 text-right">Jumlah</th>
                        <th class="w-40 px-3 py-2 text-right">Nominal Final</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($selectionItems as $item)
                        <tr>
                            <td class="px-3 py-2 text-center text-slate-500">{{ $loop->iteration }}</td>
                            <td class="px-3 py-2 font-medium text-slate-700">{{ $item['name'] }}</td>
                            <td class="whitespace-pre-line px-3 py-2 text-slate-500">{{ $item['description'] ?: '-' }}</td>
                            <td class="px-3 py-2 text-right text-slate-600">{{ $item['quantity'] ?? '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-slate-700">{{ \App\Support\Format::rupiah($item['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="px-3 py-2.5 text-right font-bold text-slate-700">Total Verifikasi</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-slate-800">{{ \App\Support\Format::rupiah($selection['total']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
@endif
