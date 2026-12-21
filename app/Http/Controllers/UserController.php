<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\MemoApproval;
use App\Models\MemoAttachment;
use App\Models\MemoItemPayment;
use App\Models\MemoRequest;
use App\Models\PaymentNote;
use App\Models\Role;
use App\Models\User;
use App\Notifications\TestEmailNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReaderException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Manajemen pengguna (khusus administrator). */
class UserController extends Controller
{
    private const IMPORT_HEADERS = [
        'name',
        'username',
        'email',
        'password',
        'role_id',
        'division_id',
        'branch_id',
        'office_type',
        'jabatan',
        'is_active',
    ];

    private const JABATAN_OPTIONS = [
        'HRD',
        'ADH',
        'Supervisor',
        'Staff',
        'CR',
        'Concierge',
        'Audit',
        'Direktur',
        'Kepala Keuangan',
        'Kepala Finance',
        'Kepala Cabang',
        'Kepala Kontrak',
        'Kepala Bengkel',
        'Kepala Stock',
        'Admin',
        'Stock HO',
        'GA',
        'Finance',
    ];

    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return view('users.index', [
            'users' => $this->filteredUsersQuery($filters)->orderBy('name')->paginate(10)->withQueryString(),
            'divisions' => Division::orderBy('name')->get(['id', 'name']),
            'positions' => User::query()->whereNotNull('jabatan')->where('jabatan', '!=', '')
                ->distinct()->orderBy('jabatan')->pluck('jabatan'),
            'filters' => $filters,
        ]);
    }

    public function importPage(): View
    {
        return view('users.import', $this->options());
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
        ]);

        $rows = $this->parseImportFile($request->file('file')->getRealPath());

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                User::create($row);
            }
        });

        return redirect()->route('admin.users.index')
            ->with('success', count($rows).' pengguna berhasil diimpor.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $users = $this->filteredUsersQuery($filters)->orderBy('name')->cursor();

        return response()->streamDownload(function () use ($users): void {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $this->writeSpreadsheetHeaders($sheet);
            $rowNumber = 2;
            foreach ($users as $user) {
                $values = [
                    $user->name,
                    $user->username,
                    $user->email,
                    '',
                    $user->role_id,
                    $user->division_id,
                    $user->branch_id,
                    $user->office_type,
                    $user->jabatan,
                    $user->is_active ? '1' : '0',
                ];

                foreach ($values as $columnIndex => $value) {
                    $sheet->setCellValueExplicit(
                        $sheet->getCell([$columnIndex + 1, $rowNumber])->getCoordinate(),
                        $value === null ? '' : (string) $value,
                        DataType::TYPE_STRING,
                    );
                }

                $rowNumber++;
            }

            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'users.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $spreadsheet = new Spreadsheet;
            $this->writeSpreadsheetHeaders($spreadsheet->getActiveSheet());
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'user-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function create()
    {
        return view('users.form', $this->options() + [
            'positions' => $this->positionOptions(),
            'user' => null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        User::create($data);

        return redirect()->route('admin.users.index')->with('success', 'Pengguna ditambahkan.');
    }

    public function edit(User $user)
    {
        return view('users.form', $this->options() + [
            'positions' => $this->positionOptions($user),
            'user' => $user,
        ]);
    }

    public function show(User $user): View
    {
        $user->load(['role', 'division', 'branch']);

        return view('users.show', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        if ($user->id === $request->user()->id) {
            $data['is_active'] = true; // cegah menonaktifkan diri sendiri
        }
        $user->update($data);

        return redirect()->route('admin.users.index')->with('success', 'Pengguna diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Tidak bisa menghapus akun Anda sendiri.');
        }

        if ($this->hasRetainedHistory($user)) {
            return back()->with('error', 'Pengguna tidak bisa dihapus karena masih memiliki riwayat memo atau pembayaran. Nonaktifkan saja.');
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'Pengguna berhasil dihapus.');
    }

    public function testEmail(User $user)
    {
        try {
            if (
                ! $user->is_active
                || ! is_string($user->email)
                || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)
                || str_ends_with(strtolower($user->email), '.invalid')
            ) {
                throw new RuntimeException('Akun tidak aktif atau alamat email tidak valid.');
            }

            Notification::send($user, new TestEmailNotification);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Gagal mengirim email tes: '.mb_substr($exception->getMessage(), 0, 200));
        }

        return back()->with('success', "Email tes dikirim ke {$user->email}. Minta pengguna mengecek inbox (dan folder spam).");
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-z0-9._]+$/',
                Rule::unique('users', 'username')->ignore($user?->id),
            ],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'office_type' => ['required', Rule::in(['head_office', 'branch'])],
            'branch_id' => ['nullable', 'required_if:office_type,branch', 'exists:branches,id'],
            'jabatan' => ['nullable', 'string', Rule::in($this->positionOptions($user))],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function hasRetainedHistory(User $user): bool
    {
        return Memo::query()
            ->where('submitter_id', $user->id)
            ->orWhere('on_behalf_of_id', $user->id)
            ->orWhere('disbursed_by', $user->id)
            ->orWhereJsonContains('approver_ids', $user->id)
            ->exists()
            || MemoRequest::query()->where('user_id', $user->id)->exists()
            || MemoApproval::query()
                ->where('assigned_approver_id', $user->id)
                ->orWhere('acted_by', $user->id)
                ->orWhere('approver_id', $user->id)
                ->exists()
            || MemoAttachment::query()->where('uploaded_by', $user->id)->exists()
            || MemoItemPayment::query()->where('user_id', $user->id)->exists()
            || PaymentNote::query()->where('user_id', $user->id)->exists();
    }

    private function options(): array
    {
        return [
            'roles' => Role::orderBy('label')->get(),
            'divisions' => Division::orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->get(),
        ];
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'jabatan' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredUsersQuery(array $filters)
    {
        return User::query()
            ->with(['role', 'division', 'branch'])
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('jabatan', 'like', "%{$search}%")
                        ->orWhereHas('division', fn ($divisionQuery) => $divisionQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('role', fn ($roleQuery) => $roleQuery->where('label', 'like', "%{$search}%"))
                        ->orWhereHas('branch', fn ($branchQuery) => $branchQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['division_id'] ?? null, fn ($query, $divisionId) => $query->where('division_id', $divisionId))
            ->when($filters['jabatan'] ?? null, fn ($query, $jabatan) => $query->where('jabatan', $jabatan));
    }

    private function parseImportFile(string $path): array
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (SpreadsheetReaderException $exception) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak dapat dibaca atau formatnya tidak valid.']);
        }

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $data = $sheet->toArray(null, false, true, false);
            $headers = array_shift($data);

            if ($headers === null || $headers === []) {
                throw ValidationException::withMessages(['file' => 'File XLSX kosong atau formatnya tidak valid.']);
            }

            $headers = array_map(static fn (mixed $header): string => trim((string) $header), $headers);

            if ($headers !== self::IMPORT_HEADERS) {
                throw ValidationException::withMessages([
                    'file' => 'Header XLSX tidak sesuai template. Gunakan template import yang disediakan.',
                ]);
            }

            $rows = [];
            $rowNumber = 1;
            $usernames = [];
            $emails = [];

            foreach ($data as $values) {
                $rowNumber++;

                if (count(array_filter($values, static fn (mixed $value): bool => filled($value))) === 0) {
                    continue;
                }

                if (count($values) !== count($headers)) {
                    throw ValidationException::withMessages([
                        'file' => "Baris {$rowNumber}: jumlah kolom tidak sesuai template.",
                    ]);
                }

                $row = array_combine($headers, array_map(
                    static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '',
                    $values,
                ));
                $row['division_id'] = blank($row['division_id']) ? null : $row['division_id'];
                $row['branch_id'] = blank($row['branch_id']) ? null : $row['branch_id'];
                $row['role_id'] = blank($row['role_id']) ? null : $row['role_id'];
                $activeValue = strtolower($row['is_active']);
                if (! in_array($activeValue, ['1', 'true', 'aktif', '0', 'false', 'nonaktif'], true)) {
                    throw ValidationException::withMessages([
                        'file' => "Baris {$rowNumber}: is_active harus berisi 1/0, true/false, atau aktif/nonaktif.",
                    ]);
                }
                $row['is_active'] = in_array($activeValue, ['1', 'true', 'aktif'], true);

                $validator = Validator::make($row, [
                    'name' => ['required', 'string', 'max:255'],
                    'username' => [
                        'required',
                        'string',
                        'min:3',
                        'max:50',
                        'regex:/^[a-z0-9._]+$/',
                        Rule::unique('users', 'username'),
                    ],
                    'email' => [
                        'required',
                        'string',
                        'email',
                        'max:255',
                        Rule::unique('users', 'email'),
                    ],
                    'password' => ['required', 'string', 'min:8'],
                    'role_id' => ['required', 'integer', 'exists:roles,id'],
                    'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
                    'branch_id' => ['nullable', 'required_if:office_type,branch', 'integer', 'exists:branches,id'],
                    'office_type' => ['required', Rule::in(['head_office', 'branch'])],
                    'jabatan' => ['nullable', 'string', Rule::in($this->positionOptions())],
                    'is_active' => ['required', 'boolean'],
                ]);

                if ($validator->fails()) {
                    throw ValidationException::withMessages([
                        'file' => "Baris {$rowNumber}: ".$validator->errors()->first(),
                    ]);
                }

                if (isset($usernames[$row['username']]) || isset($emails[$row['email']])) {
                    throw ValidationException::withMessages([
                        'file' => "Baris {$rowNumber}: username atau email duplikat dalam file.",
                    ]);
                }

                $usernames[$row['username']] = true;
                $emails[$row['email']] = true;
                $rows[] = $row;
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => 'File CSV tidak memiliki data pengguna.']);
            }

            return $rows;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function writeSpreadsheetHeaders(Worksheet $sheet): void
    {
        foreach (self::IMPORT_HEADERS as $columnIndex => $header) {
            $sheet->setCellValueExplicit(
                $sheet->getCell([$columnIndex + 1, 1])->getCoordinate(),
                $header,
                DataType::TYPE_STRING,
            );
        }

        $lastColumn = $sheet->getCell([count(self::IMPORT_HEADERS), 1])->getColumn();
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');

        foreach (range(1, count(self::IMPORT_HEADERS)) as $columnIndex) {
            $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
        }
    }

    private function positionOptions(?User $user = null): array
    {
        $positions = self::JABATAN_OPTIONS;

        if (filled($user?->jabatan) && ! in_array($user->jabatan, $positions, true)) {
            array_unshift($positions, $user->jabatan);
        }

        return $positions;
    }
}
