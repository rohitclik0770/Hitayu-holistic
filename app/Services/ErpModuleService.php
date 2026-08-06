<?php

namespace App\Services;

use App\DTOs\ErpModulePageData;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\ShipmentException;
use Illuminate\Database\Eloquent\Builder;

class ErpModuleService
{
    public function __construct(private readonly StaffDataScopeService $staffDataScope) {}

    public function dashboard(): ErpModulePageData
    {
        return new ErpModulePageData(
            title: 'Hitayu ERP Control Center',
            subtitle: 'Shopify, calling, payment, packing, Shiprocket, delivery and RTO overview.',
            module: 'dashboard',
            cards: [
                $this->card('Total Orders', $this->orderQuery()->count(), 'ti ti-shopping-cart', 'primary'),
                $this->card('New Orders', $this->ordersByStatus(OrderStatus::VerificationPending->value), 'ti ti-shopping-bag', 'info'),
                $this->card('Paid Orders', $this->orderQuery()->where('payment_status', PaymentStatus::Paid->value)->count(), 'ti ti-cash', 'success'),
                $this->card('Unpaid Orders', $this->orderQuery()->where('payment_status', PaymentStatus::Pending->value)->count(), 'ti ti-credit-card-off', 'warning'),
                $this->card('Packing Pending', $this->ordersByStatus(OrderStatus::Verified->value), 'ti ti-package', 'purple'),
                $this->card('Ready To Dispatch', $this->ordersByStatus(OrderStatus::Packed->value), 'ti ti-truck-loading', 'teal'),
                $this->card('Delivered', $this->ordersByStatus(OrderStatus::Delivered->value), 'ti ti-circle-check', 'success'),
                $this->card('NDR / RTO', $this->shipmentExceptionQuery()->where('status', 'open')->count(), 'ti ti-alert-triangle', 'danger'),
                $this->card('Total Leads', $this->leadQuery()->count(), 'ti ti-users', 'primary'),
                $this->card('Today Follow-ups', $this->leadQuery()->whereDate('followup_at', today())->count(), 'ti ti-calendar-time', 'warning'),
                $this->card('Overdue Follow-ups', $this->leadQuery()->whereNotNull('followup_at')->where('followup_at', '<', now())->whereNotIn('status', ['converted', 'rejected', 'cancelled'])->count(), 'ti ti-alert-circle', 'danger'),
                $this->card('Lead Payments', $this->leadQuery()->where('status', 'payment_pending')->count(), 'ti ti-credit-card', 'info'),
            ],
            filters: ['Date Range', 'Source', 'Status', 'Team Member'],
            headers: ['Section', 'Current Queue', 'Primary Action', 'Owner', 'SLA'],
            rows: [
                $this->row('Shopify Orders', (string) $this->orderQuery()->where('source', 'shopify')->count(), 'Sync / Review', 'Order Team', '15 min'),
                $this->row('Calling Followups', (string) $this->orderQuery()->whereNotNull('assigned_to')->count(), 'Call / Convert', 'Calling Team', 'Today'),
                $this->row('Packing', (string) $this->ordersByStatus(OrderStatus::Verified->value), 'Start Packing', 'Packing Staff', '4 hrs'),
                $this->row('Shiprocket', (string) $this->shipmentQuery()->count(), 'Generate AWB', 'Dispatch Team', 'Same day'),
                $this->row('Payments', (string) PaymentLink::query()->where('status', 'created')->count(), 'Collect Payment', 'Accounts', '24 hrs'),
            ],
            actions: $this->actions(['Create Manual Order', 'Import Abandoned Cart', 'Generate Report']),
        );
    }

    public function orders(string $segment): ErpModulePageData
    {
        $title = str($segment)->replace('-', ' ')->title()->toString();

        return new ErpModulePageData(
            title: $title,
            subtitle: 'Lifecycle queue for '.$title.' with assignment, payment and fulfillment controls.',
            module: 'orders',
            cards: [
                $this->card('Queue Size', $this->orderSegmentCount($segment), 'ti ti-list-details', 'primary'),
                $this->card('Paid', $this->orderQuery()->where('payment_status', PaymentStatus::Paid->value)->count(), 'ti ti-cash', 'success'),
                $this->card('Unpaid', $this->orderQuery()->where('payment_status', PaymentStatus::Pending->value)->count(), 'ti ti-hourglass', 'warning'),
                $this->card('Assigned', $this->orderQuery()->whereNotNull('assigned_to')->count(), 'ti ti-user-check', 'info'),
            ],
            filters: ['Order Source', 'Payment Status', 'Assigned User', 'Date Range'],
            headers: ['Order', 'Customer', 'Source', 'Payment', 'ERP Status'],
            rows: $this->orderRows($segment),
            actions: $this->actions(['Assign', 'Send Payment Link', 'Convert', 'Reject']),
        );
    }

