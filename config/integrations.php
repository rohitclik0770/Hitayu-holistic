<?php

return [
    'providers' => [
        'shopify' => [
            'name' => 'Shopify',
            'description' => 'Admin API sync and webhook verification.',
            'icon' => 'ti ti-brand-shopify',
            'toggles' => [
                'product_inventory_sync_enabled' => [
                    'label' => 'Product Sync',
                    'description' => 'Allow Shopify product catalog webhooks and admin product import. Inventory is managed inside CRM.',
                    'default' => true,
                ],
                'order_sync_enabled' => [
                    'label' => 'Order Sync',
                    'description' => 'Allow Shopify order webhooks and admin order import.',
                    'default' => false,
                ],
                'customer_sync_enabled' => [
                    'label' => 'Customer Sync',
                    'description' => 'Allow Shopify customer webhooks and admin customer import.',
                    'default' => true,
                ],
                'checkout_sync_enabled' => [
                    'label' => 'Abandoned Checkout Sync',
                    'description' => 'Allow Shopify checkout/customer recovery imports.',
                    'default' => true,
                ],
            ],
            'keys' => [
                'store_domain' => [
                    'label' => 'Store Domain',
                    'env' => 'SHOPIFY_STORE_DOMAIN',
                    'value' => env('SHOPIFY_STORE_DOMAIN'),
                    'required' => true,
                ],
                'webhook_secret' => [
                    'label' => 'Webhook Secret',
                    'env' => 'SHOPIFY_WEBHOOK_SECRET',
                    'value' => env('SHOPIFY_WEBHOOK_SECRET'),
                    'required' => true,
                    'secret' => true,
                ],
                'admin_access_token' => [
                    'label' => 'Admin Access Token',
                    'env' => 'SHOPIFY_ADMIN_ACCESS_TOKEN',
                    'value' => env('SHOPIFY_ADMIN_ACCESS_TOKEN'),
                    'required' => true,
                    'secret' => true,
                ],
                'admin_client_id' => [
                    'label' => 'Admin Client ID',
                    'env' => 'SHOPIFY_ADMIN_CLIENT_ID',
                    'value' => env('SHOPIFY_ADMIN_CLIENT_ID', env('SHOPIFY_API_KEY')),
                    'required' => false,
                ],
                'admin_client_secret' => [
                    'label' => 'Admin Client Secret',
                    'env' => 'SHOPIFY_ADMIN_CLIENT_SECRET',
                    'value' => env('SHOPIFY_ADMIN_CLIENT_SECRET', env('SHOPIFY_API_SECRET')),
                    'required' => false,
                    'secret' => true,
                ],
            ],
        ],
        'shiprocket' => [
            'name' => 'Shiprocket',
            'description' => 'Shipment creation, pickup location and tracking callbacks.',
            'icon' => 'ti ti-truck-delivery',
            'toggles' => [
                'create_orders_enabled' => [
                    'label' => 'Create Shiprocket Orders',
                    'description' => 'Allow CRM/IVR orders to be handed off to Shiprocket.',
                    'default' => true,
                ],
                'sync_enabled' => [
                    'label' => 'Order & Tracking Sync',
                    'description' => 'Allow CRM to pull Shiprocket orders, AWB and tracking details.',
                    'default' => false,
                ],
                'tracking_webhooks_enabled' => [
                    'label' => 'Tracking Webhooks',
                    'description' => 'Allow incoming Shiprocket tracking/NDR webhooks to update CRM orders.',
                    'default' => true,
                ],
                'tracking_webhooks_ivr_orders_enabled' => [
                    'label' => 'Tracking Webhooks For IVR Orders',
                    'description' => 'Allow Shiprocket tracking/NDR webhooks to update orders created from IVR calls.',
                    'default' => true,
                ],
                'tracking_webhooks_shopify_orders_enabled' => [
                    'label' => 'Tracking Webhooks For Shopify Orders',
                    'description' => 'Allow Shiprocket tracking/NDR webhooks to update Shopify-origin orders.',
                    'default' => false,
                ],
            ],
            'keys' => [
                'email' => [
                    'label' => 'Email',
                    'env' => 'SHIPROCKET_EMAIL',
                    'value' => env('SHIPROCKET_EMAIL'),
                    'required' => true,
                ],
                'password' => [
                    'label' => 'Password',
                    'env' => 'SHIPROCKET_PASSWORD',
                    'value' => env('SHIPROCKET_PASSWORD'),
                    'required' => true,
                    'secret' => true,
                ],
                'webhook_token' => [
                    'label' => 'Webhook Token',
                    'env' => 'SHIPROCKET_WEBHOOK_TOKEN',
                    'value' => env('SHIPROCKET_WEBHOOK_TOKEN', 'webhooktesting2026'),
                    'required' => false,
                    'secret' => true,
                ],
                'webhook_queue_enabled' => [
                    'label' => 'Queue Tracking Webhooks',
                    'env' => 'SHIPROCKET_WEBHOOK_QUEUE_ENABLED',
                    'value' => env('SHIPROCKET_WEBHOOK_QUEUE_ENABLED', true),
                    'required' => false,
                ],
                'pickup_location' => [
                    'label' => 'Pickup Location',
                    'env' => 'SHIPROCKET_PICKUP_LOCATION',
                    'value' => env('SHIPROCKET_PICKUP_LOCATION', 'Home'),
                    'required' => true,
                ],
            ],
        ],
        'whatsapp' => [
            'name' => 'WhatsApp',
            'description' => 'Customer notifications, templates and delivery status callbacks.',
            'icon' => 'ti ti-brand-whatsapp',
            'keys' => [
                'provider' => [
                    'label' => 'Provider',
                    'env' => 'WHATSAPP_PROVIDER',
                    'value' => env('WHATSAPP_PROVIDER'),
                    'required' => true,
                ],
                'access_token' => [
                    'label' => 'Access Token',
                    'env' => 'WHATSAPP_ACCESS_TOKEN',
                    'value' => env('WHATSAPP_ACCESS_TOKEN'),
                    'required' => true,
                    'secret' => true,
                ],
                'phone_number_id' => [
                    'label' => 'Phone Number ID',
                    'env' => 'WHATSAPP_PHONE_NUMBER_ID',
                    'value' => env('WHATSAPP_PHONE_NUMBER_ID'),
                    'required' => true,
                ],
                'verify_token' => [
                    'label' => 'Verify Token',
                    'env' => 'WHATSAPP_VERIFY_TOKEN',
                    'value' => env('WHATSAPP_VERIFY_TOKEN'),
                    'required' => true,
                    'secret' => true,
                ],
            ],
        ],
        'sms' => [
            'name' => 'SMS',
            'description' => 'Transactional SMS provider credentials.',
            'icon' => 'ti ti-message',
            'keys' => [
                'provider' => [
                    'label' => 'Provider',
                    'env' => 'SMS_PROVIDER',
                    'value' => env('SMS_PROVIDER', 'smswala'),
                    'required' => true,
                ],
                'url' => [
                    'label' => 'SMS Wale API URL',
                    'env' => 'SMSWALA_API_URL',
                    'value' => env('SMSWALA_API_URL', 'https://sms.smswala.in/app/smsapi/index.php'),
                    'required' => true,
                ],
                'key' => [
                    'label' => 'SMS Wale API Key',
                    'env' => 'SMSWALA_API_KEY',
                    'value' => env('SMSWALA_API_KEY', '36A48BE7E6C629'),
                    'required' => true,
                    'secret' => true,
                ],
                'campaign' => [
                    'label' => 'Campaign',
                    'env' => 'SMSWALA_CAMPAIGN',
                    'value' => env('SMSWALA_CAMPAIGN', 17764),
                    'required' => true,
                ],
                'routeid' => [
                    'label' => 'Route ID',
                    'env' => 'SMSWALA_ROUTE_ID',
                    'value' => env('SMSWALA_ROUTE_ID', 30),
                    'required' => true,
                ],
                'sender' => [
                    'label' => 'Sender ID',
                    'env' => 'SMSWALA_SENDER',
                    'value' => env('SMSWALA_SENDER', env('SMS_SENDER_ID', 'HTYUHC')),
                    'required' => true,
                ],
                'pe_id' => [
                    'label' => 'PE ID',
                    'env' => 'SMSWALA_PE_ID',
                    'value' => env('SMSWALA_PE_ID', '1701178308228792167'),
                    'required' => true,
                ],
                'template_payment_link' => [
                    'label' => 'Payment Link Template ID',
                    'env' => 'SMSWALA_TEMPLATE_PAYMENT_LINK',
                    'value' => env('SMSWALA_TEMPLATE_PAYMENT_LINK', '1707178314300473140'),
                    'required' => false,
                ],
            ],
        ],
        'notifications' => [
            'name' => 'Notifications',
            'description' => 'Payment link delivery gates for IVR and order workflows.',
            'icon' => 'ti ti-bell',
            'toggles' => [
                'payment_links_enabled' => [
                    'label' => 'Send Payment Links',
                    'description' => 'Allow generated payment links to be delivered to customers.',
                    'default' => (bool) env('PAYMENT_LINK_NOTIFICATIONS_ENABLED', false),
                ],
                'payment_links_sms_enabled' => [
                    'label' => 'Payment Links By SMS',
                    'description' => 'Send payment links through SMS Wale when customer phone is available.',
                    'default' => (bool) env('PAYMENT_LINK_SMS_ENABLED', true),
                ],
                'payment_links_whatsapp_enabled' => [
                    'label' => 'Payment Links By WhatsApp',
                    'description' => 'Send payment links through WhatsApp when customer phone is available.',
                    'default' => (bool) env('PAYMENT_LINK_WHATSAPP_ENABLED', true),
                ],
                'payment_links_email_enabled' => [
                    'label' => 'Payment Links By Email',
                    'description' => 'Send payment links through email when customer email is available.',
                    'default' => (bool) env('PAYMENT_LINK_EMAIL_ENABLED', true),
                ],
            ],
            'choices' => [
                'payment_links_delivery_mode' => [
                    'label' => 'Payment Link Delivery Mode',
                    'description' => 'Choose whether enabled payment-link channels send immediately or run through the queue worker.',
                    'default' => env('PAYMENT_LINK_DELIVERY_MODE', 'direct'),
                    'options' => [
                        'direct' => 'Direct',
                        'queue' => 'Queue',
                    ],
                ],
            ],
            'keys' => [],
        ],
        'payment' => [
            'name' => 'Payment',
            'description' => 'Payment gateway credentials and webhook security.',
            'icon' => 'ti ti-credit-card',
            'keys' => [
                'provider' => [
                    'label' => 'Provider',
                    'env' => 'PAYMENT_PROVIDER',
                    'value' => env('PAYMENT_PROVIDER'),
                    'required' => true,
                ],
                'razorpay_key' => [
                    'label' => 'Razorpay Key',
                    'env' => 'RAZORPAY_KEY',
                    'value' => env('RAZORPAY_KEY'),
                    'required' => true,
                ],
                'razorpay_secret' => [
                    'label' => 'Razorpay Secret',
                    'env' => 'RAZORPAY_SECRET',
                    'value' => env('RAZORPAY_SECRET'),
                    'required' => true,
                    'secret' => true,
                ],
                'razorpay_webhook_secret' => [
                    'label' => 'Razorpay Webhook Secret',
                    'env' => 'RAZORPAY_WEBHOOK_SECRET',
                    'value' => env('RAZORPAY_WEBHOOK_SECRET'),
                    'required' => true,
                    'secret' => true,
                ],
                'payu_merchant_key' => [
                    'label' => 'PayU Merchant Key',
                    'env' => 'PAYU_MERCHANT_KEY',
                    'value' => env('PAYU_MERCHANT_KEY'),
                    'required' => false,
                    'secret' => true,
                ],
                'payu_merchant_salt' => [
                    'label' => 'PayU Merchant Salt',
                    'env' => 'PAYU_MERCHANT_SALT',
                    'value' => env('PAYU_MERCHANT_SALT'),
                    'required' => false,
                    'secret' => true,
                ],
                'payu_base_url' => [
                    'label' => 'PayU Base URL',
                    'env' => 'PAYU_BASE_URL',
                    'value' => env('PAYU_BASE_URL', 'https://test.payu.in/_payment'),
                    'required' => false,
                ],
            ],
        ],
        'ivr' => [
            'name' => 'IVR',
            'description' => 'Calling provider and status webhook credentials.',
            'icon' => 'ti ti-phone-call',
            'keys' => [
                'provider' => [
                    'label' => 'Provider',
                    'env' => 'IVR_PROVIDER',
                    'value' => env('IVR_PROVIDER', 'exotel'),
                    'required' => true,
                ],
                'exotel_api_key' => [
                    'label' => 'Exotel API Key',
                    'env' => 'EXOTEL_API_KEY',
                    'value' => env('EXOTEL_API_KEY'),
                    'required' => true,
                    'secret' => true,
                ],
                'exotel_api_token' => [
                    'label' => 'Exotel API Token',
                    'env' => 'EXOTEL_API_TOKEN',
                    'value' => env('EXOTEL_API_TOKEN'),
                    'required' => true,
                    'secret' => true,
                ],
                'exotel_account_sid' => [
                    'label' => 'Exotel Account SID',
                    'env' => 'EXOTEL_ACCOUNT_SID',
                    'value' => env('EXOTEL_ACCOUNT_SID'),
                    'required' => true,
                ],
                'exotel_caller_id' => [
                    'label' => 'Exotel Caller ID',
                    'env' => 'EXOTEL_CALLER_ID',
                    'value' => env('EXOTEL_CALLER_ID'),
                    'required' => true,
                ],
            ],
        ],
    ],
];
