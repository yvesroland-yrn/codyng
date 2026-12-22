<?php

/*
| Paramètres propres à CODYNG. Les valeurs sensibles viennent de .env
| ou de l'espace administrateur, jamais du code.
*/

return [

    'ai' => [
        // Fournisseur utilisé quand aucun n'est configuré en base.
        'default_driver' => env('CODYNG_AI_DRIVER', 'anthropic'),
        'default_models' => [
            'anthropic' => env('CODYNG_ANTHROPIC_MODEL', 'claude-opus-5-5'),
            'openai' => env('CODYNG_OPENAI_MODEL', 'gpt-6.2-sol'),
        ],
        'daily_requests_per_user' => (int) env('CODYNG_AI_DAILY_REQUESTS', 200),
        'monthly_budget_usd_per_user' => (float) env('CODYNG_AI_MONTHLY_BUDGET_USD', 20),
        // Agent client (Telegram, WhatsApp) : compteur séparé, pour que l'affluence
        // de clients ne prive pas le responsable de son propre assistant.
        'customer_daily_requests_per_user' => (int) env('CODYNG_CUSTOMER_AI_DAILY_REQUESTS', 600),
        // Réponses automatiques par client et par jour ; au-delà, un conseiller prend le relais.
        'customer_daily_replies_per_conversation' => (int) env('CODYNG_CUSTOMER_DAILY_REPLIES', 40),
        // Nombre maximal d'appels d'outils par message utilisateur.
        'max_tool_rounds' => 8,
    ],

    'whatsapp' => [
        'cloud_enabled' => (bool) env('WHATSAPP_CLOUD_ENABLED', false),
        'cloud_token' => env('WHATSAPP_CLOUD_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
    ],

    // Disque des images produits : « public » (serveur classique) ou « s3 »
    // (Cloudflare R2, AWS S3...) quand le disque du serveur est éphémère (Vercel).
    'media_disk' => env('CODYNG_MEDIA_DISK', 'public'),

    // Secret partagé avec le service de cron externe (cron-job.org, Vercel Cron).
    'cron_secret' => env('CRON_SECRET'),

    // Notifications push Firebase Cloud Messaging (API HTTP v1).
    // FIREBASE_CREDENTIALS : contenu JSON du compte de service, encodé en base64.
    'fcm' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],

    // Premier super administrateur créé au démarrage (commande codyng:deploy)
    // quand aucun n'existe. Retirez le mot de passe une fois connecté.
    'bootstrap_admin' => [
        'email' => env('CODYNG_ADMIN_EMAIL'),
        'password' => env('CODYNG_ADMIN_PASSWORD'),
        'name' => env('CODYNG_ADMIN_NAME', 'Super administrateur'),
    ],

    'defaults' => [
        'country' => 'CI',
        'currency' => 'XOF',
        'timezone' => 'Africa/Abidjan',
    ],
];
