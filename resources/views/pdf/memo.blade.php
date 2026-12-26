@php
    use App\Enums\ApprovalStatus;
    use App\Enums\MemoKind;
    use App\Enums\MemoStatus;
    use App\Enums\MarketingActivityType;
    use App\Support\Format;
    use App\Support\Terbilang;

    $approvals = $memo->approvals->where('round', $memo->round)->sortBy('step_order')->values();
    $approvalSignatures = $approvals;
    $requester = $memo->onBehalfOf ?? $memo->submitter;
    $requesterIsHeadOffice = MemoKind::isHeadOfficeUser($requester);
    $branchApprovals = $approvals->filter(function ($approval): bool {
        $approver = $approval->assignedApprover ?? $approval->actor;

        return $approver === null || ! MemoKind::isHeadOfficeUser($approver);
    })->values();
    $headOfficeApprovals = $approvals->filter(function ($approval): bool {
        $approver = $approval->assignedApprover ?? $approval->actor;

        return $approver !== null && MemoKind::isHeadOfficeUser($approver);
    })->values();
    $signatureGroups = $requesterIsHeadOffice
        ? [[
            'title' => 'Approver Head Office',
            'approvals' => $approvalSignatures,
            'includeRequester' => true,
            'final' => true,
        ]]
        : array_values(array_filter([
            [
                'title' => 'Approver Cabang',
                'approvals' => $branchApprovals,
                'includeRequester' => true,
                'final' => $headOfficeApprovals->isEmpty(),
            ],
            $headOfficeApprovals->isNotEmpty() ? [
                'title' => 'Approver Head Office',
                'approvals' => $headOfficeApprovals,
                'includeRequester' => false,
                'final' => true,
            ] : null,
        ]));
    $isHeadOfficePengajuan = $memo->memo_kind === MemoKind::Pengajuan->value;
    $hasHeadOfficePengajuanApprover = $isHeadOfficePengajuan && $approvals->contains(function ($approval): bool {
        $approver = $approval->assignedApprover ?? $approval->actor;

        return $approver !== null && MemoKind::isHeadOfficeUser($approver);
    });
    $approvalSignatureLabel = function ($approval, bool $isLast) use ($hasHeadOfficePengajuanApprover): string {
        $approver = $approval->assignedApprover ?? $approval->actor;
        if ($hasHeadOfficePengajuanApprover && $approver && MemoKind::isHeadOfficeUser($approver)) {
            return MemoKind::headOfficePengajuanSignaturePriority($approval->approverRole->slug) === 2
                ? 'Menyetujui,'
                : 'Mengetahui,';
        }

        return $isLast ? 'Menyetujui,' : 'Mengetahui,';
    };
    $isPameran = $memo->memo_kind === 'pameran';
    $pameran = $memo->pameran_details ?? [];
    $activityType = MarketingActivityType::labelFor(
        $pameran['activity_type'] ?? MarketingActivityType::PameranMall->value,
    );
    $latestPaymentSelection = $memo->latestPaymentSelection();
    $requesterStamp = [
        'note' => $memo->submitted_at ? 'Diajukan' : 'Belum diajukan',
        'date' => $memo->submitted_at?->format('d/m/Y'),
        'state' => $memo->submitted_at ? 'submitted' : 'waiting',
    ];
    $final = in_array($memo->status, [MemoStatus::Approved, MemoStatus::Disbursed, MemoStatus::LegacyCompleted], true);
    $logo = public_path('assets/images/Logo-TAG.png');

    $cell = function ($a) {
        $roleLabel = match ($a->approverRole->slug) {
            'admin_keuangan' => 'Kepala Keuangan',
            'admin_finance' => 'ADH',
            default => $a->approverRole->label,
        };

        if ($a->status === ApprovalStatus::Approved) {
            $title = in_array($a->approverRole->slug, ['admin_keuangan', 'admin_finance'], true)
                ? $roleLabel
                : ($a->actor?->jabatan ?: $roleLabel);

            return [
                'name' => $a->actor?->name ?? $roleLabel,
                'title' => $title,
                'note' => 'Disetujui',
                'date' => $a->acted_at?->format('d/m/Y'),
                'state' => 'approved',
            ];
        }

        $denied = $a->status === ApprovalStatus::Denied;

        return [
            'name' => $a->assignedApprover?->name ?? $roleLabel,
            'title' => $a->assignedApprover?->jabatan ?: $roleLabel,
            'note' => $denied ? 'Ditolak' : ($a->status === ApprovalStatus::Pending ? 'Menunggu approval' : 'Menunggu giliran'),
            'date' => $a->acted_at?->format('d/m/Y'),
            'state' => $denied ? 'denied' : 'waiting',
        ];
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Internal Memo {{ $memo->memo_number }}</title>
<style>
    @page { margin: 40px 50px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #000; line-height: 1.45; }
    .header { width: 100%; border-bottom: 1px solid #000; padding-bottom: 6px; margin-bottom: 14px; }
    .header td { vertical-align: middle; }
    .title { text-align: center; margin: 10px 0 14px; }
    .title .t { font-weight: bold; text-decoration: underline; font-size: 13px; }
    .title .n { font-weight: bold; }
    table.items { width: 100%; border-collapse: collapse; margin: 8px 0 14px; }
    table.items th, table.items td { border: 1px solid #000; padding: 5px 7px; }
    table.items th { background: #eee; text-align: center; }
    .r { text-align: right; } .c { text-align: center; }
    .sign { width: 100%; border-collapse: collapse; margin-top: 18px; }
    .sign td { text-align: center; vertical-align: top; padding: 0 4px; }
    .sign-heading { margin: 12px 0 0; padding: 4px; border: 1px solid #000; background: #eee; text-align: center; font-weight: bold; }
    .gap { height: 16px; }
    .nm { font-weight: bold; text-decoration: underline; }
    .stamp { display: block; width: 94%; min-height: 28px; box-sizing: border-box; margin: 0 auto 5px; padding: 4px 2px; border: 1px solid #9ca3af; border-radius: 4px; color: #475569; font-size: 8px; }
    .stamp-date { display: block; margin-top: 2px; font-size: 7px; }
    .stamp.approved { border-color: #65a30d; background: #f7fee7; color: #4d7c0f; }
    .stamp.denied { border-color: #dc2626; background: #fef2f2; color: #b91c1c; }
    .stamp.submitted { background: #f8fafc; }
    .stamp.waiting { background: #f8fafc; }
    .wm { position: fixed; top: 38%; left: 8%; font-size: 90px; color: #e5e5e5; transform: rotate(-30deg); z-index: -1; }
    .verification { width: 100%; border-collapse: collapse; border-top: 1px solid #ccc; margin-top: 18px; color: #555; }
    .verification td { vertical-align: middle; padding-top: 8px; }
    .verification .qr { width: 140px; }
    .verification .qr img { width: 128px; height: 128px; }
    .verification .copy { vertical-align: top; }
</style>
</head>
<body>
@unless($final)
    <div class="wm">{{ strtoupper($memo->status->label()) }}</div>
@endunless

<table class="header">
    <tr>
        <td>@if(file_exists($logo))<img src="{{ $logo }}" style="height:44px">@else<strong>PT TUNAS AUTO GRAHA</strong>@endif</td>
    </tr>
</table>

<div class="title">
    <div class="t">INTERNAL MEMO</div>
    <div class="n">No : {{ $memo->memo_number ?? 'OTOMATIS' }}</div>
</div>

<p>
    Kepada Yth,<br>
    Direksi PT. Tunas Auto Graha<br>
    @if($direksi)Bpk. {{ $direksi->name }}<br>@endif
    Di. Tempat
</p>

<p>Hal : {{ $memo->subject }}</p>
<p>Dengan Hormat,</p>
<p style="text-align:justify; white-space: pre-line;">{{ $memo->opening_paragraph }}</p>

@if($isPameran)
    <table class="items">
        <tr><th>Item</th><th>Keterangan</th><th>Ketentuan</th></tr>
        <tr><td>Jenis Aktivitas Marketing</td><td colspan="2">{{ $activityType }}</td></tr>
        <tr><td>Lokasi</td><td colspan="2">{{ $pameran['location'] }}</td></tr>
        <tr>
            <td>Periode</td>
            <td>{{ Format::tanggal(\Illuminate\Support\Carbon::parse($pameran['event_date'])) }}</td>
            <td>{{ $pameran['duration'] }}</td>
        </tr>
        <tr><td>Unit Display</td><td colspan="2">{{ $pameran['display_unit'] }}</td></tr>
        <tr><td>SP Tools</td><td colspan="2">{{ $pameran['sp_tools'] }}</td></tr>
        <tr>
            <td>PIC</td>
            <td colspan="2">
                PIC Unit Display: {{ $pameran['display_pic'] }}<br>
                Loading in: {{ $pameran['loading_in'] }}, {{ $pameran['loading_in_time'] }}<br>
                Loading out: {{ $pameran['loading_out'] }}, {{ $pameran['loading_out_time'] }}<br>
                PIC SP Tools Pameran: {{ $pameran['sp_tools_pic'] }}<br>
                PIC Kebersihan Unit: {{ $pameran['cleaning_pic'] }}
            </td>
        </tr>
        <tr><td>Program Marketing</td><td colspan="2" style="white-space:pre-line">{{ $pameran['marketing_programs'] }}</td></tr>
        <tr>
            <td>Biaya</td>
            <td colspan="2">
                {{ Format::rupiah($pameran['budget_min']) }} - {{ Format::rupiah($pameran['budget_max']) }}<br>
                <small>Nilai maksimum menjadi total untuk approval dan pencairan.</small>
            </td>
        </tr>
        <tr>
            <td>Target</td>
            <td colspan="2">Prospect: {{ $pameran['prospect_target'] }} data<br>SPK: {{ $pameran['spk_target'] }} SPK</td>
        </tr>
    </table>
    @if(! empty($pameran['note'] ?? null))
        <p><u><strong>Note:</strong></u><br>{{ $pameran['note'] }}</p>
    @endif
@else
    <table class="items">
        <tr><th style="width:28px">No</th><th style="width:120px">Item</th><th style="width:110px">Keterangan</th><th style="width:45px">Qty</th><th style="width:85px">Harga</th><th style="width:95px">Total</th></tr>
        @foreach($memo->items as $i)
            <tr>
                <td class="c">{{ $loop->iteration }}</td>
                <td>{{ $i->name }}</td>
                <td style="white-space:pre-line">{{ $i->description ?: '-' }}</td>
                <td class="c">{{ $i->qty ?? '-' }}</td>
                <td class="r">{{ Format::rupiah($i->unit_price) }}</td>
                <td class="r">{{ Format::rupiah($i->subtotal) }}</td>
            </tr>
        @endforeach
        @if($memo->memo_kind !== 'pameran' && $memo->ppn_enabled)
            @php
                $baseSubtotal = (float) $memo->items->sum('subtotal');
                $ppnAmount = round($baseSubtotal * 0.11, 2);
            @endphp
            <tr>
                <td colspan="5" class="c"><strong>Subtotal</strong></td>
                <td class="r" style="white-space:nowrap"><strong>{{ Format::rupiah($baseSubtotal) }}</strong></td>
            </tr>
            <tr>
                <td colspan="5" class="c"><strong>PPN 11%</strong></td>
                <td class="r" style="white-space:nowrap"><strong>{{ Format::rupiah($ppnAmount) }}</strong></td>
            </tr>
        @endif
        <tr>
            <td colspan="5" class="c"><strong>Total</strong></td>
            <td class="r" style="white-space:nowrap"><strong>{{ Format::rupiah($memo->total_amount) }}</strong></td>
        </tr>
        <tr><td colspan="6" class="c" style="background:#f5f5f5"><strong>Terbilang: {{ Terbilang::rupiah($memo->total_amount) }}</strong></td></tr>
    </table>
@endif

@if($latestPaymentSelection && $latestPaymentSelection['requires_reapproval'])
    <h3 style="margin:18px 0 6px; font-size:11px; font-weight:bold;">INTERNAL MEMO REVISI — RINCIAN NOMINAL TERBARU</h3>
    <table class="items">
        <tr><th style="width:28px">No</th><th>Item</th><th>Keterangan</th><th style="width:45px">Qty</th><th style="width:95px">Nominal Final</th></tr>
        @foreach($latestPaymentSelection['items'] as $item)
            <tr>
                <td class="c">{{ $loop->iteration }}</td>
                <td>{{ $item['name'] }}</td>
                <td style="white-space:pre-line">{{ $item['description'] ?: '-' }}</td>
                <td class="c">{{ $item['quantity'] ?? '-' }}</td>
                <td class="r">{{ Format::rupiah($item['amount']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="4" class="c"><strong>Total Revisi</strong></td>
            <td class="r"><strong>{{ Format::rupiah($latestPaymentSelection['total']) }}</strong></td>
        </tr>
    </table>
@endif

<p>Demikianlah surat {{ $isPameran ? 'permohonan' : 'pengajuan' }} ini kami sampaikan, atas perhatian dan persetujuannya kami ucapkan terima kasih.</p>

@if(! $isPameran && $memo->bank_name)
    <p><u><strong>Note:</strong></u><br>
    <strong>Pembayaran dapat dilakukan dengan cara transfer ke rekening {{ $memo->bank_name }} {{ $memo->account_number }} an {{ $memo->account_holder }}</strong></p>
@endif

<p>{{ $memo->branch->city }}, {{ Format::tanggal($memo->memo_date) }}</p>

@foreach($signatureGroups as $group)
    <p class="sign-heading">{{ $group['title'] }}</p>
    <table class="sign">
        <tr>
            @if($group['includeRequester'])<td>Hormat saya,</td>@endif
            @foreach($group['approvals'] as $approval)
                <td>{{ $approvalSignatureLabel($approval, $group['final'] && $loop->last) }}</td>
            @endforeach
        </tr>
        <tr>
            @if($group['includeRequester'])<td class="gap"></td>@endif
            @foreach($group['approvals'] as $approval)<td class="gap"></td>@endforeach
        </tr>
        <tr>
            @if($group['includeRequester'])
                <td class="copy">
                    <span class="stamp {{ $requesterStamp['state'] }}">
                        {{ $requesterStamp['note'] }}
                        @if($requesterStamp['date'])<span class="stamp-date">{{ $requesterStamp['date'] }}</span>@endif
                    </span>
                    <span class="nm">{{ $requester->name }}</span><br>{{ $requester->jabatan }}
                </td>
            @endif
            @foreach($group['approvals'] as $approval)
                @php $c = $cell($approval); @endphp
                <td>
                    <span class="stamp {{ $c['state'] }}">
                        {{ $c['note'] }}
                        @if($c['date'])<span class="stamp-date">{{ $c['date'] }}</span>@endif
                    </span>
                    <span class="nm">{{ $c['name'] }}</span><br>{{ $c['title'] }}
                </td>
            @endforeach
        </tr>
    </table>
@endforeach

@if($qrCode)
    <table class="verification">
        <tr>
            <td class="qr"><img src="{{ $qrCode }}" alt="QR code untuk membuka PDF internal memo"></td>
            <td>
                Dokumen internal memo digital ini dapat dibuat melalui sistem Internal Memo PT Tunas Auto Graha.<br>
                Scan QR untuk melihat PDF dan status persetujuan terbaru.
            </td>
        </tr>
    </table>
@endif
</body>
</html>
