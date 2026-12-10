<?php

return [
    'sections' => [
        'dashboard.view' => [
            'label' => 'Dashboard', 'icon' => 'grid-1x2', 'route' => 'admin.dashboard',
        ],
        'orders.view' => [
            'label' => 'Orders', 'icon' => 'box-seam', 'route' => 'admin.orders.index',
            'active' => 'admin.orders.*', 'except' => 'admin.orders.dailyHistory',
            'actions' => [
                'orders.create' => 'Create orders',
                'orders.edit' => 'Edit orders and their payment details',
                'orders.assign' => 'Assign riders to orders',
                'orders.status' => 'Change order status',
                'orders.cancel' => 'Cancel orders',
                'orders.delete' => 'Delete orders',
            ],
        ],
        'orders.history' => [
            'label' => 'Order History', 'icon' => 'calendar3', 'route' => 'admin.orders.dailyHistory',
        ],
        'riders.view' => [
            'label' => 'Riders', 'icon' => 'people', 'route' => 'admin.riders.index',
            'active' => 'admin.riders.*', 'except' => 'admin.riders.settlements',
            'actions' => [
                'riders.create' => 'Add riders',
                'riders.edit' => 'Edit riders and change duty status',
                'riders.delete' => 'Delete riders',
                'riders.history' => 'View rider delivery history',
                'riders.location' => 'View rider location logs',
                'riders.activity' => 'View rider activity logs',
            ],
        ],
        'cities.view' => [
            'label' => 'Cities', 'icon' => 'geo-alt', 'route' => 'admin.cities.index',
            'active' => 'admin.cities.*',
            'actions' => [
                'cities.create' => 'Add cities',
                'cities.edit' => 'Edit cities and change active status',
                'cities.delete' => 'Delete cities',
            ],
        ],
        'cod.view' => [
            'label' => 'COD Collections', 'icon' => 'cash-stack', 'route' => 'admin.riders.settlements',
            'actions' => [
                'cod.collect' => 'Record rider settlements',
                'cod.delete' => 'Delete rider settlements',
            ],
        ],
        'payments.view' => [
            'label' => 'Online Payments', 'icon' => 'credit-card', 'route' => 'admin.payments.online',
            'actions' => [
                'payments.delete' => 'Remove online payments',
            ],
        ],
        'reports.access' => [
            'label' => 'Reports', 'icon' => 'download', 'route' => 'admin.reports',
            'actions' => [
                'reports.daily' => 'Export sales analysis',
                'reports.orders' => 'Export orders',
                'reports.customers' => 'Export customers',
                'reports.riders' => 'Export riders',
            ],
        ],
    ],

    'legacy' => [
        'orders.manage' => ['orders.view', 'orders.create', 'orders.edit', 'orders.assign', 'orders.status', 'orders.cancel', 'orders.delete'],
        'riders.manage' => ['riders.view', 'riders.create', 'riders.edit', 'riders.delete', 'riders.history', 'riders.location', 'riders.activity'],
        'cities.manage' => ['cities.view', 'cities.create', 'cities.edit', 'cities.delete'],
        'riders.settle' => ['cod.view', 'cod.collect', 'cod.delete'],
        'reports.view' => ['reports.access', 'reports.orders', 'reports.customers', 'reports.riders'],
    ],
];
