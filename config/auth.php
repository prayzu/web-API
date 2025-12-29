<?php

return [
    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        'api' => [
            'driver' => 'sanctum',
            'provider' => 'users',
            'hash' => false,
        ],

        // Tambahkan guard untuk customer
        'customer' => [
            'driver' => 'sanctum',
            'provider' => 'customers',
            'hash' => false,
        ],

        // Tambahkan guard untuk karyawan
        'karyawan' => [
            'driver' => 'sanctum',
            'provider' => 'karyawans',
            'hash' => false,
        ],

        // Tambahkan guard untuk admin
        'admin' => [
            'driver' => 'sanctum',
            'provider' => 'admins',
            'hash' => false,
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => App\Models\User::class,
        ],

        // Tambahkan provider untuk customer
        'customers' => [
            'driver' => 'eloquent',
            'model' => App\Models\UserCustomer::class,
        ],

        // Tambahkan provider untuk karyawan
        'karyawans' => [
            'driver' => 'eloquent',
            'model' => App\Models\Karyawan::class,
        ],

        // Tambahkan provider untuk admin
        'admins' => [
            'driver' => 'eloquent',
            'model' => App\Models\Admin::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,
];