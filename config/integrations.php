<?php

return [
    'providers' => [
        'shopify' => [
            'name' => 'Shopify',
            'description' => 'Storefront order sync and webhook verification.',
            'icon' => 'ti ti-brand-shopify',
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
                'storefront_access_token' => [
                    'label' => 'Storefront Access Token',
                    'env' => 'SHOPIFY_STOREFRONT_ACCESS_TOKEN',
                    'value' => env('SHOPIFY_STOREFRONT_ACCESS_TOKEN', env('SHOPIFY_ACCESS_TOKEN')),
                    'required' => true,
                    'secret' => true,
                ],
            ],
        ],
        'shiprocket' => [
            'name' => 'Shiprocket',
            'description' => 'Shipment creation, pickup location and tracking callbacks.',
            'icon' => 'ti ti-truck-delivery',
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
                    'value' => env('SHIPROCKET_WEBHOOK_TOKEN'),
                    'required' => false,
                    'secret' => true,
                ],
                'pickup_location' => [
                    'label' => 'Pickup Location',
                    'env' => 'SHIPROCKET_PICKUP_LOCATION',
                    'value' => env('SHIPROCKET_PICKUP_LOCATION'),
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
                    'value' => env('SMS_PROVIDER'),
                    'required' => true,
                ],
                'api_key' => [
                    'label' => 'API Key',
                    'env' => 'SMS_API_KEY',
                    'value' => env('SMS_API_KEY'),
                    'required' => true,
                    'secret' => true,
                ],
                'api_token' => [
                    'label' => 'API Token',
                    'env' => 'SMS_API_TOKEN',
                    'value' => env('SMS_API_TOKEN'),
                    'required' => false,
                    'secret' => true,
                ],
                'sender_id' => [
                    'label' => 'Sender ID',
                    'env' => 'SMS_SENDER_ID',
                    'value' => env('SMS_SENDER_ID'),
                    'required' => true,
                ],
            ],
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
