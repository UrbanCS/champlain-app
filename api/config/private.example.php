<?php

declare(strict_types=1);

return [
    'database' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'cpaneluser_champlain_pwa',
        'user' => 'cpaneluser_champlain',
        'password' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    'vapid' => [
        'subject' => 'mailto:info@webactiondemo.ca',
        'public_key' => 'CHANGE_ME_PUBLIC_VAPID_KEY',
        'private_key' => 'CHANGE_ME_PRIVATE_VAPID_KEY',
    ],

    'app_url' => 'https://appchamplain.webactiondemo.ca',
    'cron_token' => 'CHANGE_ME_LONG_RANDOM_SECRET',

    'scraper' => [
        'timeout_seconds' => 20,
        'demo_fallback' => true,
        'user_agent' => 'ChamplainPwaDemo/1.0 (+https://appchamplain.webactiondemo.ca)',
    ],
];
