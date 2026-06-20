<?php

return [
    'superadmin' => [
        'email' => env('SUPERADMIN_EMAIL', 'superadmin@hitayucrm.test'),
        'password' => env('SUPERADMIN_PASSWORD', 'Password@123'),
    ],

    'admin' => [
        'email' => env('ADMIN_EMAIL', 'admin@hitayucrm.test'),
        'password' => env('ADMIN_PASSWORD', 'Password@123'),
    ],
];
