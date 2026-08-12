<?php

use App\Http\Controllers\Api\LeadWebhookController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')->name('api.webhooks.')->group(function (): void {
    Route::post('shopify/orders/create', [WebhookController::class, 'shopifyOrderCreated'])->name('shopify.orders.create');
    Route::post('shopify/orders/updated', [WebhookController::class, 'shopifyOrderUpdated'])->name('shopify.orders.updated');
    Route::post('shopify/orders/cancelled', [WebhookController::class, 'shopifyOrderCancelled'])->name('shopify.orders.cancelled');
    Route::post('shopify/refunds/create', [WebhookController::class, 'shopifyRefundCreated'])->name('shopify.refunds.create');
    Route::post('shopify/checkouts/create', [WebhookController::class, 'shopifyCheckoutCreated'])->name('shopify.checkouts.create');
    Route::post('shopify/checkouts/update', [WebhookController::class, 'shopifyCheckoutUpdated'])->name('shopify.checkouts.update');
    Route::post('shopify/products/create', [WebhookController::class, 'shopifyProductCreated'])->name('shopify.products.create');
    Route::post('shopify/products/update', [WebhookController::class, 'shopifyProductUpdated'])->name('shopify.products.update');
    Route::post('shopify/products/delete', [WebhookController::class, 'shopifyProductDeleted'])->name('shopify.products.delete');
    Route::post('shopify/customers/create', [WebhookController::class, 'shopifyCustomerCreated'])->name('shopify.customers.create');
    Route::post('shopify/customers/update', [WebhookController::class, 'shopifyCustomerUpdated'])->name('shopify.customers.update');
    Route::post('shopify/customers/delete', [WebhookController::class, 'shopifyCustomerDeleted'])->name('shopify.customers.delete');
    Route::post('shopify/inventory-levels/update', [WebhookController::class, 'shopifyInventoryLevelUpdated'])->name('shopify.inventory-levels.update');
    Route::post('shopify/locations/create', [WebhookController::class, 'shopifyLocationCreated'])->name('shopify.locations.create');
    Route::post('shopify/locations/update', [WebhookController::class, 'shopifyLocationUpdated'])->name('shopify.locations.update');
    Route::post('shopify/locations/deactivate', [WebhookController::class, 'shopifyLocationDeactivated'])->name('shopify.locations.deactivate');
    Route::post('shopify/locations/activate', [WebhookController::class, 'shopifyLocationActivated'])->name('shopify.locations.activate');

    Route::post('shiprocket/tracking', [WebhookController::class, 'shiprocketTracking'])->name('shiprocket.tracking');
    Route::post('shiprocket/ndr', [WebhookController::class, 'shiprocketNdr'])->name('shiprocket.ndr');
    Route::post('shiprocket/sr-checkout/abandoned', [WebhookController::class, 'srCheckoutAbandoned'])->name('shiprocket.sr-checkout.abandoned');
    Route::post('carrier/tracking', [WebhookController::class, 'shiprocketTracking'])->name('carrier.tracking');

    Route::post('payment/razorpay', [WebhookController::class, 'razorpay'])->name('payment.razorpay');
    Route::post('payment/cashfree', [WebhookController::class, 'cashfree'])->name('payment.cashfree');
    Route::post('payment/payu', [WebhookController::class, 'payu'])->name('payment.payu');

    Route::post('whatsapp/status', [WebhookController::class, 'whatsappStatus'])->name('whatsapp.status');
    Route::post('sms/status', [WebhookController::class, 'smsStatus'])->name('sms.status');
    Route::match(['get', 'post'], 'ivr/call-status', [WebhookController::class, 'ivrCallStatus'])->name('ivr.call-status');
    Route::post('leads/{source}', LeadWebhookController::class)->name('leads.receive');
});
