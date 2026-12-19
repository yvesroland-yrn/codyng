<?php

use App\Http\Controllers\Api\V1;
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

        // ---- Administration ---------------------------------------------
        Route::get('activity-logs', [V1\ActivityLogController::class, 'index'])->name('activity-logs.index');
    });
});