    public function packing(): ErpModulePageData
    {
        return new ErpModulePageData(
            title: 'Packing Queue',
            subtitle: 'Start packing, checklist verification, invoice/label printing and ready-to-dispatch handoff.',
            module: 'packing',
            cards: [
                $this->card('Packing Pending', $this->ordersByStatus(OrderStatus::Verified->value), 'ti ti-package', 'primary'),
                $this->card('Packed', $this->ordersByStatus(OrderStatus::Packed->value), 'ti ti-packages', 'success'),
                $this->card('Ready Dispatch', $this->ordersByStatus(OrderStatus::Packed->value), 'ti ti-truck-loading', 'teal'),
                $this->card('Checklist Items', 0, 'ti ti-checkbox', 'info'),
            ],
            filters: ['Warehouse', 'Packing Status', 'Payment Status', 'Date Range'],
            headers: ['Order', 'Customer', 'Items', 'Payment', 'Packing Action'],
            rows: $this->orderRows('packing'),
            actions: $this->actions(['Start Packing', 'Mark Packed', 'Print Invoice', 'Print Label']),
        );
    }

    public function shiprocket(string $segment): ErpModulePageData
    {
        return new ErpModulePageData(
            title: str($segment)->replace('-', ' ')->title()->prepend('Shiprocket ')->toString(),
            subtitle: 'Shiprocket order, shipment, AWB, pickup, NDR and RTO operations.',
            module: 'shiprocket',
            cards: [
                $this->card('Shipments', $this->shipmentQuery()->count(), 'ti ti-truck-delivery', 'primary'),
                $this->card('AWB Generated', $this->shipmentQuery()->whereNotNull('awb_code')->count(), 'ti ti-barcode', 'info'),
                $this->card('NDR Open', $this->shipmentExceptionQuery()->where('type', 'ndr')->where('status', 'open')->count(), 'ti ti-alert-circle', 'danger'),
                $this->card('RTO Open', $this->shipmentExceptionQuery()->where('type', 'rto')->where('status', 'open')->count(), 'ti ti-rotate-clockwise', 'warning'),
            ],
            filters: ['Courier', 'AWB', 'Status', 'Date Range'],
            headers: ['Order', 'AWB', 'Courier', 'Current Status', 'Next Action'],
            rows: $this->shipmentRows(),
            actions: $this->actions(['Create Shipment', 'Generate AWB', 'Schedule Pickup', 'Track']),
        );
    }

    public function payments(): ErpModulePageData
    {
        return new ErpModulePageData(
            title: 'Payment Collection',
            subtitle: 'PayU payment links, transactions, failures, refunds, COD and manual collection.',
            module: 'payments',
            cards: [
                $this->card('Transactions', PaymentTransaction::query()->count(), 'ti ti-receipt', 'primary'),
                $this->card('Payment Links', PaymentLink::query()->count(), 'ti ti-link', 'info'),
                $this->card('Paid Amount', (float) PaymentTransaction::query()->where('status', 'paid')->sum('amount'), 'ti ti-cash', 'success'),
                $this->card('Pending', PaymentLink::query()->where('status', 'created')->count(), 'ti ti-clock', 'warning'),
            ],
            filters: ['Provider', 'Payment Mode', 'Status', 'Date Range'],
            headers: ['Txn / Link Ref', 'mihpayid', 'Bank Ref No.', 'Amount', 'Status'],
            rows: $this->paymentRows(),
            actions: $this->actions(['Generate Link', 'Resend Link', 'Manual Payment', 'Refund']),
        );
    }

    public function simple(string $module, string $title, string $subtitle): ErpModulePageData
    {
        return new ErpModulePageData(
            title: $title,
            subtitle: $subtitle,
            module: $module,
            cards: [
                $this->card('Configured', 0, 'ti ti-settings', 'primary'),
                $this->card('Active', 0, 'ti ti-circle-check', 'success'),
                $this->card('Pending Review', 0, 'ti ti-clock', 'warning'),
                $this->card('Issues', 0, 'ti ti-alert-triangle', 'danger'),
            ],
            filters: ['Status', 'Owner', 'Date Range'],
            headers: ['Module', 'Purpose', 'Status', 'Owner', 'Action'],
            rows: [
                $this->row($title, 'Dynamic module ready', 'Configure', 'Admin', 'Open'),
            ],
            actions: $this->actions(['Add', 'Export', 'Configure']),
        );
    }

