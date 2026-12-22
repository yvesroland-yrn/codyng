<?php

use App\Http\Controllers\Api\V1;
use App\Http\Controllers\CronController;
use App\Http\Controllers\InboxWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API CODYNG v1  —  préfixe /api/v1
|--------------------------------------------------------------------------
| Toutes les routes protégées exigent un jeton Sanctum (en-tête
| "Authorization: Bearer <jeton>") et un compte actif.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {

    // ---- Authentification (publique, limitée) ---------------------------
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [V1\AuthController::class, 'register'])->name('auth.register');
        Route::post('auth/login', [V1\AuthController::class, 'login'])->name('auth.login');
    });

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {

        // ---- Compte ------------------------------------------------------
        Route::get('auth/me', [V1\AuthController::class, 'me'])->name('auth.me');
        Route::patch('auth/me', [V1\AuthController::class, 'updateProfile'])->name('auth.update');
        Route::post('auth/logout', [V1\AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [V1\AuthController::class, 'logoutAll'])->name('auth.logout-all');

        Route::get('reference-data', V1\ReferenceDataController::class)->name('reference-data');

        // ---- Prospects ---------------------------------------------------
        Route::get('prospects/pipeline', [V1\ProspectController::class, 'pipeline'])->name('prospects.pipeline');
        Route::post('prospects/check-duplicates', [V1\ProspectController::class, 'checkDuplicates'])->name('prospects.check-duplicates');
        Route::post('prospects/{id}/restore', [V1\ProspectController::class, 'restore'])->whereNumber('id')->name('prospects.restore');
        Route::delete('prospects/{id}/erase', [V1\ProspectController::class, 'erase'])->whereNumber('id')->name('prospects.erase');
        Route::apiResource('prospects', V1\ProspectController::class);
        Route::patch('prospects/{prospect}/stage', [V1\ProspectController::class, 'moveStage'])->name('prospects.stage');
        Route::post('prospects/{prospect}/opt-out', [V1\ProspectController::class, 'optOut'])->name('prospects.opt-out');

        Route::get('prospects/{prospect}/interactions', [V1\ProspectActivityController::class, 'interactions'])->name('prospects.interactions.index');
        Route::post('prospects/{prospect}/interactions', [V1\ProspectActivityController::class, 'storeInteraction'])->name('prospects.interactions.store');
        Route::get('prospects/{prospect}/notes', [V1\ProspectActivityController::class, 'notes'])->name('prospects.notes.index');
        Route::post('prospects/{prospect}/notes', [V1\ProspectActivityController::class, 'storeNote'])->name('prospects.notes.store');
        Route::delete('prospects/{prospect}/notes/{note}', [V1\ProspectActivityController::class, 'destroyNote'])->name('prospects.notes.destroy');

        // ---- Catalogue FOREVER ------------------------------------------
        Route::apiResource('product-categories', V1\ProductCategoryController::class)
            ->parameters(['product-categories' => 'category'])->except('show');
        Route::apiResource('products', V1\ProductController::class);

        // ---- Relances -------------------------------------------------------
        Route::get('reminders/calendar', [V1\ReminderController::class, 'calendar'])->name('reminders.calendar');
        Route::get('reminders/suggestions', [V1\ReminderController::class, 'suggestions'])->name('reminders.suggestions');
        Route::post('reminders/{reminder}/complete', [V1\ReminderController::class, 'complete'])->name('reminders.complete');
        Route::post('reminders/{reminder}/cancel', [V1\ReminderController::class, 'cancel'])->name('reminders.cancel');
        Route::apiResource('reminders', V1\ReminderController::class)->only(['index', 'store', 'update']);

        // ---- Clients et ventes ---------------------------------------------
        Route::apiResource('customers', V1\CustomerController::class)->except('destroy');
        Route::post('sales/{sale}/cancel', [V1\SaleController::class, 'cancel'])->name('sales.cancel');
        Route::apiResource('sales', V1\SaleController::class)->only(['index', 'store', 'show']);

        // ---- Campagnes ------------------------------------------------------
        Route::apiResource('campaigns', V1\CampaignController::class);
        Route::get('campaigns/{campaign}/prospects', [V1\CampaignController::class, 'prospects'])->name('campaigns.prospects.index');
        Route::post('campaigns/{campaign}/prospects', [V1\CampaignController::class, 'addProspects'])->name('campaigns.prospects.store');
        Route::patch('campaigns/{campaign}/prospects/{prospect}', [V1\CampaignController::class, 'updateProspect'])->name('campaigns.prospects.update');
        Route::delete('campaigns/{campaign}/prospects/{prospect}', [V1\CampaignController::class, 'removeProspect'])->name('campaigns.prospects.destroy');

        // ---- Messages et WhatsApp ------------------------------------------
        Route::apiResource('message-templates', V1\MessageTemplateController::class)
            ->parameters(['message-templates' => 'template'])->except('show');
        Route::post('messages/render-template', [V1\MessageController::class, 'renderTemplate'])->name('messages.render-template');
        Route::apiResource('messages', V1\MessageController::class)->only(['index', 'store', 'update']);
        Route::post('messages/{message}/whatsapp-link', [V1\MessageController::class, 'whatsappLink'])->name('messages.whatsapp-link');
        Route::patch('messages/{message}/status', [V1\MessageController::class, 'updateStatus'])->name('messages.status');
        Route::post('prospects/{prospect}/whatsapp-link', [V1\MessageController::class, 'prospectWhatsappLink'])->name('prospects.whatsapp-link');

        // ---- Tableau de bord et rapports -----------------------------------
        Route::get('dashboard', [V1\DashboardController::class, 'index'])->name('dashboard');
        Route::get('dashboard/briefing', [V1\DashboardController::class, 'briefing'])->name('dashboard.briefing');
        Route::get('reports/period', [V1\ReportController::class, 'period'])->name('reports.period');
        Route::get('reports/products', [V1\ReportController::class, 'products'])->name('reports.products');
        Route::get('reports/campaigns', [V1\ReportController::class, 'campaigns'])->name('reports.campaigns');
        Route::get('reports/team', [V1\ReportController::class, 'team'])->name('reports.team');

        // ---- Notifications --------------------------------------------------
        Route::get('notifications', [V1\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [V1\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [V1\NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('devices', [V1\NotificationController::class, 'registerDevice'])->name('devices.store');
        Route::delete('devices', [V1\NotificationController::class, 'unregisterDevice'])->name('devices.destroy');

        // ---- Données personnelles ------------------------------------------
        Route::get('privacy/export', [V1\PrivacyController::class, 'export'])->name('privacy.export');
        Route::delete('auth/me', [V1\PrivacyController::class, 'deleteAccount'])->name('auth.delete');

        // ---- Agent Codyng IA ---------------------------------------------
        Route::middleware('can:ai.use')->prefix('ai')->name('ai.')->group(function () {
            Route::get('providers', [V1\AiAssistController::class, 'providers'])->name('providers');
            Route::put('provider', [V1\AiAssistController::class, 'selectProvider'])->name('provider.select');
            Route::get('usage', [V1\AiAssistController::class, 'usage'])->name('usage');

            Route::get('conversations', [V1\AgentController::class, 'index'])->name('conversations.index');
            Route::get('conversations/{conversation}', [V1\AgentController::class, 'show'])->whereNumber('conversation')->name('conversations.show');
            Route::delete('conversations/{conversation}', [V1\AgentController::class, 'destroy'])->whereNumber('conversation')->name('conversations.destroy');
            Route::post('actions/{message}/cancel', [V1\AgentController::class, 'cancel'])->whereNumber('message')->name('actions.cancel');

            // Appels au modèle : limite de débit dédiée.
            Route::middleware('throttle:ai')->group(function () {
                Route::post('conversations', [V1\AgentController::class, 'store'])->name('conversations.store');
                Route::post('conversations/{conversation}/messages', [V1\AgentController::class, 'send'])->whereNumber('conversation')->name('conversations.messages.store');
                Route::post('actions/{message}/confirm', [V1\AgentController::class, 'confirm'])->whereNumber('message')->name('actions.confirm');
                Route::post('messages/generate', [V1\AiAssistController::class, 'generateMessage'])->name('messages.generate');
                Route::post('prospects/{prospect}/qualify', [V1\AiAssistController::class, 'qualify'])->name('prospects.qualify');
                Route::post('products/recommend', [V1\AiAssistController::class, 'recommend'])->name('products.recommend');
            });
        });

        // ---- Administration ---------------------------------------------
        Route::get('activity-logs', [V1\ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::middleware('can:ai.configure')->prefix('admin')->name('admin.')->group(function () {
            Route::apiResource('ai-providers', V1\Admin\AiProviderController::class)
                ->parameters(['ai-providers' => 'provider'])->except('show');
            Route::post('ai-providers/{provider}/test', [V1\Admin\AiProviderController::class, 'test'])
                ->middleware('throttle:ai')->name('ai-providers.test');
        });
    });
});

// Messages des clients (Telegram, WhatsApp) : authentifiés par le secret propre à chaque canal.
Route::prefix('webhooks')->name('webhooks.')->middleware('throttle:webhooks')->group(function () {
    Route::post('telegram/{channel}', [InboxWebhookController::class, 'telegram'])->whereUuid('channel')->name('telegram');
    Route::get('whatsapp/{channel}', [InboxWebhookController::class, 'verifyWhatsapp'])->whereUuid('channel')->name('whatsapp.verify');
    Route::post('whatsapp/{channel}', [InboxWebhookController::class, 'whatsapp'])->whereUuid('channel')->name('whatsapp');
});

// Tâches planifiées appelées par un service de cron externe (voir docs/DEPLOIEMENT.md).
Route::match(['get', 'post'], 'cron/run', CronController::class)
    ->middleware('throttle:30,1')
    ->name('api.cron.run');
