<?php

namespace App\Services;

use App\DTOs\OrderFilterData;
use App\Models\Order;
use App\Models\Shipment;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class OrderDataTableService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderAssignmentService $orderAssignmentService,
    ) {}

    public function response(OrderFilterData $filters): JsonResponse
    {
        $assignees = $this->orderAssignmentService->orderStaffUsers(respectScope: true);

        return DataTables::eloquent($this->orderRepository->query($filters))
            ->addIndexColumn()
            ->addColumn('order_summary', fn (Order $order): string => view('crm.orders.partials.order-summary', compact('order'))->render())
            ->addColumn('customer_summary', fn (Order $order): string => view('crm.orders.partials.customer-summary', compact('order'))->render())
            ->addColumn('checkout_stage', fn (Order $order): string => $this->checkoutStage($order))
            ->addColumn('status_badge', fn (Order $order): string => $this->badge($this->value($order->status), $this->statusClass($this->value($order->status))))
            ->addColumn('payment_badge', fn (Order $order): string => $this->badge($this->value($order->payment_status), $this->paymentClass($this->value($order->payment_status))))
            ->addColumn('shipment_summary', fn (Order $order): string => $this->shipmentSummary($order->shipment))
            ->addColumn('assigned_summary', fn (Order $order): string => view('crm.orders.partials.assigned-summary', ['order' => $order])->render())
            ->addColumn('total_summary', fn (Order $order): string => ($order->currency ?: 'INR').' '.number_format((float) $order->grand_total, 2))
            ->addColumn('ordered_summary', fn (Order $order): string => $this->formatDate($order->ordered_at))
            ->addColumn('actions', fn (Order $order): string => view('crm.orders.partials.actions', [
                'order' => $order,
                'assigneeOptions' => $assignees,
                'segment' => $filters->segment,
            ])->render())
            ->filterColumn('order_summary', fn ($query, string $keyword) => $query->where('order_number', 'like', "%{$keyword}%"))
            ->filterColumn('customer_summary', function ($query, string $keyword): void {
                $query->whereHas('customer', fn ($customerQuery) => $customerQuery
                    ->where('name', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%"));
            })
            ->rawColumns(['order_summary', 'customer_summary', 'checkout_stage', 'status_badge', 'payment_badge', 'assigned_summary', 'actions'])
            ->toJson();
    }

    /**
     * A shipment row with no shiprocket_order_id is only ever the CRM's local
     * placeholder (createShipmentPlaceholder never calls the Shiprocket API) —
     * "Created" is reserved for once Shiprocket has actually confirmed the order,
     * so the two aren't shown under the same ambiguous label.
     */
    private function shipmentSummary(?Shipment $shipment): string
    {
        if (! $shipment instanceof Shipment || blank($shipment->shiprocket_order_id)) {
            return 'Not Pushed';
        }

        return str($this->value($shipment->current_status) ?: 'Created')->replace('_', ' ')->title()->toString();
    }

    private function checkoutStage(Order $order): string
    {
        $stage = data_get($order->raw_payload, 'latest_stage')
            ?: data_get($order->raw_payload, 'checkout_stage')
            ?: data_get($order->raw_payload, 'stage');

        if (! is_scalar($stage) || trim((string) $stage) === '') {
            return '-';
        }

        $label = str((string) $stage)->replace(['_', '-'], ' ')->title()->toString();

        return '<span class="badge bg-info-transparent text-info">'.e($label).'</span>';
    }

    private function badge(?string $value, string $class): string
    {
        return '<span class="badge bg-'.$class.'">'.e(str($value)->replace('_', ' ')->title()->toString()).'</span>';
    }

    private function value(mixed $value): ?string
    {
        return $value instanceof \BackedEnum ? $value->value : ($value ? (string) $value : null);
    }

    private function formatDate(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('d M Y');
        }

        if (is_string($value) && $value !== '') {
            return Carbon::parse($value)->format('d M Y');
        }

        return '-';
    }

    private function statusClass(?string $status): string
    {
        return match ($status) {
            'VERIFICATION_PENDING', 'PAYMENT_PENDING', 'PICKING', 'PICKUP_SCHEDULED' => 'warning',
            'CONFIRMED' => 'success',
            'VERIFIED', 'PAYMENT_PAID', 'PACKED', 'SHIPMENT_CREATED', 'AWB_ASSIGNED', 'PICKED_UP', 'IN_TRANSIT', 'OUT_FOR_DELIVERY' => 'info',
            'DELIVERED' => 'success',
            'CANCELLED', 'REFUNDED', 'NDR', 'RTO_INITIATED', 'RTO_RECEIVED' => 'danger',
            default => 'secondary',
        };
    }

    private function paymentClass(?string $payment): string
    {
        return match ($payment) {
            'paid' => 'success',
            'pending', 'authorized' => 'warning',
            'failed', 'refunded' => 'danger',
            default => 'secondary',
        };
    }
}
