<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class UserImportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_access_user_import_export_actions_and_template(): void
    {
        $administrator = $this->createAdministrator();

        $this->actingAs($administrator)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('aria-label="Cari pengguna"', false)
            ->assertSee('aria-label="Tambah pengguna"', false)
            ->assertSee('aria-label="Import pengguna"', false)
            ->assertSee('aria-label="Export pengguna"', false)
            ->assertSee('aria-label="Reset pencarian"', false);

        $this->get(route('admin.users.import'))
            ->assertOk()
            ->assertSee('Unggah file XLSX')
            ->assertSee('role_id')
            ->assertSee('division_id')
            ->assertSee('branch_id');

        $this->get(route('admin.users.import.template'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename=user-import-template.xlsx');

        $exportResponse = $this->get(route('admin.users.export', ['q' => 'Administrator']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename=users.xlsx');

        $exportPath = tempnam(sys_get_temp_dir(), 'users-export-');
        try {
            file_put_contents($exportPath, $exportResponse->streamedContent());
            $exportSheet = IOFactory::load($exportPath)->getActiveSheet();
            $this->assertSame('name', $exportSheet->getCell('A1')->getValue());
            $this->assertSame('password', $exportSheet->getCell('D1')->getValue());
            $this->assertSame('Administrator', $exportSheet->getCell('A2')->getValue());
            $this->assertNull($exportSheet->getCell('D2')->getValue());
            $this->assertNull($exportSheet->getCell('A3')->getValue());
        } finally {
            unlink($exportPath);
        }
    }

    public function test_import_creates_users_with_hashed_password_and_rejects_duplicate_rows_atomically(): void
    {
        $administrator = $this->createAdministrator();
        $division = Division::create(['name' => 'Teknologi', 'code' => 'IT']);
        $branch = Branch::create(['name' => 'Jakarta', 'city' => 'Jakarta']);
        $staffRole = Role::create(['name' => 'Staff', 'slug' => 'staff', 'label' => 'Staff']);

        $this->actingAs($administrator)
            ->post(route('admin.users.import.store'), [
                'file' => $this->spreadsheetUpload([[
                    'Nama Impor',
                    'nama.impor',
                    'nama.impor@example.test',
                    'password123',
                    (string) $staffRole->id,
                    (string) $division->id,
                    (string) $branch->id,
                    'branch',
                    'Staff',
                    '1',
                ]]),
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', '1 pengguna berhasil diimpor.');

        $importedUser = User::where('username', 'nama.impor')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $importedUser->password));
        $this->assertSame($staffRole->id, $importedUser->role_id);
        $this->assertSame($division->id, $importedUser->division_id);
        $this->assertSame($branch->id, $importedUser->branch_id);
        $this->assertTrue($importedUser->is_active);

        $this->post(route('admin.users.import.store'), [
            'file' => $this->spreadsheetUpload([
                [
                    'Nama Kedua',
                    'nama.kedua',
                    'nama.kedua@example.test',
                    'password123',
                    (string) $staffRole->id,
                    '',
                    '',
                    'head_office',
                    'Staff',
                    '1',
                ],
                [
                    'Nama Duplikat',
                    'nama.impor',
                    'nama.duplikat@example.test',
                    'password123',
                    (string) $staffRole->id,
                    '',
                    '',
                    'head_office',
                    'Staff',
                    '1',
                ],
            ]),
        ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('users', ['username' => 'nama.kedua']);
        $this->assertDatabaseCount('users', 2);

        $this->post(route('admin.users.import.store'), [
            'file' => $this->spreadsheetUpload([[
                'ID role tidak valid',
                'role.tidak.valid',
                'role.tidak.valid@example.test',
                'password123',
                $staffRole->id.'.5',
                '',
                '',
                'head_office',
                'Staff',
                '1',
            ]]),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('users', ['username' => 'role.tidak.valid']);
    }

    private function createAdministrator(): User
    {
        $role = Role::create(['name' => 'Administrator', 'slug' => 'administrator', 'label' => 'Administrator']);

        return User::create([
            'name' => 'Administrator',
            'username' => 'administrator',
            'email' => 'administrator@example.test',
            'password' => 'adminpassword',
            'role_id' => $role->id,
            'office_type' => 'head_office',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function spreadsheetUpload(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['name', 'username', 'email', 'password', 'role_id', 'division_id', 'branch_id', 'office_type', 'jabatan', 'is_active'],
            ...$rows,
        ]);

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $contents = ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        $this->assertIsString($contents);

        return UploadedFile::fake()->createWithContent('users.xlsx', $contents);
    }
}
