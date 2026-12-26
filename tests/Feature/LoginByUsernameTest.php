<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LoginByUsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_accepts_username_case_insensitively_but_not_email(): void
    {
        $this->seedApplication();

        $this->post(route('login'), [
            'username' => 'STAFF.MARCOMM',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login'), [
            'username' => 'staff.marcomm@tag.test',
            'password' => 'password',
        ])->assertSessionHasErrors('username');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->seedApplication();
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        User::factory()->create([
            'name' => 'Pengguna Nonaktif',
            'username' => 'pengguna.nonaktif',
            'email' => 'pengguna.nonaktif@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
            'is_active' => false,
        ]);

        $this->post(route('login'), [
            'username' => 'PENGGUNA.NONAKTIF',
            'password' => 'password',
        ])->assertSessionHasErrors('username');
    }

    public function test_deactivated_user_is_logged_out_on_the_next_authenticated_request(): void
    {
        $this->seedApplication();
        $administrator = User::where('username', 'admin')->firstOrFail();

        $this->post(route('login'), [
            'username' => 'admin',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $administrator->update(['is_active' => false]);
        Auth::forgetGuards();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_login_attempts_are_limited_per_account_across_ip_addresses(): void
    {
        $this->seedApplication();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->post(route('login'), [
                    'username' => 'ADMIN',
                    'password' => 'invalid-password',
                ])
                ->assertSessionHasErrors('username');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->post(route('login'), [
                'username' => 'admin',
                'password' => 'password',
            ])
            ->assertTooManyRequests();
    }

    public function test_login_attempts_remain_limited_per_ip_across_accounts(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
                ->post(route('login'), [
                    'username' => 'unknown.'.$attempt,
                    'password' => 'invalid-password',
                ])
                ->assertSessionHasErrors('username');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
            ->post(route('login'), [
                'username' => 'another.unknown',
                'password' => 'invalid-password',
            ])
            ->assertTooManyRequests();
    }

    private function seedApplication(): void
    {
        Role::firstOrCreate(['slug' => 'direksi'], [
            'name' => 'Direktur',
            'label' => 'Direktur',
        ]);
        $this->seed();
    }
}
