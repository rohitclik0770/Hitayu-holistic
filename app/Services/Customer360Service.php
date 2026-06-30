<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Collection;

class Customer360Service
{
    /**
     * @return array<string, mixed>
     */
    public function data(Customer $customer): array
    {
        $customer->load($this->relations());

        return [
            'customer' => $customer,
            'metrics' => $this->metrics($customer),
            'payments' => $this->paymentTimeline($customer),
            'paymentLinks' => $this->paymentLinks($customer),
            'shipments' => $this->shipments($customer),
            'activities' => $this->activities($customer),
            'insights' => $this->insights($customer),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'addresses',
            'orders' => fn ($query) => $query->with(['items', 'payments', 'paymentLinks', 'shipment'])->latest('ordered_at'),
            'ivrCalls' => fn ($query) => $query->with(['assignee', 'actions'])->latest('started_at')->latest('id'),
            'leads' => fn ($query) => $query->with(['assignee', 'followups'])->latest('updated_at'),
            'notificationLogs' => fn ($query) => $query->latest('id')->limit(20),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function metrics(Customer $customer): array
    {
        $orders = $customer->orders;

        return [
            'total_orders' => $orders->count(),
            'lifetime_value' => (float) $orders->sum('grand_total'),
            'pending_payments' => $orders->where('payment_status', PaymentStatus::Pending)->count(),
            'open_complaints' => $customer->leads->whereIn('status', ['new', 'assigned', 'follow_up'])->count(),
            'total_calls' => $customer->ivrCalls->count(),
            'last_interaction' => $this->lastInteraction($customer),
            'preferred_language' => data_get($customer->tags, 'preferred_language') ?: 'Not captured',
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function paymentTimeline(Customer $customer): Collection
    {
        return $customer->orders
            ->flatMap(fn ($order) => $order->payments->map(fn ($payment): array => [
                'order' => $order,
                'provider' => $payment->provider,
                'status' => $payment->status,
                'amount' => (float) $payment->amount,
                'paid_at' => $payment->paid_at,
            ]))
            ->sortByDesc('paid_at')
            ->values();
    }

    /**
     * @return Collection<int, mixed>
     */
    private function paymentLinks(Customer $customer): Collection
    {
        return $customer->orders
            ->flatMap(fn ($order) => $order->paymentLinks)
            ->sortByDesc('due_at')
            ->values();
    }

    /**
     * @return Collection<int, mixed>
     */
    private function shipments(Customer $customer): Collection
    {
        return $customer->orders
            ->pluck('shipment')
            ->filter()
            ->sortByDesc('current_status_at')
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function activities(Customer $customer): Collection
    {
        return collect()
            ->merge($customer->orders->map(fn ($order): array => [
                'time' => $order->ordered_at ?: $order->created_at,
                'type' => 'Order',
                'label' => $order->order_number.' created',
                'meta' => str($order->status?->value ?? $order->status)->replace('_', ' ')->title(),
            ]))
            ->merge($customer->ivrCalls->map(fn ($call): array => [
                'time' => $call->started_at ?: $call->created_at,
                'type' => 'Call',
                'label' => $call->call_reference ?: $call->customer_number,
                'meta' => str($call->outcome ?: $call->status ?: 'received')->replace('_', ' ')->title(),
            ]))
            ->merge($customer->leads->map(fn (Lead $lead): array => [
                'time' => $lead->updated_at,
                'type' => 'Lead',
                'label' => $lead->lead_number,
                'meta' => str($lead->status)->replace('_', ' ')->title(),
            ]))
            ->sortByDesc('time')
            ->take(25)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function insights(Customer $customer): array
    {
        $pendingAmount = $customer->orders
            ->where('payment_status', PaymentStatus::Pending)
            ->sum('grand_total');
        $openComplaintCount = $customer->leads->whereIn('status', ['new', 'assigned', 'follow_up'])->count();
        $cancelledOrders = $customer->orders->where('status', OrderStatus::Cancelled)->count();

        return [
            'sentiment' => $openComplaintCount > 0 ? 'Needs attention' : 'Stable',
            'risk' => $pendingAmount > 0 || $cancelledOrders > 0 ? 'Medium' : 'Low',
            'recommendation' => $this->recommendation($pendingAmount, $openComplaintCount, $cancelledOrders),
            'pending_amount' => (float) $pendingAmount,
        ];
    }

    private function recommendation(float|int $pendingAmount, int $openComplaintCount, int $cancelledOrders): string
    {
        if ($openComplaintCount > 0) {
            return 'Prioritize complaint resolution before the next sales follow-up.';
        }

        if ($pendingAmount > 0) {
            return 'Send a payment reminder and offer assisted checkout.';
        }

        if ($cancelledOrders > 0) {
            return 'Review cancelled orders and capture the objection before retargeting.';
        }

        return 'Customer is healthy; recommend a personalized reorder or upsell.';
    }

    private function lastInteraction(Customer $customer): mixed
    {
        return collect([
            $customer->orders->max('updated_at'),
            $customer->ivrCalls->max('updated_at'),
            $customer->leads->max('updated_at'),
            $customer->notificationLogs->max('updated_at'),
        ])->filter()->max();
    }
}
