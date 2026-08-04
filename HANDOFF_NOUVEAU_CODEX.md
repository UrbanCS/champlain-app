# Passation complete - PWA Canton de Champlain

> Instruction au prochain chat Codex: lire ce fichier au complet avant toute modification. Il resume le besoin client, l'architecture, les decisions, les fichiers, le deploiement cPanel deja effectue, les tests confirmes et les points encore a verifier. Ne jamais demander ni afficher les mots de passe, la cle VAPID privee ou le token cron.

## 1. Projet et objectif client

Le projet est une PWA de demonstration pour le Canton de Champlain, inspiree du site officiel:

- Site officiel: `https://www.champlain.ca/fr`
- PWA de demonstration: `https://appchamplain.webactiondemo.ca/`
- Repertoire local: `/mnt/c/Users/marca/OneDrive/Desktop/champlain-app`
- Branche Git: `main`
- Dernier commit connu au moment de la passation: `79be9c094774746bacd2d0d8350fcdce9ee515c5`
- Depot local propre et synchronise avec `origin/main` avant la creation de ce fichier de passation.

Le client veut permettre aux citoyens:

1. d'installer une application Web sur Android, iPhone ou iPad;
2. de consulter les derniers contenus publics du site Champlain;
3. d'activer des notifications Web Push apres une action volontaire;
4. de choisir exactement les categories de notifications souhaitees;
5. de recevoir une notification seulement lorsqu'un nouvel element correspondant a leurs preferences est detecte.

Categories internes obligatoires:

| Cle | Libelle francais |
| --- | --- |
| `news` | Nouvelles et avis |
| `events` | Activites et evenements |
| `jobs` | Offres d'emploi |

Le projet doit rester compatible avec un hebergement cPanel classique. Il ne depend d'aucun serveur Node.js permanent en production.

## 2. Etat actuel en une phrase

La PWA est construite, deployee et fonctionnelle: le vrai scraping a importe 47 contenus, le flux public fonctionne, un abonnement push actif a ete enregistre, une notification de test a ete recue immediatement sur le telephone de l'utilisateur et le cron cPanel est configure toutes les 15 minutes.

## 3. Ce qui a ete confirme sur le serveur

Les points suivants ont ete verifies visuellement ou par resultat d'execution pendant la conversation:

- Le domaine ouvre bien la PWA a `https://appchamplain.webactiondemo.ca/`.
- Le contenu de `public/` a ete place directement dans `public_html/`, et non dans un sous-dossier `public/`.
- `public_html/` contient au minimum `index.html`, `manifest.json`, `service-worker.js`, `assets/`, `icons/` et `api/`.
- La base MySQL `appchamplain_champlain_pwa` a ete creee.
- `database/install.sql` a ete importe avec succes dans phpMyAdmin.
- Les tables `push_subscriptions`, `feed_items` et `notification_logs` existent.
- `public_html/api/config/private.php` existe sur le serveur et contient la configuration MySQL, VAPID, l'URL de l'application et le token cron.
- Composer 2.10.1 et PHP 8.3.31 etaient disponibles dans le terminal cPanel au moment du deploiement.
- `composer install` a ete execute sur le serveur et le dossier `vendor/` a ete genere. Le succes de `tools/generate-vapid.php` confirme que l'autoload et `minishlink/web-push` etaient disponibles.
- Des cles VAPID ont ete generees avec `php tools/generate-vapid.php`, puis placees dans `private.php`.
- Le premier passage du cron a ete lance avec `notify=0` pour initialiser la base sans bombarder les utilisateurs.
- Resultat du premier passage: `ok=true`, `notify=false`, `scraped_count=47`, `new_count=47`, `updated_count=0`, aucun envoi push, `demo_fallback=false`, `errors=[]`.
- `GET /api/feed.php` a retourne de vrais elements, avec `demo=false`.
- L'interface a affiche 10 nouvelles, 15 activites et 5 emplois parmi les 30 derniers elements retournes par defaut. Ces nombres sont ceux vus a ce moment et peuvent naturellement changer.
- L'utilisateur a active les notifications dans la PWA.
- Une ligne active a ete vue dans `push_subscriptions` avec les preferences `['news','events','jobs']`.
- Un test manuel PHP a insere un element de test puis appele `notify_subscribers_for_item(...)`; la notification a ete recue immediatement sur le telephone.
- Le cron cPanel a ete configure a `*/15 * * * *`, donc toutes les 15 minutes.
- La commande cron utilise `curl -fsS` vers `/api/cron/check-updates.php?token=...` et redirige la sortie vers `/dev/null`.

