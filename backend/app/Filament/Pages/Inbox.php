<?php

namespace App\Filament\Pages;

use App\Ai\Customer\CustomerAgent;
use App\Ai\Exceptions\AiException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Enums\InboxChannelType;
use App\Inbox\InboxService;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/** Boîte de réception unique : Telegram, WhatsApp et e-mail. */
class Inbox extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|UnitEnum|null $navigationGroup = 'Agent client';

    protected static ?string $navigationLabel = 'Boîte de réception';

    protected static ?string $title = 'Boîte de réception';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.inbox';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public string $channel = '';

    #[Url(as: 'conversation')]
    public ?int $conversationId = null;

    public string $search = '';

    public string $reply = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('inbox.manage') ?? false;
    }

    /** Conversations qu'un client attend de voir traitées par une personne. */
    public static function getNavigationBadge(): ?string
    {
        return (string) InboxConversation::visibleTo(auth()->user())->where('needs_human', true)->count() ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public function mount(): void
    {
        $this->markRead();
    }

    #[Computed]
    public function conversations(): Collection
    {
        return InboxConversation::with('channel')->visibleTo(auth()->user())
            ->when(InboxChannelType::tryFrom($this->channel), fn (Builder $q, $type) => $q->whereRelation('channel', 'type', $type))
            ->when($this->channel === 'waiting', fn (Builder $q) => $q->where('needs_human', true))
            ->search($this->search)
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit(60)->get();
    }

    #[Computed]
    public function current(): ?InboxConversation
    {
        return $this->conversationId
            ? InboxConversation::with(['channel', 'prospect'])->visibleTo(auth()->user())->find($this->conversationId)
            : null;
    }

    #[Computed]
    public function thread(): Collection
    {
        return $this->current
            ? $this->current->messages()->with('sentBy')->latest('id')->limit(100)->get()->reverse()->values()
            : collect();
    }

    #[Computed]
    public function hasChannels(): bool
    {
        return InboxChannel::visibleTo(auth()->user())->exists();
    }

    public function open(int $id): void
    {
        $this->conversationId = $id;
        $this->reply = '';
        $this->resetErrorBag();
        unset($this->current, $this->thread);
        $this->markRead();
        $this->dispatch('inbox-opened');
    }

    public function close(): void
    {
        $this->conversationId = null;
        unset($this->current, $this->thread);
    }

    /** Rafraîchissement périodique : la conversation affichée est considérée comme lue. */
    public function refreshInbox(): void
    {
        $this->markRead();
    }

    public function send(InboxService $inbox): void
    {
        $conversation = $this->currentOrFail();
        $this->validate(['reply' => ['required', 'string', 'max:4000']], attributes: ['reply' => 'message']);

        $message = $inbox->replyAsHuman($conversation, auth()->user(), trim($this->reply));
        unset($this->current, $this->thread, $this->conversations);
        if ($message->status === 'failed') {
            Notification::make()->danger()->title('Message non envoyé')->body($message->error)->persistent()->send();

            return;
        }
        $this->reply = '';
        $this->dispatch('inbox-opened');
    }

    /** Brouillon de l'IA, à relire avant envoi. */
    public function suggest(CustomerAgent $agent): void
    {
        $conversation = $this->currentOrFail();
        try {
            $this->reply = $agent->suggest($conversation);
        } catch (AiException|AiQuotaExceededException $e) {
            Notification::make()->danger()->title('Pas de proposition')->body($e->getMessage())->send();
        }
    }

    public function toggleAgent(): void
    {
        $conversation = $this->currentOrFail();
        $enabled = ! $conversation->agent_enabled;
        if ($enabled) {
            // L'agent reprend à partir du prochain message, pas des anciens.
            $conversation->messages()->awaitingAgent()->update(['processed_at' => now()]);
        }
        $conversation->update(['agent_enabled' => $enabled]);
        unset($this->current);
    }

    public function markHandled(): void
    {
        $this->currentOrFail()->update(['needs_human' => false, 'needs_human_reason' => null]);
        unset($this->current, $this->conversations);
    }

    private function currentOrFail(): InboxConversation
    {
        return $this->current ?? abort(404);
    }

    private function markRead(): void
    {
        if ($this->current?->unread_count) {
            $this->current->update(['unread_count' => 0]);
        }
    }

    public function authorLabel(InboxMessage $message): string
    {
        return match ($message->author) {
            InboxMessage::AGENT => 'Agent IA',
            InboxMessage::HUMAN => $message->sentBy?->name ?? 'Conseiller',
            default => $this->current->display_name,
        };
    }
}
