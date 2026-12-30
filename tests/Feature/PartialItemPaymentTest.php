<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\MemoStatus;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\Role;
use App\Models\User;
use App\Notifications\MemoNotification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartialItemPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_memo_can_enable_11_percent_ppn_and_store_grand_total(): void
    {
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $memo->update(['status' => MemoStatus::Draft]);

        $this->actingAs($submitter)
            ->put(route('memos.update', $memo), [
                'memo_kind' => 'pengajuan',
                'ppn_enabled' => '1',
                'subject' => 'Pengadaan peralatan kantor',
                'opening_paragraph' => 'Memo untuk pengujian PPN.',
                'memo_date' => now()->toDateString(),
                'items' => [
                    ['name' => 'Meja', 'qty' => 4, 'unit_price' => 100000],
                ],
                'action' => 'draft',
            ])
            ->assertRedirect(route('memos.show', $memo));

        $this->assertTrue((bool) $memo->fresh()->ppn_enabled);
        $this->assertEquals(444000, (float) $memo->fresh()->total_amount);

        $response = $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('PPN 11%')
            ->assertSeeText('Rp 44.000,-')
            ->assertSeeText('Rp 444.000,-')
            ->assertSeeText('Sisa Total')
            ->assertSeeText('Terbilang: Empat Ratus Empat Puluh Empat Ribu Rupiah');
        $this->assertMatchesRegularExpression(
            '/Sisa Total<\/td>\s*<td[^>]*>\s*Rp 444\.000,-/s',
            $response->getContent(),
        );

        $memo->update(['status' => MemoStatus::Approved]);
        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSee('name="amounts['.$memo->items()->value('id').']"', false)
            ->assertSee('value="444000"', false);
    }

    public function test_submitter_selects_the_items_and_final_amounts_before_finance_records_payment(): void
    {
        Notification::fake();
        Storage::fake('local');
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $finance = $this->createUser('Finance HO', 'finance_ho', $division, $branch);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $desk = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 4,
            'unit_price' => 100000,
            'subtotal' => 400000,
        ]);
        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Verifikasi Nominal Pembayaran')
            ->assertSeeText('Total Memo Awal')
            ->assertSee('name="invoice"', false)
            ->assertSee('accept=".jpg,.jpeg,image/jpeg"', false);

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo))
            ->assertForbidden();

        $invoice = UploadedFile::fake()->image('invoice.jpg');
        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$desk->id],
                'quantities' => [$desk->id => 2],
                'amounts' => [$desk->id => 180000],
                'invoice' => $invoice,
            ])
            ->assertRedirect(route('payments.show', $memo))
            ->assertSessionHas('success', 'Verifikasi nominal tersimpan dan diteruskan ke Admin Keuangan.');

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertNull($memo->fresh()->payment_location_selected_by);
        $this->assertEquals(180000, $memo->fresh()->latestPaymentSelection()['total']);
        Notification::assertSentTo(
            $finance,
            MemoNotification::class,
            fn (MemoNotification $notification): bool => $notification->title === 'Verifikasi pembayaran siap diproses',
        );
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_invoice',
            'original_name' => 'invoice.jpg',
            'uploaded_by' => $submitter->id,
        ]);
        $this->assertCount(1, Storage::disk('local')->files("memos/{$memo->id}/payment_invoice"));

        $this->assertNull($memo->fresh()->payment_location);
        $this->assertNull($memo->fresh()->payment_location_selected_by);

        $this->actingAs($finance)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($memo->memo_number);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Nominal Pembayaran Terverifikasi')
            ->assertSeeText('Invoice/Kwitansi Verifikasi')
            ->assertSeeText('Rp 180.000,-')
            ->assertSeeText('Upload Pembayaran')
            ->assertDontSee('name="selected_items[]"', false)
            ->assertDontSee('name="quantities[', false);

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->image('bukti.jpg')],
            ])
            ->assertRedirect(route('payments.show', $memo))
            ->assertSessionHas('success', 'Pembayaran berhasil dicatat dan memo ditandai sudah dicairkan.');

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->assertDatabaseHas('memo_item_payments', [
            'memo_item_id' => $desk->id,
            'user_id' => $finance->id,
            'quantity' => 2,
            'amount' => 180000,
        ]);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_proof',
            'original_name' => 'bukti.jpg',
            'uploaded_by' => $finance->id,
        ]);
        $this->assertCount(1, Storage::disk('local')->files("memos/{$memo->id}/payment_proof"));
        $this->assertSame($finance->id, $memo->fresh()->disbursed_by);
        $this->assertDatabaseCount('memo_item_payments', 1);
    }

    public function test_selection_equal_to_the_original_total_goes_to_finance_without_reapproval(): void
    {
        Storage::fake('local');
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $item = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 4,
            'unit_price' => 100000,
            'subtotal' => 400000,
        ]);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 4],
                'amounts' => [$item->id => 900000],
                'invoice' => UploadedFile::fake()->image('invoice.jpg'),
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertSame(1, $memo->fresh()->round);
        $this->assertDatabaseCount('memo_approvals', 0);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_invoice',
            'original_name' => 'invoice.jpg',
            'uploaded_by' => $submitter->id,
        ]);
    }

    public function test_overbudget_selection_creates_a_revision_and_restarts_approval_from_the_first_approver(): void
    {
        Notification::fake();
        Storage::fake('local');
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan', $division, $branch);
        $firstApprover = $this->createUser('Approver Pertama', 'adh', $division, $branch);
        $secondApprover = $this->createUser('Approver Kedua', 'direksi', $division, $branch);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $memo->update(['approver_ids' => [$firstApprover->id, $secondApprover->id]]);
        $item = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 4,
            'unit_price' => 100000,
            'subtotal' => 400000,
        ]);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 2],
                'amounts' => [$item->id => 950000],
                'invoice' => UploadedFile::fake()->image('invoice.jpg'),
            ])
            ->assertRedirect(route('memos.show', $memo))
            ->assertSessionHas('danger', 'Nominal melebihi memo awal. INTERNAL MEMO REVISI telah diajukan kembali untuk approval.');

        $this->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSee('border-red-200 bg-red-50', false)
            ->assertSee('Nominal melebihi memo awal. INTERNAL MEMO REVISI telah diajukan kembali untuk approval.');

        $memo = $memo->fresh();
        $this->assertSame(MemoStatus::Pending, $memo->status);
        $this->assertSame(2, $memo->round);
        $this->assertEquals(950000, $memo->latestPaymentSelection()['total']);
        $this->assertDatabaseHas('memo_approvals', [
            'memo_id' => $memo->id,
            'round' => 2,
            'step_order' => 1,
            'assigned_approver_id' => $firstApprover->id,
            'status' => ApprovalStatus::Pending->value,
        ]);

        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Item Pengajuan Pertama')
            ->assertSeeText('INTERNAL MEMO REVISI')
            ->assertSeeText('Rp 950.000,-')
            ->assertSeeText('Invoice/Kwitansi Verifikasi')
            ->assertSeeText('invoice.jpg');

        $memo->load([
            'items',
            'branch',
            'submitter',
            'onBehalfOf',
            'approvals.actor',
            'approvals.assignedApprover',
            'approvals.approverRole',
        ]);
        $pdfHtml = view('pdf.memo', [
            'memo' => $memo,
            'direksi' => null,
            'qrCode' => null,
        ])->render();
        $this->assertStringContainsString('INTERNAL MEMO REVISI', $pdfHtml);
        $this->assertStringContainsString('Rp 950.000,-', $pdfHtml);

        $this->actingAs($firstApprover)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('invoice.jpg');

        $invoice = $memo->attachments()->where('type', 'payment_invoice')->firstOrFail();
        $this->actingAs($firstApprover)
            ->get(route('memos.attachments.preview', [$memo, $invoice]))
            ->assertOk();

        $this->actingAs($firstApprover)
            ->post(route('memos.approve', $memo))
            ->assertRedirect(route('memos.show', $memo));

        $this->assertSame(2, $memo->fresh()->current_step);

        $this->actingAs($secondApprover)
            ->post(route('memos.approve', $memo))
            ->assertRedirect(route('memos.show', $memo));

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertSame(2, $memo->fresh()->round);

        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Rincian Nominal Revisi')
            ->assertDontSee('name="selected_items[]"', false);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 2],
                'amounts' => [$item->id => 950000],
                'invoice' => UploadedFile::fake()->image('invoice.jpg'),
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($memo->memo_number);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Upload Pembayaran')
            ->assertSeeText('Total Revisi')
            ->assertSeeText('Rp 475.000,-')
            ->assertSeeText('Rp 950.000,-')
            ->assertDontSeeText('Rincian Nominal Revisi');
    }

    public function test_submitter_cannot_select_a_quantity_above_the_original_memo_quantity(): void
    {
        Storage::fake('local');
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $item = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 4,
            'unit_price' => 100000,
            'subtotal' => 400000,
        ]);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 5],
                'amounts' => [$item->id => 500000],
                'invoice' => UploadedFile::fake()->image('invoice.jpg'),
            ])
            ->assertRedirect(route('memos.show', $memo))
            ->assertSessionHas('error', 'Jumlah item Meja melebihi jumlah pada memo awal.');

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertDatabaseCount('memo_item_payments', 0);
        $this->assertFalse($memo->fresh()->hasPaymentSelection());
    }

    public function test_submitter_must_upload_an_invoice_when_verifying_final_amounts(): void
    {
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $item = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 1],
                'amounts' => [$item->id => 100000],
            ])
            ->assertSessionHasErrors('invoice');

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertFalse($memo->fresh()->hasPaymentSelection());
        $this->assertDatabaseCount('memo_attachments', 0);
    }

    public function test_submitter_cannot_upload_a_pdf_as_the_verification_invoice(): void
    {
        $division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Memo', 'staff', $division, $branch);
        $memo = $this->createMemo($submitter, $division, $branch);
        $item = $memo->items()->create([
            'name' => 'Meja',
            'qty' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$item->id],
                'quantities' => [$item->id => 1],
                'amounts' => [$item->id => 100000],
                'invoice' => UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\nInvoice"),
            ])
            ->assertSessionHasErrors('invoice');

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertFalse($memo->fresh()->hasPaymentSelection());
        $this->assertDatabaseCount('memo_attachments', 0);
    }

    private function createUser(string $name, string $roleSlug, Division $division, Branch $branch): User
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $name, 'label' => $name],
        );

        return User::create([
            'name' => $name,
            'username' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'email' => Str::uuid().'@example.test',
            'password' => 'password',
            'role_id' => $role->id,
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }

    private function createMemo(User $submitter, Division $division, Branch $branch): Memo
    {
        return Memo::create([
            'memo_number' => 'PAY-'.Str::upper(Str::random(8)),
            'submitter_id' => $submitter->id,
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'subject' => 'Pengadaan peralatan kantor',
            'opening_paragraph' => 'Memo untuk pengujian pembayaran bertahap.',
            'total_amount' => 900000,
            'memo_date' => now()->toDateString(),
            'status' => MemoStatus::Approved,
            'payment_location' => 'head_office',
        ]);
    }
}
