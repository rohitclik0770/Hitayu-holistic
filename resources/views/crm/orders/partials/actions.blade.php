@php
    $payment = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : $order->payment_status;
    $isAbandoned = $order->source === 'shopify_abandoned_checkout';
    $isConverted = in_array('converted_to_order', (array) $order->tags, true);
    $isUnpaid = $payment !== 'paid';
    $isConfirmedUnpaid = ($segment ?? null) === 'confirmed-orders' && $isUnpaid;
    $gateways = array_map('strtolower', (array) data_get($order->raw_payload, 'payment_gateway_names', []));
    $gateway = strtolower((string) data_get($order->raw_payload, 'gateway', ''));
    $isCodOrder = $order->source === 'shopify' && (str_contains($gateway, 'cod') || str_contains($gateway, 'cash on delivery') || collect($gateways)->contains(fn ($value) => str_contains($value, 'cod') || str_contains($value, 'cash on delivery')));
    $showPaymentChoiceActions = $isUnpaid && ! $isConverted && ($isConfirmedUnpaid || $isAbandoned || (in_array(($segment ?? null), ['abandoned-orders', 'cod-orders'], true) && $isCodOrder));
    $openPaymentLink = $order->paymentLinks->first(fn ($link) => in_array($link->status, ['created', 'sent'], true));
    $canManageOrder = user_can('orders.verify');
    $canCallCustomer = $canManageOrder && $isUnpaid;
    $shipment = $order->shipment;
    $hasShiprocketHandoff = $shipment && ($shipment->shiprocket_order_id || $shipment->shipment_id || $shipment->awb_code);
    $orderStatus = $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status;
    $canPushShiprocket = user_can('shipments.manage') && ! $hasShiprocketHandoff && ! in_array($orderStatus, ['CANCELLED', 'DELIVERED', 'REFUNDED'], true);
    $refundDueAmount = round(max(0, (float) data_get($order->raw_payload, 'refund_due_amount', 0)), 2);
    $refundConfirmation = 'REFUND '.number_format($refundDueAmount, 2, '.', '');
@endphp

<div class="d-flex justify-content-end flex-wrap gap-1">
    <div class="dropdown">
        <button class="btn btn-sm {{ $isConfirmedUnpaid ? 'btn-warning' : 'btn-outline-primary' }} dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
            Actions
        </button>
        <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 230px;">
            <a href="{{ route('orders.show', $order) }}" class="dropdown-item">
                <i class="ti ti-eye me-1"></i>View Order
            </a>
            @if ($canManageOrder)
                <div class="dropdown-divider"></div>
                <a href="{{ route('orders.edit', $order) }}" class="dropdown-item">
                    <i class="ti ti-edit me-1"></i>Edit Order
                </a>
                @if ($canCallCustomer)
                    <form method="POST" action="{{ route('orders.call-customer', $order) }}">
                        @csrf
                        <button type="submit" class="dropdown-item">
                            <i class="ti ti-phone-call me-1"></i>Call Customer via IVR
                        </button>
                    </form>
                @endif
            @endif
            @if ($showPaymentChoiceActions && $canManageOrder)
                <form method="POST" action="{{ route('orders.pay-now', $order) }}">
                    @csrf
                    <input type="hidden" name="remarks" value="Pay Now and convert from confirmed unpaid order.">
                    <button type="submit" class="dropdown-item">
                        <i class="ti ti-credit-card me-1"></i>Pay Now & Convert
                    </button>
                </form>
                <form method="POST" action="{{ route('orders.pay-later', $order) }}">
                    @csrf
                    <input type="hidden" name="remarks" value="COD accepted. Customer will pay at delivery.">
                    <button type="submit" class="dropdown-item">
                        <i class="ti ti-clock-dollar me-1"></i>Pay Later / Keep COD
                    </button>
                </form>
                <button type="button" class="dropdown-item js-order-partial-payment" data-action-url="{{ route('orders.pay-partial', $order) }}" data-order-total="{{ number_format((float) $order->grand_total, 2, '.', '') }}" data-order-total-label="{{ $order->currency ?: 'INR' }} {{ number_format((float) $order->grand_total, 2) }}">
                    <i class="ti ti-cash me-1"></i>Record Partial & Confirm
                </button>
                <div class="dropdown-divider"></div>
                <button type="button" class="dropdown-item text-danger js-order-reject" data-action-url="{{ route('orders.reject', $order) }}">
                    <i class="ti ti-ban me-1"></i>Rejected by Customer
                </button>
            @endif
            @if ($openPaymentLink)
                <div class="dropdown-divider"></div>
                <a href="{{ $openPaymentLink->url }}" target="_blank" class="dropdown-item">
                    <i class="ti ti-link me-1"></i>Pay Link
                </a>
                @if ($canManageOrder)
                    <form method="POST" action="{{ route('orders.resend-payment-link', $order) }}">
                        @csrf
                        <input type="hidden" name="payment_link_id" value="{{ $openPaymentLink->id }}">
                        <button type="submit" class="dropdown-item">
                            <i class="ti ti-send me-1"></i>Resend Payment Link
                        </button>
                    </form>
                @endif
            @endif
            @if ($canPushShiprocket)
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('orders.push-shiprocket', $order) }}">
                    @csrf
                    <input type="hidden" name="remarks" value="Order reviewed in CRM and pushed to Shiprocket.">
                    <button type="submit" class="dropdown-item">
                        <i class="ti ti-truck-delivery me-1"></i>Push to Shiprocket
                    </button>
                </form>
            @endif
            @if (user_can('payments.refund') && $refundDueAmount > 0)
                <div class="dropdown-divider"></div>
                <button type="button" class="dropdown-item text-danger js-order-payu-refund"
                    data-action-url="{{ route('orders.refund-payu', $order) }}"
                    data-refund-amount="{{ number_format($refundDueAmount, 2, '.', '') }}"
                    data-refund-label="{{ $order->currency ?: 'INR' }} {{ number_format($refundDueAmount, 2) }}"
                    data-confirmation="{{ $refundConfirmation }}"
                    data-order-number="{{ $order->order_number }}">
                    <i class="ti ti-rotate-clockwise me-1"></i>Refund via PayU
                </button>
            @endif
        </div>
    </div>
    @if ($isUnpaid && $canManageOrder)
        <div class="dropdown">
            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                <i class="ti ti-user-plus"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-3" style="width: 260px;">
                <form method="POST" action="{{ route('orders.assign', $order) }}" class="d-grid gap-2">
                    @csrf
                    <label class="form-label mb-0 small">Assign Staff</label>
                    <select name="assigned_to" class="form-select form-select-sm" required>
                        <option value="">Select staff</option>
                        @foreach ($assigneeOptions as $user)
                            <option value="{{ $user->id }}" @selected($order->assigned_to === $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks">
                    <button type="submit" class="btn btn-sm btn-primary">Assign</button>
                </form>
            </div>
        </div>
    @endif
</div>
