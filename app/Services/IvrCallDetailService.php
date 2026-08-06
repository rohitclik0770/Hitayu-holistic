<?php

namespace App\Services;

use App\Models\IvrCall;
use Illuminate\Support\Collection;

class IvrCallDetailService
{
    /**
     * @return array{call: IvrCall, callHistory: Collection<int, IvrCall>}
     */
    public function detail(IvrCall $ivrCall): array
    {
        $call = IvrCall::query()
            ->with([
                'customer.orders.items.product',
                'customer.orders.items.productVariant',
                'customer.orders.payments',
                'customer.orders.paymentLinks',
                'customer.orders.shippingAddress',
                'customer.orders.shipment.trackingEvents',
                'order.items.product',
                'order.items.productVariant',
                'order.payments',
                'order.paymentLinks',
                'assignee',
                'fallbackFrom',
                'actions.user',
                'actions.paymentLink',
                'order.shipment.trackingEvents',
            ])
            ->findOrFail($ivrCall->id);

        return ['call' => $call, 'callHistory' => $this->customerCallHistory($call)];
    }

    /**
     * @return Collection<int, IvrCall>
     */
    private function customerCallHistory(IvrCall $call): Collection
    {
        if (! $call->customer_number) {
            return collect();
        }

        $normalized = preg_replace('/\D/', '', $call->customer_number) ?? '';
        $last10 = substr($normalized, -10);

        if ($last10 === '') {
            return collect();
        }

        $phoneExpr = "SUBSTR(REPLACE(REPLACE(REPLACE(COALESCE(customer_number, ''), '+', ''), '-', ''), ' ', ''), -10)";

        return IvrCall::query()
            ->with(['assignee'])
            ->whereRaw("{$phoneExpr} = ?", [$last10])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();
    }
}
