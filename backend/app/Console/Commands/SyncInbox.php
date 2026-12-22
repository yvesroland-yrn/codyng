<?php

namespace App\Console\Commands;

use App\Enums\InboxChannelType;
use App\Inbox\InboxService;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use Illuminate\Console\Command;

/** Relève les e-mails et reprend les messages restés sans réponse (requête interrompue). */
class SyncInbox extends Command
{
    protected $signature = 'codyng:sync-inbox';

    protected $description = 'Relève les boîtes e-mail et répond aux messages clients restés en attente';

    public function handle(InboxService $inbox): int
    {
        $added = InboxChannel::where('type', InboxChannelType::Email)->where('is_active', true)->whereNotNull('connected_at')
            ->get()->sum(fn (InboxChannel $channel) => $inbox->syncEmail($channel));

        $resumed = InboxConversation::whereHas('messages', fn ($q) => $q->awaitingAgent()->where('created_at', '<=', now()->subMinutes(5)))
            ->limit(20)->get()->each(fn (InboxConversation $c) => $inbox->answerPending($c))->count();

        $this->info("{$added} e-mail(s) reçu(s), {$resumed} conversation(s) reprise(s).");

        return self::SUCCESS;
    }
}
