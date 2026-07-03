<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use JsonException;

class EcommerceChannelsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws JsonException
     */
    public function run(): void
    {
        DB::table('ecommerce_channels')->upsert(
            [
                [
                    'provider' => 'shopify',
                    'code' => 'hitayu-shopify',
                    'name' => 'Hitayu (Shopify)',
                    'store_domain' => '4a127f-2.myshopify.com',
                    'domain_aliases' => json_encode([
                        'hitayuholistic.com',
                        'www.hitayuholistic.com',
                    ], JSON_THROW_ON_ERROR),
                    'external_channel_id' => '5368',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],

                [
                    'provider' => 'shopify',
                    'code' => 'hitayu-shopify-1',
                    'name' => 'Hitayu (Shopify_1)',
                    // Replace with actual .myshopify.com
                    'store_domain' => 'xxxx.myshopify.com',
                    'domain_aliases' => json_encode([
                        'hitayuholistichealthcare.com',
                        'www.hitayuholistichealthcare.com',
                    ], JSON_THROW_ON_ERROR),
                    'external_channel_id' => '6407',
                    'is_active' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],

                [
                    'provider' => 'shopify',
                    'code' => 'hitayu-shopify-2',
                    'name' => 'Hitayu (Shopify_2)',
                    // Replace with actual .myshopify.com
                    'store_domain' => 'yyyy.myshopify.com',
                    'domain_aliases' => json_encode([
                        'hitayu.uk',
                        'www.hitayu.uk',
                    ], JSON_THROW_ON_ERROR),
                    'external_channel_id' => '8498',
                    'is_active' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ],
            ['code'],
            [
                'name',
                'store_domain',
                'domain_aliases',
                'external_channel_id',
                'is_active',
                'updated_at',
            ]
        );
    }
}
