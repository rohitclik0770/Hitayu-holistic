<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\WebhookRequest;
use App\Jobs\ProcessNotificationStatusWebhookJob;
use App\Services\IntegrationSettingsService;
use App\Services\IvrCallService;
use App\Services\LeadManagementService;
use App\Services\PaymentGatewayService;
use App\Services\ShiprocketTrackingDispatchService;
use App\Services\ShopifyWebhookService;
use App\Services\SrCheckoutAbandonedCheckoutService;
use App\Services\SupportTicketService;
use App\Services\WebhookLogService;
use Illuminate\Http\JsonResponse;
use Throwable;

class WebhookController extends Controller
{
    public function shopifyOrderCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'orders/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyOrderUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'orders/updated');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyOrderCancelled(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'orders/cancelled');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyRefundCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'refunds/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyCheckoutCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'checkouts/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyCheckoutUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'checkouts/update');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyProductCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'products/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyProductUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'products/update');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyProductDeleted(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'products/delete');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyCustomerCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'customers/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyCustomerUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'customers/update');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyCustomerDeleted(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'customers/delete');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyInventoryLevelUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'inventory_levels/update');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyLocationCreated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'locations/create');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyLocationUpdated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'locations/update');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyLocationDeactivated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'locations/deactivate');

        return response()->json(['status' => $log->status]);
    }

    public function shopifyLocationActivated(WebhookRequest $request, ShopifyWebhookService $service): JsonResponse
    {
        $log = $service->receive($request, 'locations/activate');

        return response()->json(['status' => $log->status]);
    }

    public function shiprocketTracking(
        WebhookRequest $request,
        WebhookLogService $webhookLogService,
        ShiprocketTrackingDispatchService $dispatchService
    ): JsonResponse {
        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'tracking_webhooks_enabled',
            (bool) config('services.shiprocket.tracking_webhooks_enabled', true),
        )) {
            return response()->json(['status' => 'disabled']);
        }

        if (! $this->validShiprocketToken($request)) {
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $log = $webhookLogService->record($request, 'shiprocket', 'tracking');

        try {
            $status = $dispatchService->dispatch($log, $this->shiprocketWebhookQueued($request));
        } catch (Throwable $exception) {
            return response()->json([
                'status' => 'failed',
                'webhook_log_id' => $log->id,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['status' => $status, 'webhook_log_id' => $log->id]);
    }

    public function shiprocketNdr(
        WebhookRequest $request,
        WebhookLogService $webhookLogService,
        ShiprocketTrackingDispatchService $dispatchService
    ): JsonResponse {
        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'tracking_webhooks_enabled',
            (bool) config('services.shiprocket.tracking_webhooks_enabled', true),
        )) {
            return response()->json(['status' => 'disabled']);
        }

        if (! $this->validShiprocketToken($request)) {
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $log = $webhookLogService->record($request, 'shiprocket', 'ndr');

        try {
            $status = $dispatchService->dispatch($log, $this->shiprocketWebhookQueued($request));
        } catch (Throwable $exception) {
            return response()->json([
                'status' => 'failed',
                'webhook_log_id' => $log->id,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['status' => $status, 'webhook_log_id' => $log->id]);
    }

    public function srCheckoutAbandoned(
        WebhookRequest $request,
        WebhookLogService $webhookLogService,
        SrCheckoutAbandonedCheckoutService $service
    ): JsonResponse {
        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'sr_checkout_sync_enabled',
            (bool) config('services.shiprocket.sr_checkout_sync_enabled', false),
        )) {
            return response()->json(['status' => 'disabled']);
        }

        if (! $this->validShiprocketToken($request)) {
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $log = $webhookLogService->record($request, 'shiprocket', 'sr-checkout-abandoned');

        try {
            $order = $service->importWebhook($log);
        } catch (Throwable $exception) {
            $log->update([
                'status' => 'failed',
                'processed_at' => now(),
                'error_message' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'failed',
                'webhook_log_id' => $log->id,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['status' => 'processed', 'webhook_log_id' => $log->id, 'order_id' => $order->id]);
    }

    private function validShiprocketToken(WebhookRequest $request): bool
    {
        $configuredToken = config('services.shiprocket.webhook_token');

        if (! is_string($configuredToken) || $configuredToken === '') {
            return true;
        }

        $providedToken = $request->header('x-api-key')
            ?: $request->header('x-shiprocket-token')
            ?: $request->bearerToken()
            ?: $request->query('token');

        return is_string($providedToken) && hash_equals($configuredToken, $providedToken);
    }

    private function shiprocketWebhookQueued(WebhookRequest $request): ?bool
    {
        $mode = strtolower((string) ($request->query('mode') ?: $request->header('x-webhook-mode')));

        return match ($mode) {
            'direct', 'sync', 'process' => false,
            'queue', 'queued', 'async' => true,
            default => null,
        };
    }

    public function razorpay(WebhookRequest $request, PaymentGatewayService $service): JsonResponse
    {
        $event = $service->receive($request, 'razorpay');

        return response()->json(['status' => $event->wasRecentlyCreated ? 'queued' : 'duplicate']);
    }

    public function cashfree(WebhookRequest $request, PaymentGatewayService $service): JsonResponse
    {
        $event = $service->receive($request, 'cashfree');

        return response()->json(['status' => $event->wasRecentlyCreated ? 'queued' : 'duplicate']);
    }

    public function payu(WebhookRequest $request, PaymentGatewayService $service): JsonResponse
    {
        $event = $service->receive($request, 'payu', processImmediately: true);

        return response()->json(['status' => $event->wasRecentlyCreated ? 'processed' : 'duplicate']);
    }

    public function whatsappStatus(WebhookRequest $request, WebhookLogService $webhookLogService): JsonResponse
    {
        $webhookLogService->record($request, 'whatsapp', 'status');
        ProcessNotificationStatusWebhookJob::dispatch('whatsapp', $request->payload());

        return response()->json(['status' => 'queued']);
    }

    public function smsStatus(WebhookRequest $request, WebhookLogService $webhookLogService): JsonResponse
    {
        $webhookLogService->record($request, 'sms', 'status');
        ProcessNotificationStatusWebhookJob::dispatch('sms', $request->payload());

        return response()->json(['status' => 'queued']);
    }

    public function ivrCallStatus(WebhookRequest $request, WebhookLogService $webhookLogService, IvrCallService $ivrCallService, LeadManagementService $leadManagementService, SupportTicketService $supportTicketService): JsonResponse
    {
        $webhookLogService->record($request, 'ivr', 'call-status');
        $call = $ivrCallService->receiveWebhook($request->payload());
        $ticket = $supportTicketService->createOrUpdateFromIvr($call);
        $lead = $ticket ? null : $leadManagementService->createOrUpdateFromIvr($call);
        $call = $call->fresh(['assignee']) ?: $call;

        return response()->json([
            'status' => 'received',
            'call_id' => $call->id,
            'lead_id' => $lead?->id,
            'lead_number' => $lead?->lead_number,
            'ticket_id' => $ticket?->id,
            'ticket_number' => $ticket?->ticket_number,
            'assigned_to' => $call->assignee?->name,
        ]);
    }
}
