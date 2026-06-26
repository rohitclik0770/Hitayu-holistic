<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_login(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_user_can_login_and_reach_dashboard(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_login_redirects_to_users_last_active_section_dashboard(): void
    {
        User::factory()->create([
            'email' => 'orders@example.com',
            'password' => 'password',
            'active_section' => 'orders',
        ]);

        $this->post(route('login.store'), [
            'email' => 'orders@example.com',
            'password' => 'password',
        ])->assertRedirect(route('shopify.dashboard'));
    }
}
