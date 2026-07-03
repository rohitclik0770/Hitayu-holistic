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
            'inventory.current_stock' => ['Inventory', 'View current stock'],
            'inventory.warehouses' => ['Inventory', 'View warehouses'],
            'inventory.stock_ledger' => ['Inventory', 'View stock activity'],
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
            'products.view' => ['Products', 'View products menu'],
            'customers.view' => ['Customers', 'View customers menu'],
            'profile.view' => ['Profile', 'View profile menu'],
            'navigation.top.ivr' => ['Navigation', 'Top button: IVR Calling'],
            'navigation.top.orders' => ['Navigation', 'Top button: Shopify Orders'],
            'navigation.top.shiprocket' => ['Navigation', 'Top button: Shiprocket'],
            'navigation.top.inventory' => ['Navigation', 'Top button: Inventory'],
            'navigation.top.attendance' => ['Navigation', 'Top button: Attendance punch'],
            'navigation.top.masters' => ['Navigation', 'Top button: Masters dropdown'],
            'navigation.top.erp_links' => ['Navigation', 'Top button: ERP Links dropdown'],
            'navigation.top.fullscreen' => ['Navigation', 'Top button: Fullscreen'],
            'navigation.top.settings' => ['Navigation', 'Top button: Settings'],
            'navigation.profile.menu' => ['Navigation', 'Top profile dropdown'],
            'navigation.profile.settings' => ['Navigation', 'Profile dropdown: Settings'],
            'navigation.mobile.profile' => ['Navigation', 'Mobile menu: Profile'],
            'navigation.mobile.settings' => ['Navigation', 'Mobile menu: Settings'],
            'navigation.sidebar.section.all' => ['Navigation', 'Sidebar section: All'],
            'navigation.sidebar.section.ivr' => ['Navigation', 'Sidebar section: IVR Calling'],
            'navigation.sidebar.section.orders' => ['Navigation', 'Sidebar section: Shopify Orders'],
            'navigation.sidebar.section.shiprocket' => ['Navigation', 'Sidebar section: Shiprocket'],
            'navigation.sidebar.section.inventory' => ['Navigation', 'Sidebar section: Inventory'],
            'navigation.sidebar.dashboard' => ['Navigation', 'Sidebar item: Dashboard'],
            'navigation.sidebar.sales_panel' => ['Navigation', 'Sidebar group: Sales Panel'],
            'navigation.sidebar.leads.new' => ['Navigation', 'Sidebar item: New Leads'],
            'navigation.sidebar.leads.assigned' => ['Navigation', 'Sidebar item: Assigned Leads'],
            'navigation.sidebar.leads.followups' => ['Navigation', 'Sidebar item: Lead Follow-ups'],
            'navigation.sidebar.leads.payment_pending' => ['Navigation', 'Sidebar item: Payment Pending Leads'],
            'navigation.sidebar.leads.ivr' => ['Navigation', 'Sidebar item: IVR Leads'],
            'navigation.sidebar.leads.shopify' => ['Navigation', 'Sidebar item: Shopify Leads'],
            'navigation.sidebar.leads.converted' => ['Navigation', 'Sidebar item: Converted Leads'],
            'navigation.sidebar.leads.rejected_cancelled' => ['Navigation', 'Sidebar item: Rejected / Cancelled Leads'],
            'navigation.sidebar.leads.all' => ['Navigation', 'Sidebar item: All Leads'],
            'navigation.sidebar.order_staff' => ['Navigation', 'Sidebar group: Order Staff'],
            'navigation.sidebar.order_staff.assigned' => ['Navigation', 'Sidebar item: Assigned Orders Dashboard'],
            'navigation.sidebar.order_staff.converted' => ['Navigation', 'Sidebar item: Converted Orders'],
            'navigation.sidebar.order_staff.payment_pending' => ['Navigation', 'Sidebar item: Payment Pending Orders'],
            'navigation.sidebar.order_staff.followup_queue' => ['Navigation', 'Sidebar item: Follow-up Queue'],
            'navigation.sidebar.ivr_calling' => ['Navigation', 'Sidebar group: IVR Calling'],
            'navigation.sidebar.ivr_calling.queue' => ['Navigation', 'Sidebar item: Calling Queue'],
            'navigation.sidebar.orders' => ['Navigation', 'Sidebar group: Orders'],
            'navigation.sidebar.orders.confirmed' => ['Navigation', 'Sidebar item: Confirmed Orders'],
            'navigation.sidebar.orders.abandoned' => ['Navigation', 'Sidebar item: Abandoned & COD Orders'],
            'navigation.sidebar.orders.rejected' => ['Navigation', 'Sidebar item: Rejected By Customer'],
            'navigation.sidebar.orders.cancelled' => ['Navigation', 'Sidebar item: Cancelled With Remarks'],
            'navigation.sidebar.shiprocket' => ['Navigation', 'Sidebar group: Shiprocket'],
            'navigation.sidebar.shiprocket.orders' => ['Navigation', 'Sidebar item: Shiprocket Orders'],
            'navigation.sidebar.inventory' => ['Navigation', 'Sidebar group: Inventory'],
            'navigation.sidebar.inventory.current_stock' => ['Navigation', 'Sidebar item: Current Stock'],
            'navigation.sidebar.inventory.warehouses' => ['Navigation', 'Sidebar item: Warehouses'],
            'navigation.sidebar.inventory.stock_activity' => ['Navigation', 'Sidebar item: Stock Activity'],
            'navigation.sidebar.integrations' => ['Navigation', 'Sidebar group: Hitayu ERP Links'],
            'navigation.sidebar.integrations.shopify' => ['Navigation', 'Sidebar item: Shopify Integration'],
            'navigation.sidebar.integrations.payment_gateway' => ['Navigation', 'Sidebar item: Payment Gateway Integration'],
            'navigation.sidebar.integrations.notifications' => ['Navigation', 'Sidebar item: Notifications'],
            'navigation.sidebar.integrations.settings' => ['Navigation', 'Sidebar item: Integration Settings'],
            'navigation.sidebar.logout' => ['Navigation', 'Sidebar item: Logout'],
            'navigation.shortcut.dashboard' => ['Navigation', 'Sidebar shortcut: Dashboard'],
            'navigation.shortcut.chat' => ['Navigation', 'Sidebar shortcut: Chat'],
            'navigation.shortcut.email' => ['Navigation', 'Sidebar shortcut: Email'],
            'navigation.shortcut.activities' => ['Navigation', 'Sidebar shortcut: Activities'],
            'navigation.shortcut.settings' => ['Navigation', 'Sidebar shortcut: Settings'],
            'navigation.masters.lead_status' => ['Navigation', 'Masters menu item: Lead Status'],
            'navigation.masters.products' => ['Navigation', 'Masters menu item: Products'],
            'navigation.masters.user_management' => ['Navigation', 'Masters menu item: User Management'],
            'navigation.masters.customers' => ['Navigation', 'Masters menu item: Customers'],
            'navigation.masters.integration_settings' => ['Navigation', 'Masters menu item: Integration Settings'],
            'navigation.erp_links.shopify' => ['Navigation', 'ERP Links item: Shopify'],
            'navigation.erp_links.payment_gateway' => ['Navigation', 'ERP Links item: Payment Gateway'],
            'navigation.erp_links.settings' => ['Navigation', 'ERP Links item: Settings'],
            'navigation.erp_links.notifications' => ['Navigation', 'ERP Links item: Notifications'],
        ];

        $adminRoles = collect([
            Role::firstOrCreate(['name' => 'admin'], ['label' => 'Administrator']),
            Role::firstOrCreate(['name' => 'superadmin'], ['label' => 'Super Administrator']),
        ]);
        $orderStaffRole = Role::firstOrCreate(['name' => 'order_staff'], ['label' => 'Order Staff']);

        foreach ($permissions as $name => [$module, $label]) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['module' => $module, 'label' => $label]
            );

            $adminRoles->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
        }

        Permission::query()
            ->whereIn('name', [
                'dashboard.view',
                'orders.view',
                'leads.view',
                'leads.ivr.view',
                'leads.followups.manage',
                'navigation.top.ivr',
                'navigation.top.orders',
                'navigation.sidebar.section.ivr',
                'navigation.sidebar.section.orders',
                'navigation.sidebar.dashboard',
                'navigation.sidebar.sales_panel',
                'navigation.sidebar.leads.new',
                'navigation.sidebar.leads.assigned',
                'navigation.sidebar.leads.followups',
                'navigation.sidebar.leads.ivr',
                'navigation.sidebar.leads.all',
                'navigation.sidebar.order_staff',
                'navigation.sidebar.order_staff.assigned',
                'navigation.sidebar.order_staff.converted',
                'navigation.sidebar.order_staff.payment_pending',
                'navigation.sidebar.order_staff.followup_queue',
                'navigation.sidebar.ivr_calling',
                'navigation.sidebar.ivr_calling.queue',
                'navigation.sidebar.logout',
                'navigation.profile.menu',
                'profile.view',
            ])
            ->pluck('id')
            ->whenNotEmpty(fn ($permissionIds) => $orderStaffRole->permissions()->syncWithoutDetaching($permissionIds->all()));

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
}
