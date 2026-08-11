<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;

class PaymentSettlementService
{
    public function __construct(
        private readonly OrderWorkflowService $orderWorkflowService,
        private readonly ShiprocketService $shiprocketService,
        private readonly OrderReceivedNotificationService $orderReceivedNotificationService,
        private readonly PaymentReceivedNotificationService $paymentReceivedNotificationService,
    ) {}

    public function settleSuccessfulPayment(Order $order, Payment $payment): Order
    {
        $order = $order->fresh(['payments', 'assignee.reportingManager']) ?: $order;
        $collected = $this->settlementCollectedAmount($order);
        $received = (float) $payment->amount;
        $total = (float) $order->grand_total;

        if ($total <= 0 || $collected + 0.01 >= $total) {
            $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
            $this->paymentReceivedNotificationService->notify($order, $received, 0.0, $payment);

            $existingShipment = $order->shipment;

            if ($this->hasShiprocketHandoff($existingShipment)) {
                $order = $order->refresh();
                $this->syncPendingShiprocketUpdate($order);
                $this->orderReceivedNotificationService->send($order, $collected, 0.0, $existingShipment);

                return $order;
            }

            $shipment = $this->shiprocketService->createShipmentHandoff($order->refresh());
            $order = $order->refresh();
            if ($this->hasShiprocketHandoff($shipment)) {
                $this->clearPendingShiprocketUpdateFlag($order);
            }
            $this->orderReceivedNotificationService->send($order, $collected, 0.0, $shipment);

            return $this->orderWorkflowService->transition(
                $order,
                OrderStatus::ShipmentCreated,
                'Payment captured. Prepaid Shiprocket handoff created.',
                [
                    'action' => 'prepaid_payment_shiprocket_handoff',
                    'payment_id' => $payment->id,
                    'collected_amount' => $collected,
                    'shipment_id' => $shipment->id,
                    'shiprocket_order_id' => $shipment->shiprocket_order_id,
                    'shiprocket_shipment_id' => $shipment->shipment_id,
                ],
            );
        }

        $balance = max(0, $total - $collected);

        $order->forceFill([
            'payment_status' => PaymentStatus::Authorized,
            'raw_payload' => array_merge((array) $order->raw_payload, [
                'payment_option' => 'partial_payment',
                'partial_paid_amount' => $collected,
                'balance_amount' => $balance,
            ]),
        ])->save();
        $this->paymentReceivedNotificationService->notify($order, $received, $balance, $payment);

        $existingShipment = $order->shipment;
        $hadShiprocketHandoff = $this->hasShiprocketHandoff($existingShipment);
        $shipment = $this->shiprocketService->createShipmentHandoff($order->refresh());

        if ($hadShiprocketHandoff) {
            $this->syncPendingShiprocketUpdate($order->refresh());
        } elseif ($this->hasShiprocketHandoff($shipment)) {
            $this->clearPendingShiprocketUpdateFlag($order->refresh());
        }

        $order = $order->refresh();
        $this->orderReceivedNotificationService->send($order, $collected, $balance, $shipment);

        return $this->orderWorkflowService->transition(
            $order,
            OrderStatus::ShipmentCreated,
            'Partial payment captured. COD Shiprocket handoff created for balance.',
            [
                'action' => 'partial_payment_shiprocket_handoff',
                'payment_id' => $payment->id,
                'collected_amount' => $collected,
                'balance_amount' => $balance,
                'shipment_id' => $shipment->id,
                'shiprocket_order_id' => $shipment->shiprocket_order_id,
                'shiprocket_shipment_id' => $shipment->shipment_id,
            ],
        );
    }

    private function hasShiprocketHandoff(?Shipment $shipment): bool
    {
        return $shipment instanceof Shipment
            && (
                filled($shipment->shiprocket_order_id)
                || filled($shipment->shipment_id)
                || filled($shipment->awb_code)
            );
    }

    private function settlementCollectedAmount(Order $order): float
    {
        $collected = $order->collectedAmount();
        $paidBaseline = data_get($order->raw_payload, 'paid_baseline_amount');

        if (is_numeric($paidBaseline) && (float) $paidBaseline > 0.01) {
            return round((float) $paidBaseline + $collected, 2);
        }

        return $collected;
    }

    private function syncPendingShiprocketUpdate(Order $order): ?Shipment
    {
        if (! (bool) data_get($order->raw_payload, 'shiprocket_sync_pending_after_payment', false)) {
            return $order->shipment;
        }

        $shipment = $order->shipment ?: $order->loadMissing('shipment')->shipment;

        if (! $this->hasShiprocketHandoff($shipment)) {
            return $shipment;
        }

        $shipment = $this->shiprocketService->syncShipmentUpdate($order->fresh(['items', 'customer', 'shippingAddress', 'shipment']));
        $this->clearPendingShiprocketUpdateFlag($order->refresh());

        return $shipment;
    }

    private function clearPendingShiprocketUpdateFlag(Order $order): void
    {
        if (! array_key_exists('shiprocket_sync_pending_after_payment', (array) $order->raw_payload)) {
            return;
        }

        $order->forceFill([
            'raw_payload' => array_merge((array) $order->raw_payload, [
                'shiprocket_sync_pending_after_payment' => false,
                'shiprocket_synced_after_payment_at' => now()->toDateTimeString(),
            ]),
        ])->save();
    }
}
