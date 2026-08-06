<?php

namespace App\DTOs;

use Illuminate\Http\Request;

final readonly class OrderFilterData
{
    public function __construct(
        public ?string $search,
        public ?int $customerId,
        public ?string $status,
        public ?string $paymentStatus,
        public ?string $recoveryType,
        public ?string $shiprocketPushStatus,
        public ?int $channelId,
        public ?string $segment = null,
        public int $perPage = 15,
    ) {}

    public static function fromRequest(Request $request, ?string $segment = null): self
    {
        return new self(
            search: $request->filled('search') ? $request->string('search')->toString() : null,
            customerId: $request->filled('customer_id') && is_numeric($request->input('customer_id')) ? (int) $request->input('customer_id') : null,
            status: $request->filled('status') ? $request->string('status')->toString() : null,
            paymentStatus: $request->filled('payment_status') ? $request->string('payment_status')->toString() : null,
            recoveryType: $request->filled('recovery_type') ? $request->string('recovery_type')->toString() : null,
            shiprocketPushStatus: $request->filled('shiprocket_push_status') ? $request->string('shiprocket_push_status')->toString() : null,
            channelId: $request->filled('channel_id') && is_numeric($request->input('channel_id')) ? (int) $request->input('channel_id') : null,
            segment: $segment,
        );
    }
}
