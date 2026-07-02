<?php

return [
    'ingest_token' => env('PROCUREMENT_INGEST_TOKEN'),
    'ingest_url' => env('PROCUREMENT_INGEST_URL'),
    'scheduler' => [
        'enabled' => filter_var(env('PROCUREMENT_SCRAPE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'time' => env('PROCUREMENT_SCRAPE_TIME', '02:15'),
    ],
    'http' => [
        'timeout' => (int) env('PROCUREMENT_SCRAPE_TIMEOUT', 20),
        'user_agent' => env('PROCUREMENT_SCRAPE_USER_AGENT', 'LedgerApp Procurement Bot/1.0'),
    ],
    'max_candidates_per_page' => (int) env('PROCUREMENT_MAX_CANDIDATES_PER_PAGE', 8),
    'relevance_keywords' => [
        'procurement',
        'tender',
        'bid',
        'e-bid',
        'e bid',
        'quotation',
        'sealed quotation',
        'invitation',
        'letter of invitation',
        'supplier',
        'proposal',
        'proposal opening',
        'proposal accepted',
        'award notice',
        'public procurement',
        'ppp model',
        'expression of interest',
        'दरभाउपत्र',
        'बोलपत्र',
        'बोलपत्र आव्हान',
        'बोलपत्र सूचना',
        'ठेक्का',
        'खरिद',
        'खरीद',
        'सार्वजनिक खरिद',
        'सार्वजनिक खरीद',
        'आशयको सूचना',
        'प्रस्ताव खोल्ने',
        'प्रस्ताब खोलिने',
        'स्वीकृत गर्ने आशय',
        'शिलबन्दी',
        'सम्झौता गर्न आउने',
        'supplier selection',
    ],
    'sources' => [
        'biratnagar' => [
            'municipality_name' => 'Biratnagar Metropolitan City',
            'base_url' => 'https://biratnagarmun.gov.np',
            'pages' => [
                ['type' => 'procurement', 'url' => 'https://biratnagarmun.gov.np/en/public-procurement-tender-notices'],
                ['type' => 'news', 'url' => 'https://biratnagarmun.gov.np/en'],
            ],
        ],
        'sundarharaicha' => [
            'municipality_name' => 'Sundarharaicha Municipality',
            'base_url' => 'https://sundarharaichamun.gov.np',
            'pages' => [
                ['type' => 'procurement', 'url' => 'https://sundarharaichamun.gov.np/public-procurement-tender-notices'],
                ['type' => 'news', 'url' => 'https://sundarharaichamun.gov.np/'],
            ],
        ],
        'urlabari' => [
            'municipality_name' => 'Urlabari Municipality',
            'base_url' => 'https://urlabarimun.gov.np',
            'pages' => [
                ['type' => 'procurement', 'url' => 'https://urlabarimun.gov.np/public-procurement-tender-notices?language=en'],
                ['type' => 'news', 'url' => 'https://urlabarimun.gov.np/?language=en'],
            ],
        ],
        'belbari' => [
            'municipality_name' => 'Belbari Municipality',
            'base_url' => 'https://belbarimun.gov.np',
            'pages' => [
                ['type' => 'procurement', 'url' => 'https://belbarimun.gov.np/ne/public-procurement-tender-notices'],
                ['type' => 'news', 'url' => 'https://belbarimun.gov.np/ne/news-notices'],
            ],
        ],
    ],
];
