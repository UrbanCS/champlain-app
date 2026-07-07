<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/db.php';

require_http_method('POST');

$data = read_json_body();
$endpointHash = endpoint_hash_from_payload($data);
$preferences = validate_preferences($data['preferences'] ?? null);

if ($endpointHash === null) {
    json_response([
        'ok' => false,
        'error' => 'Abonnement introuvable dans la requête.',
    ], 422);
}

try {
    $pdo = db();
    $statement = $pdo->prepare(
        'UPDATE push_subscriptions
         SET preferences_json = :preferences_json, updated_at = NOW()
         WHERE endpoint_hash = :endpoint_hash AND disabled_at IS NULL'
    );

    $statement->execute([
        ':preferences_json' => json_encode($preferences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':endpoint_hash' => $endpointHash,
    ]);

    if ($statement->rowCount() === 0) {
        json_response([
            'ok' => false,
            'error' => 'Abonnement actif introuvable.',
        ], 404);
    }

    json_response([
        'ok' => true,
        'endpoint_hash' => $endpointHash,
        'preferences' => $preferences,
    ]);
} catch (Throwable $exception) {
    json_response([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 500);
}
