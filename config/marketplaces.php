<?php

return [
    'ozon' => [
        'fixture' => env('OZON_FIXTURE', database_path('fixtures/marketplaces/ozon_transactions.json')),
    ],
    'wb' => [
        'fixture' => env('WB_FIXTURE', database_path('fixtures/marketplaces/wb_report_detail.json')),
    ],
];
