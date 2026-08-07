<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SupportStaff;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class CrmPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view' => ['Dashboard', 'View CRM dashboard'],
            'dashboard.ivr' => ['Dashboard', 'Open IVR calling dashboard'],
            'dashboard.support' => ['Dashboard', 'Open support dashboard'],
            'dashboard.shopify' => ['Dashboard', 'Open Shopify orders dashboard'],
            'dashboard.shiprocket' => ['Dashboard', 'Open Shiprocket dashboard'],
            'dashboard.inventory' => ['Dashboard', 'Open inventory dashboard'],
            'orders.view' => ['Orders', 'View orders'],
            'orders.verify' => ['Orders', 'Verify orders'],
            'orders.assign' => ['Orders', 'Assign orders to staff'],
            'orders.edit' => ['Orders', 'Edit orders', 'edit'],
            'orders.delete' => ['Orders', 'Delete orders', 'delete'],
            'shipments.view' => ['Shipments', 'View shipments'],
            'shipments.manage' => ['Shipments', 'Manage Shiprocket shipments'],
            'inventory.current_stock' => ['Inventory', 'View current stock'],
            'inventory.warehouses' => ['Inventory', 'View warehouses'],
            'inventory.stock_ledger' => ['Inventory', 'View stock activity'],
            'inventory.stock_audit' => ['Inventory', 'Create and complete stock audits'],
            'inventory.manage' => ['Inventory', 'Bootstrap CRM stock and sync warehouses'],
            'customers.view' => ['Customers', 'View customers'],
            'products.view' => ['Products', 'View product catalog'],
            'products.create' => ['Products', 'Create products'],
            'products.edit' => ['Products', 'Edit products'],
            'products.sync' => ['Products', 'Sync products with Shopify'],
            'masters.vendor' => ['Masters', 'Manage vendors'],
            'masters.vendor.create' => ['Masters', 'Create vendors', 'create'],
            'masters.vendor.edit' => ['Masters', 'Edit vendors', 'edit'],
            'masters.vendor.delete' => ['Masters', 'Delete vendors', 'delete'],
            'masters.warehouse' => ['Masters', 'Manage warehouses'],
            'masters.warehouse.create' => ['Masters', 'Create warehouses', 'create'],
            'masters.warehouse.edit' => ['Masters', 'Edit warehouses', 'edit'],
            'masters.warehouse.delete' => ['Masters', 'Delete warehouses', 'delete'],
            'masters.company_settings' => ['Masters', 'Manage company settings'],
            'inventory.po.generate' => ['Purchase', 'Create purchase orders'],
            'inventory.po.pending' => ['Purchase', 'View pending purchase orders'],
            'inventory.po.approve' => ['Purchase', 'Approve pending purchase orders', 'approve'],
            'inventory.po.cancel' => ['Purchase', 'Cancel pending purchase orders', 'delete'],
            'inventory.po.generated' => ['Purchase', 'View approved purchase orders in progress'],
            'inventory.po.partial' => ['Purchase', 'View partially received purchase orders'],
            'inventory.po.complete' => ['Purchase', 'View fully received purchase orders'],
            'inventory.po.purchases' => ['Purchase', 'View the full purchase register'],
            'inventory.po.mrn' => ['Purchase', 'View material receipt notes (MRN)'],
            'inventory.po.mrn.create' => ['Purchase', 'Record material receipt notes (MRN)', 'create'],
            'inventory.po.mrn_product_wise' => ['Purchase', 'View product-wise MRN report'],
            'inventory.purchase_return.add' => ['Purchase', 'Record purchase returns'],
            'inventory.purchase_return.challan' => ['Purchase', 'View purchase return challans'],
            'ivr.agents.manage' => ['Calling', 'Manage IVR agents'],
            'team.view' => ['Team', 'View sales team'],
            'notifications.view' => ['Notifications', 'View notification logs'],
            'settings.integrations' => ['Settings', 'Manage integration settings'],
            'settings.integrations.view' => ['Settings', 'View integration settings'],
            'settings.integrations.manage' => ['Settings', 'Manage integration settings'],
            'reports.view' => ['Reports', 'View reports'],
            'logs.view' => ['Logs', 'View system logs'],
            'payments.view' => ['Payments', 'View payments'],
            'payments.refund' => ['Payments', 'Issue PayU refunds from CRM'],
            'packing.view' => ['Packing', 'View packing module'],
            'roles.view' => ['Roles', 'View roles'],
            'roles.create' => ['Roles', 'Create roles'],
            'roles.edit' => ['Roles', 'Edit roles'],
            'roles.delete' => ['Roles', 'Delete roles'],
            'roles.clone' => ['Roles', 'Clone roles'],
            'permissions.view' => ['Permissions', 'View permissions'],
            'permissions.create' => ['Permissions', 'Create permissions'],
            'permissions.edit' => ['Permissions', 'Edit permissions'],
            'permissions.assign' => ['Permissions', 'Assign permissions to roles'],
            'users.view' => ['Users', 'View users'],
            'users.create' => ['Users', 'Create users'],
            'users.edit' => ['Users', 'Edit user profiles'],
            'users.deactivate' => ['Users', 'Activate or deactivate users'],
            'users.delete' => ['Users', 'Delete or restore users'],
            'users.permissions' => ['Users', 'Manage user role and permission overrides'],
            'leads.view' => ['Leads', 'View leads'],
            'leads.create' => ['Leads', 'Create leads'],
            'leads.edit' => ['Leads', 'Edit leads'],
            'leads.assign' => ['Leads', 'Assign leads'],
            'leads.convert' => ['Leads', 'Convert leads'],
            'leads.cancel' => ['Leads', 'Cancel leads'],
            'leads.ivr.view' => ['Leads', 'View IVR leads'],
            'leads.shopify.view' => ['Leads', 'View Shopify leads'],
            'leads.followups.manage' => ['Leads', 'Manage follow-ups'],
            'masters.lead_statuses' => ['Masters', 'Manage lead statuses'],
            'employee.attendance' => ['Employee', 'Punch attendance and view own attendance history'],
            'support.view' => ['Support', 'View support tickets'],
            'support.create' => ['Support', 'Create support tickets'],
            'support.edit' => ['Support', 'Edit support tickets'],
            'support.assign' => ['Support', 'Assign support tickets'],
            'support.resolve' => ['Support', 'Resolve or close support tickets'],
            'support.staff.manage' => ['Support', 'Manage support staff and IVR numbers'],
            'support.staff.view' => ['Support', 'View support staff and IVR numbers', 'view'],
        ];

        $adminRoles = collect([
            Role::firstOrCreate(['name' => 'admin'], ['label' => 'Administrator']),
            Role::firstOrCreate(['name' => 'superadmin'], ['label' => 'Super Administrator']),
        ]);
        $orderStaffRole = Role::firstOrCreate(['name' => 'order_staff'], ['label' => 'Order Staff']);
        $supportStaffRole = Role::firstOrCreate(['name' => 'support_staff'], ['label' => 'Support Staff']);

        foreach ($permissions as $name => $definition) {
            [$module, $label] = $definition;
            $action = $definition[2] ?? 'view';

            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['module' => $module, 'label' => $label, 'action' => $action]
            );

            $adminRoles->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        }

        Permission::query()
            ->whereIn('name', ['dashboard.view', 'orders.view', 'orders.verify', 'leads.view', 'leads.ivr.view', 'leads.followups.manage', 'shipments.view', 'shipments.manage'])
            ->pluck('id')
            ->whenNotEmpty(fn ($permissionIds) => $orderStaffRole->permissions()->syncWithoutDetaching($permissionIds->all()));

        Permission::query()
            ->whereIn('name', ['dashboard.support', 'support.view', 'support.create', 'support.edit', 'support.resolve'])
            ->pluck('id')
            ->whenNotEmpty(fn ($permissionIds) => $supportStaffRole->permissions()->syncWithoutDetaching($permissionIds->all()));

        if (Schema::hasTable('support_staff')) {
            SupportStaff::query()
                ->pluck('user_id')
                ->whenNotEmpty(fn ($userIds) => $supportStaffRole->users()->syncWithoutDetaching($userIds->all()));
        }

        // Attendance punching applies to every employee regardless of function, so grant it
        // to every role that already exists rather than only the admin/order-staff roles above.
        Permission::query()
            ->where('name', 'employee.attendance')
            ->pluck('id')
            ->whenNotEmpty(function ($permissionIds): void {
                Role::all()->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching($permissionIds->all()));
            });

        // Newly split/added permissions must be backfilled onto roles that already had the
        // capability implicitly (via a related permission) so nobody regresses on upgrade.
        $this->grantToRolesHoldingAnyOf(['orders.view', 'leads.view'], 'customers.view');
        $this->grantToRolesHoldingAnyOf(['orders.view', 'settings.integrations'], 'products.view');
        $this->grantToRolesHoldingAnyOf(['settings.integrations'], 'settings.integrations.view');
        $this->grantToRolesHoldingAnyOf(['settings.integrations'], 'settings.integrations.manage');
        $this->grantToRolesHoldingAnyOf(['leads.ivr.view', 'leads.view'], 'dashboard.ivr');
        $this->grantToRolesHoldingAnyOf(['dashboard.view', 'support.view'], 'dashboard.support');
        $this->grantToRolesHoldingAnyOf(['dashboard.view', 'orders.view'], 'dashboard.shopify');
        $this->grantToRolesHoldingAnyOf(['dashboard.view', 'shipments.view'], 'dashboard.shiprocket');
        $this->grantToRolesHoldingAnyOf(['dashboard.view', 'inventory.current_stock', 'inventory.stock_ledger', 'inventory.stock_audit', 'orders.view'], 'dashboard.inventory');
        $this->grantToRolesHoldingAnyOf(['inventory.current_stock', 'inventory.stock_ledger', 'inventory.manage'], 'inventory.stock_audit');
        $this->grantToRolesHoldingAnyOf(['orders.verify'], 'orders.edit');
        $this->grantToRolesHoldingAnyOf(['orders.verify'], 'orders.delete');
        $this->grantToRolesHoldingAnyOf(['masters.vendor'], 'masters.vendor.create');
        $this->grantToRolesHoldingAnyOf(['masters.vendor'], 'masters.vendor.edit');
        $this->grantToRolesHoldingAnyOf(['masters.vendor'], 'masters.vendor.delete');
        $this->grantToRolesHoldingAnyOf(['masters.warehouse'], 'masters.warehouse.create');
        $this->grantToRolesHoldingAnyOf(['masters.warehouse'], 'masters.warehouse.edit');
        $this->grantToRolesHoldingAnyOf(['masters.warehouse'], 'masters.warehouse.delete');
        $this->grantToRolesHoldingAnyOf(['inventory.po.pending'], 'inventory.po.approve');
        $this->grantToRolesHoldingAnyOf(['inventory.po.pending'], 'inventory.po.cancel');
        $this->grantToRolesHoldingAnyOf(['inventory.po.mrn'], 'inventory.po.mrn.create');
        $this->grantToRolesHoldingAnyOf(['support.staff.manage'], 'support.staff.view');
        $this->removeFromRole('support_staff', 'dashboard.ivr');
        $this->removeFromRole('order_staff', 'dashboard.ivr');

        foreach ([
            ['whatsapp', 'order_created', 'Order Created', 'Thank you for your order {{ order_number }}. Our team will verify it shortly.'],
            ['whatsapp', 'awb_assigned', 'Order Shipped', 'Your order {{ order_number }} has shipped via {{ courier }}. AWB: {{ awb }}.'],
            ['sms', 'out_for_delivery', 'Out For Delivery', 'Your Hitayu order {{ order_number }} is out for delivery.'],
            ['sms', 'delivered', 'Delivered', 'Your Hitayu order {{ order_number }} was delivered. Thank you.'],
        ] as [$channel, $event, $name, $body]) {
            NotificationTemplate::firstOrCreate(
                ['channel' => $channel, 'event' => $event],
                ['name' => $name, 'body' => $body, 'is_active' => true]
            );
        }
    }

    /**
     * Grant $targetPermissionName to every role that currently holds at least one of
     * $sourcePermissionNames, so a newly-split permission doesn't lock anyone out.
     *
     * @param  list<string>  $sourcePermissionNames
     */
    private function grantToRolesHoldingAnyOf(array $sourcePermissionNames, string $targetPermissionName): void
    {
        $target = Permission::query()->where('name', $targetPermissionName)->first();

        if (! $target) {
            return;
        }

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->whereIn('name', $sourcePermissionNames))
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$target->id]));
    }

    private function removeFromRole(string $roleName, string $permissionName): void
    {
        $role = Role::query()->where('name', $roleName)->first();
        $permissionId = Permission::query()->where('name', $permissionName)->value('id');

        if (! $role || ! $permissionId) {
            return;
        }

        $role->permissions()->detach($permissionId);
    }
}
