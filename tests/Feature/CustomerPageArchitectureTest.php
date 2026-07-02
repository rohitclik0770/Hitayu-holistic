<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CrmPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_master_renders_real_datatable(): void
    {
        $user = $this->crmAdminUser();

        Customer::create([
            'shopify_customer_id' => '12345',
            'name' => 'Riya Sharma',
            'email' => 'riya@example.com',
            'phone' => '8888888888',
            'tags' => ['repeat'],
        ]);

        $this->actingAs($user)
            ->get(route('customers'))
            ->assertOk()
            ->assertSee('Riya Sharma')
            ->assertSee('table datatable', false)
            ->assertDontSee('Reserved CRM module');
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
