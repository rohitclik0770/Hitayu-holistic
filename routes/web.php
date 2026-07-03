<?php

use App\Http\Controllers\Admin\ChannelDashboardController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\ErpModuleController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\IvrCallingController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadStatusMasterController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductMasterController;
use App\Http\Controllers\Admin\RbacController;
use App\Http\Controllers\Admin\SalesTeamController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShiprocketOrderController;
use App\Http\Controllers\Admin\UserPreferenceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CashfreeCheckoutController;
use App\Http\Controllers\IvrWebhookController;
use App\Http\Controllers\PayUCheckoutController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/', [LoginController::class, 'show'])->name('login');
    Route::get('/login', [LoginController::class, 'show']);
    Route::post('/login', [LoginController::class, 'authenticate'])->name('login.store');
});
Route::match(['get', 'post'], '/webhook', IvrWebhookController::class)->name('ivr.public-webhook');
Route::get('/payu/checkout/{order}', [PayUCheckoutController::class, 'checkout'])->name('payu.checkout');
Route::post('/payu/response', [PayUCheckoutController::class, 'response'])->name('payu.response');
Route::get('/cashfree/checkout/{order}', [CashfreeCheckoutController::class, 'checkout'])->name('cashfree.checkout');
Route::get('/cashfree/return/{order}', [CashfreeCheckoutController::class, 'returned'])->name('cashfree.return');

