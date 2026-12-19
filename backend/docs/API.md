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
| 429 | Trop de requêtes / de tentatives de connexion ; quota IA atteint (`code: ai_quota_exceeded`) |
| 502 / 503 | Service IA indisponible ou non configuré (`code: ai_error`, message en français) |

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

## Relances

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/reminders` | Filtres : `status` (défaut pending), `from`, `to`, `prospect_id`, `overdue` |
| POST | `/reminders` | prospect_id, due_at (futur), type?, note? — 422 si le prospect a refusé tout contact |
| PATCH | `/reminders/{id}` | due_at?, type?, note? |
| POST | `/reminders/{id}/complete` | interaction_type?, summary?, outcome?, next_due_at?, next_note? — trace l'interaction et programme la suivante |
| POST | `/reminders/{id}/cancel` | Annule |
| GET | `/reminders/calendar?month=AAAA-MM` | Relances groupées par jour |
| GET | `/reminders/suggestions` | Prospects à relancer, avec la raison factuelle (étape, jours sans contact) |

Une commande planifiée (`codyng:notify-due-reminders`, toutes les 5 min) notifie les relances échues et suspend celles des prospects devenus non contactables.

## Clients et ventes

| Méthode | Route | Description |
| --- | --- | --- |
| GET / POST | `/customers` | Liste (avec `sales_count`, `total_spent`) / création |
| GET / PATCH | `/customers/{id}` | Fiche avec 50 dernières ventes / modification |
| GET | `/sales` | Filtres : `from`, `to`, `customer_id`, `campaign_id` |
| POST | `/sales` | customer_id ou prospect_id, campaign_id?, sold_at?, notes?, items[{product_id, quantity, unit_price?}] — le prix vient de la saisie, sinon du catalogue (422 si aucun). Une vente à un prospect le convertit en client (étape « Vente réalisée ») |
| GET | `/sales/{id}` | Détail |
| POST | `/sales/{id}/cancel` | Annule (exclue des statistiques) |

## Campagnes

| Méthode | Route | Description |
| --- | --- | --- |
| GET / POST | `/campaigns` | name, objective, target_audience, starts_on, ends_on, status, target_conversions, product_ids[] |
| GET | `/campaigns/{id}` | Campagne + `results` (ciblés, contactés, intéressés, convertis, taux de conversion, ventes, CA) |
| PATCH / DELETE | `/campaigns/{id}` | Modification / suppression |
| GET / POST | `/campaigns/{id}/prospects` | Liste / ajout `prospect_ids[]` (les non-contactables sont ignorés et listés dans `skipped`) |
| PATCH / DELETE | `/campaigns/{id}/prospects/{prospect}` | status (targeted, contacted, interested, converted, declined) / retrait |

## Messages et WhatsApp

CODYNG n'envoie jamais de message : il prépare le texte et le lien WhatsApp, l'utilisateur appuie sur Envoyer.

| Méthode | Route | Description |
| --- | --- | --- |
| GET / POST / PATCH / DELETE | `/message-templates[/{id}]` | Modèles globaux et personnels. Variables : {prenom} {nom} {ville} {produit} {prix} {vendeur} |
| POST | `/messages/render-template` | template_id, prospect_id?, product_id? → `body` rempli |
| GET / POST | `/messages` | Historique / enregistrement (prospect_id?, campaign_id?, product_id?, type, tone, channel?, body) |
| PATCH | `/messages/{id}` | body?, tone? |
| POST | `/messages/{id}/whatsapp-link` | → `url` wa.me préremplie ; trace « message préparé » |
| PATCH | `/messages/{id}/status` | copied ou sent_confirmed (enregistre le contact sur la fiche) |
| POST | `/prospects/{id}/whatsapp-link` | text? → `url` (422 si le prospect a refusé d'être contacté) |

## Tableau de bord et rapports

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/dashboard` | `period` (day, week, month) ou `from`/`to` (90 j max) → `briefing`, `kpis`, `charts` (prospects/jour, ventes/jour, pipeline, intérêt, sources, conversions/semaine) |
| GET | `/dashboard/briefing` | Résumé du jour et actions prioritaires |
| GET | `/reports/period` | `period`, `date` → indicateurs, période précédente, évolution en %, top produits |
| GET | `/reports/products` | `from`, `to` → quantités et CA par produit |
| GET | `/reports/campaigns` | Résultats de chaque campagne |
| GET | `/reports/team` | Performance par commercial (responsable : son équipe ; admin : tous) |

