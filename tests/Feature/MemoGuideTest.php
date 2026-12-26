<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemoGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_memo_submission_guide(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('guide.memo'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename=Panduan-System-IM.pdf');
    }

    public function test_guide_is_not_available_to_guest_users(): void
    {
        $this->get(route('guide.memo'))
            ->assertRedirect(route('login'));
    }
}
