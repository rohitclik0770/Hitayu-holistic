<?php

namespace App\Enums;

enum ShipmentStatus: string
{
    case Pending = 'pending';
    case Created = 'created';
    case AwbAssigned = 'awb_assigned';
    case PickupScheduled = 'pickup_scheduled';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Undelivered = 'undelivered';
    case Delivered = 'delivered';
    case Ndr = 'ndr';
    case Rto = 'rto';
    case RtoDelivered = 'rto_delivered';
    case Cancelled = 'cancelled';
    case Exception = 'exception';
}
