<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\ChannelDashboardController;
use App\Http\Controllers\Admin\CompanySettingsController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DeviceTokenController;
use App\Http\Controllers\Admin\ErpModuleController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\IvrCallingController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadStatusMasterController;
use App\Http\Controllers\Admin\MrnController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductMasterController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Admin\PurchaseReturnController;
use App\Http\Controllers\Admin\RbacController;
use App\Http\Controllers\Admin\SalesTeamController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShiprocketOrderController;
use App\Http\Controllers\Admin\StaffNotificationController;
use App\Http\Controllers\Admin\SupportStaffController;
use App\Http\Controllers\Admin\SupportTicketController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\UserPreferenceController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\WarehouseController;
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
    Route::get('/ivr-dashboard', [ChannelDashboardController::class, 'ivr'])->middleware('permission:dashboard.ivr')->name('ivr.dashboard');
    Route::get('/shopify-dashboard', [ChannelDashboardController::class, 'shopify'])->middleware('permission:dashboard.shopify')->name('shopify.dashboard');
    Route::put('/user-active-section', [UserPreferenceController::class, 'updateActiveSection'])
        ->name('user.active-section');
    Route::get('/staff-notifications/unread', [StaffNotificationController::class, 'unread'])->name('staff-notifications.unread');
    Route::post('/staff-notifications/{notification}/read', [StaffNotificationController::class, 'markRead'])->name('staff-notifications.read');
    Route::post('/staff-notifications/read-all', [StaffNotificationController::class, 'markAllRead'])->name('staff-notifications.read-all');
    Route::post('/device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');

    Route::prefix('admin')->name('erp.')->group(function (): void {
        Route::get('/dashboard', [ErpModuleController::class, 'dashboard'])->middleware('permission:dashboard.view')->name('dashboard');
        Route::get('/orders/{segment}', [ErpModuleController::class, 'orders'])->middleware('permission:orders.view')->name('orders.segment');
        Route::get('/calling', [IvrCallingController::class, 'index'])->middleware('permission:leads.ivr.view,leads.view')->name('calling');
        Route::get('/packing', [ErpModuleController::class, 'packing'])->middleware('permission:packing.view')->name('packing');
        Route::get('/shiprocket/{segment}', [ShiprocketOrderController::class, 'index'])->middleware('permission:dashboard.shiprocket,shipments.view')->name('shiprocket.segment');
        Route::post('/shiprocket/sync/all', [ShiprocketOrderController::class, 'syncAll'])->middleware('permission:shipments.manage')->name('shiprocket.sync-all');
        Route::post('/shiprocket/sync/{shipment}', [ShiprocketOrderController::class, 'syncShipment'])->middleware('permission:shipments.manage')->name('shiprocket.sync-shipment');
        Route::get('/inventory/bootstrap-crm-stock', fn () => redirect(route('erp.inventory.index', ['segment' => 'current-stock']).'#crmStockLaunch'))
            ->middleware('permission:inventory.manage,inventory.current_stock,inventory.stock_ledger')
            ->name('inventory.bootstrap-crm-stock.open');
        Route::post('/inventory/bootstrap-crm-stock', [InventoryController::class, 'bootstrapCrmStock'])->middleware('permission:inventory.manage,inventory.current_stock,inventory.stock_ledger')->name('inventory.bootstrap-crm-stock');
        Route::post('/inventory/sync-warehouses', [InventoryController::class, 'syncWarehouses'])->middleware('permission:inventory.manage,inventory.warehouses,inventory.current_stock,settings.integrations')->name('inventory.sync-warehouses');
        Route::post('/inventory/stock-audits', [InventoryController::class, 'storeStockAudit'])->middleware('permission:inventory.stock_audit,inventory.manage')->name('inventory.stock-audits.store');
        Route::put('/inventory/stock-audits/{stockAudit}', [InventoryController::class, 'updateStockAudit'])->middleware('permission:inventory.stock_audit,inventory.manage')->name('inventory.stock-audits.update');
        Route::post('/inventory/stock-audits/{stockAudit}/complete', [InventoryController::class, 'completeStockAudit'])->middleware('permission:inventory.stock_audit,inventory.manage')->name('inventory.stock-audits.complete');
        Route::get('/inventory/{segment?}', [InventoryController::class, 'index'])->middleware('permission:dashboard.inventory,inventory.current_stock,inventory.stock_ledger,inventory.stock_audit,orders.view')->name('inventory.index');
        Route::get('/payments', [ErpModuleController::class, 'payments'])->middleware('permission:payments.view')->name('payments');
        Route::get('/customers', CustomerController::class)->middleware('permission:customers.view,orders.view,leads.view')->name('customers');
        Route::get('/products', ProductMasterController::class)->middleware('permission:products.view,orders.view,settings.integrations')->name('products');
        Route::get('/vendors', VendorController::class)->middleware('permission:masters.vendor')->name('vendors.index');
        Route::post('/vendors', [VendorController::class, 'store'])->middleware('permission:masters.vendor.create')->name('vendors.store');
        Route::put('/vendors/{vendor}', [VendorController::class, 'update'])->middleware('permission:masters.vendor.edit')->name('vendors.update');
        Route::delete('/vendors/{vendor}', [VendorController::class, 'destroy'])->middleware('permission:masters.vendor.delete')->name('vendors.destroy');
        Route::get('/vendors/{vendor}/products', [VendorController::class, 'products'])->middleware('permission:masters.vendor')->name('vendors.products');
        Route::post('/vendors/{vendor}/products', [VendorController::class, 'syncProducts'])->middleware('permission:masters.vendor.edit')->name('vendors.products.sync');
        Route::get('/vendors/{vendor}/po-products', [VendorController::class, 'poProducts'])->middleware('permission:inventory.po.generate')->name('vendors.po-products');
        Route::get('/warehouses', WarehouseController::class)->middleware('permission:masters.warehouse')->name('warehouses.index');
        Route::post('/warehouses', [WarehouseController::class, 'store'])->middleware('permission:masters.warehouse.create')->name('warehouses.store');
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('permission:masters.warehouse.edit')->name('warehouses.update');
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->middleware('permission:masters.warehouse.delete')->name('warehouses.destroy');
        Route::get('/purchase-orders/{segment}', [PurchaseOrderController::class, 'index'])->middleware('permission:inventory.po.generate,inventory.po.pending,inventory.po.generated,inventory.po.partial,inventory.po.complete,inventory.po.purchases')->name('purchase-orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('permission:inventory.po.generate')->name('purchase-orders.store');
        Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:inventory.po.approve')->name('purchase-orders.approve');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:inventory.po.cancel')->name('purchase-orders.cancel');
        Route::get('/purchase-orders/detail/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->middleware('permission:inventory.po.generate,inventory.po.pending,inventory.po.generated,inventory.po.partial,inventory.po.complete,inventory.po.purchases')->name('purchase-orders.show');
        Route::get('/inward-stock', [MrnController::class, 'index'])->middleware('permission:inventory.po.mrn')->name('mrn.index');
        Route::post('/inward-stock', [MrnController::class, 'store'])->middleware('permission:inventory.po.mrn.create')->name('mrn.store');
        Route::get('/inward-stock/product-wise', [MrnController::class, 'productWise'])->middleware('permission:inventory.po.mrn_product_wise')->name('mrn.product-wise');
        Route::get('/inward-stock/vendor/{vendor}/open-purchase-orders', [MrnController::class, 'vendorOpenPurchaseOrders'])->middleware('permission:inventory.po.mrn')->name('mrn.vendor-open-purchase-orders');
        Route::get('/inward-stock/{mrn}', [MrnController::class, 'show'])->middleware('permission:inventory.po.mrn,inventory.po.mrn_product_wise')->name('mrn.show');
        Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])->middleware('permission:inventory.purchase_return.challan')->name('purchase-returns.index');
        Route::get('/purchase-returns/create', [PurchaseReturnController::class, 'create'])->middleware('permission:inventory.purchase_return.add')->name('purchase-returns.create');
        Route::post('/purchase-returns', [PurchaseReturnController::class, 'store'])->middleware('permission:inventory.purchase_return.add')->name('purchase-returns.store');
        Route::get('/purchase-returns/vendor/{vendor}/mrns', [PurchaseReturnController::class, 'vendorMrns'])->middleware('permission:inventory.purchase_return.add')->name('purchase-returns.vendor-mrns');
        Route::get('/purchase-returns/mrn/{mrn}/returnable-items', [PurchaseReturnController::class, 'mrnReturnableItems'])->middleware('permission:inventory.purchase_return.add')->name('purchase-returns.mrn-returnable-items');
        Route::get('/purchase-returns/{purchaseReturn}', [PurchaseReturnController::class, 'show'])->middleware('permission:inventory.purchase_return.challan')->name('purchase-returns.show');
        Route::get('/team', [ErpModuleController::class, 'team'])->middleware('permission:team.view')->name('team');
        Route::get('/permissions', [ErpModuleController::class, 'permissions'])->middleware('permission:roles.view,permissions.view')->name('permissions');
        Route::get('/rbac', [RbacController::class, 'index'])->middleware('permission:users.view,roles.view,permissions.view')->name('rbac.index');
        Route::post('/rbac/roles', [RbacController::class, 'storeRole'])->middleware('permission:roles.create')->name('rbac.roles.store');
        Route::put('/rbac/roles/{role}', [RbacController::class, 'updateRole'])->middleware('permission:roles.edit')->name('rbac.roles.update');
        Route::delete('/rbac/roles/{role}', [RbacController::class, 'destroyRole'])->middleware('permission:roles.delete')->name('rbac.roles.destroy');
        Route::post('/rbac/roles/{roleId}/restore', [RbacController::class, 'restoreRole'])->middleware('permission:roles.delete')->name('rbac.roles.restore');
        Route::post('/rbac/roles/{role}/clone', [RbacController::class, 'cloneRole'])->middleware('permission:roles.clone')->name('rbac.roles.clone');
        Route::put('/rbac/roles/{role}/permissions', [RbacController::class, 'syncRolePermissions'])->middleware('permission:permissions.assign')->name('rbac.roles.permissions');
        Route::post('/rbac/permissions', [RbacController::class, 'storePermission'])->middleware('permission:permissions.create')->name('rbac.permissions.store');
        Route::post('/rbac/users', [UserManagementController::class, 'storeUser'])->middleware('permission:users.create')->name('rbac.users.store');
        Route::put('/rbac/users/{user}/profile', [UserManagementController::class, 'updateProfile'])->middleware('permission:users.edit')->name('rbac.users.update');
        Route::put('/rbac/users/{user}/access', [UserManagementController::class, 'syncUserAccess'])->middleware('permission:users.permissions')->name('rbac.users.access');
        Route::put('/rbac/users/{user}/active', [UserManagementController::class, 'toggleActive'])->middleware('permission:users.deactivate')->name('rbac.users.toggle-active');
        Route::delete('/rbac/users/{user}', [UserManagementController::class, 'destroyUser'])->middleware('permission:users.delete')->name('rbac.users.destroy');
        Route::post('/rbac/users/{userId}/restore', [UserManagementController::class, 'restoreUser'])->middleware('permission:users.delete')->name('rbac.users.restore');
        Route::get('/reports', [ErpModuleController::class, 'reports'])->middleware('permission:reports.view')->name('reports');
        Route::get('/settings', [ErpModuleController::class, 'settings'])->middleware('permission:settings.integrations.view,settings.integrations')->name('settings');
        Route::get('/logs', [ErpModuleController::class, 'logs'])->middleware('permission:logs.view')->name('logs');
    });
    Route::get('/ecommerce.calling-queue', [IvrCallingController::class, 'index'])->name('ecommerce.calling-queue');
    Route::get('/ecommerce.create-order-pay-now', [IvrCallingController::class, 'index'])->defaults('action', 'pay_now')->name('ecommerce.create-order-pay-now');
    Route::get('/ecommerce.create-order-pay-later', [IvrCallingController::class, 'index'])->defaults('action', 'pay_later')->name('ecommerce.create-order-pay-later');
    Route::get('/ecommerce.follow-up-reminder', [IvrCallingController::class, 'index'])->defaults('action', 'follow_up')->name('ecommerce.follow-up-reminder');
    Route::get('/ecommerce.cancel-with-remarks', [IvrCallingController::class, 'index'])->defaults('action', 'cancel')->name('ecommerce.cancel-with-remarks');
    Route::post('/ivr/agents', [IvrCallingController::class, 'storeAgent'])->middleware('permission:ivr.agents.manage,users.permissions')->name('ivr.agents.store');
    Route::post('/ivr/availability', [IvrCallingController::class, 'toggleAvailability'])->name('ivr.availability');
    Route::post('/ivr/manual-calls', [IvrCallingController::class, 'storeManualCall'])->middleware('permission:leads.ivr.view,leads.view')->name('ivr.manual-calls.store');
    Route::post('/ivr/calls/{ivrCall}/actions', [IvrCallingController::class, 'recordAction'])->middleware('permission:orders.verify,leads.followups.manage,leads.cancel,leads.edit')->name('ivr.calls.actions.store');
    Route::post('/ivr/verify-payu-payments', [IvrCallingController::class, 'verifyPayuPayments'])->middleware('permission:orders.verify')->name('ivr.verify-payu-payments');
    Route::post('/ivr/orders/{order}/verify-payu-payment', [IvrCallingController::class, 'verifyPayuPayment'])->middleware('permission:orders.verify')->name('ivr.verify-payu-payment');
    Route::get('/admin/ivr/call/{ivrCall}/detail', [IvrCallingController::class, 'callDetail'])->middleware('permission:leads.ivr.view,leads.view')->name('ivr.call.detail');
    Route::get('/admin/ivr/search-suggestions', [IvrCallingController::class, 'searchSuggestions'])->middleware('permission:leads.ivr.view,leads.view')->name('ivr.search-suggestions');
    Route::get('/leads', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('leads.index');
    Route::get('/leads/segment/{segment}', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('leads.segment');
    Route::post('/leads', [LeadController::class, 'store'])->middleware('permission:leads.create')->name('leads.store');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->middleware('permission:leads.view')->name('leads.show');
    Route::post('/leads/{lead}/action', [LeadController::class, 'action'])->middleware('permission:leads.view')->name('leads.action');
    Route::get('/support/staff', [SupportStaffController::class, 'index'])->middleware('permission:support.staff.view,support.staff.manage')->name('support.staff.index');
    Route::post('/support/staff', [SupportStaffController::class, 'store'])->middleware('permission:support.staff.manage')->name('support.staff.store');
    Route::post('/support/staff/{supportStaff}/action', [SupportStaffController::class, 'action'])->middleware('permission:support.staff.manage')->name('support.staff.action');
    Route::get('/support', [SupportTicketController::class, 'index'])->middleware('permission:dashboard.support')->name('support.index');
    Route::get('/support/segment/{segment}', [SupportTicketController::class, 'index'])->middleware('permission:dashboard.support,support.view')->name('support.segment');
    Route::post('/support', [SupportTicketController::class, 'store'])->middleware('permission:support.create')->name('support.store');
    Route::get('/support/{supportTicket}', [SupportTicketController::class, 'show'])->middleware('permission:support.view')->name('support.show');
    Route::post('/support/{supportTicket}/action', [SupportTicketController::class, 'action'])->middleware('permission:support.view')->name('support.action');
    Route::get('/masters/lead-statuses', [LeadStatusMasterController::class, 'index'])->middleware('permission:masters.lead_statuses')->name('masters.lead-statuses.index');
    Route::post('/masters/lead-statuses', [LeadStatusMasterController::class, 'store'])->middleware('permission:masters.lead_statuses')->name('masters.lead-statuses.store');
    Route::get('/masters/company-settings', [CompanySettingsController::class, 'edit'])->middleware('permission:masters.company_settings')->name('masters.company-settings.edit');
    Route::put('/masters/company-settings', [CompanySettingsController::class, 'update'])->middleware('permission:masters.company_settings')->name('masters.company-settings.update');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders');
    Route::get('/sales/confirmed-orders', [OrderController::class, 'segment'])->defaults('segment', 'confirmed-orders')->name('sales.confirmed-orders');
    Route::get('/sales/abandoned-orders', [OrderController::class, 'segment'])->defaults('segment', 'abandoned-orders')->name('sales.abandoned-orders');
    Route::get('/sales/abandoned-only', [OrderController::class, 'segment'])->defaults('segment', 'abandoned-only')->name('sales.abandoned-only');
    Route::get('/sales/cod-orders', [OrderController::class, 'segment'])->defaults('segment', 'cod-orders')->name('sales.cod-orders');
    Route::get('/sales/customer-rejected', [OrderController::class, 'segment'])->defaults('segment', 'customer-rejected')->name('sales.customer-rejected');
    Route::get('/sales/cancelled-with-remarks', [OrderController::class, 'segment'])->defaults('segment', 'cancelled-with-remarks')->name('sales.cancelled-with-remarks');
    Route::post('/orders/{order}/convert', [OrderController::class, 'convert'])->middleware('permission:orders.verify')->name('orders.convert');
    Route::post('/orders/{order}/pay-now', [OrderController::class, 'payNow'])->middleware('permission:orders.verify')->name('orders.pay-now');
    Route::post('/orders/{order}/pay-later', [OrderController::class, 'payLater'])->middleware('permission:orders.verify')->name('orders.pay-later');
    Route::post('/orders/{order}/pay-partial', [OrderController::class, 'payPartial'])->middleware('permission:orders.verify')->name('orders.pay-partial');
    Route::post('/orders/{order}/resend-payment-link', [OrderController::class, 'resendPaymentLink'])->middleware('permission:orders.verify')->name('orders.resend-payment-link');
    Route::post('/orders/{order}/reject', [OrderController::class, 'reject'])->middleware('permission:orders.delete')->name('orders.reject');
    Route::post('/orders/{order}/call-customer', [OrderController::class, 'callCustomer'])->middleware('permission:orders.verify')->name('orders.call-customer');
    Route::post('/orders/{order}/push-shiprocket', [OrderController::class, 'pushShiprocket'])->middleware('permission:shipments.manage')->name('orders.push-shiprocket');
    Route::post('/orders/{order}/refund-payu', [OrderController::class, 'refundPayu'])->middleware('permission:payments.refund')->name('orders.refund-payu');
    Route::post('/orders/{order}/assign', [OrderController::class, 'assign'])->middleware('permission:orders.assign,orders.verify')->name('orders.assign');
    Route::get('/orders/{order}/edit', [OrderController::class, 'edit'])->middleware('permission:orders.edit')->name('orders.edit');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->middleware('permission:orders.edit')->name('orders.update');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/customers', CustomerController::class)->middleware('permission:customers.view,orders.view,leads.view')->name('customers');
    Route::get('/shipments/{shipment}', [ShipmentController::class, 'show'])->middleware('permission:shipments.view')->name('shipments.show');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('permission:notifications.view')->name('notifications.index');
    Route::get('/products', ProductMasterController::class)->middleware('permission:products.view,orders.view,settings.integrations')->name('products');
    Route::post('/products', [ProductMasterController::class, 'store'])->middleware('permission:products.create')->name('products.store');
    Route::put('/products/{product}', [ProductMasterController::class, 'update'])->middleware('permission:products.edit')->name('products.update');
    Route::post('/products/sync-shopify', [ProductMasterController::class, 'syncShopify'])->middleware('permission:products.sync,settings.integrations')->name('products.sync-shopify');
    Route::get('/settings/integrations', [SettingsController::class, 'integrations'])->middleware('permission:settings.integrations.view,settings.integrations')->name('settings.integrations');
    Route::post('/settings/integrations', [SettingsController::class, 'storeIntegrationSetting'])->middleware('permission:settings.integrations.manage,settings.integrations')->name('settings.integrations.store');
    Route::post('/settings/integrations/toggle', [SettingsController::class, 'updateIntegrationToggle'])->middleware('permission:settings.integrations.manage,settings.integrations')->name('settings.integrations.toggle');
    Route::post('/settings/integrations/choice', [SettingsController::class, 'updateIntegrationChoice'])->middleware('permission:settings.integrations.manage,settings.integrations')->name('settings.integrations.choice');
    Route::post('/settings/integrations/value', [SettingsController::class, 'updateIntegrationValue'])->middleware('permission:settings.integrations.manage,settings.integrations')->name('settings.integrations.value');
    Route::get('/sales/team/{user}', [SalesTeamController::class, 'show'])->middleware('permission:team.view')->name('sales.team.show');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/attendance', [AttendanceController::class, 'index'])->middleware('permission:employee.attendance')->name('attendance');
    Route::post('/attendance/punch', [AttendanceController::class, 'punch'])->middleware('permission:employee.attendance')->name('attendance.punch');
    Route::post('/attendance/break', [AttendanceController::class, 'breakPunch'])->middleware('permission:employee.attendance')->name('attendance.break');

    Route::redirect('/inventory-dashboard', '/admin/inventory/dashboard')->name('inventory-dashboard');
    Route::view('/service-dashboard', 'crm.placeholder', ['title' => 'Service Dashboard'])->name('service-dashboard');

    $placeholderRoutes = [
        'coordinator', 'vp', 'saleManager', 'staff', 'designations', 'settings',
        'officeTeams', 'clients', 'dealer-category', 'dealers', 'partner-types', 'business-category', 'department',
        'property-stage', 'source', 'property-category', 'property-sub-category', 'leadStatus',
        'amc-package', 'type-of-service', 'service-checklist', 'vehicle-master', 'product-category',
        'product-sub-category', 'product-uom', 'bom-products',
        'leads-by-status', 'quotes', 'view-quotes', 'view-requested-pi', 'view-generated-pi',
        'createOrder', 'sale-return', 'service-requests', 'service-add', 'complaints', 'expense',
        'current-stock', 'defective-stock', 'inventory-transfer', 'inventory-challans', 'attendance.map',
        'warehouse', 'service-category',
        'integrations.shopify', 'integrations.payment-gateway',
    ];

    foreach ($placeholderRoutes as $name) {
        Route::view('/'.$name, 'crm.placeholder', ['title' => str($name)->replace(['-', '.'], ' ')->title()->toString()])->name($name);
    }
});