Ne pas presenter comme revalide aujourd'hui un point qui n'a pas ete reteste dans le nouveau chat. Le bloc ci-dessus est l'etat confirme durant la conversation de deploiement.

## 4. Dernier changement demande

Le dernier changement d'interface demande et applique localement est:

```html
<p class="eyebrow">Preferences de notifications</p>
<h2 id="preferencesTitle">Choix des categories</h2>
```

Dans le vrai fichier, les accents francais sont presents. Le petit libelle est maintenant `Preferences de notifications`, tandis que le grand titre reste `Choix des categories`.

Ce changement correspond au commit:

```text
79be9c0 Update notification preferences label
```

Il faut verifier si cette derniere version de `public/index.html` a bien ete reuploadee vers `public_html/index.html`. La conversation ne contient pas de confirmation visuelle apres ce dernier changement.

## 5. Architecture locale

```text
champlain-app/
  public/
    index.html
    manifest.json
    service-worker.js
    .htaccess
    assets/
      app.js
      styles.css
      champlain-hero.svg
    icons/
      icon.svg
      icon-192.png
      icon-512.png
  api/
    config.php
    subscribe.php
    preferences.php
    unsubscribe.php
    feed.php
    .htaccess
    cron/
      check-updates.php
    lib/
      db.php
      helpers.php
      scraper.php
      push.php
    config/
      private.example.php
      .htaccess
      private.php              # serveur seulement, ignore par Git
  database/
    install.sql
  docs/
    DEPLOYMENT_CPANEL.md
  tools/
    generate-vapid.php
  composer.json
  README.md
```

`vendor/`, `composer.lock` et `api/config/private.php` sont ignores par Git dans l'etat actuel du projet. Sur le serveur, `vendor/` est necessaire au Web Push.

## 6. Mapping cPanel exact

Le document root du domaine est:

```text
~/domains/appchamplain.webactiondemo.ca/public_html/
```

Mapping correct:

| Source locale | Destination cPanel |
| --- | --- |
| contenu de `public/` | directement dans `public_html/` |
| `api/` | `public_html/api/` |
| `vendor/` | `public_html/vendor/` |
| `composer.json` | `public_html/composer.json` si Composer est execute la |
| `tools/` | `public_html/tools/` seulement pour les outils d'installation; peut etre retire ou deplace apres usage |

Ne pas uploader le dossier `public/` lui-meme dans `public_html/`, sinon l'application se retrouverait a `/public/` et le service worker n'aurait pas la bonne portee.

Structure publique attendue:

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

## 7. Fonctionnement du frontend

Le frontend est du HTML, CSS et JavaScript sans etape de build.

`public/index.html` contient:

- le branding `Canton de Champlain`;
- un hero municipal responsive;
- les compteurs des trois categories;
- la section d'installation PWA;
- la section d'activation et de desactivation des notifications;
- les profils de preferences;
- le choix personnalise par cases a cocher;
- les filtres du flux;
- le dialogue d'installation iOS.

Profils proposes:

- Toutes les notifications;
- Nouvelles seulement;
- Activites seulement;
- Offres d'emploi seulement;
- Choix personnalise.

`public/assets/app.js`:

- enregistre `/service-worker.js`;
- intercepte `beforeinstallprompt` sur les navigateurs compatibles;
- ne demande la permission de notification qu'apres le clic utilisateur;
- detecte iOS et affiche des instructions reelles au lieu d'un faux bouton d'installation;
- cree l'abonnement avec la cle VAPID publique obtenue depuis `/api/config.php`;
- envoie l'abonnement et les preferences a `/api/subscribe.php`;
- enregistre les changements avec `/api/preferences.php`;
- desactive avec `/api/unsubscribe.php`;
- conserve aussi les preferences dans le stockage local;
- charge jusqu'a 30 elements depuis `/api/feed.php`;
- echappe les titres, URLs et contenus rendus dans le HTML.

`public/service-worker.js`:

- met en cache le shell de l'application;
- garde les appels `/api/` en reseau;
- utilise `index.html` comme repli hors ligne pour la navigation;
- affiche les notifications push;
- ouvre ou focalise le lien de l'element au clic.

Le cache courant s'appelle `champlain-pwa-v1`. Lors d'une future modification importante des fichiers statiques, augmenter ce nom, par exemple a `champlain-pwa-v2`, pour forcer le renouvellement du cache.

