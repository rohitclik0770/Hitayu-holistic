<?php

namespace Tests\Unit;

use App\DTOs\OrderFilterData;
use App\Models\EcommerceChannel;
use App\Services\EcommerceChannelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class OrderFilterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_from_request(): void
    {
        $request = Request::create('/orders', 'GET', [
            'status' => 'verified',
            'payment_status' => 'paid',
            'channel_id' => '3',
        ]);

        $data = OrderFilterData::fromRequest($request);

        $this->assertSame('verified', $data->status);
        $this->assertSame('paid', $data->paymentStatus);
        $this->assertSame(3, $data->channelId);
        $this->assertSame(15, $data->perPage);
    }

    public function test_channel_service_resolves_shopify_domain_aliases(): void
    {
        $channel = EcommerceChannel::where('code', 'hitayu-shopify')->firstOrFail();

        $service = app(EcommerceChannelService::class);

        $this->assertSame($channel->id, $service->resolveForShopifyPayload([], [
            'x-shopify-shop-domain' => ['4a127f-2.myshopify.com'],
        ])?->id);
        $this->assertSame($channel->id, $service->resolveForShopifyPayload([
            'shop_domain' => 'https://www.hitayuholistic.com/',
        ])?->id);
    }
}
