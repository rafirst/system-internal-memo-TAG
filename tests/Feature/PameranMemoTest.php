<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PameranMemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_marcomm_supervisor_can_submit_a_pameran_memo_with_the_required_approvers(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $submitter = User::where('username', 'yogi')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $submitter->update(['division_id' => $division->id]);
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $adhHo = $this->createApprover('adh.ho.pameran', 'ADH Head Office', 'adh', $headOffice, 'ADH HO');
        $finance = $this->createApprover('finance.pameran', 'Finance Pameran', 'finance', $headOffice, 'Finance');
        $director = $this->createApprover('direktur.pameran', 'Direktur Pameran', 'direksi', $headOffice, 'Direktur');

        $this->actingAs($submitter)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('name="memo_kind"', false)
            ->assertSee('<option value="pameran">Activity Marketing</option>', false)
            ->assertSee('name="pameran[activity_type]"', false)
            ->assertSee('name="pameran[location]"', false)
            ->assertSee('items[', false);

        $response = $this->post(route('memos.store'), [
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'memo_kind' => 'pameran',
            'subject' => 'Public Display Cust Gathering',
            'opening_paragraph' => 'Pengajuan Public Display di Vamos Padel.',
            'memo_date' => '2026-01-30',
            'pameran' => $this->pameranDetails(),
            'approver_ids' => [$adhHo->id, $finance->id, $director->id],
            'action' => 'submit',
        ]);

        $memo = Memo::where('subject', 'Public Display Cust Gathering')->firstOrFail();

        $response->assertRedirect(route('memos.show', $memo));
        $this->assertSame('pameran', $memo->memo_kind);
        $this->assertSame('pameran_mall', $memo->pameran_details['activity_type']);
        $this->assertSame('Vamos Padel Palembang', $memo->pameran_details['location']);
        $this->assertSame(500000.0, (float) $memo->total_amount);
        $this->assertSame(
            [$adhHo->id, $finance->id, $director->id],
            $memo->approvals()->pluck('assigned_approver_id')->map(fn ($id) => (int) $id)->all(),
        );
        $this->assertDatabaseHas('memo_items', [
            'memo_id' => $memo->id,
            'name' => 'Estimasi biaya Pameran Mall (maksimum)',
            'unit_price' => 500000,
        ]);

        $this->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Detail Aktivitas Marketing')
            ->assertSeeText('Pameran Mall')
            ->assertSeeText('Vamos Padel Palembang')
            ->assertSeeText('Rp 350.000,-')
            ->assertSeeText('Rp 500.000,-');

        $this->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Preview Memo')
            ->assertSee(route('memos.pdf', $memo));

        $this->get(route('memos.pdf', $memo))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $publicPdfUrl = URL::signedRoute('memos.public-pdf', ['memo' => $memo]);
        auth()->logout();

        $publicPdfResponse = $this->get($publicPdfUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        preg_match_all('/\/Subtype\s*\/Image/', $publicPdfResponse->getContent(), $pdfImages);
        $this->assertGreaterThanOrEqual(2, count($pdfImages[0]));
        $this->assertMatchesRegularExpression('/\/Width\s+512\b/', $publicPdfResponse->getContent());

        $memo->update(['status' => 'approved']);
        $this->get($publicPdfUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('memos.public-pdf', $memo))->assertForbidden();

        $memo->update(['status' => 'draft']);
        $draftPdfUrl = URL::signedRoute('memos.public-pdf', ['memo' => $memo]);

        $this->get($draftPdfUrl)->assertNotFound();
    }

    public function test_branch_movex_uses_only_branch_approvals_and_skips_submitter_as_spv(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $submitter = User::where('username', 'yogi')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $submitter->update([
            'division_id' => Division::where('code', 'MD')->value('id'),
            'branch_id' => $branch->id,
            'office_type' => 'branch',
        ]);

        $adhBranch = $this->createApprover(
            'adh.cabang.movex',
            'ADH Cabang Movex',
            'adh',
            $branch,
            'ADH Cabang',
            'branch',
        );
        $kacab = $this->createApprover(
            'kacab.movex',
            'Kepala Cabang Movex',
            'kepala_cabang',
            $branch,
            'Kepala Cabang',
            'branch',
        );

        $payload = [
            'division_id' => Division::where('code', 'MD')->value('id'),
            'branch_id' => $branch->id,
            'memo_kind' => 'pameran',
            'subject' => 'Pengajuan Movex Palembang',
            'opening_paragraph' => 'Pengajuan kegiatan Movex.',
            'memo_date' => '2026-01-30',
            'pameran' => [...$this->pameranDetails(), 'activity_type' => 'movex'],
            'approver_ids' => [$adhBranch->id, $kacab->id],
            'action' => 'submit',
        ];

        $this->actingAs($submitter)
            ->post(route('memos.store'), [
                ...$payload,
                'subject' => 'Movex dengan urutan approver salah',
                'approver_ids' => array_reverse($payload['approver_ids']),
            ])
            ->assertSessionHasErrors('approver_ids');

        $this->actingAs($submitter)
            ->post(route('memos.store'), $payload)
            ->assertRedirect();

        $memo = Memo::where('subject', 'Pengajuan Movex Palembang')->firstOrFail();
        $this->assertSame('movex', $memo->pameran_details['activity_type']);
        $this->assertSame(
            [$adhBranch->id, $kacab->id],
            $memo->approvals()->pluck('assigned_approver_id')->map(fn ($id) => (int) $id)->all(),
        );
        $this->assertDatabaseHas('memo_items', [
            'memo_id' => $memo->id,
            'name' => 'Estimasi biaya Movex (maksimum)',
            'unit_price' => 500000,
        ]);
    }

    public function test_head_office_submitter_cannot_submit_movex(): void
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
        $pameran = $this->pameranDetails();
        $pameran['activity_type'] = 'movex';

        $this->actingAs($submitter)
            ->post(route('memos.store'), [
                'memo_kind' => 'pameran',
                'subject' => 'Movex HO tidak tersedia',
                'opening_paragraph' => 'Pengajuan kegiatan Movex.',
                'memo_date' => '2026-01-30',
                'pameran' => $pameran,
                'action' => 'draft',
            ])
            ->assertSessionHasErrors('pameran.activity_type');

        $this->assertDatabaseMissing('memos', ['subject' => 'Movex HO tidak tersedia']);
    }

    public function test_activity_marketing_type_is_required(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $submitter = User::where('username', 'yogi')->firstOrFail();
        $pameran = $this->pameranDetails();
        unset($pameran['activity_type']);

        $this->actingAs($submitter)
            ->post(route('memos.store'), [
                'memo_kind' => 'pameran',
                'subject' => 'Memo tanpa jenis aktivitas',
                'opening_paragraph' => 'Pengajuan kegiatan marketing.',
                'memo_date' => '2026-01-30',
                'pameran' => $pameran,
                'action' => 'draft',
            ])
            ->assertSessionHasErrors('pameran.activity_type');

        $this->assertDatabaseMissing('memos', ['subject' => 'Memo tanpa jenis aktivitas']);
    }

    public function test_pameran_memo_rejects_a_budget_range_where_the_maximum_is_less_than_the_minimum(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $administrator->update(['division_id' => $division->id]);
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $pameran = $this->pameranDetails();
        $pameran['budget_min'] = 500000;
        $pameran['budget_max'] = 350000;

        $this->actingAs($administrator)
            ->post(route('memos.store'), [
                'division_id' => $division->id,
                'branch_id' => $branch->id,
                'memo_kind' => 'pameran',
                'subject' => 'Rentang biaya tidak valid',
                'opening_paragraph' => 'Pengajuan Pameran.',
                'memo_date' => '2026-01-30',
                'pameran' => $pameran,
            ])
            ->assertSessionHasErrors('pameran.budget_max');

        $this->assertDatabaseMissing('memos', ['subject' => 'Rentang biaya tidak valid']);
    }

    /**
     * @return array<string, int|string>
     */
    private function pameranDetails(): array
    {
        return [
            'activity_type' => 'pameran_mall',
            'location' => 'Vamos Padel Palembang',
            'event_date' => '2026-02-01',
            'duration' => '1 Hari',
            'display_unit' => 'Alphard',
            'sp_tools' => 'Tripod Banner, Spanduk, Name Plat',
            'display_pic' => 'PIC Unit Display',
            'loading_in' => 'PIC Unit Display',
            'loading_in_time' => 'Minggu siang',
            'loading_out' => 'PDC',
            'loading_out_time' => 'Minggu sore',
            'sp_tools_pic' => 'Marcomm',
            'cleaning_pic' => 'PDC',
            'marketing_programs' => 'Program Spesial Alphard & Vellfire',
            'budget_min' => 350000,
            'budget_max' => 500000,
            'prospect_target' => 25,
            'spk_target' => 3,
            'note' => 'Team Sales wajib mengikuti SOP Guidance Public Display',
        ];
    }

    private function createApprover(
        string $username,
        string $name,
        string $roleSlug,
        Branch $branch,
        string $jabatan,
        string $officeType = 'head_office',
    ): User {
        return User::create([
            'name' => $name,
            'username' => $username,
            'email' => "{$username}@example.test",
            'password' => 'password',
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'branch_id' => $branch->id,
            'office_type' => $officeType,
            'jabatan' => $jabatan,
            'is_active' => true,
        ]);
    }
}
