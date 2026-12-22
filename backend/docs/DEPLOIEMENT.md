# Mettre CODYNG en ligne (Vercel + MySQL externe)

Ce guide se suit entièrement **dans le navigateur** : aucune ligne de
commande n'est nécessaire sur le serveur. Comptez environ une heure.

| Service | Rôle | Coût de départ |
| --- | --- | --- |
| Neon Postgres (via Vercel → Storage) | Base de données | gratuit (0,5 Go) |
| [Vercel](https://vercel.com) | Héberge l'API et l'administration (image Docker) | Hobby gratuit ; Pro 20 $/mois pour un usage commercial |
| [cron-job.org](https://cron-job.org) (facultatif) | Relances toutes les 5 minutes au lieu d'une fois par jour | gratuit |
| [Firebase](https://console.firebase.google.com) (facultatif) | Notifications push sur les téléphones | gratuit |
| [Cloudflare R2](https://www.cloudflare.com/developer-platform/r2/) (facultatif) | Images des produits | gratuit jusqu'à 10 Go |

> Le plan gratuit **Hobby** de Vercel est prévu pour un usage personnel et
> limite les tâches planifiées à une par jour (d'où cron-job.org). Pour
> exploiter CODYNG commercialement avec une équipe, passez au plan **Pro**.

## Comment ça marche

- Vercel construit l'image décrite dans `backend/Dockerfile` (PHP 8.4,
  serveur FrankenPHP) grâce à `backend/vercel.json` (runtime « container »).
- À chaque démarrage, `docker-entrypoint.sh` lance `php artisan codyng:deploy` :
  - la première fois, il crée les tables et charge les données de production
    (rôles, référentiels, catalogue officiel FOREVER, modèles de messages,
    fournisseurs IA sans clé) ;
  - ensuite, il n'applique que les nouvelles migrations ;
  - s'il n'existe aucun super administrateur, il le crée à partir de
    `CODYNG_ADMIN_EMAIL` / `CODYNG_ADMIN_PASSWORD`.
- Les relances arrivées à échéance sont traitées par la route protégée
  `GET /api/cron/run`, appelée toutes les 5 minutes par cron-job.org avec
  l'en-tête `Authorization: Bearer <CRON_SECRET>`. Vercel l'appelle aussi
  une fois par jour (secours).

## Étape 1 – Projet et base de données (tout dans Vercel)

La base recommandée est **Neon Postgres**, créée depuis Vercel : pas de
compte séparé, et Vercel fournit lui-même la variable `DATABASE_URL`
(l'application passe alors automatiquement sur Postgres).

1. Sur vercel.com, connectez-vous avec GitHub, puis **Add New… → Project** et
   importez le dépôt `codyng`.
2. **Root Directory** : `backend`. **Framework Preset** : Other.
3. Dans le projet : **Storage → Create Database → Neon** (plan gratuit),
   région Francfort, puis **Connect** au projet (environnements Production et
   Preview). `DATABASE_URL` et `DATABASE_URL_UNPOOLED` sont ajoutées seules.
4. **Settings → Environment Variables**, ajoutez :

| Variable | Valeur |
| --- | --- |
| `APP_KEY` | clé fournie dans le fil du projet (ou `php artisan key:generate --show`) |
| `APP_URL` | `https://<nom-du-projet>.vercel.app` |
| `CRON_SECRET` | une longue chaîne aléatoire (32 caractères minimum) |
| `CODYNG_ADMIN_EMAIL` | votre e-mail (premier super administrateur) |
| `CODYNG_ADMIN_PASSWORD` | un mot de passe d'au moins 10 caractères, lettres et chiffres |
| `CODYNG_ADMIN_NAME` | votre nom |

> Base MySQL externe à la place (TiDB Cloud…) : ajoutez `DB_CONNECTION=mysql`,
> `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` et
> `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`.

## Étape 2 – Déploiement

1. Cliquez sur **Deploy** (ou **Deployments → Redeploy** si le projet existe déjà). La première construction prend quelques minutes.
2. Vérifiez :
   - `https://<projet>.vercel.app/up` affiche une page verte ;
   - `https://<projet>.vercel.app/admin` : connectez-vous avec l'e-mail et le
     mot de passe choisis.
3. Une fois connecté, **supprimez la variable `CODYNG_ADMIN_PASSWORD`** dans
   Vercel (elle ne sert qu'une fois) et changez votre mot de passe depuis
   votre profil (avatar en haut à droite).

En cas d'erreur, ouvrez le déploiement dans Vercel → **Logs** : les messages
de `codyng:deploy` y figurent (connexion à la base, mot de passe refusé…).

## Étape 3 – Activer l'IA

Dans l'administration : **Intelligence artificielle → Fournisseurs IA** →
« Claude (Anthropic) » ou « OpenAI » → **Modifier** : collez la clé API,
cochez **Actif** et **Fournisseur par défaut**, enregistrez, puis **Tester**.
La clé est chiffrée en base et n'est jamais réaffichée. Ne l'envoyez jamais
par message ; si c'est arrivé, révoquez-la chez le fournisseur et créez-en une
nouvelle.

## Étape 3 bis – Brancher Telegram, WhatsApp et l'e-mail

Voir [AGENT-CLIENT.md](AGENT-CLIENT.md).

## Étape 4 – Relances plus fréquentes (facultatif, cron-job.org)

Sans cette étape, Vercel traite les relances une fois par jour (6 h UTC), et les
e-mails ne sont relevés que lorsque la boîte de réception est ouverte.

1. Créez un compte gratuit sur cron-job.org → **Create cronjob**.
2. **URL** : `https://<projet>.vercel.app/api/cron/run`
3. **Execution schedule** : toutes les 5 minutes.
4. Onglet **Advanced → Headers** : ajoutez `Authorization` avec la valeur
   `Bearer <votre CRON_SECRET>` (le mot « Bearer », un espace, puis le secret).
5. Enregistrez, puis **Test run** : la réponse doit contenir `"ok":true`.

## Étape 5 – Notifications push (facultatif, Firebase)

Sans Firebase, les rappels fonctionnent quand même : l'application programme
des notifications locales et l'écran Notifications reste à jour.

1. Sur console.firebase.google.com : **Ajouter un projet** (Analytics inutile).
2. **Ajouter une application → Android**, nom du package `ci.codyng.codyng`.
   Téléchargez `google-services.json` : il contient les valeurs utiles à
   l'étape 7 (`current_key` = clé API, `mobilesdk_app_id` = ID d'application,
   `project_number` = ID d'expéditeur, `project_id`).
3. **Paramètres du projet → Comptes de service → Générer une nouvelle clé
   privée** : un fichier JSON est téléchargé.
4. Dans Vercel, ajoutez la variable `FIREBASE_CREDENTIALS` et collez tout le
   contenu de ce fichier JSON, puis redéployez (**Deployments → Redeploy**).
   Ce fichier est secret : ne le partagez pas et ne le mettez pas dans Git.

## Étape 6 – Images des produits (facultatif, Cloudflare R2)

Sur Vercel, le disque est effacé à chaque redémarrage : sans stockage externe,
les images téléversées disparaissent. Les fiches du catalogue officiel
fonctionnent sans image.

1. Cloudflare → **R2** → créez un bucket `codyng-media`, activez **Public
   access** (URL `https://pub-xxxx.r2.dev`).
2. **Manage R2 API Tokens** → jeton « Object Read & Write » sur ce bucket.
3. Variables Vercel :
   `CODYNG_MEDIA_DISK=s3`, `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=s3`,
   `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION=auto`,
   `AWS_BUCKET=codyng-media`,
   `AWS_ENDPOINT=https://<id-compte>.r2.cloudflarestorage.com`,
   `AWS_URL=https://pub-xxxx.r2.dev`, `AWS_USE_PATH_STYLE_ENDPOINT=true`.

## Étape 7 – APK de production

Sur votre ordinateur (Flutter et Android Studio installés), dans `mobile/` :

```bash
flutter build apk --release \
  --dart-define=API_BASE_URL=https://<projet>.vercel.app/api/v1 \
  --dart-define=FIREBASE_API_KEY=... \
  --dart-define=FIREBASE_APP_ID=... \
  --dart-define=FIREBASE_SENDER_ID=... \
  --dart-define=FIREBASE_PROJECT_ID=...
```

Les quatre lignes `FIREBASE_*` sont facultatives (étape 5). L'APK se trouve
dans `build/app/outputs/flutter-apk/app-release.apk`. Signez-le avec votre
propre clé avant de le distribuer (voir `mobile/README.md`).

## Mettre à jour

Chaque `git push` sur `main` redéploie automatiquement. Les nouvelles
migrations s'appliquent au démarrage suivant. Après une mise à jour de
Filament, lancez `php artisan filament:assets` et commitez `public/`.

## Autre hébergeur

`backend/Dockerfile` fonctionne sur tout hébergeur de conteneurs (Railway,
Render, Fly.io, VPS avec Docker…) avec les mêmes variables d'environnement.
Sur un serveur classique, remplacez cron-job.org par une ligne cron
`* * * * * php artisan schedule:run` et passez `QUEUE_CONNECTION=database`
avec un worker `php artisan queue:work`.
