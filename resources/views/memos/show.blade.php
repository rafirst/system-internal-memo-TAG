@extends('layouts.app')
@section('title', $memo->memo_number ?? 'Draft Memo')

@push('styles')
<style>
    .memo-show-hero {
        position: relative;
        min-height: 104px;
        overflow: hidden;
        border: 1px solid rgba(220, 228, 239, .9);
        border-radius: 12px;
        background:
            linear-gradient(90deg, rgba(255, 255, 255, .97) 0%, rgba(255, 255, 255, .87) 42%, rgba(255, 255, 255, .16) 100%),
            url('{{ asset('assets/images/showroom-tag.png') }}') center 54% / cover no-repeat;
        box-shadow: 0 6px 18px rgba(34, 55, 85, .07);
    }
    .memo-show-hero::before,
    .memo-show-hero::after {
        position: absolute;
        z-index: 1;
        width: 34px;
        height: 34px;
        content: "";
        pointer-events: none;
    }
    .memo-show-hero::before {
        top: 0;
        left: 0;
        background: linear-gradient(135deg, #a9001e 0 48%, transparent 49%);
    }
    .memo-show-hero::after {
        right: 0;
        bottom: 0;
        background: linear-gradient(315deg, #b5122b 0 45%, transparent 46%);
    }
    .memo-detail-table th {
        background: #eef4fc;
        color: #64748b;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .memo-detail-table td { border-top: 1px solid #e8eef6; }
    .memo-detail-table tfoot tr:last-child { background: #eef4fc; }
    .approval-step:not(:last-child)::before {
        position: absolute;
        top: 23px;
        bottom: -8px;
        left: 11px;
        width: 2px;
        background: #dce6f2;
        content: "";
    }
    @media (max-width: 600px) {
        .memo-show-hero {
            min-height: 112px;
            background-position: 60% center;
        }
    }
</style>
@endpush

@section('content')
@php
    use App\Enums\ApprovalStatus;
    use App\Enums\MemoStatus;
    use App\Support\Format;
    use App\Support\Terbilang;

    $paymentPage = $paymentPage ?? false;
    $currentApprovals = $memo->approvals->where('round', $memo->round);
    $isPameran = $memo->memo_kind === 'pameran';
    $pameran = $memo->pameran_details ?? [];
    $latestPaymentSelection = $memo->latestPaymentSelection();
    $showRevisedPaymentTable = $paymentPage
        && $memo->status === MemoStatus::Approved
        && (bool) data_get($latestPaymentSelection, 'requires_reapproval', false);
    $paymentTableItems = $showRevisedPaymentTable
        ? collect(data_get($latestPaymentSelection, 'items', []))->map(function (array $item): object {
            $quantity = $item['quantity'] ?? null;

            return (object) [
                'name' => $item['name'],
                'description' => $item['description'],
                'qty' => $quantity,
                'unit_price' => $quantity !== null ? $item['amount'] / $quantity : null,
                'subtotal' => $item['amount'],
            ];
        })
        : $memo->items;
    $paymentTableTotal = $showRevisedPaymentTable
        ? data_get($latestPaymentSelection, 'total')
        : $memo->total_amount;
    $lastDenied = $memo->status === MemoStatus::Denied
        ? $currentApprovals->first(fn ($approval) => $approval->status === ApprovalStatus::Denied)
        : null;
@endphp

<div class="space-y-3">
    <section class="memo-show-hero flex items-center px-5 py-4 sm:px-7" aria-label="Detail memo internal">
        <div class="relative z-[2] max-w-lg">
            <p class="mb-0.5 text-[9px] font-bold uppercase tracking-[.14em] text-rose-700">Detail Memo</p>
            <h1 class="text-base font-bold leading-tight text-slate-800 sm:text-lg">Detail Memo Internal</h1>
            <p class="mt-1 max-w-md text-[9px] leading-relaxed text-slate-600 sm:text-[10px]">
            {{ $isPameran ? 'Memo ini berisi rencana kegiatan Pameran/Public Display beserta target dan estimasi biayanya.' : 'Memo ini berisi permohonan pembelian atau kebutuhan untuk mendukung kegiatan operasional.' }}
            </p>
        </div>
    </section>

    @if($lastDenied)
        <section class="rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-xs text-red-800" role="alert">
            <strong>Ditolak oleh {{ $lastDenied->actor?->name }} ({{ $lastDenied->approverRole?->label }}):</strong>
            {{ $lastDenied->comment }}
        </section>
    @endif

    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,2fr)_minmax(270px,0.88fr)]">
        <div class="min-w-0 space-y-3">
            <section class="overflow-hidden rounded-xl border border-slate-100 bg-white shadow-sm" aria-label="Informasi memo">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2.5 sm:px-4">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-rose-50 text-rose-700">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h6"/></svg>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-[11px] font-bold text-slate-800">No. {{ $memo->memo_number ?? 'OTOMATIS' }}</p>
                            <p class="truncate text-[10px] text-slate-500">{{ $memo->subject }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] text-slate-500">{{ ($memo->submitted_at ?? $memo->created_at)?->format('d M Y') }}</span>
                    </div>
                </div>

                <div class="grid border-t border-slate-100 md:grid-cols-2">
                    <dl class="grid grid-cols-[100px_minmax(0,1fr)] gap-x-2 gap-y-2 px-3 py-2.5 text-[10px] sm:grid-cols-[104px_minmax(0,1fr)] sm:px-3.5">
                        <dt class="flex items-center gap-1.5 text-slate-500">
                            <svg class="h-3 w-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 20a7 7 0 0 1 14 0"/></svg>
                            Pengaju
                        </dt>
                        <dd class="font-semibold text-slate-700">{{ $memo->submitter?->name ?? '—' }}</dd>

                        {{-- <dt class="flex items-center gap-1.5 text-slate-500">
                            <svg class="h-3 w-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 20a7 7 0 0 1 14 0"/></svg>
                            Atas nama
                        </dt>
                        <dd class="font-medium text-slate-700">
                            {{ $memo->onBehalfOf?->name ?? '—' }}
                            @if($memo->onBehalfOf?->jabatan)
                                <span class="text-slate-500">({{ $memo->onBehalfOf->jabatan }})</span>
                            @endif
                        </dd> --}}

                        <dt class="flex items-center gap-1.5 text-slate-500">
                            <svg class="h-3 w-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-5h6v5M8 10h.01M16 10h.01"/></svg>
                            Divisi / Cabang
                        </dt>
                        <dd class="font-medium text-slate-700">{{ $memo->division?->name ?? '—' }} / {{ $memo->branch?->name ?? '—' }}</dd>

                        <dt class="flex items-center gap-1.5 text-slate-500">
                            <svg class="h-3 w-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 3v4M8 3v4M3 10h18"/></svg>
                            Tanggal memo
                        </dt>
                        <dd class="font-medium text-slate-700">{{ Format::tanggal($memo->memo_date) }}</dd>

                        <dt class="flex items-center gap-1.5 text-slate-500">
                            <svg class="h-3 w-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h3"/></svg>
                            Pembayaran
                        </dt>
                        <dd class="break-words font-medium text-slate-700">
                            {{ $memo->bank_name ? $memo->bank_name . ' ' . $memo->account_number . ' a.n. ' . $memo->account_holder : '—' }}
                        </dd>
                    </dl>

                    <div class="border-t border-slate-100 p-2 md:border-l md:border-t-0">
                        <div class="h-full rounded-lg border border-rose-100 bg-rose-50/70 p-2.5">
                            <p class="mb-1.5 flex items-center gap-1.5 text-[10px] font-bold text-slate-800">
                                <svg class="h-3.5 w-3.5 text-rose-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h8m-8 4h5"/></svg>
                                Dengan Hormat,
                            </p>
                            <p class="whitespace-pre-line text-[10px] leading-relaxed text-slate-600">{{ preg_replace('/^\s*Dengan\s+Hormat,?\s*/iu', '', $memo->opening_paragraph ?? '') }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border border-slate-100 bg-white shadow-sm" aria-label="{{ $isPameran ? 'Detail Pameran' : 'Rincian pengajuan' }}">
                <div class="flex items-center gap-2 px-3 py-2 sm:px-4">
                    <span class="flex h-6 w-6 items-center justify-center rounded-md bg-rose-50 text-rose-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h6"/></svg>
                    </span>
                    <h2 class="text-xs font-bold text-slate-800">{{ $isPameran ? 'Detail Pameran' : 'Rincian Pengajuan' }}</h2>
                </div>
                @if($isPameran)
                    <div class="overflow-x-auto px-3 pb-3 sm:px-4">
                        <table class="memo-detail-table w-full min-w-[560px] text-left text-xs">
                            <thead>
                                <tr><th>Item</th><th>Keterangan</th><th>Ketentuan</th></tr>
                            </thead>
                            <tbody>
                                <tr><td class="px-3 py-2 font-medium">Lokasi</td><td colspan="2" class="px-3 py-2">{{ $pameran['location'] }}</td></tr>
                                <tr>
                                    <td class="px-3 py-2 font-medium">Periode</td>
                                    <td class="px-3 py-2">{{ Format::tanggal(\Illuminate\Support\Carbon::parse($pameran['event_date'])) }}</td>
                                    <td class="px-3 py-2">{{ $pameran['duration'] }}</td>
                                </tr>
                                <tr><td class="px-3 py-2 font-medium">Unit Display</td><td colspan="2" class="px-3 py-2">{{ $pameran['display_unit'] }}</td></tr>
                                <tr><td class="px-3 py-2 font-medium">SP Tools</td><td colspan="2" class="px-3 py-2">{{ $pameran['sp_tools'] }}</td></tr>
                                <tr>
                                    <td class="px-3 py-2 font-medium">PIC</td>
                                    <td colspan="2" class="whitespace-pre-line px-3 py-2">
                                        PIC Unit Display: {{ $pameran['display_pic'] }}<br>
                                        Loading in: {{ $pameran['loading_in'] }}, {{ $pameran['loading_in_time'] }}<br>
                                        Loading out: {{ $pameran['loading_out'] }}, {{ $pameran['loading_out_time'] }}<br>
                                        PIC SP Tools Pameran: {{ $pameran['sp_tools_pic'] }}<br>
                                        PIC Kebersihan Unit: {{ $pameran['cleaning_pic'] }}
                                    </td>
                                </tr>
                                <tr><td class="px-3 py-2 font-medium">Program Marketing</td><td colspan="2" class="whitespace-pre-line px-3 py-2">{{ $pameran['marketing_programs'] }}</td></tr>
                                <tr>
                                    <td class="px-3 py-2 font-medium">Biaya</td>
                                    <td colspan="2" class="px-3 py-2">{{ Format::rupiah($pameran['budget_min']) }} - {{ Format::rupiah($pameran['budget_max']) }}</td>
                                </tr>
                                <tr><td class="px-3 py-2 font-medium">Target</td><td colspan="2" class="whitespace-pre-line px-3 py-2">Prospect: {{ $pameran['prospect_target'] }} data<br>SPK: {{ $pameran['spk_target'] }} SPK</td></tr>
                            </tbody>
                        </table>
                        @if(! empty($pameran['note'] ?? null))
                            <p class="mt-2 whitespace-pre-line text-xs text-slate-600"><strong>Note:</strong> {{ $pameran['note'] }}</p>
                        @endif
                        <p class="mt-2 text-[10px] text-slate-500">Nilai maksimum {{ Format::rupiah($memo->total_amount) }} digunakan sebagai total untuk approval dan pencairan.</p>
                    </div>
                @endif
                @if($isPameran)
                    <div class="border-t border-slate-100 px-3 py-2 sm:px-4">
                        <h3 class="text-[11px] font-bold text-slate-700">Rincian Pembayaran</h3>
                    </div>
                @endif
                @if($memo->status === MemoStatus::Approved)
                    <div class="overflow-x-auto px-3 pb-3 sm:px-4">
                        <table class="memo-detail-table w-full min-w-[560px] text-left text-xs">
                            <thead>
                                <tr>
                                    <th class="w-12 px-3 py-2 text-center">No.</th>
                                    <th class="px-3 py-2">{{ $showRevisedPaymentTable ? 'Item Pengajuan' : 'Item Pengajuan Pertama' }}</th>
                                    <th class="px-3 py-2">Keterangan</th>
                                    <th class="px-3 py-2 text-right">Jumlah</th>
                                    <th class="px-3 py-2 text-right">Harga Satuan</th>
                                    <th class="px-3 py-2 text-right">{{ $showRevisedPaymentTable ? 'Total Revisi' : 'Total Awal' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($paymentTableItems as $item)
                                    <tr>
                                        <td class="px-3 py-2 text-center text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="px-3 py-2 font-medium text-slate-700">{{ $item->name }}</td>
                                        <td class="whitespace-pre-line px-3 py-2 text-slate-500">{{ $item->description ?: '-' }}</td>
                                        <td class="px-3 py-2 text-right text-slate-600">{{ $item->qty ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right text-slate-600">
                                            {{ $showRevisedPaymentTable && $item->qty === null ? '—' : Format::rupiah($item->unit_price) }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right font-medium text-slate-700">{{ Format::rupiah($item->subtotal) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="5" class="px-3 py-2.5 text-right font-bold text-slate-700">{{ $showRevisedPaymentTable ? 'Total Revisi' : 'Total Memo Awal' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-slate-800">{{ Format::rupiah($paymentTableTotal) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    </section>
                    @can('selectPaymentItems', $memo)
                        @include('payments.partials.requester-selection')
                    @endcan
                    @if($latestPaymentSelection && ! $showRevisedPaymentTable)
                        @include('payments.partials.selection-summary')
                    @endif
                    @can('disburse', $memo)
                        @include('payments.partials.finance-disbursement')
                    @endcan
                @else
                @can('disburse', $memo)
                    <form
                        method="POST"
                        action="{{ route('memos.disburse', $memo) }}"
                        enctype="multipart/form-data"
                        onsubmit="return confirm('Simpan pembayaran item yang dipilih? Memo baru ditandai dicairkan setelah semua item lunas.')"
                        x-data="{
                            paymentTotal: 0,
                            calculatePaymentTotal(form) {
                                this.paymentTotal = Array.from(form.querySelectorAll('[data-payment-row]')).reduce((total, row) => {
                                    const checkbox = row.querySelector('[data-payment-checkbox]');
                                    if (!checkbox || !checkbox.checked || row.dataset.paymentPaid === 'true') {
                                        return total;
                                    }

                                    const quantity = row.querySelector('[data-payment-quantity]');
                                            const amountInput = row.querySelector('[data-payment-amount]');
                                            const amount = quantity
                                                ? Number(row.dataset.paymentUnitPrice) * (Number(quantity.value) || 0)
                                                : amountInput
                                                    ? Number(amountInput.value) || 0
                                                    : Number(row.dataset.paymentSubtotal);

                                    return total + amount;
                                }, 0);
                            },
                            formatPaymentCurrency(amount) {
                                const formattedAmount = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(Number(amount) || 0));
                                return 'Rp ' + formattedAmount + ',-';
                            },
                            paymentNumberInWords(number) {
                                const words = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
                                const rest = (value) => value > 0 ? ' ' + this.paymentNumberInWords(value) : '';
                                if (number < 12) return words[number];
                                if (number < 20) return this.paymentNumberInWords(number - 10) + ' belas';
                                if (number < 100) return this.paymentNumberInWords(Math.floor(number / 10)) + ' puluh' + rest(number % 10);
                                if (number < 200) return 'seratus' + rest(number - 100);
                                if (number < 1000) return this.paymentNumberInWords(Math.floor(number / 100)) + ' ratus' + rest(number % 100);
                                if (number < 2000) return 'seribu' + rest(number - 1000);
                                if (number < 1000000) return this.paymentNumberInWords(Math.floor(number / 1000)) + ' ribu' + rest(number % 1000);
                                if (number < 1000000000) return this.paymentNumberInWords(Math.floor(number / 1000000)) + ' juta' + rest(number % 1000000);
                                if (number < 1000000000000) return this.paymentNumberInWords(Math.floor(number / 1000000000)) + ' miliar' + rest(number % 1000000000);
                                return this.paymentNumberInWords(Math.floor(number / 1000000000000)) + ' triliun' + rest(number % 1000000000000);
                            },
                            paymentTotalInWords(amount) {
                                const roundedAmount = Math.round(Number(amount) || 0);
                                const words = roundedAmount === 0 ? 'nol' : this.paymentNumberInWords(roundedAmount);
                                return words.replace(/\b[a-z]/g, (letter) => letter.toUpperCase()) + ' Rupiah';
                            }
                        }"
                        x-init="calculatePaymentTotal($el)"
                        @input="calculatePaymentTotal($el)"
                        @change="calculatePaymentTotal($el)"
                    >
                        @csrf
                        <p class="px-3 pb-2 text-[10px] leading-relaxed text-slate-600 sm:px-4">
                            Pilih item dan jumlah yang dibayar sekarang. Memo baru berstatus Dicairkan setelah semua item lunas.
                        </p>
                @endcan
                <div class="overflow-x-auto">
                    @php
                        $remainingItems = $memo->items->filter(function ($item) {
                            $paidQuantity = (int) $item->payments->sum('quantity');
                            $paidAmount = (float) $item->payments->sum('amount');

                            return $item->qty !== null
                                ? $paidQuantity < (int) $item->qty
                                : $paidAmount < (float) $item->subtotal;
                        });
                    @endphp
                    <table class="memo-detail-table w-full min-w-[560px] text-left text-xs">
                        <thead>
                            <tr>
                                <th class="w-12 px-3 py-2 text-center">No.</th>
                                <th class="px-3 py-2">Item Pengajuan Pertama</th>
                                <th class="px-3 py-2">Keterangan</th>
                                <th class="px-3 py-2 text-right">Sisa Jumlah</th>
                                <th class="px-3 py-2 text-right">Harga Satuan</th>
                                <th class="px-3 py-2 text-right">Sisa Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($remainingItems as $item)
                                @php
                                    $paidQuantity = (int) $item->payments->sum('quantity');
                                    $paidAmount = (float) $item->payments->sum('amount');
                                    $remainingQuantity = $item->qty !== null
                                        ? max(0, (int) $item->qty - $paidQuantity)
                                        : null;
                                    $remainingAmount = $item->qty !== null
                                        ? (float) $item->unit_price * $remainingQuantity
                                        : max(0, (float) $item->subtotal - $paidAmount);
                                    $isSelected = in_array($item->id, old('selected_items', []));
                                @endphp
                                <tr
                                    class="hover:bg-slate-50"
                                    x-data="{ selected: {{ $isSelected ? 'true' : 'false' }} }"
                                    data-payment-row
                                    data-payment-unit-price="{{ $item->unit_price }}"
                                    data-payment-subtotal="{{ $item->subtotal }}"
                                    data-payment-remaining="{{ $remainingAmount }}"
                                >
                                    <td class="px-3 py-2 text-center text-slate-500">
                                        <span class="inline-flex items-center gap-2">
                                            @can('disburse', $memo)
                                                <input
                                                    type="checkbox"
                                                    name="selected_items[]"
                                                    value="{{ $item->id }}"
                                                    x-model="selected"
                                                    data-payment-checkbox
                                                    @checked($isSelected)
                                                    aria-label="Pilih {{ $item->name }} untuk dibayar"
                                                    class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                >
                                            @endcan
                                            {{ $loop->iteration }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 font-medium text-slate-700">{{ $item->name }}</td>
                                    <td class="whitespace-pre-line px-3 py-2 text-slate-500">{{ $item->description ?: '-' }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600">
                                        @if($item->qty !== null)
                                            @can('disburse', $memo)
                                                <label for="quantity-{{ $item->id }}" class="sr-only">Jumlah unit dibayar untuk {{ $item->name }}</label>
                                                <input id="quantity-{{ $item->id }}" type="number" name="quantities[{{ $item->id }}]" value="{{ old('quantities.'.$item->id, $remainingQuantity) }}" min="1" max="{{ $remainingQuantity }}" x-bind:disabled="!selected" @disabled(! $isSelected) data-payment-quantity class="w-full rounded-md border border-slate-200 px-2 py-1.5 text-right text-xs disabled:bg-slate-50 disabled:text-slate-400">
                                            @else
                                                {{ $remainingQuantity }}
                                            @endcan
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right text-slate-600">{{ Format::rupiah($item->unit_price) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-medium text-slate-700">
                                        {{ Format::rupiah($remainingAmount) }}
                                        @if($item->qty === null)
                                            @can('disburse', $memo)
                                                <label for="amount-{{ $item->id }}" class="mt-1 block text-[9px] font-semibold text-slate-500">Nominal dibayar</label>
                                                <input id="amount-{{ $item->id }}" type="number" name="amounts[{{ $item->id }}]" value="{{ old('amounts.'.$item->id, (int) round($remainingAmount)) }}" min="1" max="{{ (int) round($remainingAmount) }}" step="1" x-bind:disabled="!selected" @disabled(! $isSelected) data-payment-amount class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-right text-xs disabled:bg-slate-50 disabled:text-slate-400">
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-slate-400">Semua item sudah dibayar.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="border-t border-slate-200">
                            @if($memo->memo_kind !== 'pameran' && $memo->ppn_enabled)
                                @php
                                    $baseSubtotal = (float) $memo->items->sum('subtotal');
                                    $ppnAmount = round($baseSubtotal * 0.11, 2);
                                @endphp
                                <tr>
                                    <td colspan="5" class="px-3 py-2 text-right font-semibold text-slate-700">Subtotal</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-slate-800">{{ Format::rupiah($baseSubtotal) }}</td>
                                </tr>
                                <tr>
                                    <td colspan="5" class="px-3 py-2 text-right font-semibold text-slate-700">PPN 11%</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-slate-800">{{ Format::rupiah($ppnAmount) }}</td>
                                </tr>
                                <tr>
                                    <td colspan="5" class="px-3 py-2 text-right font-bold text-slate-700">Total</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-bold text-slate-800">{{ Format::rupiah((float) $memo->total_amount) }}</td>
                                </tr>
                            @endif
                            <tr>
                                <td colspan="5" class="px-3 py-3 text-right font-bold text-slate-700">Sisa Total</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-bold text-slate-800">
                                    @can('disburse', $memo)
                                        <span x-text="formatPaymentCurrency(paymentTotal)">{{ Format::rupiah(0) }}</span>
                                    @else
                                        {{ Format::rupiah($remainingItems->sum(function ($item) {
                                            $paidQuantity = (int) $item->payments->sum('quantity');
                                            $paidAmount = (float) $item->payments->sum('amount');
                                            return $item->qty !== null
                                                ? (float) $item->unit_price * max(0, (int) $item->qty - $paidQuantity)
                                                : max(0, (float) $item->subtotal - $paidAmount);
                                        })) }}
                                    @endcan
                                </td>
                            </tr>
                            <tr>
                                <td colspan="6" class="px-3 py-2.5 text-center text-[10px] font-semibold text-slate-600">
                                    <span class="inline-flex items-center gap-1.5">
                                        <svg class="h-3.5 w-3.5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/><circle cx="18" cy="16" r="3"/><path stroke-linecap="round" d="m17 16 1 1 2-2"/></svg>
                                        Terbilang:
                                        @can('disburse', $memo)
                                            <span x-text="paymentTotalInWords(paymentTotal)">{{ Terbilang::rupiah(0) }}</span>
                                        @else
                                            @php
                                                $remainingTotal = $remainingItems->sum(function ($item) {
                                                    $paidQuantity = (int) $item->payments->sum('quantity');
                                                    $paidAmount = (float) $item->payments->sum('amount');
                                                    return $item->qty !== null
                                                        ? (float) $item->unit_price * max(0, (int) $item->qty - $paidQuantity)
                                                        : max(0, (float) $item->subtotal - $paidAmount);
                                                });
                                            @endphp
                                            {{ Terbilang::rupiah($remainingTotal) }}
                                        @endcan
                                    </span>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @can('disburse', $memo)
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
                            <button class="w-full rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700">Save Payment</button>
                        </div>
                    </form>
                @endcan
            </section>
                @endif

            @if(in_array($memo->status, [MemoStatus::Disbursed, MemoStatus::Completed], true) && $latestPaymentSelection)
                @include('payments.partials.selection-summary')
            @endif

            @if($memo->status === MemoStatus::Denied)
                @can('selectPaymentItems', $memo)
                    @include('payments.partials.requester-selection')
                @endcan
            @endif

            @if($latestPaymentSelection && $latestPaymentSelection['requires_reapproval'] && $memo->status !== MemoStatus::Approved)
                <section class="mt-4 overflow-hidden rounded-xl border border-rose-200 bg-white shadow-sm" aria-label="INTERNAL MEMO REVISI">
                    <div class="border-b border-rose-100 bg-rose-50 px-3 py-3 sm:px-4">
                        <p class="text-[9px] font-bold uppercase tracking-[.12em] text-rose-700">INTERNAL MEMO REVISI</p>
                        <h2 class="mt-1 text-xs font-bold text-slate-800">Rincian Nominal Revisi</h2>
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
                                @foreach($latestPaymentSelection['items'] as $item)
                                    <tr>
                                        <td class="px-3 py-2 text-center text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="px-3 py-2 font-medium text-slate-700">{{ $item['name'] }}</td>
                                        <td class="whitespace-pre-line px-3 py-2 text-slate-500">{{ $item['description'] ?: '-' }}</td>
                                        <td class="px-3 py-2 text-right text-slate-600">{{ $item['quantity'] ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-slate-700">{{ Format::rupiah($item['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="px-3 py-2.5 text-right font-bold text-slate-700">Total Revisi</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-slate-800">{{ Format::rupiah($latestPaymentSelection['total']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            @endif

            @if($paymentPage || in_array($memo->status, [MemoStatus::Disbursed, MemoStatus::Completed], true))
                @include('payments.partials.proofs')
            @endif

            @foreach(['supporting' => 'Lampiran Pendukung', 'payment_invoice' => 'Invoice/Kwitansi Verifikasi'] as $type => $title)
                @php
                    $files = $memo->attachments->where('type', $type);
                @endphp
                @if($files->isNotEmpty())
                    <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm sm:p-4" aria-label="{{ $title }}">
                        <div class="mb-2.5 flex items-center gap-2">
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12.5 14.5 6a4 4 0 0 1 5.7 5.7l-8.5 8.5a6 6 0 0 1-8.5-8.5l8.5-8.5"/></svg>
                            </span>
                            <h2 class="text-xs font-bold text-slate-800">{{ $title }}</h2>
                        </div>
                        <ul class="space-y-2">
                            @foreach($files as $attachment)
                                <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-100 px-2.5 py-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-rose-50 text-rose-600">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 14h6M9 17h4"/></svg>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block break-all text-[11px] font-semibold text-slate-700">{{ $attachment->original_name }}</span>
                                            <span class="mt-0.5 block text-[9px] text-slate-400">{{ $attachment->uploader?->name ?? '—' }} · {{ $attachment->created_at->format('d/m/Y H:i') }}</span>
                                        </span>
                                    </div>
                                    <div class="ml-auto flex shrink-0 items-center gap-1.5">
                                        @if(in_array(strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true))
                                            <a href="{{ route('memos.attachments.preview', [$memo, $attachment]) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 px-2.5 py-1.5 text-[9px] font-semibold text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700">
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                                                Preview
                                            </a>
                                        @endif
                                        <a href="{{ route('memos.attachments.download', [$memo, $attachment]) }}" class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 px-2.5 py-1.5 text-[9px] font-semibold text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700">
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                                            Unduh
                                        </a>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach

            @if($paymentPage)
                @include('payments.partials.management')
            @endif
        </div>

        <aside class="min-w-0 space-y-3">
            <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm" aria-label="Status memo">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-xs font-bold text-slate-800">
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/></svg>
                        </span>
                        Status Memo
                    </h2>
                    <x-status-badge :status="$memo->status" class="px-2 py-0.5 text-[9px]" />
                </div>
                @if($memo->status === MemoStatus::Disbursed && $memo->disbursed_at)
                    <p class="mt-2 text-[10px] text-slate-500">Dicairkan {{ $memo->disbursed_at->format('d/m/Y H:i') }}</p>
                @elseif($memo->status === MemoStatus::Completed && $memo->completed_at)
                    <p class="mt-2 text-[10px] text-slate-500">Selesai {{ $memo->completed_at->format('d/m/Y H:i') }}</p>
                @endif
            </section>

            <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm" aria-label="Riwayat persetujuan">
                <h2 class="mb-3 flex items-center gap-2 text-xs font-bold text-slate-800">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5h14M5 12h14M5 19h14"/><circle cx="8" cy="5" r="1.5" fill="currentColor"/><circle cx="16" cy="12" r="1.5" fill="currentColor"/><circle cx="10" cy="19" r="1.5" fill="currentColor"/></svg>
                    </span>
                    Riwayat Persetujuan
                </h2>

                @forelse($memo->approvals->groupBy('round')->sortKeysDesc() as $round => $rows)
                    <div class="mb-3 last:mb-0">
                        <p class="mb-2 text-[9px] font-semibold uppercase tracking-wide text-slate-400">
                            Pengajuan {{ $round }}{{ $round == $memo->round ? ' (terkini)' : '' }}
                        </p>
                        <ol class="space-y-2">
                            @foreach($rows as $approval)
                                @php
                                    $approvalColor = match ($approval->status) {
                                        ApprovalStatus::Approved => 'bg-emerald-500',
                                        ApprovalStatus::Denied => 'bg-rose-500',
                                        default => $approval->status === ApprovalStatus::Pending ? 'bg-amber-400' : 'bg-slate-300',
                                    };
                                @endphp
                                <li class="approval-step relative flex gap-2.5">
                                    <span class="relative z-[1] mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full {{ $approvalColor }} text-white">
                                        @if($approval->status === ApprovalStatus::Approved)
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                                        @elseif($approval->status === ApprovalStatus::Denied)
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="m7 7 10 10M17 7 7 17"/></svg>
                                        @else
                                            <span class="text-[10px] font-bold">{{ $approval->step_order }}</span>
                                        @endif
                                    </span>
                                    <div class="min-w-0 flex-1 pb-1">
                                        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                            <p class="text-[10px] font-semibold text-slate-700">
                                                {{ $approval->approverRole?->label ?? 'Approver' }}
                                                @if($approval->assignedApprover)
                                                    <span class="font-normal text-slate-500">· {{ $approval->assignedApprover->name }}</span>
                                                @endif
                                            </p>
                                            <x-status-badge :status="$approval->status" class="text-[9px] px-2 py-0.5" />
                                        </div>
                                        @if($approval->actor)
                                            <p class="mt-0.5 text-[9px] text-slate-500">{{ $approval->actor->name }} · {{ $approval->acted_at?->format('d/m/Y') }}</p>
                                        @endif
                                        @if($approval->comment)
                                            <p class="mt-0.5 text-[9px] italic leading-relaxed text-slate-500">“{{ $approval->comment }}”</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @empty
                    <p class="rounded-lg bg-slate-50 px-3 py-4 text-center text-xs text-slate-400">Memo belum diajukan.</p>
                @endforelse
            </section>

            <section class="rounded-xl border border-slate-100 bg-white p-3 shadow-sm" aria-label="Preview Memo">
                <h2 class="mb-2 flex items-center gap-2 text-xs font-bold text-slate-800">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                    </span>
                    Preview Memo
                </h2>
                <div class="space-y-2">
                    @can('update', $memo)
                        <a href="{{ route('memos.edit', $memo) }}" aria-label="Edit memo" class="flex w-full items-center justify-center gap-2 rounded-md border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16 5 3 3M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"/></svg>
                            Edit Memo
                        </a>
                    @endcan

                    <a href="{{ route('memos.pdf', $memo) }}" target="_blank" rel="noopener" class="flex w-full items-center justify-center gap-2 rounded-md border border-slate-200 px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        Preview Memo
                    </a>
                    <a href="{{ route('memos.pdf.download', $memo) }}" class="flex w-full items-center justify-center gap-2 rounded-md border border-slate-200 px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                        Unduh PDF
                    </a>

                    @can('delete', $memo)
                        <form method="POST" action="{{ route('memos.destroy', $memo) }}" onsubmit="return confirm('Hapus memo ini secara permanen?')">@csrf @method('DELETE')
                            <button class="w-full rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-50">Hapus Memo</button>
                        </form>
                    @endcan
                </div>

                @can('act', $memo)
                    <div class="mt-4 border-t border-slate-100 pt-4" x-data="{ deny: false }">
                        <h3 class="mb-2 text-xs font-bold text-slate-700">Keputusan Anda · {{ auth()->user()->role?->label }}</h3>
                        <form method="POST" action="{{ route('memos.approve', $memo) }}" x-show="!deny">@csrf
                            <label class="sr-only" for="approval-comment">Komentar persetujuan</label>
                            <input id="approval-comment" type="text" name="comment" placeholder="Komentar (opsional)" class="mb-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-xs outline-none focus:border-rose-400 focus:ring-2 focus:ring-rose-100">
                            <div class="flex gap-2">
                                <button class="flex-1 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700" onclick="return confirm('Setujui memo ini?')">Setujui</button>
                                <button type="button" @click="deny = true" class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-50">Tolak</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('memos.deny', $memo) }}" x-show="deny" x-cloak>@csrf
                            <label class="sr-only" for="denial-comment">Alasan penolakan</label>
                            <textarea id="denial-comment" name="comment" rows="3" required placeholder="Alasan penolakan (wajib)" class="mb-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-xs outline-none focus:border-rose-400 focus:ring-2 focus:ring-rose-100"></textarea>
                            <div class="flex gap-2">
                                <button class="flex-1 rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-red-700">Kirim Penolakan</button>
                                <button type="button" @click="deny = false" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600">Batal</button>
                            </div>
                        </form>
                    </div>
                @endcan

            </section>
        </aside>
    </div>
</div>
@endsection
