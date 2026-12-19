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
        // Nombre maximal d'appels d'outils par message utilisateur.
        'max_tool_rounds' => 8,
    ],

    'whatsapp' => [
        'cloud_enabled' => (bool) env('WHATSAPP_CLOUD_ENABLED', false),
        'cloud_token' => env('WHATSAPP_CLOUD_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],

    'defaults' => [
        'country' => 'CI',
        'currency' => 'XOF',
        'timezone' => 'Africa/Abidjan',
    ],
];
