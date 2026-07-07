<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/db.php';

require_http_method('POST');

$data = read_json_body();
$endpointHash = endpoint_hash_from_payload($data);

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
         SET disabled_at = NOW(), updated_at = NOW()
         WHERE endpoint_hash = :endpoint_hash'
    );

    $statement->execute([':endpoint_hash' => $endpointHash]);

    json_response([
        'ok' => true,
        'endpoint_hash' => $endpointHash,
    ]);
} catch (Throwable $exception) {
    json_response([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 500);
}
