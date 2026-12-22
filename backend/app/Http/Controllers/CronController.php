<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Tâches planifiées déclenchées par HTTP, pour les hébergements sans cron
 * (Vercel) : un service externe (cron-job.org) appelle cette route toutes
 * les 5 minutes avec l'en-tête « Authorization: Bearer <CRON_SECRET> ».
 * Vercel Cron envoie lui-même cet en-tête quand CRON_SECRET est défini.
 */
class CronController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('codyng.cron_secret');
        $given = (string) $request->bearerToken();

        if (strlen($secret) < 32) {
            return response()->json(['message' => 'CRON_SECRET absent ou trop court (32 caractères minimum).'], 503);
        }
        if (! hash_equals($secret, $given)) {
            return response()->json(['message' => 'Non autorisé.'], 401);
        }

        // Un seul passage à la fois, même si deux appels se chevauchent.
        $lock = Cache::lock('codyng:cron', 120);
        if (! $lock->get()) {
            return response()->json(['message' => 'Déjà en cours.'], 409);
        }

        try {
            $results = [];
            foreach (['codyng:notify-due-reminders', 'codyng:sync-inbox'] as $command) {
                $code = Artisan::call($command);
                $results[$command] = ['exit_code' => $code, 'output' => trim(Artisan::output())];
            }
        } finally {
            $lock->release();
        }

        return response()->json(['ok' => true, 'ran_at' => now()->toIso8601String(), 'results' => $results]);
    }
}
