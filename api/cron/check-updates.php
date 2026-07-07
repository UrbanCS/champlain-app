<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/scraper.php';
require_once __DIR__ . '/../lib/push.php';

$config = load_private_config();
$expectedToken = (string) ($config['cron_token'] ?? '');
$providedToken = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';

if ($expectedToken === '' || str_contains($expectedToken, 'CHANGE_ME') || !hash_equals($expectedToken, $providedToken)) {
    json_response([
        'ok' => false,
        'error' => 'Token cron invalide.',
    ], 403);
}

$notify = ($_GET['notify'] ?? '1') !== '0';

try {
    $pdo = db();
    $scraper = new ChamplainScraper($config);
    $items = $scraper->fetchAll();
    $newItems = [];
    $updatedItems = 0;
    $pushTotals = ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];

    foreach ($items as $item) {
        $result = upsert_feed_item($pdo, $item);

        if ($result['inserted'] === true) {
            $storedItem = fetch_feed_item_by_source_id($pdo, $item['source_id']);
            if ($storedItem !== null) {
                $newItems[] = $storedItem;

                if ($notify) {
                    $pushResult = notify_subscribers_for_item($pdo, $storedItem);
                    foreach ($pushTotals as $key => $value) {
                        $pushTotals[$key] += $pushResult[$key] ?? 0;
                    }
                    mark_item_notified($pdo, (int) $storedItem['id']);
                }
            }
        } elseif ($result['updated'] === true) {
            $updatedItems++;
        }
    }

    json_response([
        'ok' => true,
        'notify' => $notify,
        'scraped_count' => count($items),
        'new_count' => count($newItems),
        'updated_count' => $updatedItems,
        'push' => $pushTotals,
        'demo_fallback' => $scraper->usedDemoFallback(),
        'errors' => $scraper->errors(),
    ]);
} catch (Throwable $exception) {
    json_response([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 500);
}

function upsert_feed_item(PDO $pdo, array $item): array
{
    $statement = $pdo->prepare(
        'INSERT INTO feed_items
            (category, source_id, title, url, published_at, content_hash, created_at)
         VALUES
            (:category, :source_id, :title, :url, :published_at, :content_hash, NOW())
         ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            url = VALUES(url),
            published_at = VALUES(published_at),
            content_hash = VALUES(content_hash)'
    );

    $statement->execute([
        ':category' => $item['category'],
        ':source_id' => $item['source_id'],
        ':title' => $item['title'],
        ':url' => $item['url'],
        ':published_at' => $item['published_at'],
        ':content_hash' => $item['content_hash'],
    ]);

    $rowCount = $statement->rowCount();

    return [
        'inserted' => $rowCount === 1,
        'updated' => $rowCount === 2,
    ];
}

function fetch_feed_item_by_source_id(PDO $pdo, string $sourceId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM feed_items WHERE source_id = :source_id LIMIT 1');
    $statement->execute([':source_id' => $sourceId]);
    $item = $statement->fetch();

    return is_array($item) ? $item : null;
}

function mark_item_notified(PDO $pdo, int $id): void
{
    $statement = $pdo->prepare('UPDATE feed_items SET notified_at = NOW() WHERE id = :id');
    $statement->execute([':id' => $id]);
}
