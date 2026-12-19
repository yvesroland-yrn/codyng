# Déploiement de l'API CODYNG

## Option recommandée pour la production : serveur VPS

Laravel a besoin d'un worker permanent pour les queues (import CSV, appels IA longs,
notifications), d'une tâche planifiée chaque minute (relances) et d'un disque pour
les images produits. Un VPS (2 vCPU, 4 Go) avec Nginx, PHP-FPM 8.3+, MySQL 8,
Redis et Supervisor couvre tout cela. La procédure détaillée sera livrée en phase 7.

## Option Vercel (démo et tests de l'application mobile)

Vercel exécute PHP en fonctions « serverless » via le runtime communautaire
`vercel-php`. Cela convient à l'API, avec ces limites :

| Limite Vercel | Conséquence pour CODYNG | Parade |
| --- | --- | --- |
| Pas de base MySQL fournie | Il faut une base MySQL externe | Base MySQL managée (TiDB Cloud, Aiven, Railway…) |
| Pas de processus permanent | Pas de worker de queue | `QUEUE_CONNECTION=sync` : les tâches s'exécutent pendant la requête |
| Pas de cron Laravel | Les relances ne partent pas seules | Vercel Cron appelant une route protégée (à ajouter en phase 2b) |
| Disque en lecture seule (sauf /tmp) | Images produits non conservées | Stockage objet S3 / Cloudflare R2 |
| Durée maximale d'une fonction | Un appel IA long peut être coupé | `maxDuration` 60 s dans `vercel.json` |

### Étapes

1. Créez une base MySQL externe et notez hôte, port, nom, utilisateur, mot de passe.
2. Sur vercel.com : **Add New… → Project**, importez le dépôt GitHub `codyng`,
   et réglez **Root Directory** sur `backend`.
3. Dans **Settings → Environment Variables**, ajoutez :
   `APP_KEY` (générée avec `php artisan key:generate --show`), `APP_URL`,
   `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`,
   `DB_PASSWORD`, et si la base l'exige `MYSQL_ATTR_SSL_CA=/etc/pki/tls/certs/ca-bundle.crt`.
4. Déployez. Le runtime installe les dépendances Composer automatiquement.
5. Depuis votre ordinateur, initialisez la base distante une seule fois :
   ```bash
   cd backend
   # .env pointant vers la base distante, APP_ENV=production
   php artisan migrate --force
   php artisan db:seed --force   # rôles, permissions, sources, catégories (pas de démo en production)
   php artisan codyng:create-super-admin vous@exemple.ci --name="Votre nom"
   ```
6. Vérifiez : `GET https://<projet>.vercel.app/up` répond 200, puis connectez-vous
   sur `https://<projet>.vercel.app/admin` avec le super administrateur.

Les fichiers CSS/JS de l'administration (`public/css|js|fonts/filament`) sont
versionnés et servis directement par Vercel (voir `routes` dans `vercel.json`).
Après une mise à jour de Filament, lancez `php artisan filament:assets` et commitez-les.
Sur Vercel, le disque est éphémère : les images de produits téléversées doivent
aller sur un stockage externe (S3 ou compatible, `FILESYSTEM_DISK=s3`) ; un VPS
n'a pas cette limite.

Les clés API IA ne se mettent jamais dans `vercel.json` ni dans le dépôt :
uniquement dans les variables d'environnement Vercel ou l'espace administrateur.
