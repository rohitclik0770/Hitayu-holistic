<?php

namespace App\DTOs;

use Illuminate\Http\Request;

final readonly class OrderFilterData
{
    public function __construct(
        public ?string $search,
        public ?string $status,
        public ?string $paymentStatus,
        public ?string $recoveryType,
        public ?string $segment = null,
        public int $perPage = 15,
    ) {}

    public static function fromRequest(Request $request, ?string $segment = null): self
    {
        return new self(
            search: $request->filled('search') ? $request->string('search')->toString() : null,
            status: $request->filled('status') ? $request->string('status')->toString() : null,
            paymentStatus: $request->filled('payment_status') ? $request->string('payment_status')->toString() : null,
            recoveryType: $request->filled('recovery_type') ? $request->string('recovery_type')->toString() : null,
            segment: $segment,
        );
    }
}
