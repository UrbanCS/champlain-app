<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = load_private_config();
    $db = $config['database'] ?? [];

    if (($config['_using_example_config'] ?? false) === true) {
        throw new RuntimeException('Configuration privée manquante.');
    }

    foreach (['host', 'name', 'user', 'password'] as $key) {
        if (!isset($db[$key]) || $db[$key] === '' || str_contains((string) $db[$key], 'CHANGE_ME')) {
            throw new RuntimeException('Configuration MySQL incomplète.');
        }
    }

    $charset = $db['charset'] ?? 'utf8mb4';
    $port = isset($db['port']) ? ';port=' . (int) $db['port'] : '';
    $dsn = sprintf('mysql:host=%s%s;dbname=%s;charset=%s', $db['host'], $port, $db['name'], $charset);

    $pdo = new PDO($dsn, $db['user'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
