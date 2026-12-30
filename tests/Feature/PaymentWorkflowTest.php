<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\MemoStatus;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\MemoApproval;
use App\Models\MemoAttachment;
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

class PaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->division = Division::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $this->branch = Branch::create(['name' => 'Kantor Pusat', 'city' => 'Palembang']);
    }

    public function test_payment_list_includes_approved_memos_for_their_submitter_and_finance(): void
    {
        $finance = $this->createUser('Finance', 'finance');
        $submitter = $this->createUser('Pengaju Satu', 'staff');
        $otherSubmitter = $this->createUser('Pengaju Dua', 'staff');

        $disbursedMemo = $this->createMemo($submitter, MemoStatus::Disbursed, 'Memo Dicairkan');
        $realizedMemo = $this->createMemo($submitter, MemoStatus::Disbursed, 'Memo Bukti Barang Terunggah');
        $otherMemo = $this->createMemo($otherSubmitter, MemoStatus::Disbursed, 'Memo Pengaju Lain');
        $approvedMemo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Menunggu Pembayaran');

        $this->actingAs($submitter)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($disbursedMemo->subject)
            ->assertSeeText($realizedMemo->subject)
            ->assertSeeText($approvedMemo->subject)
            ->assertDontSeeText($otherMemo->subject)
            ->assertSeeText('Tanggal Approval / Dicairkan');

        $this->actingAs($submitter)
            ->get(route('payments.show', $otherMemo))
            ->assertForbidden();

        $this->actingAs($submitter)
            ->get(route('payments.show', $approvedMemo))
            ->assertOk()
            ->assertSeeText('Detail Memo Internal')
            ->assertSeeText('Riwayat Persetujuan')
            ->assertSeeText('Catatan Keuangan')
            ->assertSeeText('Bukti Pembayaran');

        $this->actingAs($finance)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($disbursedMemo->subject)
            ->assertSeeText($realizedMemo->subject)
            ->assertSeeText($otherMemo->subject)
            ->assertSeeText($approvedMemo->subject);

        $this->actingAs($finance)
            ->get(route('memos.show', $approvedMemo))
            ->assertRedirect(route('payments.show', $approvedMemo));

        $filterDate = $realizedMemo->disbursed_at->toDateString();

        $this->actingAs($finance)
            ->get(route('payments.index', [
                'q' => 'Memo Bukti Barang Terunggah',
                'division_id' => $this->division->id,
                'status' => MemoStatus::Disbursed->value,
                'date_from' => $filterDate,
                'date_to' => $filterDate,
            ]))
            ->assertOk()
            ->assertSeeText($realizedMemo->subject)
            ->assertDontSeeText($disbursedMemo->subject)
            ->assertDontSeeText($otherMemo->subject);

        $approvedFilterDate = $approvedMemo->approved_at->toDateString();

        $this->actingAs($finance)
            ->get(route('payments.index', [
                'status' => MemoStatus::Approved->value,
                'date_from' => $approvedFilterDate,
                'date_to' => $approvedFilterDate,
            ]))
            ->assertOk()
            ->assertSeeText($approvedMemo->subject)
            ->assertDontSeeText($disbursedMemo->subject)
            ->assertDontSeeText($realizedMemo->subject);
    }

    public function test_finance_can_select_head_office_and_disburse_with_one_submission(): void
    {
        Storage::fake('local');
        Notification::fake();

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $adh = $this->createUser('ADH Cabang', 'adh');
        $memo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Belum Dipilih Lokasi');

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Lokasi Pembayaran')
            ->assertSeeText('Pembayaran HO')
            ->assertSeeText('Pembayaran Cabang')
            ->assertSeeText('Pilih dulu siapa yang membayar.')
            ->assertSeeText('Upload Pembayaran')
            ->assertDontSeeText('Simpan Lokasi Pembayaran')
            ->assertDontSee('id="branch-payment-proof-files"', false);

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-belum-memilih.jpeg')],
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertSessionHasErrors('files.0');

        $this->assertNull($memo->fresh()->payment_location_selected_by);

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->image('bukti-ho.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame($finance->id, $memo->fresh()->payment_location_selected_by);
        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_proof',
            'original_name' => 'bukti-ho.jpeg',
            'uploaded_by' => $finance->id,
        ]);

        $this->actingAs($adh)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Pembayaran HO')
            ->assertSeeText('ADH cabang tidak perlu mengunggah bukti pembayaran.')
            ->assertSeeText('Tanggal unggah terakhir')
            ->assertSeeText(now()->format('d M Y'))
            ->assertDontSee('id="branch-payment-proof-files"', false);

        Notification::assertSentTo(
            $adh,
            MemoNotification::class,
            fn (MemoNotification $notification): bool => $notification->title === 'Pembayaran ditangani Finance HO'
                && $notification->via($adh) === ['database'],
        );
    }

    public function test_finance_can_add_a_payment_note_while_a_memo_is_ready_for_disbursement(): void
    {
        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $memo = $this->createMemo(
            $this->createUser('Pengaju Memo', 'staff'),
            MemoStatus::Approved,
            'Memo Approved',
        );

        $this->actingAs($finance)
            ->post(route('payments.notes.store', $memo), ['body' => 'Pembayaran dilakukan bertahap.'])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertDatabaseHas('payment_notes', [
            'memo_id' => $memo->id,
            'user_id' => $finance->id,
            'body' => 'Pembayaran dilakukan bertahap.',
        ]);
    }

    public function test_finance_can_upload_payment_files_during_disbursement_and_submitter_can_view_them(): void
    {
        Storage::fake('local');

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $administrator = $this->createUser('Administrator', 'administrator');
        $otherSubmitter = $this->createUser('Pengaju Lain', 'staff');
        $memo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Pembayaran');
        $memoItem = $memo->items()->create([
            'name' => 'Pembelian perlengkapan',
            'qty' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
        ]);
        $paymentSelections = $memo->payment_selections;
        $paymentSelections[0]['items'] = [[
            'memo_item_id' => $memoItem->id,
            'name' => $memoItem->name,
            'description' => $memoItem->description,
            'quantity' => 2,
            'amount' => 100000,
        ]];
        $memo->update(['payment_selections' => $paymentSelections]);

        $this->actingAs($finance)
            ->post(route('payments.notes.store', $memo), ['body' => 'Mohon lampirkan invoice.'])
            ->assertRedirect(route('payments.show', $memo));

        $this->actingAs($submitter)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertDontSeeText('Upload Berkas yang Diminta')
            ->assertDontSeeText('Catat Pembayaran');

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertDontSeeText('Upload Berkas yang Diminta')
            ->assertSeeText('Upload Pembayaran')
            ->assertSee('id="payment-proof-files"', false)
            ->assertDontSee('payment-document-files', false);

        $this->actingAs($administrator)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertDontSeeText('Upload Berkas yang Diminta')
            ->assertDontSeeText('Catat Pembayaran');

        $this->actingAs($administrator)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-nonfinance.jpeg')],
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->createWithContent('bukti-transfer.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertSessionHasErrors('files.0');

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->image('bukti-transfer.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo))
            ->assertSessionHas('success', 'Pembayaran berhasil dicatat dan memo ditandai sudah dicairkan.');

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->assertDatabaseHas('memo_item_payments', [
            'memo_item_id' => $memoItem->id,
            'user_id' => $finance->id,
            'quantity' => 2,
            'amount' => 100000,
        ]);

        $paymentProof = MemoAttachment::where('memo_id', $memo->id)
            ->where('type', 'payment_proof')
            ->firstOrFail();

        $this->actingAs($submitter)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Pengaju')
            ->assertSeeText('Pengaju Memo')
            ->assertSeeText('Divisi')
            ->assertSeeText('Keuangan')
            ->assertSeeText('Mohon lampirkan invoice.')
            ->assertSeeText('Pembelian perlengkapan')
            ->assertSeeText('Rp 100.000,-')
            ->assertSeeText('bukti-transfer.jpeg')
            ->assertSee(route('memos.attachments.preview', [$memo, $paymentProof]))
            ->assertDontSeeText('Upload Berkas yang Diminta');

        $this->assertDatabaseHas('payment_notes', [
            'memo_id' => $memo->id,
            'user_id' => $finance->id,
            'body' => 'Mohon lampirkan invoice.',
        ]);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('bukti-transfer.jpeg');

        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('bukti-transfer.jpeg')
            ->assertSee(route('memos.attachments.preview', [$memo, $paymentProof]));

        $this->actingAs($submitter)
            ->get(route('memos.attachments.download', [$memo, $paymentProof]))
            ->assertOk();

        $this->actingAs($otherSubmitter)
            ->get(route('payments.show', $memo))
            ->assertForbidden();

        $this->actingAs($otherSubmitter)
            ->get(route('memos.attachments.download', [$memo, $paymentProof]))
            ->assertForbidden();

        $this->actingAs($submitter)
            ->post(route('payments.notes.store', $memo), ['body' => 'Catatan dari pengaju'])
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-setelah-cair.jpeg')],
            ])
            ->assertForbidden();
    }

    public function test_finance_can_route_payment_to_branch_and_matching_adh_can_disburse_it(): void
    {
        Storage::fake('local');
        Notification::fake();

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $branch = Branch::create(['name' => 'Palembang', 'city' => 'Palembang']);
        $submitter = $this->createUser('Pengaju Cabang', 'staff', $branch);
        $otherBranch = Branch::create(['name' => 'Cabang Lain', 'city' => 'Palembang']);
        $adh = $this->createUser('ADH Cabang', 'adh', $branch);
        $otherAdh = $this->createUser('ADH Cabang Lain', 'adh', $otherBranch);
        $memo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Pembayaran Cabang');
        $memo->update([
            'branch_id' => $branch->id,
            'payment_location' => null,
            'payment_selections' => [],
            'total_amount' => 500000,
        ]);

        $memoItem = $memo->items()->create([
            'name' => 'Biaya operasional',
            'qty' => 1,
            'unit_price' => 500000,
            'subtotal' => 500000,
        ]);
        $this->actingAs($submitter)
            ->post(route('payments.selection.store', $memo), [
                'selected_items' => [$memoItem->id],
                'quantities' => [$memoItem->id => 1],
                'amounts' => [$memoItem->id => 500000],
                'invoice' => UploadedFile::fake()->image('invoice-cabang.jpg'),
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertNull($memo->fresh()->payment_location_selected_by);
        $this->actingAs($adh)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertDontSeeText($memo->subject);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Lokasi Pembayaran')
            ->assertSeeText('Pembayaran HO')
            ->assertSeeText('Pembayaran Cabang')
            ->assertDontSee('id="branch-payment-proof-files"', false);

        $this->actingAs($finance)
            ->post(route('payments.location.store', $memo), ['payment_location' => 'branch'])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame('branch', $memo->fresh()->payment_location);
        $this->assertSame($finance->id, $memo->fresh()->payment_location_selected_by);
        Notification::assertSentTo(
            $adh,
            MemoNotification::class,
            fn (MemoNotification $notification): bool => $notification->title === 'Pembayaran diteruskan ke ADH cabang'
                && $notification->via($adh) === ['database'],
        );

        MemoApproval::create([
            'memo_id' => $memo->id,
            'round' => 1,
            'step_order' => 1,
            'approver_role_id' => $adh->role_id,
            'assigned_approver_id' => $adh->id,
            'status' => ApprovalStatus::Approved,
            'acted_by' => $adh->id,
            'acted_at' => now(),
        ]);

        $this->actingAs($adh)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeText('Bukti Pembayaran')
            ->assertSeeText('Belum ada bukti pembayaran')
            ->assertSeeText('Upload & Catat Pembayaran');

        $this->actingAs($adh)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($memo->subject);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Menunggu ADH Palembang')
            ->assertDontSee('id="branch-payment-proof-files"', false);

        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-finance.jpeg')],
            ])
            ->assertForbidden();

        $this->actingAs($otherAdh)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-adh-lain.jpeg')],
            ])
            ->assertForbidden();

        $this->actingAs($adh)
            ->post(route('memos.disburse', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-adh-cabang.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo))
            ->assertSessionHas('success', 'Pembayaran berhasil dicatat dan memo ditandai sudah dicairkan.');

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->assertSame($adh->id, $memo->fresh()->disbursed_by);
        $this->assertDatabaseHas('memo_item_payments', [
            'memo_item_id' => $memoItem->id,
            'user_id' => $adh->id,
            'amount' => 500000,
        ]);

        $paymentProof = MemoAttachment::query()
            ->where('memo_id', $memo->id)
            ->where('type', 'payment_proof')
            ->firstOrFail();

        $this->actingAs($adh)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('bukti-adh-cabang.jpeg')
            ->assertSee(route('memos.attachments.preview', [$memo, $paymentProof]));

        $this->actingAs($adh)
            ->get(route('memos.attachments.preview', [$memo, $paymentProof]))
            ->assertOk();

        $this->actingAs($otherAdh)
            ->get(route('memos.attachments.preview', [$memo, $paymentProof]))
            ->assertForbidden();
    }

    public function test_submitter_uploads_realization_without_changing_disbursed_status(): void
    {
        Storage::fake('local');

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $memo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Menunggu Invoice');
        $this->actingAs($finance)
            ->post(route('memos.disburse', $memo), [
                'payment_location' => 'head_office',
                'files' => [UploadedFile::fake()->image('transfer-proof.jpg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->actingAs($submitter)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg'])
            ->assertDontSeeText('Bukti Invoice atau Bukti Kwitansi')
            ->assertDontSeeText('Upload Berkas yang Diminta')
            ->assertDontSeeText('Unggah Bukti Barang')
            ->assertDontSee('realization-proof-files', false);

        $this->actingAs($submitter)
            ->post(route('memos.realization', $memo), [
                'files' => [UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertSessionHasErrors('files.0');

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);

        $this->actingAs($submitter)
            ->post(route('memos.realization', $memo), [
                'files' => [UploadedFile::fake()->image('invoice.jpeg')],
            ])
            ->assertRedirect(route('memos.show', $memo));

        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);
        $this->assertNotNull($memo->fresh()->completed_at);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'realization',
            'original_name' => 'invoice.jpeg',
            'uploaded_by' => $submitter->id,
        ]);

        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg', 'Bukti Barang', 'invoice.jpeg'])
            ->assertDontSee('realization-proof-files', false);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg', 'Bukti Barang', 'invoice.jpeg']);

        $this->actingAs($submitter)
            ->post(route('memos.realization', $memo), [
                'files' => [UploadedFile::fake()->image('invoice-kedua.jpeg')],
            ])
            ->assertForbidden();
    }

    private function createUser(string $name, string $roleSlug, ?Branch $branch = null): User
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
            'division_id' => $this->division->id,
            'branch_id' => $branch?->id ?? $this->branch->id,
            'is_active' => true,
        ]);
    }

    private function createMemo(User $submitter, MemoStatus $status, string $subject): Memo
    {
        return Memo::create([
            'memo_number' => 'PAY-'.Str::upper(Str::random(8)),
            'submitter_id' => $submitter->id,
            'division_id' => $this->division->id,
            'branch_id' => $this->branch->id,
            'subject' => $subject,
            'opening_paragraph' => 'Memo untuk pengujian pembayaran.',
            'total_amount' => 100000,
            'memo_date' => now()->toDateString(),
            'status' => $status,
            'payment_location' => in_array($status, [MemoStatus::Approved, MemoStatus::Disbursed], true)
                ? (in_array(strtolower($this->branch->name), ['head office', 'kantor pusat'], true) ? 'head_office' : 'branch')
                : null,
            'payment_selections' => in_array($status, [MemoStatus::Approved, MemoStatus::Disbursed], true)
                ? [[
                    'revision' => 1,
                    'approval_round' => 1,
                    'requires_reapproval' => false,
                    'submitted_at' => now()->toIso8601String(),
                    'submitted_by' => $submitter->id,
                    'total' => 100000,
                    'items' => [],
                ]]
                : [],
            'approved_at' => in_array($status, [MemoStatus::Approved, MemoStatus::Disbursed], true) ? now() : null,
            'disbursed_at' => $status === MemoStatus::Disbursed ? now() : null,
            'completed_at' => null,
        ]);
    }
}
