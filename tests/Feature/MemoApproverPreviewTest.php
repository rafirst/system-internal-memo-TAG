<?php

namespace Tests\Feature;

use App\Enums\MemoKind;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemoApproverPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_office_submitter_aligns_all_approvers_in_one_signature_group(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $branchApprover = User::where('username', 'yogi')->firstOrFail();
        $headOfficeApprover = User::where('username', 'devi')->firstOrFail();

        $branchApprover->update([
            'office_type' => 'branch',
            'branch_id' => $branch->id,
        ]);
        $headOfficeApprover->update(['office_type' => 'head_office']);
        $administrator->update([
            'office_type' => null,
            'branch_id' => $headOffice->id,
        ]);

        $response = $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('selectedApproversByOfficeType', false)
            ->assertSee('officeType', false)
            ->assertSee('branchName', false)
            ->assertSee('head_office')
            ->assertSee('requesterOfficeType === \'head_office\'', false)
            ->assertSee("signatureLabel(approver, 'head_office')", false)
            ->assertSee('signaturePriority', false)
            ->assertSee("pengajuanMemoKind: '".MemoKind::Pengajuan->value."'", false)
            ->assertSee('this.memoKind === this.pengajuanMemoKind', false)
            ->assertSee('Hormat saya,')
            ->assertSee('Mengetahui,')
            ->assertSee('Menyetujui,')
            ->assertSee('Approver Head Office')
            ->assertSee('memo-composer-paper-approval-grid', false)
            ->assertSee('memo-composer-paper-approval-card', false);

        $previewPosition = strpos($response->getContent(), 'class="memo-composer-paper-approvals"');
        $this->assertNotFalse($previewPosition);

        $preview = substr($response->getContent(), $previewPosition);
        $this->assertSame(1, substr_count($preview, 'x-for="approver in selectedApprovers()"'));
        $this->assertStringContainsString(
            "requesterOfficeType !== 'head_office' && (selectedApproversByOfficeType('').length || !requesterOfficeType)",
            $preview,
        );
    }

    public function test_branch_submitter_signature_is_rendered_in_the_branch_approver_row(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $submitter = User::where('username', 'staff.marcomm')->firstOrFail();
        $submitter->update([
            'office_type' => null,
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($submitter)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('requesterOfficeType === \'branch\'', false)
            ->assertSee('Hormat saya,')
            ->assertSee('Approver Cabang');
    }

    public function test_administrator_can_select_activity_marketing(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('<option value="pameran">Activity Marketing</option>', false)
            ->assertSee('name="pameran[activity_type]"', false);
    }

    public function test_marcomm_staff_and_supervisor_can_select_the_three_common_memo_categories(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $categories = [
            MemoKind::Pengajuan->value => 'Operasional Administrasi',
            MemoKind::Pameran->value => 'Activity Marketing',
            MemoKind::OperationalSales->value => 'Operational - Sales',
            MemoKind::OperationalAfterSales->value => 'Operational - After Sales',
        ];

        foreach (['yogi', 'staff.marcomm'] as $username) {
            $submitter = User::where('username', $username)->firstOrFail();
            $response = $this->actingAs($submitter)
                ->get(route('memos.create'))
                ->assertOk();

            foreach ($categories as $value => $label) {
                $response->assertSee('<option value="'.$value.'">'.$label.'</option>', false);
            }
            $response
                ->assertSee('name="pameran[activity_type]"', false)
                ->assertSee('<option value="pameran_mall">Pameran Mall</option>', false)
                ->assertSee('<option value="pameran_outdoor">Pameran Outdoor</option>', false)
                ->assertSee('<option value="movex">Movex</option>', false);
        }
    }

    public function test_head_office_marcomm_user_does_not_get_movex_as_an_activity_option(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $submitter = User::where('username', 'yogi')->firstOrFail();
        $submitter->update([
            'branch_id' => Branch::where('name', 'Head Office')->value('id'),
            'office_type' => 'head_office',
        ]);

        $this->actingAs($submitter)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('<option value="pameran_mall">Pameran Mall</option>', false)
            ->assertSee('<option value="pameran_outdoor">Pameran Outdoor</option>', false)
            ->assertDontSee('<option value="movex">Movex</option>', false);
    }

    public function test_head_office_submitter_can_submit_without_a_branch_adh_approver(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $administrator = User::where('username', 'admin')->firstOrFail();
        $administrator->update([
            'division_id' => Division::where('code', 'MD')->value('id'),
            'branch_id' => $headOffice->id,
            'office_type' => 'head_office',
        ]);
        $administrator = $administrator->fresh();
        $this->assertSame(
            ['ADH HO', 'FINANCE'],
            MemoKind::approverLabelsForSubmitter(MemoKind::Pengajuan->value, $administrator),
        );

        $financeApprover = User::where('username', 'devi')->firstOrFail();
        $financeApprover->update([
            'branch_id' => $headOffice->id,
            'office_type' => 'head_office',
        ]);
        $adhRole = Role::where('slug', 'adh')->firstOrFail();
        $adhHoApprover = User::create([
            'name' => 'ADH Head Office',
            'username' => 'adh.head.office',
            'email' => 'adh.head.office@example.test',
            'password' => 'password',
            'role_id' => $adhRole->id,
            'branch_id' => $headOffice->id,
            'office_type' => 'head_office',
            'jabatan' => 'ADH',
            'is_active' => true,
        ]);

        $this->actingAs($administrator)
            ->post(route('memos.store'), [
                'memo_kind' => MemoKind::Pengajuan->value,
                'subject' => 'Pengajuan HO tanpa ADH Cabang',
                'opening_paragraph' => 'Pengajuan kebutuhan Head Office.',
                'items' => [
                    ['name' => 'Perlengkapan', 'qty' => 1, 'unit_price' => 100000],
                ],
                'approver_ids' => [$adhHoApprover->id, $financeApprover->id],
                'action' => 'submit',
            ])
            ->assertRedirect();

        $memo = Memo::where('subject', 'Pengajuan HO tanpa ADH Cabang')->firstOrFail();

        $this->assertSame(
            [$adhHoApprover->id, $financeApprover->id],
            array_map('intval', $memo->approver_ids),
        );

        $memo->load([
            'items',
            'branch',
            'submitter.branch',
            'onBehalfOf.branch',
            'approvals.actor',
            'approvals.assignedApprover',
            'approvals.approverRole',
        ]);
        $pdfHtml = view('pdf.memo', [
            'memo' => $memo,
            'direksi' => null,
            'qrCode' => null,
        ])->render();
        $signatureTablePosition = strpos($pdfHtml, '<table class="sign">');
        $this->assertNotFalse($signatureTablePosition);
        $signatureTable = substr($pdfHtml, $signatureTablePosition);
        $knowingLabelPosition = strpos($signatureTable, 'Mengetahui,');
        $adhSignaturePosition = strpos($signatureTable, 'ADH Head Office');
        $approvingLabelPosition = strpos($signatureTable, 'Menyetujui,');
        $financeSignaturePosition = strpos($signatureTable, 'Devi K');
        $this->assertNotFalse($knowingLabelPosition);
        $this->assertNotFalse($adhSignaturePosition);
        $this->assertNotFalse($approvingLabelPosition);
        $this->assertNotFalse($financeSignaturePosition);
        $this->assertLessThan($financeSignaturePosition, $approvingLabelPosition);
        $this->assertLessThan($adhSignaturePosition, $knowingLabelPosition);
        $this->assertLessThan($financeSignaturePosition, $adhSignaturePosition);
    }

    public function test_cr_memo_uses_different_approvers_for_branch_and_head_office_submitters(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $createUser = function (
            string $name,
            string $username,
            string $roleSlug,
            ?int $branchId,
            ?int $divisionId,
            string $officeType,
            ?string $jabatan = null,
        ): User {
            return User::create([
                'name' => $name,
                'username' => $username,
                'email' => $username.'@example.test',
                'password' => 'password',
                'role_id' => Role::where('slug', $roleSlug)->firstOrFail()->id,
                'branch_id' => $branchId,
                'division_id' => $divisionId,
                'office_type' => $officeType,
                'jabatan' => $jabatan,
                'is_active' => true,
            ]);
        };

        $branchSubmitter = $createUser('CR Cabang', 'cr.branch', 'cr', $branch->id, $division->id, 'branch');
        $headOfficeSubmitter = $createUser('CR Head Office', 'cr.ho', 'cr', $headOffice->id, $division->id, 'head_office');
        $branchAdh = $createUser('ADH Cabang', 'adh.branch', 'adh', $branch->id, null, 'branch', 'ADH');
        $kacab = $createUser('Kepala Cabang', 'kacab.branch', 'kepala_cabang', $branch->id, null, 'branch', 'Kepala Cabang');
        $concierge = $createUser('Concierge', 'concierge', 'concierge', $headOffice->id, null, 'head_office');
        $spvMarcomm = $createUser('SPV Marcomm', 'spv.marcomm', 'spv', $headOffice->id, $division->id, 'head_office');
        $finance = $createUser('Finance', 'finance', 'finance', $headOffice->id, null, 'head_office');
        $director = $createUser('Direktur', 'direktur', 'direksi', $headOffice->id, null, 'head_office');

        $approverSets = [
            [
                $branchSubmitter,
                [$branchAdh->id, $kacab->id, $concierge->id, $spvMarcomm->id, $finance->id, $director->id],
                6,
            ],
            [
                $headOfficeSubmitter,
                [$concierge->id, $spvMarcomm->id, $finance->id, $director->id],
                4,
            ],
        ];

        foreach ($approverSets as $index => [$submitter, $approverIds, $expectedApproverCount]) {
            $subject = 'Memo CR '.$index;

            $this->actingAs($submitter)
                ->post(route('memos.store'), [
                    'memo_kind' => MemoKind::CR->value,
                    'subject' => $subject,
                    'opening_paragraph' => 'Pengajuan CR untuk pengujian.',
                    'items' => [
                        ['name' => 'Layanan', 'qty' => 1, 'unit_price' => 100000],
                    ],
                    'approver_ids' => $approverIds,
                    'action' => 'submit',
                ])
                ->assertRedirect();

            $memo = Memo::where('subject', $subject)->firstOrFail();

            $this->assertSame('pending', $memo->status->value);
            $this->assertCount($expectedApproverCount, $memo->approvals);
        }

        $branchMemo = Memo::where('subject', 'Memo CR 0')->firstOrFail();
        $branchMemo->load([
            'items',
            'branch',
            'submitter.branch',
            'onBehalfOf.branch',
            'approvals.actor',
            'approvals.assignedApprover',
            'approvals.approverRole',
        ]);
        $pdfHtml = view('pdf.memo', [
            'memo' => $branchMemo,
            'direksi' => null,
            'qrCode' => null,
        ])->render();
        $branchGroupPosition = strpos($pdfHtml, '<p class="sign-heading">Approver Cabang</p>');
        $this->assertNotFalse($branchGroupPosition);
        $branchApproverPosition = strpos($pdfHtml, 'ADH Cabang', $branchGroupPosition);
        $headOfficeGroupPosition = strpos($pdfHtml, '<p class="sign-heading">Approver Head Office</p>');
        $this->assertNotFalse($headOfficeGroupPosition);
        $headOfficeApproverPosition = strpos($pdfHtml, 'Concierge', $headOfficeGroupPosition);

        $this->assertNotFalse($branchApproverPosition);
        $this->assertNotFalse($headOfficeApproverPosition);
        $this->assertLessThan($headOfficeGroupPosition, $branchApproverPosition);
        $this->assertLessThan($headOfficeApproverPosition, $headOfficeGroupPosition);
    }

    public function test_submitter_branch_id_limits_adh_approvers_to_the_same_branch(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $otherBranch = Branch::where('name', 'Polygon')->firstOrFail();
        $submitter = User::where('username', 'staff.marcomm')->firstOrFail();
        $submitter->update(['branch_id' => $branch->id]);

        $adhRole = Role::where('slug', 'adh')->firstOrFail();
        $branchAdh = User::create([
            'name' => 'ADH Cabang Lain',
            'username' => 'adh.cabang.lain',
            'email' => 'adh.cabang.lain@example.test',
            'password' => 'password',
            'role_id' => $adhRole->id,
            'branch_id' => $otherBranch->id,
            'jabatan' => 'ADH',
            'is_active' => true,
        ]);
        $stockApprover = User::create([
            'name' => 'Stock Head Office',
            'username' => 'stock.ho',
            'email' => 'stock.ho@example.test',
            'password' => 'password',
            'role_id' => Role::where('slug', 'stock_ho')->value('id'),
            'jabatan' => 'STOCK HO',
            'is_active' => true,
        ]);

        $this->actingAs($submitter)
            ->post(route('memos.store'), [
                'memo_kind' => 'pembatalan',
                'subject' => 'Memo lintas cabang',
                'opening_paragraph' => 'Pengujian approver cabang.',
                'memo_date' => now()->toDateString(),
                'items' => [
                    ['name' => 'Perlengkapan', 'qty' => 1, 'unit_price' => 100000],
                ],
                'approver_ids' => [
                    $stockApprover->id,
                    $branchAdh->id,
                    User::where('username', 'devi')->value('id'),
                ],
                'action' => 'submit',
            ])
            ->assertSessionHasErrors('approver_ids');
    }

    public function test_submit_rejects_a_draft_with_a_branch_approver_from_another_branch(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $otherBranch = Branch::where('name', 'Polygon')->firstOrFail();
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $submitter = User::where('username', 'admin')->firstOrFail();
        $submitter->update([
            'branch_id' => $branch->id,
            'division_id' => Division::where('code', 'MD')->value('id'),
            'office_type' => 'branch',
        ]);

        $createApprover = function (string $name, string $username, string $roleSlug, int $branchId, string $officeType, string $jabatan): User {
            return User::create([
                'name' => $name,
                'username' => $username,
                'email' => $username.'@example.test',
                'password' => 'password',
                'role_id' => Role::where('slug', $roleSlug)->firstOrFail()->id,
                'branch_id' => $branchId,
                'office_type' => $officeType,
                'jabatan' => $jabatan,
                'is_active' => true,
            ]);
        };
        $wrongBranchAdh = $createApprover('ADH Cabang Lain', 'adh.lain', 'adh', $otherBranch->id, 'branch', 'ADH CABANG');
        $headOfficeAdh = $createApprover('ADH Head Office', 'adh.ho', 'adh', $headOffice->id, 'head_office', 'ADH HO');
        $finance = $createApprover('Finance Head Office', 'finance.ho', 'finance', $headOffice->id, 'head_office', 'Finance');

        $this->actingAs($submitter)
            ->post(route('memos.store'), [
                'memo_kind' => MemoKind::Pengajuan->value,
                'subject' => 'Draft dengan approver cabang lain',
                'opening_paragraph' => 'Pengujian validasi cabang.',
                'items' => [
                    ['name' => 'Perlengkapan', 'qty' => 1, 'unit_price' => 100000],
                ],
                'approver_ids' => [$wrongBranchAdh->id, $headOfficeAdh->id, $finance->id],
                'action' => 'draft',
            ])
            ->assertRedirect();

        $memo = Memo::where('subject', 'Draft dengan approver cabang lain')->firstOrFail();
        $this->assertSame('draft', $memo->status->value);

        $this->post(route('memos.submit', $memo))
            ->assertRedirect(route('memos.show', $memo))
            ->assertSessionHas('error', 'Approver cabang harus berasal dari cabang akun Anda.');

        $this->assertSame('draft', $memo->fresh()->status->value);
        $this->assertSame(0, $memo->approvals()->count());
    }
}