## 8. Installation PWA

Android/Chrome:

- Le bouton `Installer l'application` n'apparait que lorsque le navigateur fournit le vrai evenement `beforeinstallprompt`.
- Le clic appelle le prompt natif du navigateur.
- L'evenement `appinstalled` met ensuite l'etat a jour.

iPhone/iPad/Safari:

- Aucun faux prompt automatique n'est affiche.
- Le bouton `Comment installer sur iPhone` ouvre un dialogue avec les etapes:
  1. appuyer sur Partager dans Safari;
  2. choisir Ajouter a l'ecran d'accueil;
  3. appuyer sur Ajouter;
  4. ouvrir la PWA depuis l'ecran d'accueil avant d'activer les notifications.
- Sur iOS, le Web Push exige une PWA ajoutee a l'ecran d'accueil et une permission explicite de l'utilisateur.

## 9. API et contrats

### `GET /api/config.php`

Retourne uniquement les informations publiques:

- `vapidPublicKey`;
- `appUrl`;
- libelles des categories;
- indicateur `usingExampleConfig`.

La cle VAPID privee n'est jamais retournee.

### `POST /api/subscribe.php`

Corps JSON:

```json
{
  "subscription": {
    "endpoint": "https://...",
    "keys": {
      "p256dh": "...",
      "auth": "..."
    }
  },
  "preferences": ["news", "events", "jobs"]
}
```

L'endpoint est hache en SHA-256. Une contrainte unique permet l'insertion ou la mise a jour du meme abonnement. Une reinscription reactive un abonnement precedemment desactive.

### `POST /api/preferences.php`

Recoit l'abonnement, ou son `endpoint_hash`, avec le tableau `preferences`. Met a jour uniquement un abonnement actif.

### `POST /api/unsubscribe.php`

Desabonne dans le navigateur puis place `disabled_at` dans MySQL. La ligne est conservee pour l'historique.

### `GET /api/feed.php`

Parametres facultatifs:

- `category=news|events|jobs`;
- `limit=1..60`, valeur par defaut 30.

Si la base est vide ou inaccessible, l'API peut retourner les elements de demonstration avec `demo=true`.

### `GET /api/cron/check-updates.php?token=SECRET`

- Valide le token avec `hash_equals`.
- Le parametre `notify=0` desactive l'envoi pour une initialisation ou un test.
- Sans `notify=0`, chaque nouvel element insere declenche les notifications de sa categorie.
- Les elements deja connus sont mis a jour sans etre renotifies.

## 10. Scraper

Le scraper PHP utilise `DOMDocument` et `DOMXPath` et tente les pages officielles suivantes:

- Nouvelles: `https://www.champlain.ca/fr/gouvernement-et-conseil/nouvelles`
- Activites: `https://www.champlain.ca/fr/communaute-et-loisirs/calendrier-des-activites-et-evenements`
- Emplois: `https://www.champlain.ca/fr/gouvernement-et-conseil/carriere-et-benevolat`

Comportement important:

- nettoyage des titres et espaces;
- conversion des liens relatifs en URLs absolues;
- dates converties en UTC lorsqu'elles sont reconnues;
- `source_id = SHA-256(categorie|URL|titre)`;
- `content_hash` pour detecter le contenu courant;
- dedoublonnage avant insertion;
- selecteurs principaux adaptes aux pages Champlain;
- selecteurs de repli par chemin d'URL;
- collecte des erreurs par categorie;
- elements mockes seulement si aucune categorie ne retourne de contenu et que `demo_fallback=true`.

Important: le vrai scraping a deja reussi avec 47 elements et `demo_fallback=false`. Si le site Champlain modifie son HTML, commencer le diagnostic dans `api/lib/scraper.php` et tester le cron avec `notify=0`.

## 11. Base de donnees

Le schema est dans `database/install.sql`.

### `push_subscriptions`

Stocke:

- endpoint et son hash unique;
- cles navigateur `p256dh` et `auth`;
- preferences JSON;
- user agent;
- dates de creation et de mise a jour;
- date de desactivation.

### `feed_items`

Stocke:

- categorie;
- `source_id` unique;
- titre et URL;
- date de publication facultative;
- hash du contenu;
- date de notification;
- date de creation.

### `notification_logs`

Stocke chaque tentative par element et abonnement:

- statut;
- erreur eventuelle;
- date;
- cles etrangeres vers l'element et l'abonnement.

Toutes les operations applicatives utilisent PDO et des requetes preparees.

## 12. Web Push

