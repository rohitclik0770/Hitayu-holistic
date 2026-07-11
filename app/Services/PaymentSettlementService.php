<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;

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
        $order = $order->fresh(['payments']) ?: $order;
        $collected = $this->collectedAmount($order);
        $total = (float) $order->grand_total;

        if ($total <= 0 || $collected + 0.01 >= $total) {
            $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
            $this->paymentReceivedNotificationService->notify($order, $collected, 0.0);

            if ($order->shipment()->exists()) {
                $order = $order->refresh();
                $this->orderReceivedNotificationService->send($order, $collected, 0.0, $order->shipment);

                return $order;
            }

            $shipment = $this->shiprocketService->createShipmentHandoff($order->refresh());
            $order = $order->refresh();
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
        $this->paymentReceivedNotificationService->notify($order, $collected, $balance);

        $shipment = $this->shiprocketService->createShipmentHandoff($order->refresh());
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

    private function collectedAmount(Order $order): float
    {
        return (float) $order->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Authorized->value])
            ->sum('amount');
    }
}
