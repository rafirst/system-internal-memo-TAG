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

class MemoKindsTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_approver_labels_follow_category_mapping(): void
    {
        $this->assertSame(
            ['ADMIN', 'ADH CABANG', 'FINANCE', 'ADH HO'],
            MemoKind::Pengajuan->approverLabels(),
        );
        $this->assertSame(
            ['ADH CABANG', 'KEPALA CABANG', 'FINANCE', 'ADH HO', 'DIREKTUR'],
            MemoKind::OperationalSales->approverLabels(),
        );
        $this->assertSame(
            ['ADH CABANG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            MemoKind::GASales->approverLabels(),
        );
        $this->assertSame(
            ['ADH CABANG', 'KABENG', 'KACAB', 'HRD HO', 'FINANCE', 'DIREKTUR'],
            MemoKind::GAAfterSales->approverLabels(),
        );
        $this->assertSame('GA - Sales', MemoKind::GASales->label());
        $this->assertSame('GA - After Sales', MemoKind::GAAfterSales->label());
        $this->assertSame(
            ['STOCK HO', 'ADH', 'FINANCE'],
            MemoKind::Pembatalan->approverLabels(),
        );
        $this->assertSame(
            ['KEPALA CABANG'],
            MemoKind::Pameran->approverLabels(),
        );
    }

    public function test_kacab_and_kabeng_are_classified_as_separate_approver_labels(): void
    {
        $kacab = new User(['jabatan' => 'Kepala Cabang']);
        $kacab->setRelation('role', new Role(['slug' => 'kepala_cabang']));

        $kabeng = new User(['jabatan' => 'Kepala Bengkel']);
        $kabeng->setRelation('role', new Role(['slug' => 'staff']));

        $both = new User(['jabatan' => 'Kacab/Kabeng']);
        $both->setRelation('role', new Role(['slug' => 'staff']));

        $this->assertContains('KACAB', MemoKind::approverLabelsForUser($kacab));
        $this->assertNotContains('KABENG', MemoKind::approverLabelsForUser($kacab));
        $this->assertContains('KABENG', MemoKind::approverLabelsForUser($kabeng));
        $this->assertNotContains('KACAB', MemoKind::approverLabelsForUser($kabeng));
        $this->assertContains('KACAB', MemoKind::approverLabelsForUser($both));
        $this->assertContains('KABENG', MemoKind::approverLabelsForUser($both));
    }

    public function test_hrd_ho_and_legacy_hr_ga_job_titles_match_the_hrd_ho_approver_label(): void
    {
        $hrdHo = new User(['jabatan' => 'HRD HO']);
        $hrdHo->setRelation('role', new Role(['slug' => 'hrd']));

        $headOfficeHrd = new User([
            'jabatan' => 'HRD',
            'office_type' => 'head_office',
        ]);
        $headOfficeHrd->setRelation('role', new Role(['slug' => 'hrd']));

        $legacyHrGa = new User(['jabatan' => 'HR&GA Head']);
        $legacyHrGa->setRelation('role', new Role(['slug' => 'hrd']));

        $this->assertContains('HRD HO', MemoKind::approverLabelsForUser($hrdHo));
        $this->assertContains('HRD HO', MemoKind::approverLabelsForUser($headOfficeHrd));
        $this->assertContains('HRD HO', MemoKind::approverLabelsForUser($legacyHrGa));
        $this->assertNotContains('HR&GA HEAD', MemoKind::approverLabelsForUser($legacyHrGa));
    }

    public function test_ho_category_is_hidden_and_rejected_for_non_head_office_users(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $administrator->update(['branch_id' => $branch->id]);

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertDontSee('<option value="HO">HO</option>', false);

        $this->actingAs($administrator)
            ->post(route('memos.store'), [
                'division_id' => Division::where('code', 'MD')->value('id'),
                'branch_id' => $branch->id,
                'memo_kind' => MemoKind::HO->value,
                'subject' => 'Memo HO dari cabang',
                'opening_paragraph' => 'Pengujian pembatasan kategori HO.',
                'memo_date' => now()->toDateString(),
                'items' => [
                    ['name' => 'Perlengkapan', 'qty' => 1, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])
            ->assertSessionHasErrors('memo_kind');

        $administrator->update(['branch_id' => $headOffice->id]);
        $administrator = $administrator->fresh();

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('<option value="HO">HO</option>', false);
    }

    public function test_adh_without_location_is_recognized_as_adh_ho(): void
    {
        $adhRole = new Role(['slug' => 'adh', 'name' => 'ADH', 'label' => 'ADH']);
        $adhUser = new User([
            'name' => 'Aswani',
            'jabatan' => 'ADH',
            'office_type' => null,
            'role_id' => 11,
        ]);
        $adhUser->setRelation('role', $adhRole);

        $this->assertContains('ADH HO', MemoKind::approverLabelsForUser($adhUser));
    }

    public function test_new_memo_kinds_use_the_standard_item_form_and_save_correct_totals(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $memoKinds = [
            'operational_sales',
            'operational_after_sales',
            'ga_sales',
            'ga_after_sales',
            'pembatalan',
            'HO',
        ];

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertDontSee('<option value="pengajuan perlengkapan kantor">', false)
            ->assertSee('value="operational_sales"', false)
            ->assertSeeText('Operational - Sales')
            ->assertSee('value="operational_after_sales"', false)
            ->assertSeeText('Operational - After Sales')
            ->assertSee('value="ga_sales"', false)
            ->assertSeeText('GA - Sales')
            ->assertSee('value="ga_after_sales"', false)
            ->assertSeeText('GA - After Sales')
            ->assertSee('value="pembatalan"', false)
            ->assertSeeText('Pembatalan')
            ->assertSee('value="HO"', false)
            ->assertSeeText('HO');

        foreach ($memoKinds as $memoKind) {
            $subject = 'Permohonan '.$memoKind;

            $this->post(route('memos.store'), [
                'division_id' => $division->id,
                'branch_id' => $branch->id,
                'memo_kind' => $memoKind,
                'ppn_enabled' => true,
                'subject' => $subject,
                'opening_paragraph' => 'Rincian kebutuhan.',
                'memo_date' => '2026-12-06',
                'bank_name' => 'BCA',
                'account_number' => '123456',
                'account_holder' => 'PT Tunas Auto Graha',
                'items' => [
                    ['name' => 'Barang '.$memoKind, 'description' => 'Spesifikasi untuk '.$memoKind, 'qty' => 2, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])->assertRedirect();

            $memo = Memo::where('subject', $subject)->firstOrFail();

            $this->assertSame($memoKind, $memo->memo_kind);
            $this->assertTrue($memo->ppn_enabled);
            $this->assertSame(222000.0, (float) $memo->total_amount);
            $this->assertSame('BCA', $memo->bank_name);
            $this->assertDatabaseHas('memo_items', [
                'memo_id' => $memo->id,
                'name' => 'Barang '.$memoKind,
                'description' => 'Spesifikasi untuk '.$memoKind,
                'qty' => 2,
                'unit_price' => 100000,
            ]);

            if ($memoKind === 'operational_sales') {
                $this->get(route('memos.edit', $memo))
                    ->assertOk()
                    ->assertSeeText('Operational - Sales')
                    ->assertSee('Barang operational_sales')
                    ->assertSee('Spesifikasi untuk operational_sales')
                    ->assertSeeText('Keterangan');

                $this->get(route('memos.show', $memo))
                    ->assertOk()
                    ->assertSeeText('Barang operational_sales')
                    ->assertSeeText('Spesifikasi untuk operational_sales')
                    ->assertSeeText('PPN 11%');

                $this->get(route('memos.pdf', $memo))
                    ->assertOk()
                    ->assertHeader('content-type', 'application/pdf');
            }
        }

    }

    public function test_legacy_assets_memos_keep_their_category_when_edited(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $memo = Memo::create([
            'submitter_id' => $administrator->id,
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'memo_kind' => 'assets',
            'subject' => 'Memo aset lama',
            'opening_paragraph' => 'Memo aset lama.',
            'memo_date' => '2026-12-06',
            'total_amount' => 100000,
            'status' => 'draft',
        ]);
        $memo->items()->create([
            'name' => 'Barang lama',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($administrator)
            ->get(route('memos.edit', $memo))
            ->assertOk()
            ->assertSee('<option value="assets">Assets</option>', false)
            ->assertSee('value="operational_sales"', false)
            ->assertSee('value="operational_after_sales"', false);
    }

    public function test_pengajuan_cannot_be_selected_for_a_new_memo(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();

        $this->actingAs($administrator)
            ->post(route('memos.store'), [
                'division_id' => $division->id,
                'branch_id' => $branch->id,
                'memo_kind' => 'pengajuan perlengkapan kantor',
                'subject' => 'Jenis memo lama',
                'opening_paragraph' => 'Draft memo.',
                'memo_date' => '2026-12-06',
                'items' => [
                    ['name' => 'Barang', 'qty' => 1, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])
            ->assertSessionHasErrors('memo_kind');

        $this->assertDatabaseMissing('memos', ['subject' => 'Jenis memo lama']);
    }
}