Dependance Composer:

```json
"minishlink/web-push": "^8.0 || ^9.0"
```

Generation VAPID:

```bash
cd ~/domains/appchamplain.webactiondemo.ca/public_html
composer install --no-dev --optimize-autoloader
php tools/generate-vapid.php
```

Ne jamais regenerer les cles VAPID sur un deploiement deja actif sans raison. Changer les cles rend les anciens abonnements inutilisables et oblige les appareils a se reinscrire.

Le backend:

- filtre les abonnements actifs selon `preferences_json`;
- construit une notification avec categorie, titre, lien, icone et tag unique;
- enregistre le resultat dans `notification_logs`;
- desactive automatiquement un abonnement expire lorsque la librairie le signale.

Le test reel deja effectue a confirme toute la chaine:

```text
navigateur -> service worker -> abonnement MySQL -> PHP/minishlink -> service push -> telephone
```

## 13. Cron actuel

Planification configuree:

```cron
*/15 * * * *
```

Commande logique, avec le vrai token conserve uniquement dans cPanel et `private.php`:

```bash
curl -fsS "https://appchamplain.webactiondemo.ca/api/cron/check-updates.php?token=VOTRE_TOKEN_CRON" >/dev/null 2>&1
```

Le premier import a deja ete fait avec `notify=0`. Le cron normal ne doit plus contenir `notify=0`, sinon aucune notification ne sera envoyee.

## 14. Configuration privee et securite

Fichier modele: `api/config/private.example.php`.

Fichier reel sur cPanel:

```text
public_html/api/config/private.php
```

Il contient:

- hote, port, nom, utilisateur et mot de passe MySQL;
- sujet, cle publique et cle privee VAPID;
- URL de l'application;
- token cron;
- options du scraper.

Regles absolues:

- ne jamais committer ou partager `private.php`;
- ne jamais afficher la cle VAPID privee;
- ne jamais afficher le mot de passe MySQL;
- ne jamais placer la cle VAPID privee dans `config.php`, le JavaScript ou le service worker;
- ne jamais recopier le token cron dans une facture ou un message client.

Le token cron a ete visible dans des captures et dans l'historique de la conversation de deploiement. Il est recommande de le remplacer par une nouvelle longue valeur aleatoire avant une remise finale au client, puis de mettre a jour a la fois `private.php` et la commande cron cPanel.

Protections presentes:

- `api/config/.htaccess` refuse tout acces HTTP au dossier de configuration;
- `api/.htaccess` bloque aussi les fichiers `private*.php`;
- headers `nosniff`, politique de referent et restrictions de permissions;
- CSP, `SAMEORIGIN` et cache controle dans `public/.htaccess`;
- validation des methodes HTTP, JSON, preferences et abonnements;
- comparaison constante du token cron avec `hash_equals`.

## 15. Verification rapide pour le prochain Codex

Les controles suivants sont sans effet destructif:

```bash
git status --short --branch
git log -5 --oneline --decorate
rg -n "Preferences de notifications|preferencesTitle" public/index.html
```

Tests Web publics:

```text
https://appchamplain.webactiondemo.ca/
https://appchamplain.webactiondemo.ca/manifest.json
https://appchamplain.webactiondemo.ca/service-worker.js
https://appchamplain.webactiondemo.ca/api/config.php
https://appchamplain.webactiondemo.ca/api/feed.php
```

Ne jamais lancer manuellement le cron normal uniquement pour regarder le resultat si l'on ne sait pas si de nouveaux contenus existent. Utiliser `notify=0` pour un diagnostic qui ne doit envoyer aucune notification.

## 16. Points encore a faire ou a confirmer

Priorite immediate:

1. verifier que le dernier `public/index.html` avec `Preferences de notifications` est bien sur le serveur;
2. verifier apres au moins un cycle que le cron est enregistre et s'execute bien toutes les 15 minutes;
3. supprimer dans `feed_items` l'element manuel de test si son titre apparait encore dans l'interface et si l'utilisateur ne veut pas le montrer au client;
4. faire un essai d'installation Android depuis Chrome si ce parcours n'a pas encore ete confirme sur l'appareil cible;
5. faire un essai iPhone depuis Safari et l'ecran d'accueil si un appareil iOS est disponible;
6. faire varier les preferences sur un abonnement de test et confirmer qu'une categorie non selectionnee ne recoit rien;
7. remplacer le token cron expose avant la remise finale;
8. conserver une sauvegarde de `private.php` dans un gestionnaire de mots de passe, jamais dans Git.

