<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Memo;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_view_and_delete_users_but_not_their_own_account(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $user = User::factory()->create([
            'name' => 'Pengguna untuk Detail',
            'username' => 'pengguna.detail',
            'email' => 'pengguna.detail@example.test',
        ]);

        $this->actingAs($administrator)
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSeeText($user->name)
            ->assertSeeText($user->email);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(route('admin.users.show', $user), false)
            ->assertSee(route('admin.users.destroy', $user), false);

        $this->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Pengguna berhasil dihapus.');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);

        $this->delete(route('admin.users.destroy', $administrator))
            ->assertSessionHas('error', 'Tidak bisa menghapus akun Anda sendiri.');

        $this->assertDatabaseHas('users', ['id' => $administrator->id]);
    }

    public function test_administrator_cannot_delete_users_with_memo_history(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $user = User::factory()->create([
            'name' => 'Pengguna dengan Memo',
            'username' => 'pengguna.memo',
            'email' => 'pengguna.memo@example.test',
        ]);

        Memo::create([
            'submitter_id' => $user->id,
            'division_id' => Division::where('code', 'MD')->value('id'),
            'branch_id' => Branch::where('name', 'Palembang')->value('id'),
            'subject' => 'Memo milik pengguna',
            'opening_paragraph' => 'Memo untuk menguji perlindungan riwayat.',
            'memo_date' => now()->toDateString(),
        ]);

        $this->actingAs($administrator)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_administrator_can_create_users_with_a_unique_username(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $this->actingAs($administrator);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Username')
            ->assertSee('Email (notifikasi)')
            ->assertSee('staff.marcomm@tag.test')
            ->assertSee('admin');

        $this->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('name="username"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="office_type"', false)
            ->assertSee('id="jabatan" name="jabatan"', false)
            ->assertSee('<option value="HRD"', false)
            ->assertSee('<option value="Kepala Kontrak"', false);

        $response = $this->post(route('admin.users.store'), [
            'name' => 'Pengguna Baru',
            'username' => 'pengguna.baru',
            'email' => 'pengguna.baru@example.test',
            'password' => 'password123',
            'role_id' => Role::where('slug', 'staff')->value('id'),
            'office_type' => 'branch',
            'branch_id' => $branch->id,
            'jabatan' => 'HRD',
            'is_active' => '1',
        ]);

        $user = User::where('username', 'pengguna.baru')->firstOrFail();

        $response->assertRedirect(route('admin.users.index'));
        $this->assertSame('pengguna.baru@example.test', $user->email);
        $this->assertSame('HRD', $user->jabatan);
        $this->assertSame('branch', $user->office_type);
        $this->assertSame($branch->id, $user->branch_id);

        $this->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'office_type' => 'head_office',
            'jabatan' => $user->jabatan,
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'office_type' => 'head_office',
            'branch_id' => $branch->id,
        ]);

        $this->post(route('admin.users.store'), [
            'name' => 'Jabatan Tidak Valid',
            'username' => 'jabatan.tidak.valid',
            'email' => 'jabatan.tidak.valid@example.test',
            'password' => 'password123',
            'role_id' => Role::where('slug', 'staff')->value('id'),
            'jabatan' => 'Staff Marcomm',
        ])->assertSessionHasErrors('jabatan');

        $this->post(route('admin.users.store'), [
            'name' => 'Username Duplikat',
            'username' => 'pengguna.baru',
            'email' => 'duplikat@example.test',
            'password' => 'password123',
            'role_id' => Role::where('slug', 'staff')->value('id'),
        ])->assertSessionHasErrors('username');

        $this->post(route('admin.users.store'), [
            'name' => 'Username Tidak Valid',
            'username' => 'Nama Pengguna',
            'email' => 'tidak.valid@example.test',
            'password' => 'password123',
            'role_id' => Role::where('slug', 'staff')->value('id'),
        ])->assertSessionHasErrors('username');
    }

    public function test_cr_and_concierge_are_available_as_user_job_titles(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direksi',
            'label' => 'Direksi',
        ]);
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();

        $this->actingAs($administrator)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('<option value="CR"', false)
            ->assertSee('<option value="Concierge"', false);

        foreach (['cr' => 'CR', 'concierge' => 'Concierge'] as $roleSlug => $jabatan) {
            $username = 'jabatan.'.$roleSlug;

            $this->post(route('admin.users.store'), [
                'name' => $jabatan.' User',
                'username' => $username,
                'email' => $username.'@example.test',
                'password' => 'password123',
                'role_id' => Role::where('slug', $roleSlug)->value('id'),
                'office_type' => 'branch',
                'branch_id' => $branch->id,
                'jabatan' => $jabatan,
                'is_active' => '1',
            ])->assertRedirect(route('admin.users.index'));

            $this->assertDatabaseHas('users', [
                'username' => $username,
                'jabatan' => $jabatan,
            ]);
        }
    }

    public function test_administrator_can_search_and_filter_users(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $division = Division::where('code', 'MD')->firstOrFail();
        $branch = Branch::where('name', 'Palembang')->firstOrFail();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();

        User::factory()->create([
            'name' => 'Akun Nonaktif Contoh',
            'username' => 'akun.nonaktif',
            'email' => 'akun.nonaktif@example.test',
            'role_id' => $staffRole->id,
            'division_id' => $division->id,
            'branch_id' => $branch->id,
            'jabatan' => 'Staff Marcomm',
            'is_active' => false,
        ]);

        $this->actingAs($administrator)
            ->get(route('admin.users.index', [
                'q' => 'akun.nonaktif@example.test',
                'division_id' => $division->id,
                'jabatan' => 'Staff Marcomm',
            ]))
            ->assertOk()
            ->assertSee('Daftar Pengguna')
            ->assertSee('Akun Nonaktif Contoh')
            ->assertSee('akun.nonaktif@example.test')
            ->assertSee('Nonaktif')
            ->assertDontSee('admin_keuangan');
    }

    public function test_user_index_shows_ten_users_per_page_and_keeps_search_when_paginating(): void
    {
        $this->seed();

        $administrator = User::where('username', 'admin')->firstOrFail();
        $users = collect(range(1, 11))->map(fn (int $number) => User::factory()->create([
            'name' => sprintf('Pagination User %02d', $number),
            'username' => sprintf('pagination.user.%02d', $number),
            'email' => sprintf('pagination.user.%02d@example.test', $number),
        ]));

        $this->actingAs($administrator)
            ->get(route('admin.users.index', ['q' => 'Pagination User']))
            ->assertOk()
            ->assertSee('Menampilkan 1–10 dari 11 pengguna')
            ->assertSee('Pagination User 01')
            ->assertSee('Pagination User 10')
            ->assertDontSee('Pagination User 11')
            ->assertSee('aria-label="Halaman berikutnya"', false)
            ->assertSee('bg-rose-700', false)
            ->assertSee('q=Pagination%20User', false);

        $this->get(route('admin.users.index', ['q' => 'Pagination User', 'page' => 2]))
            ->assertOk()
            ->assertSee('Menampilkan 11–11 dari 11 pengguna')
            ->assertSee('Pagination User 11')
            ->assertSee('aria-label="Halaman sebelumnya"', false)
            ->assertSee('aria-current="page" aria-label="Halaman 2"', false)
            ->assertSee('q=Pagination%20User', false);
    }
}
