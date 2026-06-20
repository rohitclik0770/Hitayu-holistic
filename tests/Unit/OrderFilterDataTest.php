<?php

namespace Tests\Unit;

use App\DTOs\OrderFilterData;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class OrderFilterDataTest extends TestCase
{
    public function test_it_builds_from_request(): void
    {
        $request = Request::create('/orders', 'GET', [
            'status' => 'verified',
            'payment_status' => 'paid',
        ]);

        $data = OrderFilterData::fromRequest($request);

        $this->assertSame('verified', $data->status);
        $this->assertSame('paid', $data->paymentStatus);
        $this->assertSame(15, $data->perPage);
    }
}
