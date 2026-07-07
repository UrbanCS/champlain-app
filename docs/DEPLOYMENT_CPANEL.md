# Déploiement cPanel - PWA Canton de Champlain

Cette démo est prévue pour `https://appchamplain.webactiondemo.ca/` sans serveur Node.js permanent. Le frontend est statique, le backend est en PHP 8+, la base est MySQL/MariaDB, et la détection de nouveaux contenus passe par un cron cPanel.

## 1. Préparer les dépendances Web Push

Sur votre poste local ou en SSH sur cPanel, depuis la racine du projet:

```bash
composer install --no-dev --optimize-autoloader
```

Si cPanel ne permet pas Composer en SSH, exécutez cette commande localement, puis uploadez aussi le dossier `vendor/`.

## 2. Générer les clés VAPID

Après `composer install`:

```bash
php tools/generate-vapid.php
```

Copiez les deux valeurs affichées dans `api/config/private.php`.

## 3. Créer la base MySQL dans cPanel

1. Ouvrez MySQL Databases dans cPanel.
2. Créez une base, par exemple `cpaneluser_champlain_pwa`.
3. Créez un utilisateur MySQL.
4. Assignez l'utilisateur à la base avec tous les privilèges.
5. Notez le nom complet de la base, l'utilisateur et le mot de passe.

## 4. Importer le schéma SQL

Dans phpMyAdmin:

1. Sélectionnez la base créée.
2. Ouvrez l'onglet Importer.
3. Importez `database/install.sql`.

Les tables créées sont `push_subscriptions`, `feed_items` et `notification_logs`.

## 5. Configurer `private.php`

Copiez:

```bash
cp api/config/private.example.php api/config/private.php
```

Modifiez `api/config/private.php`:

```php
'database' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'cpaneluser_champlain_pwa',
    'user' => 'cpaneluser_champlain',
    'password' => 'MOT_DE_PASSE',
],
'vapid' => [
    'subject' => 'mailto:info@webactiondemo.ca',
    'public_key' => 'CLE_PUBLIC_VAPID',
    'private_key' => 'CLE_PRIVEE_VAPID',
],
'app_url' => 'https://appchamplain.webactiondemo.ca',
'cron_token' => 'UNE_LONGUE_VALEUR_SECRETE',
```

Ne mettez jamais la clé privée VAPID dans le frontend.

## 6. Uploader les fichiers

Structure source:

```text
public/
api/
vendor/
database/
docs/
```

Déploiement recommandé pour cPanel:

1. Uploadez le contenu de `public/` dans le document root du domaine, généralement `public_html/` ou le dossier assigné à `appchamplain.webactiondemo.ca`.
2. Uploadez le dossier `api/` dans ce même document root, donc `public_html/api/`.
3. Uploadez le dossier `vendor/` dans ce même document root, donc `public_html/vendor/`.
4. Gardez `database/`, `docs/` et `tools/` hors du document root si possible.

Résultat attendu:

```text
public_html/
  index.html
  manifest.json
  service-worker.js
  assets/
  icons/
  api/
  vendor/
```

Le fichier `api/config/.htaccess` bloque l'accès direct aux fichiers de configuration.

## 7. Configurer le cron cPanel

URL du cron:

```text
https://appchamplain.webactiondemo.ca/api/cron/check-updates.php?token=VOTRE_SECRET
```

Exemple toutes les 30 minutes:

```bash
*/30 * * * * curl -fsS "https://appchamplain.webactiondemo.ca/api/cron/check-updates.php?token=VOTRE_SECRET" >/dev/null 2>&1
```

Exemple toutes les 15 minutes:

```bash
*/15 * * * * wget -q -O /dev/null "https://appchamplain.webactiondemo.ca/api/cron/check-updates.php?token=VOTRE_SECRET"
```

Pour le premier remplissage sans envoyer de notifications:

```text
https://appchamplain.webactiondemo.ca/api/cron/check-updates.php?token=VOTRE_SECRET&notify=0
```

Ensuite, retirez `notify=0`.

## 8. Pages Champlain récupérées

Le scraper tente de lire ces pages publiques avec DOMDocument et DOMXPath:

- Nouvelles: `https://www.champlain.ca/fr/gouvernement-et-conseil/nouvelles`
- Activités et évènements: `https://www.champlain.ca/fr/communaute-et-loisirs/calendrier-des-activites-et-evenements`
- Offres d'emploi: `https://www.champlain.ca/fr/gouvernement-et-conseil/carriere-et-benevolat`

Si aucune donnée n'est récupérée et que `demo_fallback` vaut `true`, l'API retourne quelques éléments de démonstration pour que l'interface reste testable.

## 9. Tester Android / Chrome

1. Ouvrez `https://appchamplain.webactiondemo.ca/` dans Chrome Android.
2. Le bouton `Installer l'application` apparaît lorsque Chrome déclenche `beforeinstallprompt`.
3. Appuyez sur le bouton et confirmez l'installation.
4. Ouvrez l'application installée.
5. Appuyez sur `Activer les notifications`.
6. Choisissez les préférences et sauvegardez.

## 10. Tester iPhone / iPad

1. Ouvrez l'URL dans Safari.
2. Appuyez sur `Comment installer sur iPhone`.
3. Suivez les étapes affichées.
4. Ouvrez ensuite la PWA depuis l'écran d'accueil.
5. Activez les notifications depuis l'application installée.

Limite iOS importante: les notifications Web Push sur iPhone nécessitent que la PWA soit ajoutée à l'écran d'accueil et que l'utilisateur donne la permission.

## 11. Tester les notifications

1. Activez les notifications sur un appareil.
2. Sauvegardez une préférence, par exemple seulement `Offres d'emploi`.
3. Lancez le cron.
4. Vérifiez `notification_logs` dans MySQL.
5. Les abonnements invalides sont désactivés automatiquement lorsque Web Push signale une expiration.

Pour tester un nouvel item sans attendre le site officiel, insérez une ligne dans `feed_items` avec un `source_id` unique, ou laissez le cron détecter une nouvelle publication réelle. Le cron n'envoie des notifications qu'aux abonnés dont `preferences_json` contient la catégorie de l'item.

## 12. Endpoints disponibles

- `GET /api/config.php`
- `POST /api/subscribe.php`
- `POST /api/preferences.php`
- `POST /api/unsubscribe.php`
- `GET /api/feed.php`
- `GET /api/cron/check-updates.php?token=SECRET`
