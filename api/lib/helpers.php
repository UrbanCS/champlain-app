<?php

declare(strict_types=1);

const CHAMPLAIN_ALLOWED_CATEGORIES = ['news', 'events', 'jobs'];

function load_private_config(): array
{
    $privatePath = __DIR__ . '/../config/private.php';
    $examplePath = __DIR__ . '/../config/private.example.php';
    $path = is_file($privatePath) ? $privatePath : $examplePath;
    $config = require $path;
    $config['_using_example_config'] = $path === $examplePath;

    return $config;
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_http_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
        json_response([
            'ok' => false,
            'error' => 'Méthode non permise.',
        ], 405);
    }
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_response([
            'ok' => false,
            'error' => 'JSON invalide.',
        ], 400);
    }

    return $data;
}

function validate_preferences(mixed $preferences): array
{
    if (!is_array($preferences)) {
        return CHAMPLAIN_ALLOWED_CATEGORIES;
    }

    $allowed = array_flip(CHAMPLAIN_ALLOWED_CATEGORIES);
    $clean = [];

    foreach ($preferences as $category) {
        if (is_string($category) && isset($allowed[$category]) && !in_array($category, $clean, true)) {
            $clean[] = $category;
        }
    }

    return $clean ?: CHAMPLAIN_ALLOWED_CATEGORIES;
}

function extract_subscription(array $data): array
{
    $subscription = isset($data['subscription']) && is_array($data['subscription'])
        ? $data['subscription']
        : $data;

    $endpoint = $subscription['endpoint'] ?? null;
    $keys = isset($subscription['keys']) && is_array($subscription['keys']) ? $subscription['keys'] : [];
    $p256dh = $keys['p256dh'] ?? $subscription['p256dh'] ?? null;
    $auth = $keys['auth'] ?? $subscription['auth'] ?? null;

    if (!is_string($endpoint) || !str_starts_with($endpoint, 'https://')) {
        json_response([
            'ok' => false,
            'error' => 'Abonnement push invalide.',
        ], 422);
    }

    if (!is_string($p256dh) || $p256dh === '' || !is_string($auth) || $auth === '') {
        json_response([
            'ok' => false,
            'error' => 'Clés push manquantes.',
        ], 422);
    }

    return [
        'endpoint' => $endpoint,
        'endpoint_hash' => endpoint_hash($endpoint),
        'p256dh' => $p256dh,
        'auth' => $auth,
    ];
}

function endpoint_hash(string $endpoint): string
{
    return hash('sha256', $endpoint);
}

function endpoint_hash_from_payload(array $data): ?string
{
    if (isset($data['endpoint_hash']) && is_string($data['endpoint_hash']) && preg_match('/^[a-f0-9]{64}$/', $data['endpoint_hash'])) {
        return $data['endpoint_hash'];
    }

    $subscription = isset($data['subscription']) && is_array($data['subscription'])
        ? $data['subscription']
        : $data;

    if (isset($subscription['endpoint']) && is_string($subscription['endpoint'])) {
        return endpoint_hash($subscription['endpoint']);
    }

    return null;
}

function normalize_text(string $value): string
{
    $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

    return trim($value);
}

function absolute_url(string $url, string $base = 'https://www.champlain.ca'): string
{
    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($url === '') {
        return $base;
    }

    if (str_starts_with($url, '//')) {
        return 'https:' . $url;
    }

    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }

    if (str_starts_with($url, '/')) {
        return rtrim($base, '/') . $url;
    }

    return rtrim($base, '/') . '/' . ltrim($url, '/');
}

function parse_datetime_value(?string $value): ?string
{
    $value = $value ? trim($value) : '';
    if ($value === '') {
        return null;
    }

    try {
        $date = new DateTimeImmutable($value);
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (Throwable) {
        return null;
    }
}

function db_datetime_to_iso(?string $value): ?string
{
    if (!$value) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    return $date ? $date->format(DateTimeInterface::ATOM) : $value;
}

function category_label(string $category): string
{
    return match ($category) {
        'events' => 'Activités et évènements',
        'jobs' => 'Offres d\'emploi',
        default => 'Nouvelles et avis',
    };
}

function make_source_id(string $category, string $url, string $title): string
{
    return hash('sha256', $category . '|' . $url . '|' . $title);
}

function demo_feed_items(): array
{
    $now = gmdate('Y-m-d H:i:s');

    $items = [
        [
            'category' => 'news',
            'title' => 'Nouveau site Web en construction',
            'url' => 'https://www.champlain.ca/fr/gouvernement-et-conseil/nouvelles/nouveau-site-web-en-construction',
            'published_at' => '2026-06-22 16:55:37',
        ],
        [
            'category' => 'events',
            'title' => 'Activité communautaire à venir',
            'url' => 'https://www.champlain.ca/fr/communaute-et-loisirs/calendrier-des-activites-et-evenements',
            'published_at' => $now,
        ],
        [
            'category' => 'jobs',
            'title' => 'Offre d\'emploi municipale',
            'url' => 'https://www.champlain.ca/fr/gouvernement-et-conseil/carriere-et-benevolat',
            'published_at' => null,
        ],
    ];

    return array_map(static function (array $item): array {
        $item['source_id'] = make_source_id($item['category'], $item['url'], $item['title']);
        $item['content_hash'] = hash('sha256', implode('|', [
            $item['category'],
            $item['url'],
            $item['title'],
            $item['published_at'] ?? '',
        ]));
        $item['demo'] = true;
        return $item;
    }, $items);
}

function user_agent(): string
{
    return substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 500);
}
