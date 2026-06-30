<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class CrmPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view' => ['Dashboard', 'View CRM dashboard'],
            'orders.view' => ['Orders', 'View orders'],
            'orders.verify' => ['Orders', 'Verify orders'],
            'shipments.view' => ['Shipments', 'View shipments'],
            'shipments.manage' => ['Shipments', 'Manage Shiprocket shipments'],
            'notifications.view' => ['Notifications', 'View notification logs'],
            'settings.integrations' => ['Settings', 'Manage integration settings'],
            'roles.view' => ['Roles', 'View roles'],
            'roles.create' => ['Roles', 'Create roles'],
            'roles.edit' => ['Roles', 'Edit roles'],
            'permissions.view' => ['Permissions', 'View permissions'],
            'permissions.create' => ['Permissions', 'Create permissions'],
            'permissions.assign' => ['Permissions', 'Assign permissions to roles'],
            'users.create' => ['Users', 'Create users'],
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
        ];

        $adminRoles = collect([
            Role::firstOrCreate(['name' => 'admin'], ['label' => 'Administrator']),
            Role::firstOrCreate(['name' => 'superadmin'], ['label' => 'Super Administrator']),
        ]);
        $orderStaffRole = Role::firstOrCreate(['name' => 'order_staff'], ['label' => 'Order Staff']);
        $ivrStaffRole = Role::firstOrCreate(['name' => 'ivr_staff'], ['label' => 'IVR Staff']);

        foreach ($permissions as $name => [$module, $label]) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['module' => $module, 'label' => $label]
            );

            $adminRoles->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        }

        Permission::query()
            ->whereIn('name', ['dashboard.view', 'orders.view', 'leads.view', 'leads.ivr.view', 'leads.followups.manage'])
            ->pluck('id')
            ->whenNotEmpty(function ($permissionIds) use ($orderStaffRole, $ivrStaffRole): void {
                $orderStaffRole->permissions()->syncWithoutDetaching($permissionIds->all());
                $ivrStaffRole->permissions()->syncWithoutDetaching($permissionIds->all());
            });

        foreach ([
            ['whatsapp', 'order_created', 'Order Created', 'Thank you for your order {{ order_number }}. Our team will verify it shortly.'],
            ['whatsapp', 'awb_assigned', 'Order Shipped', 'Your order {{ order_number }} has shipped via {{ courier }}. AWB: {{ awb }}.'],
            ['sms', 'out_for_delivery', 'Out For Delivery', 'Your Hitayu order {{ order_number }} is out for delivery.'],
            ['sms', 'delivered', 'Delivered', 'Your Hitayu order {{ order_number }} was delivered. Thank you.'],
            ['whatsapp', 'payment_due_tomorrow', 'Payment Due Tomorrow', 'Payment of {{ amount }} for order {{ order_number }} is due tomorrow. Pay here: {{ payment_url }}'],
            ['sms', 'payment_due_tomorrow', 'Payment Due Tomorrow', 'Hitayu payment reminder: {{ amount }} for {{ order_number }} is due tomorrow. {{ payment_url }}'],
            ['email', 'payment_due_tomorrow', 'Payment Due Tomorrow', 'Your payment for order {{ order_number }} is due tomorrow. Amount: {{ amount }}. Link: {{ payment_url }}'],
            ['whatsapp', 'payment_due_today', 'Payment Due Today', 'Payment of {{ amount }} for order {{ order_number }} is due today. Pay here: {{ payment_url }}'],
            ['sms', 'payment_due_today', 'Payment Due Today', 'Hitayu payment reminder: {{ amount }} for {{ order_number }} is due today. {{ payment_url }}'],
            ['email', 'payment_due_today', 'Payment Due Today', 'Your payment for order {{ order_number }} is due today. Amount: {{ amount }}. Link: {{ payment_url }}'],
            ['whatsapp', 'payment_overdue_3_days', 'Payment 3 Days Overdue', 'Payment of {{ amount }} for order {{ order_number }} is overdue. Pay here: {{ payment_url }}'],
            ['sms', 'payment_overdue_3_days', 'Payment 3 Days Overdue', 'Hitayu overdue payment: {{ amount }} for {{ order_number }}. {{ payment_url }}'],
            ['email', 'payment_overdue_3_days', 'Payment 3 Days Overdue', 'Your payment for order {{ order_number }} is overdue. Amount: {{ amount }}. Link: {{ payment_url }}'],
            ['whatsapp', 'payment_overdue_7_days', 'Payment 7 Days Overdue', 'Payment of {{ amount }} for order {{ order_number }} is 7 days overdue. Pay here: {{ payment_url }}'],
            ['sms', 'payment_overdue_7_days', 'Payment 7 Days Overdue', 'Hitayu overdue payment: {{ amount }} for {{ order_number }}. {{ payment_url }}'],
            ['email', 'payment_overdue_7_days', 'Payment 7 Days Overdue', 'Your payment for order {{ order_number }} is 7 days overdue. Amount: {{ amount }}. Link: {{ payment_url }}'],
        ] as [$channel, $event, $name, $body]) {
            NotificationTemplate::firstOrCreate(
                ['channel' => $channel, 'event' => $event],
                ['name' => $name, 'body' => $body, 'is_active' => true]
            );
        }
    }
}