Limites de verification connues:

- Le push a ete teste avec succes sur le telephone de l'utilisateur.
- L'installation Android et le parcours iOS n'ont pas ete explicitement confirmes par capture dans la conversation recapitive.
- Le cron a ete configure visuellement, mais aucun journal cPanel d'une execution automatique ulterieure n'a ete montre.
- L'etiquette finale `Preferences de notifications` est confirmee dans Git, mais sa presence en production reste a verifier.

## 17. Communication avec Antoni et facture

L'utilisateur souhaite envoyer la demonstration a Antoni pour approbation.

Decision conseillee pendant la conversation:

- envoyer d'abord le lien de demonstration pour validation;
- mentionner que la facture est prete;
- envoyer la facture apres confirmation, sauf si la relation commerciale habituelle prevoit la facture en meme temps.

Message propose:

```text
Salut Antoni,

La demo PWA pour le Canton de Champlain est prete pour validation:

https://appchamplain.webactiondemo.ca/

Les fonctionnalites principales sont en place: installation PWA, recuperation des nouvelles, activites et emplois du site Champlain, preferences de notifications, cron automatique et notifications push testees sur telephone.

J'ai aussi prepare la facture; je peux te l'envoyer des que tu me confirmes que tout est bon de ton cote.
```

Ne jamais dire que ce message ou la facture a ete envoye sans confirmation explicite de l'utilisateur ou resultat d'un outil d'envoi.

## 18. Historique conversationnel utile

Voici la suite des decisions et validations, dans l'ordre:

1. Le besoin initial demandait une PWA complete, pas une application native, avec frontend statique, PHP 8+, MySQL, cron cPanel, Web Push VAPID et preferences par categorie.
2. L'utilisateur a demande s'il fallait uploader dans `public_html`; la bonne reponse etait oui, mais seulement le contenu de `public/` directement a la racine.
3. Une premiere ancienne page `index.html` presente dans `public_html` a ete remplacee par celle de la PWA.
4. Les dossiers `assets/`, `icons/` et `api/` ont ete places a cote de `index.html`, ce qui est correct.
5. La base a ete creee dans cPanel et les trois tables ont ete importees avec succes.
6. L'utilisateur a configure le mot de passe dans `private.php`, puis a demande s'il pouvait inventer le token cron; oui, il doit etre long et aleatoire.
7. Le premier cron avec `notify=0` a trouve 47 vrais elements sans erreur.
8. `/api/feed.php` a affiche les donnees reelles, puis la page d'accueil a affiche la PWA correctement.
9. Le dossier `vendor/` manquait initialement; l'utilisateur a ouvert le terminal cPanel, confirme Composer et PHP, installe les dependances, puis genere les cles VAPID.
10. Les notifications ont ete activees et l'abonnement est apparu dans MySQL avec les trois categories.
11. Un test push depuis le terminal a ete recu immediatement sur le telephone.
12. Le cron a ete configure toutes les 15 minutes, ce qui est un bon compromis pour un site municipal.
13. L'utilisateur a demande si le projet pouvait etre envoye a Antoni; techniquement, la demo est assez avancee pour une approbation.
14. Pour la facture, le conseil etait de demander la validation de la demo et de signaler que la facture est prete.
15. Le dernier ajustement de texte a remplace le petit libelle `Preferences` par `Preferences de notifications`, sans remplacer le grand titre `Choix des categories`.

## 19. Facon de travailler avec l'utilisateur

- Repondre en francais.
- Donner des etapes courtes et concretes lorsqu'il travaille directement dans cPanel.
- Dire exactement dans quel dossier ou ecran agir.
- Ne pas supposer qu'un fichier local est deja en production.
- Distinguer `implemente`, `teste localement`, `confirme sur cPanel` et `confirme sur telephone`.
- Eviter de lui demander de refaire des operations deja confirmees.
- Ne jamais exposer ou repeter ses secrets.
- Pour une modification locale, effectuer le changement dans le depot puis indiquer precisement quel fichier reuploader.
- Pour les communications client, preparer un brouillon, mais ne jamais pretendre l'avoir envoye.

## 20. Consigne de reprise

Au debut du prochain chat, l'utilisateur peut simplement ecrire:

```text
Lis entierement HANDOFF_NOUVEAU_CODEX.md a la racine du projet Champlain, puis verifie l'etat Git. Reprends exactement a partir de cette passation et ne recommence pas les etapes deja confirmees.
```

