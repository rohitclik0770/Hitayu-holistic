<?php

namespace Tests\Feature;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationStandardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_attempts_are_tracked_and_account_is_locked(): void
    {
        $user = User::factory()->create([
            'email' => 'locked@example.com',
            'password' => 'correct-password',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => 'locked@example.com',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $user->refresh();

        $this->assertSame(5, $user->failed_login_count);
        $this->assertNotNull($user->locked_until);
        $this->assertSame(5, LoginHistory::query()->where('email', 'locked@example.com')->where('successful', false)->count());
    }

    public function test_successful_login_writes_login_history(): void
    {
        User::factory()->create([
            'email' => 'history@example.com',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'email' => 'history@example.com',
            'password' => 'password',
        ])->assertRedirect(route('ivr.dashboard'));

        $this->assertDatabaseHas('login_histories', [
            'email' => 'history@example.com',
            'successful' => true,
        ]);
    }
}
