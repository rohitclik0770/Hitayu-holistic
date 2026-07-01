<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class ShiprocketOrderDataTableService
{
    public function response(string $stage, int $days, string $keyword = '', string $status = '', ?int $channelId = null): JsonResponse
    {
        return DataTables::eloquent($this->query($stage, $days, $keyword, $status, $channelId))
            ->addIndexColumn()
            ->addColumn('order_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.order-summary', compact('shipment'))->render())
            ->addColumn('customer_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.customer-summary', compact('shipment'))->render())
            ->addColumn('product_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.product-summary', compact('shipment'))->render())
            ->addColumn('package_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.package-summary', compact('shipment'))->render())
            ->addColumn('payment_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.payment-summary', compact('shipment'))->render())
            ->addColumn('status_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.status-summary', compact('shipment'))->render())
            ->addColumn('sync_summary', fn (Shipment $shipment): string => view('admin.shiprocket.partials.sync-summary', compact('shipment'))->render())
            ->addColumn('actions', fn (Shipment $shipment): string => view('admin.shiprocket.partials.actions', [
                'shipment' => $shipment,
                'configured' => $this->configured(),
            ])->render())
            ->filterColumn('order_summary', function (Builder $query, string $keyword): void {
                $query->where(function (Builder $query) use ($keyword): void {
                    $query->where('awb_code', 'like', "%{$keyword}%")
                        ->orWhere('shipment_id', 'like', "%{$keyword}%")
                        ->orWhere('shiprocket_order_id', 'like', "%{$keyword}%")
                        ->orWhereHas('order', fn (Builder $order) => $order->where('order_number', 'like', "%{$keyword}%"));
                });
            })
            ->filterColumn('customer_summary', function (Builder $query, string $keyword): void {
                $query->whereHas('order.customer', fn (Builder $customer) => $customer
                    ->where('name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%"));
            })
            ->filterColumn('product_summary', function (Builder $query, string $keyword): void {
                $query->whereHas('order.items', fn (Builder $item) => $item
                    ->where('name', 'like', "%{$keyword}%")
                    ->orWhere('sku', 'like', "%{$keyword}%"));
            })
            ->filterColumn('package_summary', fn (Builder $query, string $keyword) => $query->where('awb_code', 'like', "%{$keyword}%"))
            ->filterColumn('payment_summary', function (Builder $query, string $keyword): void {
                $query->whereHas('order', fn (Builder $order) => $order
                    ->where('payment_status', 'like', "%{$keyword}%")
                    ->orWhere('grand_total', 'like', "%{$keyword}%"));
            })
            ->filterColumn('status_summary', function (Builder $query, string $keyword): void {
                $query->where(function (Builder $query) use ($keyword): void {
                    $query->where('current_status', 'like', "%{$keyword}%")
                        ->orWhere('current_shipping_status', 'like', "%{$keyword}%")
                        ->orWhere('courier_name', 'like', "%{$keyword}%");
                });
            })
            ->rawColumns([
                'order_summary',
                'customer_summary',
                'product_summary',
                'package_summary',
                'payment_summary',
                'status_summary',
                'sync_summary',
                'actions',
            ])
            ->toJson();
    }

    /**
     * @return Builder<Shipment>
     */
    private function query(string $stage, int $days, string $keyword, string $status, ?int $channelId): Builder
    {
        $query = Shipment::query()
            ->with(['channel', 'order.channel', 'order.customer', 'order.items', 'order.shippingAddress'])
            ->withCount(['trackingEvents', 'exceptions'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('shipments.channel_id', $channelId))
            ->where('shipments.created_at', '>=', now()->subDays($days));

        $statuses = match ($stage) {
            'new' => [ShipmentStatus::Pending->value, ShipmentStatus::Created->value],
            'ready-to-ship' => [ShipmentStatus::AwbAssigned->value],
            'pickups-manifests' => [ShipmentStatus::PickupScheduled->value, ShipmentStatus::PickedUp->value],
            'in-transit' => [
                ShipmentStatus::InTransit->value,
                ShipmentStatus::OutForDelivery->value,
                ShipmentStatus::Ndr->value,
                ShipmentStatus::Undelivered->value,
                ShipmentStatus::Exception->value,
            ],
            'delivered' => [ShipmentStatus::Delivered->value],
            'rto' => [ShipmentStatus::Rto->value, ShipmentStatus::RtoDelivered->value],
            default => [],
        };

        if ($statuses !== []) {
            $query->whereIn('current_status', $statuses);
        }

        if ($status !== '' && ShipmentStatus::tryFrom($status)) {
            $query->where('current_status', $status);
        }

        if ($keyword !== '') {
            $query->where(function (Builder $query) use ($keyword): void {
                $query->where('awb_code', 'like', "%{$keyword}%")
                    ->orWhere('shipment_id', 'like', "%{$keyword}%")
                    ->orWhere('shiprocket_order_id', 'like', "%{$keyword}%")
                    ->orWhereHas('order', function (Builder $order) use ($keyword): void {
                        $order->where('order_number', 'like', "%{$keyword}%")
                            ->orWhereHas('customer', fn (Builder $customer) => $customer
                                ->where('name', 'like', "%{$keyword}%")
                                ->orWhere('phone', 'like', "%{$keyword}%")
                                ->orWhere('email', 'like', "%{$keyword}%"))
                            ->orWhereHas('items', fn (Builder $item) => $item
                                ->where('name', 'like', "%{$keyword}%")
                                ->orWhere('sku', 'like', "%{$keyword}%"));
                    });
            });
        }

        return $query->orderByDesc('current_status_at')->orderByDesc('shipments.id');
    }

    private function configured(): bool
    {
        return filled(config('services.shiprocket.email'))
            && filled(config('services.shiprocket.password'));
    }
}
