<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $allPermissionIds = Permission::query()->pluck('id')->all();
        $tenant = Tenant::query()->where('slug', 'hitayu-holistic')->first();

        $roles = [
            'superadmin' => Role::firstOrCreate(
                ['name' => 'superadmin'],
                ['label' => 'Super Administrator']
            ),
            'admin' => Role::firstOrCreate(
                ['name' => 'admin'],
                ['label' => 'Administrator']
            ),
        ];

        foreach ($roles as $role) {
            $role->permissions()->syncWithoutDetaching($allPermissionIds);
        }

        $users = [
            [
                'role' => $roles['superadmin'],
                'name' => 'Super Admin',
                'email' => config('admin_users.superadmin.email'),
                'password' => config('admin_users.superadmin.password'),
            ],
            [
                'role' => $roles['admin'],
                'name' => 'Admin',
                'email' => config('admin_users.admin.email'),
                'password' => config('admin_users.admin.password'),
            ],
        ];

        foreach ($users as $data) {
            $user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $data['password'],
                    'tenant_id' => $tenant?->id,
                ]
            );

            $user->forceFill(['email_verified_at' => now()])->save();
            $user->roles()->syncWithoutDetaching([$data['role']->id]);
        }
    }
}
