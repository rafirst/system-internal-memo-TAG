<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemoApproverPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_memo_composer_preview_lists_branch_approvers_before_head_office_approvers(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $branchApprover = User::where('username', 'yogi')->firstOrFail();
        $headOfficeApprover = User::where('username', 'devi')->firstOrFail();

        $branchApprover->update([
            'office_type' => 'branch',
            'branch_id' => $branch->id,
        ]);
        $headOfficeApprover->update(['office_type' => 'head_office']);
        $administrator->update(['office_type' => 'head_office']);

        $response = $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('selectedApproversByOfficeType', false)
            ->assertSee('officeType', false)
            ->assertSee('branchName', false)
            ->assertSee('requesterOfficeType === \'head_office\'', false)
            ->assertSee('Hormat saya,')
            ->assertSee('Mengetahui,')
            ->assertSee('Menyetujui,')
            ->assertSee('Approver Cabang')
            ->assertSee('Approval Head Office')
            ->assertSee('memo-composer-paper-approval-grid', false)
            ->assertSee('memo-composer-paper-approval-card', false);

        $previewPosition = strpos($response->getContent(), 'class="memo-composer-paper-approvals"');
        $this->assertNotFalse($previewPosition);

        $preview = substr($response->getContent(), $previewPosition);
        $branchGroupPosition = strpos($preview, 'Approver Cabang');
        $headOfficeGroupPosition = strpos($preview, 'Approval Head Office');

        $this->assertNotFalse($branchGroupPosition);
        $this->assertNotFalse($headOfficeGroupPosition);
        $this->assertLessThan($headOfficeGroupPosition, $branchGroupPosition);
    }

    public function test_branch_submitter_signature_is_rendered_in_the_branch_approver_row(): void
    {
        $this->seed();

        $submitter = User::where('username', 'staff.marcomm')->firstOrFail();
        $submitter->update(['office_type' => 'branch']);

        $this->actingAs($submitter)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('requesterOfficeType === \'branch\'', false)
            ->assertSee('Hormat saya,')
            ->assertSee('Approver Cabang');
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
}