## Notifications

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/notifications` | `unread`? → `unread_count`, `data` |
| POST | `/notifications/{id}/read` · `/notifications/read-all` | Marquer comme lu |
| POST / DELETE | `/devices` | token, platform? — jeton FCM du téléphone |

## Données personnelles

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/privacy/export` | Export JSON de toutes vos données |
| DELETE | `/auth/me` | password, confirm — supprime le compte et les données commerciales |

## Agent Codyng IA

Permission `ai.use`. Les routes qui appellent le modèle sont limitées à 20 requêtes/min
(`throttle:ai`) en plus des quotas (requêtes par jour, budget mensuel en dollars).
Le fournisseur (Claude, OpenAI, compatible OpenAI ou Démonstration) est choisi par
l'utilisateur parmi ceux que l'administrateur a activés ; les clés restent sur le serveur.

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/ai/providers` | Fournisseurs actifs + `selected_id` (aucune clé renvoyée) |
| PUT | `/ai/provider` | `ai_provider_id` (null = fournisseur par défaut) |
| GET | `/ai/usage` | Requêtes du jour / limite, coût du mois / budget |
| GET | `/ai/conversations` | Vos conversations (privées : un administrateur n'y a pas accès) |
| POST | `/ai/conversations` | `message` (optionnel) — crée la conversation et renvoie `messages` |
| GET | `/ai/conversations/{id}` | Conversation avec ses messages |
| DELETE | `/ai/conversations/{id}` | Supprime la conversation |
| POST | `/ai/conversations/{id}/messages` | `message` — renvoie les messages créés (actions proposées + réponse) |
| POST | `/ai/actions/{id}/confirm` | `input` (optionnel, version corrigée) — exécute l'action proposée |
| POST | `/ai/actions/{id}/cancel` | Annule l'action, rien n'est modifié |
| POST | `/ai/messages/generate` | `type`, `tone`, `prospect_id?`, `product_id?`, `context?`, `save?` (défaut true) |
| POST | `/ai/prospects/{id}/qualify` | Suggestion d'intérêt et d'étape, **non appliquée** |
| POST | `/ai/products/recommend` | `needs`, `prospect_id?` — au plus 3 produits du catalogue |

Message de l'agent :

```json
{
  "id": 42, "role": "assistant", "content": "Créer le prospect Yao (0707070707)",
  "tools_used": [],
  "action": {"tool": "create_prospect", "summary": "…", "input": {…}, "status": "pending", "result": null},
  "created_at": "…"
}
```

`action` est `null` pour un message ordinaire. Statuts : `pending`, `confirmed`, `cancelled`, `failed`.
Une action déjà traitée renvoie 409.

Outils de l'agent (selon les permissions) : `search_prospects`, `get_prospect`,
`get_followups_due`, `search_products`, `get_dashboard_stats`, `list_campaigns`,
`draft_message` (brouillon, jamais envoyé) ; soumis à confirmation : `create_prospect`,
`update_prospect`, `schedule_reminder`, `create_campaign`.

Le générateur renvoie `body`, `compliance_warnings` (formulations médicales ou promesses
détectées : l'application doit les afficher) et `message` (brouillon enregistré).
Un prospect « ne plus contacter » renvoie 422.

## Administration

`GET /activity-logs` (permission `logs.view`) : filtres `action` (préfixe), `user_id`.

Fournisseurs IA (permission `ai.configure`) :

| Méthode | Route | Description |
| --- | --- | --- |
| GET | `/admin/ai-providers` | Liste (avec prix et budgets, sans clé) |
| POST | `/admin/ai-providers` | `name`, `driver` (anthropic, openai, openai_compatible, fake), `model`, `api_key?`, `base_url?` (https, obligatoire pour openai_compatible), `is_active`, `is_default`, `input_price_per_mtok`, `output_price_per_mtok`, `monthly_budget_usd?` |
| PUT | `/admin/ai-providers/{id}` | Mêmes champs ; `api_key` vide = clé conservée, `remove_api_key: true` pour l'effacer |
| DELETE | `/admin/ai-providers/{id}` | Suppression |
| POST | `/admin/ai-providers/{id}/test` | Test de connexion réel (`ok`, `reply` ou `message`) |
