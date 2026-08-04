# Canton de Champlain - PWA demo

Démo PWA installable pour `https://appchamplain.webactiondemo.ca/`.

Le projet est volontairement compatible cPanel:

- frontend statique dans `public/`
- backend PHP 8+ dans `api/`
- base MySQL/MariaDB avec `database/install.sql`
- cron cPanel via `api/cron/check-updates.php`
- Web Push avec VAPID et `minishlink/web-push`

Consultez [docs/DEPLOYMENT_CPANEL.md](docs/DEPLOYMENT_CPANEL.md) pour l'installation complète.

Pour reprendre ce projet dans un nouveau chat Codex, lisez d'abord [HANDOFF_NOUVEAU_CODEX.md](HANDOFF_NOUVEAU_CODEX.md).