    /**
     * @return array{label: string, value: int|float|string, icon: string, color: string}
     */
    private function card(string $label, int|float|string $value, string $icon, string $color): array
    {
        return compact('label', 'value', 'icon', 'color');
    }

    /**
     * @return array<string, string>
     */
    private function row(string $first, string $second, string $third, string $fourth, string $fifth): array
    {
        return [
            'first' => $first,
            'second' => $second,
            'third' => $third,
            'fourth' => $fourth,
            'fifth' => $fifth,
        ];
    }

    /**
     * @return list<array{label: string, icon: string, style: string}>
     */
    private function actions(array $labels): array
    {
        return collect($labels)
            ->map(fn (string $label): array => ['label' => $label, 'icon' => 'ti ti-circle-plus', 'style' => 'primary'])
            ->values()
            ->all();
    }

    private function ordersByStatus(string $status): int
    {
        return $this->orderQuery()->where('status', $status)->count();
    }

    private function orderSegmentCount(string $segment): int
    {
        return $this->orderSegmentQuery($segment)->count();
    }

    /**
     * @return list<array<string, int|float|string|null>>
     */
    private function orderRows(string $segment): array
    {
        $orders = $this->orderSegmentQuery($segment)
            ->with('customer')
            ->latest()
            ->limit(10)
            ->get();
        $rows = [];

        foreach ($orders as $order) {
            $rows[] = [
                'first' => $order->order_number,
                'second' => $order->customer->name ?? 'Guest',
                'third' => $order->source ?? 'shopify',
                'fourth' => $order->payment_status,
                'fifth' => $order->status,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, int|float|string|null>>
     */
    private function shipmentRows(): array
    {
        $shipments = $this->shipmentQuery()
            ->with('order')
            ->latest()
            ->limit(10)
            ->get();
        $rows = [];

        foreach ($shipments as $shipment) {
            $rows[] = [
                'first' => $shipment->order?->order_number,
                'second' => $shipment->awb_code,
                'third' => $shipment->courier_name,
                'fourth' => (string) $shipment->current_status,
                'fifth' => 'Track',
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, int|float|string|null>>
     */
    private function paymentRows(): array
    {
        return Payment::query()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Payment $payment): array => [
                'first' => $payment->provider_order_id ?: '-',
                'second' => $payment->mihpayid() ?: '-',
                'third' => $payment->bankReferenceNumber() ?: '-',
                'fourth' => ($payment->currency ?: 'INR').' '.number_format((float) $payment->amount, 2),
                'fifth' => $payment->status,
            ])
            ->values()
            ->all();
    }

    /**
     * @return Builder<Order>
     */
    private function orderQuery(): Builder
    {
        return $this->staffDataScope->applyAssignedScope(Order::query(), 'orders', createdColumn: null);
    }

    /**
     * @return Builder<Order>
     */
    private function orderSegmentQuery(string $segment): Builder
    {
        return match ($segment) {
            'shopify-orders' => $this->orderQuery()->where('source', 'shopify'),
            'manual-orders' => $this->orderQuery()->whereIn('source', ['manual', 'crm_manual']),
            'paid-orders' => $this->orderQuery()->where('payment_status', PaymentStatus::Paid->value),
            'unpaid-orders' => $this->orderQuery()->where('payment_status', PaymentStatus::Pending->value),
            'assigned-orders' => $this->orderQuery()->whereNotNull('assigned_to'),
            'rejected-orders' => $this->orderQuery()->where('status', OrderStatus::Cancelled->value),
            default => $this->orderQuery(),
        };
    }

    /**
     * @return Builder<Lead>
     */
    private function leadQuery(): Builder
    {
        return $this->staffDataScope->applyAssignedScope(Lead::query(), 'leads');
    }

    /**
     * @return Builder<Shipment>
     */
    private function shipmentQuery(): Builder
    {
        return Shipment::query()
            ->whereHas('order', fn (Builder $order): Builder => $this->staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null));
    }

    /**
     * @return Builder<ShipmentException>
     */
    private function shipmentExceptionQuery(): Builder
    {
        return ShipmentException::query()
            ->whereHas('shipment.order', fn (Builder $order): Builder => $this->staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null));
    }
}
