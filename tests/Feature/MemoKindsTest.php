<?php

namespace Tests\Feature;

use App\Enums\MarketingActivityType;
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
            ['ADH CABANG', 'ADH HO', 'FINANCE'],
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
            ['ADH HO', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::Pameran->approverLabels(),
        );
        $this->assertSame(
            ['ADH CABANG', 'KACAB', 'CONCIERGE', 'SPV MARCOMM', 'FINANCE', 'DIREKTUR'],
            MemoKind::CR->approverLabels(),
        );
    }

    public function test_finance_ho_role_is_recognized_as_a_head_office_finance_approver(): void
    {
        $financeHo = new User;
        $financeHo->setRelation('role', new Role(['slug' => 'finance_ho']));

        $this->assertTrue($financeHo->isFinance());
        $this->assertContains('FINANCE', MemoKind::approverLabelsForUser($financeHo));
        $this->assertContains('FINANCE HO', MemoKind::approverLabelsForUser($financeHo));
    }

    public function test_memo_kind_display_labels_are_updated(): void
    {
        $this->assertSame('Operasional Administrasi', MemoKind::Pengajuan->label());
        $this->assertSame('Activity Marketing', MemoKind::Pameran->label());
    }

    public function test_marketing_activity_types_use_office_specific_approval_flows(): void
    {
        $branchSubmitter = new User([
            'branch_id' => 1,
            'office_type' => 'branch',
        ]);
        $branchSubmitter->setRelation('role', new Role(['slug' => 'staff']));

        $headOfficeSubmitter = new User([
            'branch_id' => 2,
            'office_type' => 'head_office',
        ]);
        $headOfficeSubmitter->setRelation('role', new Role(['slug' => 'spv']));
        $headOfficeSubmitter->setRelation('division', new Division(['code' => 'MD', 'name' => 'Marcomm']));

        $branchAdhSubmitter = new User([
            'branch_id' => 1,
            'office_type' => 'branch',
        ]);
        $branchAdhSubmitter->setRelation('role', new Role(['slug' => 'adh']));
        $branchAdhSubmitter->setRelation('branch', new Branch(['name' => 'Palembang']));

        $headOfficeAdhSubmitter = new User([
            'branch_id' => 2,
            'office_type' => 'head_office',
        ]);
        $headOfficeAdhSubmitter->setRelation('role', new Role(['slug' => 'adh']));
        $headOfficeAdhSubmitter->setRelation('branch', new Branch(['name' => 'Head Office']));

        $this->assertSame(
            ['ADH HO', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $branchSubmitter,
                MarketingActivityType::PameranMall->value,
            ),
        );
        $this->assertSame(
            ['ADH CABANG', 'KACAB', 'SPV MARCOMM', 'ADH HO', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $branchSubmitter,
                MarketingActivityType::PameranOutdoor->value,
            ),
        );
        $this->assertSame(
            ['ADH CABANG', 'KACAB', 'SPV MARCOMM'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $branchSubmitter,
                MarketingActivityType::Movex->value,
            ),
        );
        $this->assertSame(
            ['ADH HO', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $headOfficeSubmitter,
                MarketingActivityType::PameranOutdoor->value,
            ),
        );
        $this->assertSame(
            [MarketingActivityType::PameranMall, MarketingActivityType::PameranOutdoor, MarketingActivityType::Movex],
            MemoKind::availableMarketingActivityTypesForSubmitter($branchSubmitter),
        );
        $this->assertSame(
            [MarketingActivityType::PameranMall, MarketingActivityType::PameranOutdoor],
            MemoKind::availableMarketingActivityTypesForSubmitter($headOfficeSubmitter),
        );
        $this->assertSame(
            [MarketingActivityType::PameranOutdoor, MarketingActivityType::Movex],
            MemoKind::availableMarketingActivityTypesForSubmitter($branchAdhSubmitter),
        );
        $this->assertSame(
            [MarketingActivityType::PameranOutdoor, MarketingActivityType::Movex],
            MemoKind::availableMarketingActivityTypesForSubmitter($headOfficeAdhSubmitter),
        );
        $this->assertContains(MemoKind::Pameran, MemoKind::availableForSubmitter($branchAdhSubmitter));
        $this->assertContains(MemoKind::Pameran, MemoKind::availableForSubmitter($headOfficeAdhSubmitter));
        $this->assertNotContains(MemoKind::HO, MemoKind::availableForSubmitter($branchAdhSubmitter));
        $this->assertSame(
            ['KACAB', 'SPV MARCOMM', 'ADH HO', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $branchAdhSubmitter,
                MarketingActivityType::PameranOutdoor->value,
            ),
        );
        $this->assertSame(
            ['ADH HO', 'FINANCE'],
            MemoKind::approverLabelsForSubmitter(MemoKind::Pengajuan->value, $branchAdhSubmitter),
        );
        $this->assertSame(
            ['SPV MARCOMM', 'FINANCE HO', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(
                MemoKind::Pameran->value,
                $headOfficeAdhSubmitter,
                MarketingActivityType::PameranOutdoor->value,
            ),
        );
        $this->assertSame(
            ['FINANCE', 'DIREKTUR', 'MARKOM'],
            MemoKind::approverLabelsForSubmitter(MemoKind::HO->value, $headOfficeAdhSubmitter),
        );
    }

    public function test_head_office_submitters_skip_branch_only_approvers(): void
    {
        $headOfficeSubmitter = new User(['office_type' => 'head_office']);
        $expectedLabelsByMemoKind = [
            MemoKind::OperationalSales->value => ['FINANCE', 'ADH HO', 'DIREKTUR'],
            MemoKind::OperationalAfterSales->value => ['FINANCE', 'ADH HO', 'DIREKTUR'],
            MemoKind::GASales->value => ['HRD HO', 'FINANCE', 'DIREKTUR'],
            MemoKind::GAAfterSales->value => ['HRD HO', 'FINANCE', 'DIREKTUR'],
        ];

        foreach ($expectedLabelsByMemoKind as $memoKind => $expectedLabels) {
            $this->assertSame(
                $expectedLabels,
                MemoKind::approverLabelsForSubmitter($memoKind, $headOfficeSubmitter),
            );
        }
    }

    public function test_memo_categories_are_available_only_to_their_allowed_submitters(): void
    {
        $administrator = new User;
        $administrator->setRelation('role', new Role(['slug' => 'admin_kontrak']));
        $branchUser = new User(['office_type' => 'branch']);
        $branchUser->setRelation('role', new Role(['slug' => 'staff']));

        $gaUser = new User;
        $gaUser->setRelation('role', new Role(['slug' => 'ga']));
        $hrdUser = new User;
        $hrdUser->setRelation('role', new Role(['slug' => 'hrd']));
        $stockUser = new User;
        $stockUser->setRelation('role', new Role(['slug' => 'stock_ho']));
        $crUser = new User;
        $crUser->setRelation('role', new Role(['slug' => 'cr']));
        $conciergeUser = new User;
        $conciergeUser->setRelation('role', new Role(['slug' => 'concierge']));
        $marcommUser = new User;
        $marcommUser->setRelation('role', new Role(['slug' => 'staff']));
        $marcommUser->setRelation('division', new Division(['code' => 'MD', 'name' => 'Marcomm']));
        $branchAdhUser = new User;
        $branchAdhUser->setRelation('role', new Role(['slug' => 'adh']));
        $branchAdhUser->setRelation('branch', new Branch(['name' => 'Palembang']));
        $branchAdhUser->branch_id = 1;
        $headOfficeAdhUser = new User;
        $headOfficeAdhUser->setRelation('role', new Role(['slug' => 'adh']));
        $headOfficeAdhUser->setRelation('branch', new Branch(['name' => 'Head Office']));
        $headOfficeAdhUser->branch_id = 2;

        $this->assertContains(MemoKind::Pengajuan, MemoKind::availableForSubmitter($administrator));
        $this->assertContains(MemoKind::OperationalSales, MemoKind::availableForSubmitter($administrator));
        $this->assertContains(MemoKind::OperationalAfterSales, MemoKind::availableForSubmitter($administrator));
        $this->assertContains(MemoKind::GASales, MemoKind::availableForSubmitter($administrator));
        $this->assertContains(MemoKind::GAAfterSales, MemoKind::availableForSubmitter($administrator));
        $this->assertContains(MemoKind::Pameran, MemoKind::availableForSubmitter($administrator));
        $this->assertNotContains(MemoKind::Pameran, MemoKind::availableForSubmitter($stockUser));
        $this->assertNotContains(MemoKind::Pembatalan, MemoKind::availableForSubmitter($administrator));
        $this->assertNotContains(MemoKind::HO, MemoKind::availableForSubmitter($branchUser));
        $this->assertContains(MemoKind::GASales, MemoKind::availableForSubmitter($gaUser));
        $this->assertContains(MemoKind::GAAfterSales, MemoKind::availableForSubmitter($hrdUser));
        foreach (['administrator', 'admin', 'admin_keuangan', 'admin_finance', 'admin_kontrak'] as $adminRole) {
            $adminUser = new User;
            $adminUser->setRelation('role', new Role(['slug' => $adminRole]));

            $this->assertContains(MemoKind::GASales, MemoKind::availableForSubmitter($adminUser));
            $this->assertContains(MemoKind::GAAfterSales, MemoKind::availableForSubmitter($adminUser));
        }
        $this->assertSame(
            [
                MemoKind::Pengajuan,
                MemoKind::OperationalSales,
                MemoKind::OperationalAfterSales,
                MemoKind::GASales,
                MemoKind::GAAfterSales,
                MemoKind::Pembatalan,
            ],
            MemoKind::availableForSubmitter($stockUser),
        );
        $generalCategories = [
            MemoKind::Pengajuan,
            MemoKind::OperationalSales,
            MemoKind::OperationalAfterSales,
            MemoKind::CR,
        ];
        $this->assertSame($generalCategories, MemoKind::availableForSubmitter($crUser));
        $this->assertSame($generalCategories, MemoKind::availableForSubmitter($conciergeUser));
        $this->assertSame([
            MemoKind::Pengajuan,
            MemoKind::Pameran,
            MemoKind::OperationalSales,
            MemoKind::OperationalAfterSales,
        ], MemoKind::availableForSubmitter($marcommUser));
        $this->assertContains(MemoKind::Pengajuan, MemoKind::availableForSubmitter($branchAdhUser));
        $this->assertContains(MemoKind::HO, MemoKind::availableForSubmitter($headOfficeAdhUser));
        $this->assertContains('ADH CABANG', MemoKind::approverLabelsForUser($branchAdhUser));
        $this->assertContains('ADH HO', MemoKind::approverLabelsForUser($headOfficeAdhUser));
    }

    public function test_cr_and_concierge_roles_are_matched_without_case_sensitivity(): void
    {
        foreach (['CR', 'CONCIERGE'] as $roleSlug) {
            $user = new User;
            $user->setRelation('role', new Role(['slug' => $roleSlug]));

            $this->assertSame([
                MemoKind::Pengajuan,
                MemoKind::OperationalSales,
                MemoKind::OperationalAfterSales,
                MemoKind::CR,
            ], MemoKind::availableForSubmitter($user));
        }
    }

    public function test_stock_ho_user_sees_and_can_submit_ga_categories(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();
        $division = Division::create(['code' => 'SALES', 'name' => 'Sales']);
        $branch = Branch::where('name', 'Head Office')->firstOrFail();

        $stockUser = User::create([
            'name' => 'Admin Stock',
            'username' => 'admin.stock.categories',
            'email' => 'admin.stock.categories@example.test',
            'password' => 'password',
            'role_id' => Role::where('slug', 'stock_ho')->value('id'),
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'office_type' => 'head_office',
            'is_active' => true,
        ]);

        $this->actingAs($stockUser)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('value="pengajuan perlengkapan kantor"', false)
            ->assertSee('value="operational_sales"', false)
            ->assertSee('value="operational_after_sales"', false)
            ->assertSee('value="ga_sales"', false)
            ->assertSee('value="ga_after_sales"', false)
            ->assertSee('value="pembatalan"', false)
            ->assertSee('value="HO"', false)
            ->assertDontSee('value="pameran"', false)
            ->assertDontSee('value="CR"', false);

        foreach ([MemoKind::GASales, MemoKind::GAAfterSales] as $memoKind) {
            $subject = 'Permohonan '.$memoKind->value;

            $this->actingAs($stockUser)
                ->post(route('memos.store'), [
                    'division_id' => $division->id,
                    'branch_id' => $branch->id,
                    'memo_kind' => $memoKind->value,
                    'subject' => $subject,
                    'opening_paragraph' => 'Rincian kebutuhan.',
                    'memo_date' => '2026-12-21',
                    'bank_name' => 'BCA',
                    'account_number' => '123456',
                    'account_holder' => 'PT Tunas Auto Graha',
                    'items' => [
                        ['name' => 'Barang '.$memoKind->value, 'qty' => 1, 'unit_price' => 100000],
                    ],
                    'action' => 'draft',
                ])
                ->assertRedirect();

            $this->assertDatabaseHas('memos', [
                'submitter_id' => $stockUser->id,
                'memo_kind' => $memoKind->value,
                'subject' => $subject,
            ]);
        }
    }

    public function test_category_options_and_server_validation_follow_submitter_role(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $gaUser = User::create([
            'name' => 'GA User',
            'username' => 'ga.user',
            'email' => 'ga.user@example.test',
            'password' => 'password',
            'role_id' => Role::where('slug', 'ga')->value('id'),
            'branch_id' => Branch::where('name', 'Palembang')->value('id'),
            'is_active' => true,
        ]);

        $this->actingAs($gaUser)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('value="ga_sales"', false)
            ->assertSee('value="ga_after_sales"', false)
            ->assertDontSee('value="operational_sales"', false)
            ->assertDontSee('value="pameran"', false)
            ->assertDontSee('value="HO"', false)
            ->assertDontSee('value="CR"', false);

        $this->actingAs($gaUser)
            ->post(route('memos.store'), [
                'memo_kind' => 'operational_sales',
                'subject' => 'Kategori tidak diizinkan',
                'opening_paragraph' => 'Pengujian pembatasan kategori.',
                'items' => [
                    ['name' => 'Barang', 'qty' => 1, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])
            ->assertSessionHasErrors('memo_kind');

        $crRole = Role::create(['name' => 'CR Legacy', 'slug' => 'CR', 'label' => 'CR']);
        $crUser = User::create([
            'name' => 'CR User',
            'username' => 'cr.user',
            'email' => 'cr.user@example.test',
            'password' => 'password',
            'role_id' => $crRole->id,
            'office_type' => 'branch',
            'branch_id' => Branch::where('name', 'Palembang')->value('id'),
            'is_active' => true,
        ]);
        $conciergeUser = User::create([
            'name' => 'Concierge User',
            'username' => 'concierge.user',
            'email' => 'concierge.user@example.test',
            'password' => 'password',
            'role_id' => Role::where('slug', 'concierge')->value('id'),
            'office_type' => 'head_office',
            'branch_id' => Branch::where('name', 'Head Office')->value('id'),
            'is_active' => true,
        ]);

        foreach ([$crUser, $conciergeUser] as $user) {
            $this->actingAs($user)
                ->get(route('memos.create'))
                ->assertOk()
                ->assertSee('title="Pengajuan"', false)
                ->assertSee('value="'.MemoKind::Pengajuan->value.'"', false)
                ->assertSee('value="'.MemoKind::OperationalSales->value.'"', false)
                ->assertSee('value="'.MemoKind::OperationalAfterSales->value.'"', false)
                ->assertSee('value="'.MemoKind::CR->value.'"', false)
                ->assertDontSee('value="pembatalan"', false)
                ->assertDontSee('value="pameran"', false);
        }
    }

    public function test_cr_approver_lists_are_specific_to_the_submitters_location(): void
    {
        $branchSubmitter = new User(['office_type' => 'branch']);
        $headOfficeSubmitter = new User(['office_type' => 'head_office']);
        $spvMarcomm = new User;
        $spvMarcomm->setRelation('role', new Role(['slug' => 'spv']));
        $spvMarcomm->setRelation('division', new Division(['code' => 'MD', 'name' => 'Marcomm']));
        $concierge = new User;
        $concierge->setRelation('role', new Role(['slug' => 'concierge']));

        $this->assertSame(
            ['ADH CABANG', 'KACAB', 'CONCIERGE', 'SPV MARCOMM', 'FINANCE', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(MemoKind::CR->value, $branchSubmitter),
        );
        $this->assertSame(
            ['CONCIERGE', 'SPV MARCOMM', 'FINANCE', 'DIREKTUR'],
            MemoKind::approverLabelsForSubmitter(MemoKind::CR->value, $headOfficeSubmitter),
        );
        $this->assertContains('SPV MARCOMM', MemoKind::approverLabelsForUser($spvMarcomm));
        $this->assertContains('CONCIERGE', MemoKind::approverLabelsForUser($concierge));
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

    public function test_new_memo_uses_logged_in_organization_and_server_date_without_form_controls(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $otherBranch = Branch::where('name', 'Head Office')->firstOrFail();
        $administrator->update([
            'division_id' => $division->id,
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertDontSee('name="division_id"', false)
            ->assertDontSee('name="branch_id"', false)
            ->assertDontSee('name="memo_date"', false);

        $this->post(route('memos.store'), [
            'division_id' => $division->id + 1,
            'branch_id' => $otherBranch->id,
            'memo_date' => now()->subDay()->toDateString(),
            'memo_kind' => 'operational_sales',
            'subject' => 'Memo tanpa pilihan organisasi dan tanggal',
            'opening_paragraph' => 'Draft memo.',
            'items' => [
                ['name' => 'Barang', 'qty' => 1, 'unit_price' => 100000],
            ],
            'action' => 'draft',
        ])->assertRedirect();

        $memo = Memo::where('subject', 'Memo tanpa pilihan organisasi dan tanggal')->firstOrFail();

        $this->assertSame($division->id, $memo->division_id);
        $this->assertSame($branch->id, $memo->branch_id);
        $this->assertSame(now()->toDateString(), $memo->memo_date->toDateString());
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
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $administrator->update([
            'division_id' => $division->id,
            'branch_id' => Branch::where('name', 'Head Office')->value('id'),
        ]);
        $memoKinds = [
            MemoKind::Pengajuan->value,
            'operational_sales',
            'operational_after_sales',
            MemoKind::GASales->value,
            MemoKind::GAAfterSales->value,
            'HO',
        ];

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('<option value="pengajuan perlengkapan kantor">Operasional Administrasi</option>', false)
            ->assertSee('value="operational_sales"', false)
            ->assertSeeText('Operational - Sales')
            ->assertSee('value="operational_after_sales"', false)
            ->assertSeeText('Operational - After Sales')
            ->assertSee('value="ga_sales"', false)
            ->assertSee('value="ga_after_sales"', false)
            ->assertDontSee('value="pembatalan"', false)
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
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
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

    public function test_operasional_administrasi_can_be_selected_for_a_new_memo(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $administrator->update([
            'division_id' => $division->id,
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('memos.create'))
            ->assertOk()
            ->assertSee('<option value="pengajuan perlengkapan kantor">Operasional Administrasi</option>', false);

        $this->actingAs($administrator)
            ->post(route('memos.store'), [
                'memo_kind' => 'pengajuan perlengkapan kantor',
                'subject' => 'Memo operasional administrasi baru',
                'opening_paragraph' => 'Draft memo.',
                'items' => [
                    ['name' => 'Barang', 'qty' => 1, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('memos', [
            'subject' => 'Memo operasional administrasi baru',
            'memo_kind' => 'pengajuan perlengkapan kantor',
        ]);
    }
}
