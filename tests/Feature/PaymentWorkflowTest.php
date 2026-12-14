<?php

namespace Tests\Feature;

use App\Enums\MemoStatus;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\MemoAttachment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Satu', 'staff');
        $otherSubmitter = $this->createUser('Pengaju Dua', 'staff');

        $disbursedMemo = $this->createMemo($submitter, MemoStatus::Disbursed, 'Memo Dicairkan');
        $completedMemo = $this->createMemo($submitter, MemoStatus::Completed, 'Memo Selesai');
        $otherMemo = $this->createMemo($otherSubmitter, MemoStatus::Disbursed, 'Memo Pengaju Lain');
        $approvedMemo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Menunggu Pembayaran');

        $this->actingAs($submitter)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSeeText($disbursedMemo->subject)
            ->assertSeeText($completedMemo->subject)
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
            ->assertSeeText($completedMemo->subject)
            ->assertSeeText($otherMemo->subject)
            ->assertSeeText($approvedMemo->subject);

        $this->actingAs($finance)
            ->get(route('memos.show', $approvedMemo))
            ->assertRedirect(route('payments.show', $approvedMemo));

        $filterDate = $completedMemo->disbursed_at->toDateString();

        $this->actingAs($finance)
            ->get(route('payments.index', [
                'q' => 'Memo Selesai',
                'division_id' => $this->division->id,
                'status' => MemoStatus::Completed->value,
                'date_from' => $filterDate,
                'date_to' => $filterDate,
            ]))
            ->assertOk()
            ->assertSeeText($completedMemo->subject)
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
            ->assertDontSeeText($completedMemo->subject);
    }

    public function test_payment_notes_and_proofs_can_be_saved_while_an_approved_memo_is_partially_paid(): void
    {
        Storage::fake('local');
        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $memo = $this->createMemo($submitter, MemoStatus::Approved, 'Memo Approved');

        $this->actingAs($finance)
            ->post(route('payments.notes.store', $memo), ['body' => 'Pembayaran dilakukan bertahap.'])
            ->assertRedirect(route('payments.show', $memo));

        $this->actingAs($finance)
            ->post(route('payments.proofs.store', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-parsial.jpg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->actingAs($submitter)
            ->post(route('payments.documents.store', $memo), [
                'files' => [UploadedFile::fake()->image('dokumen-pendukung.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertSame(MemoStatus::Approved, $memo->fresh()->status);
        $this->assertDatabaseHas('payment_notes', [
            'memo_id' => $memo->id,
            'user_id' => $finance->id,
            'body' => 'Pembayaran dilakukan bertahap.',
        ]);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_proof',
            'original_name' => 'bukti-parsial.jpg',
            'uploaded_by' => $finance->id,
        ]);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_document',
            'original_name' => 'dokumen-pendukung.jpeg',
            'uploaded_by' => $submitter->id,
        ]);
    }

    public function test_finance_and_submitter_can_exchange_payment_notes_and_files_without_changing_memo_status(): void
    {
        Storage::fake('local');

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $otherSubmitter = $this->createUser('Pengaju Lain', 'staff');
        $memo = $this->createMemo($submitter, MemoStatus::Disbursed, 'Memo Pembayaran');
        $memo->items()->create([
            'name' => 'Pembelian perlengkapan',
            'qty' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
        ]);

        $this->actingAs($finance)
            ->post(route('payments.notes.store', $memo), ['body' => 'Mohon lampirkan invoice.'])
            ->assertRedirect(route('payments.show', $memo));

        $this->actingAs($finance)
            ->post(route('payments.proofs.store', $memo), [
                'files' => [UploadedFile::fake()->createWithContent('bukti-transfer.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertSessionHasErrors('files.0');

        $this->actingAs($finance)
            ->post(route('payments.proofs.store', $memo), [
                'files' => [UploadedFile::fake()->image('bukti-transfer.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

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
            ->assertSeeText('Rp 50.000,-')
            ->assertSeeText('Terbilang: Seratus Ribu Rupiah')
            ->assertSeeText('bukti-transfer.jpeg')
            ->assertSee(route('memos.attachments.preview', [$memo, $paymentProof]));

        $this->actingAs($submitter)
            ->post(route('payments.documents.store', $memo), [
                'files' => [UploadedFile::fake()->createWithContent('invoice.docx', 'unsupported document')],
            ])
            ->assertSessionHasErrors('files.0');

        $this->actingAs($submitter)
            ->post(route('payments.documents.store', $memo), [
                'files' => [UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertSessionHasErrors('files.0');

        $this->actingAs($submitter)
            ->post(route('payments.documents.store', $memo), [
                'files' => [UploadedFile::fake()->image('invoice.jpeg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->assertDatabaseHas('payment_notes', [
            'memo_id' => $memo->id,
            'user_id' => $finance->id,
            'body' => 'Mohon lampirkan invoice.',
        ]);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'payment_document',
            'original_name' => 'invoice.jpeg',
            'uploaded_by' => $submitter->id,
        ]);
        $this->assertSame(MemoStatus::Disbursed, $memo->fresh()->status);

        $paymentDocument = MemoAttachment::where('memo_id', $memo->id)
            ->where('type', 'payment_document')
            ->firstOrFail();

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('invoice.jpeg');

        $this->actingAs($submitter)
            ->get(route('memos.attachments.download', [$memo, $paymentProof]))
            ->assertOk();

        $this->actingAs($otherSubmitter)
            ->get(route('payments.show', $memo))
            ->assertForbidden();

        $this->actingAs($otherSubmitter)
            ->get(route('memos.attachments.download', [$memo, $paymentDocument]))
            ->assertForbidden();

        $this->actingAs($submitter)
            ->post(route('payments.notes.store', $memo), ['body' => 'Catatan dari pengaju'])
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('payments.documents.store', $memo), [
                'files' => [UploadedFile::fake()->createWithContent('dokumen.pdf', "%PDF-1.4\n%%EOF")],
            ])
            ->assertForbidden();
    }

    public function test_submitter_uploads_invoice_or_receipt_from_payment_section_to_complete_memo(): void
    {
        Storage::fake('local');

        $finance = $this->createUser('Admin Keuangan', 'admin_keuangan');
        $submitter = $this->createUser('Pengaju Memo', 'staff');
        $memo = $this->createMemo($submitter, MemoStatus::Disbursed, 'Memo Menunggu Invoice');

        $this->actingAs($finance)
            ->post(route('payments.proofs.store', $memo), [
                'files' => [UploadedFile::fake()->image('transfer-proof.jpg')],
            ])
            ->assertRedirect(route('payments.show', $memo));

        $this->actingAs($submitter)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeText('Bukti Kwitansi')
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg', 'Bukti Kwitansi'])
            ->assertDontSeeText('Bukti Invoice atau Bukti Kwitansi')
            ->assertDontSeeText('Upload Berkas yang Diminta')
            ->assertDontSeeText('Unggah Bukti Realisasi');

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

        $this->assertSame(MemoStatus::Completed, $memo->fresh()->status);
        $this->assertDatabaseHas('memo_attachments', [
            'memo_id' => $memo->id,
            'type' => 'realization',
            'original_name' => 'invoice.jpeg',
            'uploaded_by' => $submitter->id,
        ]);

        $this->actingAs($submitter)
            ->get(route('memos.show', $memo))
            ->assertOk()
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg', 'Bukti Kwitansi', 'invoice.jpeg']);

        $this->actingAs($finance)
            ->get(route('payments.show', $memo))
            ->assertOk()
            ->assertSeeInOrder(['Bukti Pembayaran', 'transfer-proof.jpg', 'Bukti Kwitansi', 'invoice.jpeg']);
    }

    private function createUser(string $name, string $roleSlug): User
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
            'branch_id' => $this->branch->id,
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
            'payment_selections' => in_array($status, [MemoStatus::Approved, MemoStatus::Disbursed, MemoStatus::Completed], true)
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
            'approved_at' => in_array($status, [MemoStatus::Approved, MemoStatus::Disbursed, MemoStatus::Completed], true) ? now() : null,
            'disbursed_at' => in_array($status, [MemoStatus::Disbursed, MemoStatus::Completed], true) ? now() : null,
            'completed_at' => $status === MemoStatus::Completed ? now() : null,
        ]);
    }
}
