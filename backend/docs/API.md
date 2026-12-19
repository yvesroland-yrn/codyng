# API CODYNG v1

Base : `https://<votre-domaine>/api/v1` · Format : JSON · Authentification :
`Authorization: Bearer <jeton>` (Sanctum) sur toutes les routes sauf inscription et connexion.

Les énumérations sont renvoyées sous la forme `{"value": "interested", "label": "Intéressé"}`.
Les listes sont paginées (`data`, `links`, `meta`).

## Codes d'erreur

| Code | Sens |
| --- | --- |
| 401 | Jeton absent ou invalide |
| 403 | Action non autorisée pour votre rôle, ou compte désactivé |
| 404 | Ressource introuvable |
| 409 | Doublon : le contact existe déjà (`code: duplicate_prospect`, `duplicates: [...]`) |
| 422 | Données invalides (`errors` par champ) |
| 429 | Trop de requêtes / de tentatives de connexion |

## Authentification

| Méthode | Route | Corps | Réponse |
| --- | --- | --- | --- |
| POST | `/auth/register` | name, email, phone?, password, password_confirmation, device_name, accept_terms | 201 `{token, expires_at, user}` |
| POST | `/auth/login` | email, password, device_name | 200 `{token, expires_at, user}` |
| GET | `/auth/me` | — | utilisateur, rôles, permissions |
| PATCH | `/auth/me` | name?, email?, phone?, timezone?, ai_provider_id?, current_password + password + password_confirmation? | utilisateur |
| POST | `/auth/logout` | — | révoque le jeton courant |
| POST | `/auth/logout-all` | — | révoque tous les jetons |

## Données de référence

`GET /reference-data` : étapes du pipeline, niveaux d'intérêt, consentement, types
d'interaction, types de relance, types et tons de message, canaux, statuts de campagne, sources.

## Prospects

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/prospects` | Filtres : `search`, `stage`, `interest_level`, `city`, `source_id`, `follow_up_due`, `contactable`, `mine`, `sort` (recent, name, follow_up, last_contact), `per_page` |
| POST | `/prospects` | Crée une fiche (first_name, phone ou email requis). 409 si doublon |
| POST | `/prospects/check-duplicates` | phone?, email?, country? → `{has_duplicates, duplicates}` |
| GET | `/prospects/{id}` | Fiche + 50 dernières interactions, notes, relances en attente |
| PATCH | `/prospects/{id}` | Mise à jour (le propriétaire ou un admin) |
| DELETE | `/prospects/{id}` | Archivage (suppression logique) |
| POST | `/prospects/{id}/restore` | Désarchivage |
| DELETE | `/prospects/{id}/erase` | Effacement définitif (droit à l'oubli) |
| PATCH | `/prospects/{id}/stage` | stage, lost_reason (requis si `lost`) ; trace l'historique |
| POST | `/prospects/{id}/opt-out` | Ne plus contacter : bloque messages et suspend les relances |
| GET | `/prospects/pipeline` | Kanban : 9 colonnes avec total et 20 prospects chacune |
| GET / POST | `/prospects/{id}/interactions` | type (call, whatsapp, email, sms, meeting, message_prepared, other), summary?, outcome?, occurred_at? |
| GET / POST | `/prospects/{id}/notes` | body |
| DELETE | `/prospects/{id}/notes/{note}` | Supprime une note |

Champs d'un prospect : first_name, last_name, phone, email, city, country (ISO 2, défaut CI),
profession, interests[], needs, prospect_source_id, referred_by_customer_id, stage,
interest_level, interest_reason, consent_status (unknown, granted, refused), next_follow_up_at, lost_reason.

## Catalogue

| Méthode | Route | Description | Permission |
| --- | --- | --- | --- |
| GET | `/products` | Filtres : `search`, `category_id`, `available`, `per_page` | tous |
| GET | `/products/{id}` | Fiche avec documents | tous |
| POST / PATCH / DELETE | `/products[/{id}]` | Champs : product_category_id, reference (unique), name, image (fichier), description, composition, format, price, currency, is_available, selling_points[], usage_instructions, official_source_url | catalog.manage |
| GET | `/product-categories` | Avec `products_count` | tous |
| POST / PATCH / DELETE | `/product-categories[/{id}]` | name, description, sort_order ; suppression refusée si la catégorie contient des produits | catalog.manage |

## Administration

`GET /activity-logs` (permission `logs.view`) : filtres `action` (préfixe), `user_id`.
