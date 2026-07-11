<?php

namespace App\Enums;

enum ShipmentStatus: string
{
    case Pending = 'pending';
    case Created = 'created';
    case New = 'new';
    case AwbAssigned = 'awb_assigned';
    case LabelGenerated = 'label_generated';
    case ManifestGenerated = 'manifest_generated';
    case PickupScheduled = 'pickup_scheduled';
    case PickupQueued = 'pickup_queued';
    case PickupException = 'pickup_exception';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case ReachedDestinationHub = 'reached_destination_hub';
    case Undelivered = 'undelivered';
    case Delivered = 'delivered';
    case Ndr = 'ndr';
    case Rto = 'rto';
    case RtoInTransit = 'rto_in_transit';
    case RtoDelivered = 'rto_delivered';
    case Cancelled = 'cancelled';
    case Exception = 'exception';

    /**
     * @return array<string, string>
     */
    public static function shiprocketStages(): array
    {
        return [
            'new' => 'New',
            'ready-to-ship' => 'Ready To Ship',
            'pickups-manifests' => 'Pickups & Manifests',
            'in-transit' => 'In Transit',
            'delivered' => 'Delivered',
            'rto' => 'RTO',
            'all' => 'All',
        ];
    }

    /**
     * @return list<self>
     */
    public static function forShiprocketStage(string $stage): array
    {
        return match ($stage) {
            'new' => [self::Pending, self::Created, self::New],
            'ready-to-ship' => [self::AwbAssigned, self::LabelGenerated],
            'pickups-manifests' => [
                self::ManifestGenerated,
                self::PickupQueued,
                self::PickupScheduled,
                self::PickupException,
                self::PickedUp,
            ],
            'in-transit' => [
                self::InTransit,
                self::OutForDelivery,
                self::ReachedDestinationHub,
                self::Ndr,
                self::Undelivered,
                self::Exception,
            ],
            'delivered' => [self::Delivered],
            'rto' => [self::Rto, self::RtoInTransit, self::RtoDelivered],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function valuesForShiprocketStage(string $stage): array
    {
        return array_map(
            fn (self $status): string => $status->value,
            self::forShiprocketStage($stage)
        );
    }

    public function shiprocketLabel(): string
    {
        return match ($this) {
            self::Pending, self::Created, self::New => 'New',
            self::AwbAssigned => 'AWB Assigned',
            self::LabelGenerated => 'Label Generated',
            self::ManifestGenerated => 'Manifest Generated',
            self::PickupQueued => 'Pickup Queued',
            self::PickupScheduled => 'Pickup Scheduled',
            self::PickupException => 'Pickup Exception',
            self::PickedUp => 'Picked Up',
            self::InTransit => 'In Transit',
            self::OutForDelivery => 'Out For Delivery',
            self::ReachedDestinationHub => 'Reached Destination Hub',
            self::Undelivered => 'Undelivered',
            self::Delivered => 'Delivered',
            self::Ndr => 'NDR',
            self::Rto => 'RTO Initiated',
            self::RtoInTransit => 'RTO In Transit',
            self::RtoDelivered => 'RTO Delivered',
            self::Cancelled => 'Cancelled',
            self::Exception => 'Shipment Exception',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Delivered => 'success',
            self::Rto, self::RtoInTransit, self::RtoDelivered, self::Cancelled => 'danger',
            self::Ndr, self::Undelivered, self::Exception, self::PickupException => 'danger',
            self::InTransit, self::OutForDelivery, self::ReachedDestinationHub, self::PickedUp => 'info',
            self::AwbAssigned, self::LabelGenerated, self::ManifestGenerated, self::PickupQueued, self::PickupScheduled => 'primary',
            default => 'warning',
        };
    }

    public function shiprocketActionLabel(): string
    {
        return match ($this) {
            self::Pending, self::Created, self::New => 'Ship Now',
            self::AwbAssigned, self::LabelGenerated => 'Download Manifest',
            self::ManifestGenerated, self::PickupQueued, self::PickupScheduled, self::PickupException, self::PickedUp => 'Download Manifest',
            self::Delivered => 'Create Return',
            self::Rto, self::RtoInTransit, self::RtoDelivered => 'View RTO',
            default => 'Track Order',
        };
    }

    /**
     * True once the courier has physically taken possession of the shipment (or it has
     * reached a terminal state after that point) — items/amount can no longer be edited
     * or pushed as a Shiprocket order update past this point.
     */
    public function isShipped(): bool
    {
        return in_array($this, [
            self::PickedUp,
            self::InTransit,
            self::OutForDelivery,
            self::ReachedDestinationHub,
            self::Undelivered,
            self::Delivered,
            self::Ndr,
            self::Rto,
            self::RtoInTransit,
            self::RtoDelivered,
            self::Exception,
        ], true);
    }
}
