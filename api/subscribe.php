<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/db.php';

require_http_method('POST');

$data = read_json_body();
$subscription = extract_subscription($data);
$preferences = validate_preferences($data['preferences'] ?? null);

try {
    $pdo = db();
    $statement = $pdo->prepare(
        'INSERT INTO push_subscriptions
            (endpoint_hash, endpoint, p256dh, auth, preferences_json, user_agent, created_at, updated_at, disabled_at)
         VALUES
            (:endpoint_hash, :endpoint, :p256dh, :auth, :preferences_json, :user_agent, NOW(), NOW(), NULL)
         ON DUPLICATE KEY UPDATE
            endpoint = VALUES(endpoint),
            p256dh = VALUES(p256dh),
            auth = VALUES(auth),
            preferences_json = VALUES(preferences_json),
            user_agent = VALUES(user_agent),
            updated_at = NOW(),
            disabled_at = NULL'
    );

    $statement->execute([
        ':endpoint_hash' => $subscription['endpoint_hash'],
        ':endpoint' => $subscription['endpoint'],
        ':p256dh' => $subscription['p256dh'],
        ':auth' => $subscription['auth'],
        ':preferences_json' => json_encode($preferences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':user_agent' => user_agent(),
    ]);

    json_response([
        'ok' => true,
        'endpoint_hash' => $subscription['endpoint_hash'],
        'preferences' => $preferences,
    ]);
} catch (Throwable $exception) {
    json_response([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 500);
}
