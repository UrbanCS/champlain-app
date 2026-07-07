<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/helpers.php';

$config = load_private_config();

json_response([
    'ok' => true,
    'vapidPublicKey' => (string) ($config['vapid']['public_key'] ?? ''),
    'appUrl' => (string) ($config['app_url'] ?? 'https://appchamplain.webactiondemo.ca'),
    'categories' => [
        'news' => category_label('news'),
        'events' => category_label('events'),
        'jobs' => category_label('jobs'),
    ],
    'usingExampleConfig' => (bool) ($config['_using_example_config'] ?? false),
]);
