<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadPageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_index_uses_datatable_without_laravel_pagination_links(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'lead_viewer', 'label' => 'Lead Viewer']);
        $permission = Permission::create([
            'name' => 'leads.view',
            'label' => 'View leads',
            'module' => 'Leads',
            'action' => 'view',
        ]);

        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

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
}
