# CODYNG – AI SALES AGENT · Backend Laravel

> « Votre intelligence commerciale, toujours à vos côtés. »

API REST et logique métier de CODYNG, l'assistant commercial IA des distributeurs
FOREVER LIVING PRODUCTS. L'application mobile Flutter et l'espace administrateur
web consomment cette API ; toutes les communications avec les fournisseurs IA
passent par ce backend.

## État d'avancement

| Phase | Contenu | État |
| --- | --- | --- |
| 2a | Socle : migrations (28 tables), modèles, rôles et permissions, auth Sanctum, prospects (doublons, pipeline, désinscription, effacement), catalogue, journal d'audit, démo, tests | ✅ livré |
| 2b | CRM : relances (+ rappels planifiés), ventes et clients, campagnes, messages et liens WhatsApp, dashboard, rapports, notifications, export et suppression des données | ✅ livré |
| 4 | Agent IA (Claude / OpenAI / compatible OpenAI), 11 outils, actions à confirmer, générateur de messages avec contrôle de conformité, qualification, recommandation produits, quotas et coûts, administration des fournisseurs | ✅ livré |
| 5 | Application Flutter Android (dossier `mobile/`) | ✅ livré |
| – | Catalogue officiel FOREVER Côte d'Ivoire (84 références, prix FCFA du catalogue 2023) et commande `codyng:import-catalogue` | ✅ livré |
| 6 | Espace d'administration web Filament (`/admin`) : tableau de bord, utilisateurs, rôles et permissions, prospects, campagnes, ventes, catalogue, modèles de messages, fournisseurs IA, consommation IA, journal d'audit | ✅ livré |
| 7 | Mise en ligne : image Docker (Vercel ou tout hébergeur), préparation automatique de la base, cron HTTP des relances, notifications push Firebase, guide [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md) | ✅ livré |

## Prérequis

- PHP 8.3 ou plus (8.4 conseillé), extensions `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`
- Composer 2
- MySQL 8 (ou MariaDB 10.6+)
- Redis (recommandé en production pour les queues et le cache)

## Installation locale

```bash
cp .env.example .env
composer install
php artisan key:generate
# Renseignez DB_* dans .env, puis :
php artisan migrate --seed
php artisan storage:link
php artisan serve
# Tâches planifiées (relances) : en production, cron chaque minute
php artisan schedule:work
```

`--seed` charge le catalogue officiel FOREVER Côte d'Ivoire (voir
[database/data/README.md](database/data/README.md) ; mise à jour :
`php artisan codyng:import-catalogue`). Hors production, il crée aussi les
comptes de test et 50 prospects fictifs.

### Activer l'IA

Le seeder crée les fournisseurs « Claude (Anthropic) » et « OpenAI » **sans clé**
(et, hors production, un fournisseur « Démonstration » qui ne coûte rien).
Deux façons de fournir une clé :

1. Recommandé : dans l'administration web, menu **Intelligence artificielle →
   Fournisseurs IA**, modifier le fournisseur, coller la clé puis cliquer **Tester**.
   La clé est chiffrée en base avec `APP_KEY` et n'est jamais réaffichée.
   (Équivalent API : `PUT /api/v1/admin/ai-providers/{id}`, puis `POST …/test`.)
2. Ou `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` dans `.env` avant `php artisan db:seed --class=AiProviderSeeder`.

Limites par défaut (modifiables dans `config/codyng.php` ou `app_settings`) :
200 requêtes par jour et 20 $ par mois et par utilisateur.
En production, seuls les rôles, permissions, sources, catégories et le catalogue officiel sont créés.

### Comptes de test (hors production)

Mot de passe : valeur de `DEMO_PASSWORD` dans `.env`, ou `Codyng2026!` par défaut.

| Rôle | E-mail |
| --- | --- |
| Super administrateur | superadmin@codyng.test |
| Administrateur | admin@codyng.test |
| Responsable commercial | manager@codyng.test |
| Commercial (équipe du responsable) | commercial@codyng.test |
| Utilisateur (distributeur) | user@codyng.test |

## Espace d'administration web

Adresse : `http://localhost:8000/admin` (en production : `https://votre-domaine/admin`).

Accès réservé aux rôles **super administrateur**, **administrateur** et
**responsable commercial** (compte actif). Chaque menu dépend des permissions :

| Menu | Contenu | Permission |
| --- | --- | --- |
| Tableau de bord | CA du mois, nouveaux prospects, conversion, relances dues, graphiques, consommation IA | accès au panneau (IA : `ai.configure` ou `logs.view`) |
| Commercial → Prospects | consultation, filtres, réattribution à un commercial | `prospects.view_team` (responsable : son équipe uniquement) |
| Commercial → Campagnes, Ventes | suivi et résultats (lecture seule) | `reports.view_team` / `reports.view_global` |
| Commercial → Modèles de messages | modèles partagés avec tous les commerciaux, contrôle de conformité | `settings.manage` |
| Catalogue → Produits, Catégories | fiches produits officielles, images, prix FCFA | `catalog.manage` |
| Intelligence artificielle | fournisseurs (clés chiffrées, test de connexion), consommation et coûts | `ai.configure`, `logs.view` |
| Administration | utilisateurs, rôles et permissions, journal d'audit | `users.manage`, `roles.manage`, `logs.view` |

Les prospects, ventes et campagnes se saisissent dans l'application mobile par
leur propriétaire ; l'administration les consulte et peut réattribuer une fiche.

### Premier super administrateur (production)

En production, aucun compte de démonstration n'est créé. Créez le vôtre :

```bash
php artisan codyng:create-super-admin vous@exemple.ci --name="Votre nom"
```

Le mot de passe est demandé de façon masquée. Ensuite, créez les autres comptes
depuis **Administration → Utilisateurs**.

## Tests

```bash
php artisan test
```

Les tests utilisent SQLite en mémoire : aucune base MySQL n'est nécessaire.

## Documentation

- [docs/API.md](docs/API.md) : référence des routes de l'API v1
- [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md) : mise en ligne pas à pas (TiDB, Vercel, cron, Firebase, APK)
- Document de conception (architecture, schéma, agent IA, coûts) : lien fourni dans le fil du projet

## Sécurité

- Mots de passe hachés (bcrypt), jetons Sanctum expirant après 60 jours
- 5 tentatives de connexion par minute et par e-mail + IP ; 10 requêtes/min sur les routes d'auth
- Cloisonnement des données : chaque commercial ne voit que ses prospects, un responsable voit son équipe
- Comptes désactivables (jeton refusé immédiatement)
- Journal d'audit des actions sensibles (`activity_logs`), consultable dans l'administration
- Administration web : policies explicites pour chaque ressource (mode strict), un administrateur ne peut ni s'attribuer le rôle super administrateur ni supprimer son propre compte
- Avatars générés localement : aucun nom d'utilisateur envoyé à un service externe
- Clés API IA chiffrées en base, jamais renvoyées par l'API
- **Ne commitez jamais de vraie clé API** : `.env` est ignoré par Git
