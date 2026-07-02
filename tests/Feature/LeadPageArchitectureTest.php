<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadPageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_index_uses_datatable_without_laravel_pagination_links(): void
    {
        $user = $this->crmAdminUser();

        Lead::create([
            'lead_number' => 'LD-TEST-0001',
            'source' => 'manual',
            'status' => 'new',
            'payment_status' => 'pending',
            'customer_name' => 'Nisha Customer',
            'phone' => '9999999999',
        ]);

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('LD-TEST-0001')
            ->assertSee('table datatable', false)
            ->assertDontSee('&laquo; Previous', false);
    }

    private function crmAdminUser(): User
    {
        $this->seed(CrmPermissionSeeder::class);

        $user = User::factory()->create();
        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        return $user;
    }
}