Route::middleware(['auth', 'record.activity'])->group(function (): void {
    Route::get('/ivr-dashboard', [ChannelDashboardController::class, 'ivr'])->name('ivr.dashboard');
    Route::get('/shopify-dashboard', [ChannelDashboardController::class, 'shopify'])->name('shopify.dashboard');
    Route::put('/user-active-section', [UserPreferenceController::class, 'updateActiveSection'])
        ->name('user.active-section');

    Route::prefix('admin')->name('erp.')->group(function (): void {
        Route::get('/dashboard', [ErpModuleController::class, 'dashboard'])->name('dashboard');
        Route::get('/orders/{segment}', [ErpModuleController::class, 'orders'])->name('orders.segment');
        Route::get('/calling', [IvrCallingController::class, 'index'])->name('calling');
        Route::get('/packing', [ErpModuleController::class, 'packing'])->name('packing');
        Route::get('/shiprocket/{segment}', [ShiprocketOrderController::class, 'index'])->name('shiprocket.segment');
        Route::post('/shiprocket/sync/all', [ShiprocketOrderController::class, 'syncAll'])->name('shiprocket.sync-all');
        Route::post('/shiprocket/sync/{shipment}', [ShiprocketOrderController::class, 'syncShipment'])->name('shiprocket.sync-shipment');
        Route::get('/inventory/{segment?}', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/sync-stock', [InventoryController::class, 'syncStock'])->name('inventory.sync-stock');
        Route::post('/inventory/sync-warehouses', [InventoryController::class, 'syncWarehouses'])->name('inventory.sync-warehouses');
        Route::post('/inventory/warehouses', [InventoryController::class, 'storeWarehouse'])->name('inventory.warehouses.store');
        Route::post('/inventory/stock-adjustments', [InventoryController::class, 'storeStockAdjustment'])->name('inventory.stock-adjustments.store');
        Route::post('/inventory/defective-stock', [InventoryController::class, 'storeDefectiveStock'])->name('inventory.defective-stock.store');
        Route::post('/inventory/transfers', [InventoryController::class, 'storeTransfer'])->name('inventory.transfers.store');
        Route::post('/inventory/vendors', [InventoryController::class, 'storeVendor'])->name('inventory.vendors.store');
        Route::put('/inventory/vendors/{vendor}/products', [InventoryController::class, 'assignVendorProducts'])->name('inventory.vendors.products');
        Route::get('/inventory/vendors/{vendor}/products', [InventoryController::class, 'vendorProducts'])->name('inventory.vendors.products.index');
        Route::post('/inventory/purchase-orders', [InventoryController::class, 'storePurchaseOrder'])->name('inventory.purchase-orders.store');
        Route::post('/inventory/purchase-orders/{purchaseOrder}/generate', [InventoryController::class, 'generatePurchaseOrder'])->name('inventory.purchase-orders.generate');
        Route::post('/inventory/purchase-orders/{purchaseOrder}/receive', [InventoryController::class, 'receivePurchaseOrder'])->name('inventory.purchase-orders.receive');
        Route::get('/payments', [ErpModuleController::class, 'payments'])->name('payments');
        Route::get('/customers', CustomerController::class)->name('customers');
        Route::get('/products', ProductMasterController::class)->name('products');
        Route::get('/team', [ErpModuleController::class, 'team'])->name('team');
        Route::get('/permissions', [ErpModuleController::class, 'permissions'])->name('permissions');
        Route::get('/rbac', [RbacController::class, 'index'])->middleware('permission:roles.view,permissions.view')->name('rbac.index');
        Route::post('/rbac/roles', [RbacController::class, 'storeRole'])->middleware('permission:roles.create')->name('rbac.roles.store');
        Route::put('/rbac/roles/{role}', [RbacController::class, 'updateRole'])->middleware('permission:roles.edit')->name('rbac.roles.update');
        Route::put('/rbac/roles/{role}/permissions', [RbacController::class, 'syncRolePermissions'])->middleware('permission:permissions.assign')->name('rbac.roles.permissions');
        Route::post('/rbac/permissions', [RbacController::class, 'storePermission'])->middleware('permission:permissions.create')->name('rbac.permissions.store');
        Route::post('/rbac/users', [RbacController::class, 'storeUser'])->middleware('permission:users.create')->name('rbac.users.store');
        Route::put('/rbac/users/{user}/access', [RbacController::class, 'syncUserAccess'])->middleware('permission:users.permissions')->name('rbac.users.access');
        Route::get('/reports', [ErpModuleController::class, 'reports'])->name('reports');
        Route::get('/settings', [ErpModuleController::class, 'settings'])->name('settings');
        Route::get('/logs', [ErpModuleController::class, 'logs'])->name('logs');
    });
    Route::get('/ecommerce.calling-queue', [IvrCallingController::class, 'index'])->name('ecommerce.calling-queue');
    Route::get('/ecommerce.create-order-pay-now', [IvrCallingController::class, 'index'])->defaults('action', 'pay_now')->name('ecommerce.create-order-pay-now');
    Route::get('/ecommerce.create-order-pay-later', [IvrCallingController::class, 'index'])->defaults('action', 'pay_later')->name('ecommerce.create-order-pay-later');
    Route::get('/ecommerce.follow-up-reminder', [IvrCallingController::class, 'index'])->defaults('action', 'follow_up')->name('ecommerce.follow-up-reminder');
    Route::get('/ecommerce.cancel-with-remarks', [IvrCallingController::class, 'index'])->defaults('action', 'cancel')->name('ecommerce.cancel-with-remarks');
    Route::post('/ivr/agents', [IvrCallingController::class, 'storeAgent'])->name('ivr.agents.store');
    Route::post('/ivr/availability', [IvrCallingController::class, 'toggleAvailability'])->name('ivr.availability');
    Route::post('/ivr/calls/{ivrCall}/actions', [IvrCallingController::class, 'recordAction'])->name('ivr.calls.actions.store');
    Route::get('/leads', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('leads.index');
    Route::get('/leads/segment/{segment}', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('leads.segment');
    Route::post('/leads', [LeadController::class, 'store'])->middleware('permission:leads.create')->name('leads.store');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->middleware('permission:leads.view')->name('leads.show');
    Route::post('/leads/{lead}/action', [LeadController::class, 'action'])->middleware('permission:leads.view')->name('leads.action');
    Route::get('/masters/lead-statuses', [LeadStatusMasterController::class, 'index'])->middleware('permission:masters.lead_statuses')->name('masters.lead-statuses.index');
    Route::post('/masters/lead-statuses', [LeadStatusMasterController::class, 'store'])->middleware('permission:masters.lead_statuses')->name('masters.lead-statuses.store');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders');
    Route::get('/sales/confirmed-orders', [OrderController::class, 'segment'])->defaults('segment', 'confirmed-orders')->name('sales.confirmed-orders');
    Route::get('/sales/abandoned-orders', [OrderController::class, 'segment'])->defaults('segment', 'abandoned-orders')->name('sales.abandoned-orders');
    Route::get('/sales/customer-rejected', [OrderController::class, 'segment'])->defaults('segment', 'customer-rejected')->name('sales.customer-rejected');
    Route::get('/sales/cancelled-with-remarks', [OrderController::class, 'segment'])->defaults('segment', 'cancelled-with-remarks')->name('sales.cancelled-with-remarks');
    Route::post('/orders/{order}/convert', [OrderController::class, 'convert'])->name('orders.convert');
    Route::post('/orders/{order}/pay-now', [OrderController::class, 'payNow'])->name('orders.pay-now');
    Route::post('/orders/{order}/pay-later', [OrderController::class, 'payLater'])->name('orders.pay-later');
    Route::post('/orders/{order}/pay-partial', [OrderController::class, 'payPartial'])->name('orders.pay-partial');
    Route::post('/orders/{order}/reject', [OrderController::class, 'reject'])->name('orders.reject');
    Route::post('/orders/{order}/call-customer', [OrderController::class, 'callCustomer'])->name('orders.call-customer');
    Route::post('/orders/{order}/assign', [OrderController::class, 'assign'])->name('orders.assign');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/customers', CustomerController::class)->name('customers');
    Route::get('/shipments/{shipment}', [ShipmentController::class, 'show'])->name('shipments.show');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/products', ProductMasterController::class)->name('products');
    Route::post('/products', [ProductMasterController::class, 'store'])->name('products.store');
    Route::post('/products/sync-shopify', [ProductMasterController::class, 'syncShopify'])->name('products.sync-shopify');
    Route::get('/settings/integrations', [SettingsController::class, 'integrations'])->name('settings.integrations');
    Route::post('/settings/integrations', [SettingsController::class, 'storeIntegrationSetting'])->name('settings.integrations.store');
    Route::post('/settings/integrations/toggle', [SettingsController::class, 'updateIntegrationToggle'])->name('settings.integrations.toggle');
    Route::get('/sales/team/{user}', [SalesTeamController::class, 'show'])->name('sales.team.show');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::redirect('/inventory-dashboard', '/admin/inventory/dashboard')->name('inventory-dashboard');
    Route::view('/service-dashboard', 'crm.placeholder', ['title' => 'Service Dashboard'])->name('service-dashboard');

    $placeholderRoutes = [
        'attendance.punch', 'coordinator', 'vp', 'saleManager', 'staff', 'designations', 'settings',
        'officeTeams', 'clients', 'dealer-category', 'dealers', 'partner-types', 'business-category', 'department',
        'property-stage', 'source', 'property-category', 'property-sub-category', 'leadStatus', 'vendor',
        'amc-package', 'type-of-service', 'service-checklist', 'vehicle-master', 'product-category',
        'product-sub-category', 'product-uom', 'bom-products', 'generate-po', 'inward-stock',
        'inward-report', 'leads-by-status', 'quotes', 'view-quotes', 'view-requested-pi', 'view-generated-pi',
        'createOrder', 'sale-return', 'service-requests', 'service-add', 'complaints', 'expense',
        'current-stock', 'defective-stock', 'inventory-transfer', 'inventory-challans', 'attendance', 'attendance.map',
        'warehouse', 'service-category',
        'integrations.shopify', 'integrations.payment-gateway',
    ];

    foreach ($placeholderRoutes as $name) {
        Route::view('/'.$name, 'crm.placeholder', ['title' => str($name)->replace(['-', '.'], ' ')->title()->toString()])->name($name);
    }
});
