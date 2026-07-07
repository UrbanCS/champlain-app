<?php

declare(strict_types=1);

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

require_once __DIR__ . '/helpers.php';

function notify_subscribers_for_item(PDO $pdo, array $feedItem): array
{
    $category = (string) ($feedItem['category'] ?? '');
    if (!in_array($category, CHAMPLAIN_ALLOWED_CATEGORIES, true)) {
        return ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    }

    $subscriptions = $pdo->query('SELECT * FROM push_subscriptions WHERE disabled_at IS NULL')->fetchAll();
    $matching = array_values(array_filter($subscriptions, static fn (array $subscription): bool => subscription_prefers_category($subscription, $category)));

    if ($matching === []) {
        return ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    }

    $autoload = webpush_autoload_path();
    if ($autoload === null) {
        foreach ($matching as $subscription) {
            log_notification($pdo, (int) $feedItem['id'], (int) $subscription['id'], 'skipped_missing_vendor', 'Dépendance minishlink/web-push absente.');
        }
        return ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => count($matching)];
    }

    require_once $autoload;

    if (!class_exists(WebPush::class) || !class_exists(Subscription::class)) {
        foreach ($matching as $subscription) {
            log_notification($pdo, (int) $feedItem['id'], (int) $subscription['id'], 'skipped_missing_vendor', 'Classes WebPush introuvables.');
        }
        return ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => count($matching)];
    }

    $config = load_private_config();
    $publicKey = (string) ($config['vapid']['public_key'] ?? '');
    $privateKey = (string) ($config['vapid']['private_key'] ?? '');
    $subject = (string) ($config['vapid']['subject'] ?? 'mailto:info@webactiondemo.ca');

    if ($publicKey === '' || $privateKey === '' || str_contains($publicKey, 'CHANGE_ME') || str_contains($privateKey, 'CHANGE_ME')) {
        foreach ($matching as $subscription) {
            log_notification($pdo, (int) $feedItem['id'], (int) $subscription['id'], 'skipped_config_error', 'Clés VAPID non configurées.');
        }
        return ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => count($matching)];
    }

    $webPush = new WebPush([
        'VAPID' => [
            'subject' => $subject,
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ],
    ]);

    $payload = notification_payload($feedItem, $config);
    $sent = 0;
    $failed = 0;

    foreach ($matching as $subscriptionRow) {
        try {
            $subscription = Subscription::create([
                'endpoint' => $subscriptionRow['endpoint'],
                'publicKey' => $subscriptionRow['p256dh'],
                'authToken' => $subscriptionRow['auth'],
                'contentEncoding' => 'aes128gcm',
            ]);

            $webPush->queueNotification($subscription, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $sent++;
                    log_notification($pdo, (int) $feedItem['id'], (int) $subscriptionRow['id'], 'sent', null);
                    continue;
                }

                $failed++;
                $reason = method_exists($report, 'getReason') ? (string) $report->getReason() : 'Échec Web Push.';
                log_notification($pdo, (int) $feedItem['id'], (int) $subscriptionRow['id'], 'failed', $reason);

                if (method_exists($report, 'isSubscriptionExpired') && $report->isSubscriptionExpired()) {
                    disable_subscription($pdo, (int) $subscriptionRow['id']);
                }
            }
        } catch (Throwable $exception) {
            $failed++;
            log_notification($pdo, (int) $feedItem['id'], (int) $subscriptionRow['id'], 'failed', $exception->getMessage());
        }
    }

    return [
        'attempted' => count($matching),
        'sent' => $sent,
        'failed' => $failed,
        'skipped' => 0,
    ];
}

function subscription_prefers_category(array $subscription, string $category): bool
{
    $preferences = json_decode((string) ($subscription['preferences_json'] ?? '[]'), true);
    if (!is_array($preferences) || $preferences === []) {
        $preferences = CHAMPLAIN_ALLOWED_CATEGORIES;
    }

    return in_array($category, validate_preferences($preferences), true);
}

function notification_payload(array $feedItem, array $config): array
{
    $appUrl = rtrim((string) ($config['app_url'] ?? 'https://appchamplain.webactiondemo.ca'), '/');
    $title = (string) ($feedItem['title'] ?? 'Nouvel élément');
    $category = (string) ($feedItem['category'] ?? 'news');

    return [
        'title' => 'Canton de Champlain',
        'body' => category_label($category) . ': ' . $title,
        'url' => (string) ($feedItem['url'] ?? $appUrl),
        'category' => $category,
        'tag' => 'champlain-' . (string) ($feedItem['source_id'] ?? hash('sha256', $title)),
        'icon' => $appUrl . '/icons/icon-192.png',
        'badge' => $appUrl . '/icons/icon-192.png',
    ];
}

function webpush_autoload_path(): ?string
{
    $candidates = [
        __DIR__ . '/../../vendor/autoload.php',
        __DIR__ . '/../../../vendor/autoload.php',
    ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    return null;
}

function log_notification(PDO $pdo, int $feedItemId, int $subscriptionId, string $status, ?string $error): void
{
    $statement = $pdo->prepare(
        'INSERT INTO notification_logs (feed_item_id, subscription_id, status, error_message, created_at)
         VALUES (:feed_item_id, :subscription_id, :status, :error_message, NOW())'
    );

    $statement->execute([
        ':feed_item_id' => $feedItemId,
        ':subscription_id' => $subscriptionId,
        ':status' => $status,
        ':error_message' => $error ? substr($error, 0, 1000) : null,
    ]);
}

function disable_subscription(PDO $pdo, int $subscriptionId): void
{
    $statement = $pdo->prepare('UPDATE push_subscriptions SET disabled_at = NOW(), updated_at = NOW() WHERE id = :id');
    $statement->execute([':id' => $subscriptionId]);
}
