<?php

declare(strict_types=1);

$autoload = __DIR__ . '/../vendor/autoload.php';

if (!is_file($autoload)) {
    fwrite(STDERR, "Dépendances absentes. Exécutez d'abord: composer install\n");
    exit(1);
}

require_once $autoload;

if (!class_exists(\Minishlink\WebPush\VAPID::class)) {
    fwrite(STDERR, "La classe VAPID est introuvable. Vérifiez minishlink/web-push.\n");
    exit(1);
}

$keys = \Minishlink\WebPush\VAPID::createVapidKeys();

echo "VAPID_PUBLIC_KEY={$keys['publicKey']}\n";
echo "VAPID_PRIVATE_KEY={$keys['privateKey']}\n";
echo "\nCopiez ces valeurs dans api/config/private.php.\n";
