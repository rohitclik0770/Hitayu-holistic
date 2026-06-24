<?php

namespace App\Enums;

enum OrderStatus: string
{
    case ShopifyReceived = 'SHOPIFY_RECEIVED';
    case OrderCreated = 'ORDER_CREATED';
    case Confirmed = 'CONFIRMED';
    case PaymentPending = 'PAYMENT_PENDING';
    case PaymentPaid = 'PAYMENT_PAID';
    case VerificationPending = 'VERIFICATION_PENDING';
    case Verified = 'VERIFIED';
    case PicklistCreated = 'PICKLIST_CREATED';
    case Picking = 'PICKING';
    case Packed = 'PACKED';
    case ShipmentCreated = 'SHIPMENT_CREATED';
    case AwbAssigned = 'AWB_ASSIGNED';
    case PickupScheduled = 'PICKUP_SCHEDULED';
    case PickedUp = 'PICKED_UP';
    case InTransit = 'IN_TRANSIT';
    case OutForDelivery = 'OUT_FOR_DELIVERY';
    case Delivered = 'DELIVERED';
    case Ndr = 'NDR';
    case RtoInitiated = 'RTO_INITIATED';
    case RtoReceived = 'RTO_RECEIVED';
    case Cancelled = 'CANCELLED';
    case Refunded = 'REFUNDED';
}
