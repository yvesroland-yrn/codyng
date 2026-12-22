<?php

namespace App\Http\Controllers;

use App\Enums\InboxChannelType;
use App\Inbox\InboxService;
use App\Models\InboxChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Relève les e-mails pendant que la boîte de réception est ouverte. Appel
 * séparé de la page, pour qu'un serveur lent ne bloque jamais l'écran.
 */
class InboxSyncController extends Controller
{
    public function __invoke(Request $request, InboxService $inbox): JsonResponse
    {
        abort_unless($request->user()->can('inbox.manage'), 403);

        $added = InboxChannel::visibleTo($request->user())
            ->where('type', InboxChannelType::Email)->where('is_active', true)->whereNotNull('connected_at')
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<=', now()->subSeconds(45)))
            ->get()->sum(fn (InboxChannel $channel) => $inbox->syncEmail($channel));

        return response()->json(['added' => $added]);
    }
}
