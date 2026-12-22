<?php

namespace App\Ai\Customer\Tools;

use App\Inbox\InboxService;
use App\Models\InboxConversation;

class RequestHuman extends CustomerTool
{
    public function name(): string
    {
        return 'request_human';
    }

    public function description(): string
    {
        return 'Prévient un conseiller humain qu\'il doit reprendre cette conversation. Dis ensuite au client qu\'un conseiller lui répondra ici.';
    }

    public function properties(): array
    {
        return ['reason' => ['type' => 'string', 'description' => 'Ce que le conseiller doit savoir, en une phrase']];
    }

    public function required(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:290']];
    }

    public function writes(): bool
    {
        return true;
    }

    public function execute(InboxConversation $conversation, array $input): array
    {
        app(InboxService::class)->requestHuman($conversation, $input['reason']);

        return ['statut' => 'Un conseiller est prévenu et répondra dans cette conversation.'];
    }
}
