<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/db.php';

$category = isset($_GET['category']) && is_string($_GET['category']) ? $_GET['category'] : null;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 30;
$limit = max(1, min(60, $limit));

if ($category !== null && !in_array($category, CHAMPLAIN_ALLOWED_CATEGORIES, true)) {
    json_response([
        'ok' => false,
        'error' => 'Catégorie invalide.',
    ], 422);
}

try {
    $pdo = db();
    $params = [];
    $where = '';

    if ($category !== null) {
        $where = 'WHERE category = :category';
        $params[':category'] = $category;
    }

    $statement = $pdo->prepare(
        "SELECT id, category, source_id, title, url, published_at, content_hash, notified_at, created_at
         FROM feed_items
         {$where}
         ORDER BY COALESCE(published_at, created_at) DESC, id DESC
         LIMIT {$limit}"
    );

    $statement->execute($params);
    $items = array_map('format_feed_item', $statement->fetchAll());

    if ($items === []) {
        $items = array_map('format_feed_item', demo_feed_items());
        json_response([
            'ok' => true,
            'demo' => true,
            'items' => $items,
        ]);
    }

    json_response([
        'ok' => true,
        'demo' => false,
        'items' => $items,
    ]);
} catch (Throwable $exception) {
    json_response([
        'ok' => true,
        'demo' => true,
        'warning' => $exception->getMessage(),
        'items' => array_map('format_feed_item', demo_feed_items()),
    ]);
}

function format_feed_item(array $item): array
{
    return [
        'id' => isset($item['id']) ? (int) $item['id'] : null,
        'category' => (string) $item['category'],
        'source_id' => (string) $item['source_id'],
        'title' => (string) $item['title'],
        'url' => (string) $item['url'],
        'published_at' => db_datetime_to_iso($item['published_at'] ?? null),
        'content_hash' => (string) $item['content_hash'],
        'notified_at' => db_datetime_to_iso($item['notified_at'] ?? null),
        'created_at' => db_datetime_to_iso($item['created_at'] ?? null),
        'demo' => (bool) ($item['demo'] ?? false),
    ];
}
