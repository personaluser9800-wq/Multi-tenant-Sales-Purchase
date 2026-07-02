<?php

return [
    'modules' => [
        'sales' => [
            'label' => 'Sales',
            'description' => 'Sales bills and customer billing screens.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'purchases' => [
            'label' => 'Purchases',
            'description' => 'Purchase bills and supplier billing screens.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'payments' => [
            'label' => 'Payments',
            'description' => 'Standalone and mass payment entry.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'ledger_reports' => [
            'label' => 'Ledger & Reports',
            'description' => 'Dashboard ledger widgets, ledgers, and business reports.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'inventory' => [
            'label' => 'Inventory',
            'description' => 'Items, stock movement, and stock reports.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'hr_payroll' => [
            'label' => 'HR & Payroll',
            'description' => 'Employees, employee salaries, and payroll settings.',
            'dependencies' => ['master_data'],
            'default' => true,
        ],
        'master_data' => [
            'label' => 'Master Data',
            'description' => 'Parties, accounts, and reusable setup records.',
            'dependencies' => [],
            'default' => true,
        ],
        'restaurant' => [
            'label' => 'Restaurant',
            'description' => 'Dine-in tables, kitchen orders, and restaurant bill processing.',
            'dependencies' => ['inventory', 'master_data'],
            'default' => false,
        ],
        'procurement_news' => [
            'label' => 'Procurement',
            'description' => 'Municipal procurement news, tenders, and related bidder notices.',
            'dependencies' => [],
            'default' => false,
        ],
    ],
];
