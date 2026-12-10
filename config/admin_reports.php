<?php

return [
    'daily' => [
        'title' => 'Sales analysis',
        'icon' => 'graph-up',
        'description' => 'Completed order value by day and currency, with online and COD portions.',
        'basis' => 'Grouped by completion date, or creation date for older deliveries missing a completion date. Value includes shipping. Costs and expenses are not recorded.',
        'columns' => ['Day', 'Currency', 'Delivered', 'Order value', 'Online portion', 'COD portion'],
        'numeric' => [2, 3, 4, 5],
        'money' => [3, 4, 5],
    ],
    'orders' => [
        'title' => 'Order register',
        'icon' => 'box-seam',
        'description' => 'Order numbers, customers, delivery status and order values.',
        'basis' => 'Filtered by order creation date. Choose a status to review completed, cancelled or open orders. Rider filters the current assignment.',
        'columns' => ['Order', 'Created', 'Customer', 'Phone', 'City', 'Rider', 'Status', 'Payment', 'Currency', 'Total'],
        'numeric' => [0, 9],
        'money' => [9],
    ],
    'customers' => [
        'title' => 'Customer overview',
        'icon' => 'people',
        'description' => 'Customer order counts, products bought, cancellations and completed value.',
        'basis' => 'Filtered by order creation date and grouped by phone number and currency. Products bought counts quantities from delivered orders. Ranked by completed value within each currency. Completed value includes shipping.',
        'columns' => ['Customer', 'Phone', 'Currency', 'Orders', 'Delivered', 'Open', 'Cancelled', 'Completed value', 'Last order', 'Products bought'],
        'numeric' => [3, 4, 5, 6, 7, 9],
        'money' => [7],
    ],
    'riders' => [
        'title' => 'Rider performance',
        'icon' => 'person-check',
        'description' => 'Assigned workload, completed deliveries, open jobs and cancellations.',
        'basis' => 'Orders whose latest activity falls in the period, using completion date for delivered orders and last update for other orders. Grouped by current assigned rider. City filters the delivery destination.',
        'columns' => ['Rider', 'Name', 'Duty status', 'Assigned', 'Delivered', 'Open', 'Cancelled'],
        'numeric' => [0, 3, 4, 5, 6],
        'money' => [],
    ],
];
