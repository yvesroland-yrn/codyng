<x-filament-panels::page>
    <style>
        .ibx { display: grid; grid-template-columns: 340px minmax(0, 1fr); height: calc(100dvh - 13rem); min-height: 420px; border: 1px solid var(--gray-200); border-radius: .75rem; overflow: hidden; background: #fff; }
        .ibx-side { display: flex; flex-direction: column; min-height: 0; border-inline-end: 1px solid var(--gray-200); }
        .ibx-tools { padding: .75rem; display: grid; gap: .6rem; border-bottom: 1px solid var(--gray-200); }
        .ibx-field { width: 100%; border: 1px solid var(--gray-300); border-radius: .5rem; padding: .5rem .75rem; font-size: .875rem; background: transparent; color: inherit; }
        .ibx-field:focus-visible, .ibx button:focus-visible, .ibx a:focus-visible { outline: 2px solid var(--primary-600); outline-offset: 1px; }
        .ibx-tabs { display: flex; flex-wrap: wrap; gap: .35rem; }
        .ibx-tab { padding: .25rem .65rem; border-radius: 999px; font-size: .8125rem; border: 1px solid var(--gray-300); cursor: pointer; }
        .ibx-tab[aria-pressed=true] { background: var(--primary-600); border-color: var(--primary-600); color: #fff; }
        .ibx-list { overflow-y: auto; flex: 1; }
        .ibx-item { display: grid; gap: .15rem; width: 100%; text-align: start; padding: .7rem .9rem; border-bottom: 1px solid var(--gray-100); cursor: pointer; }
        .ibx-item:hover { background: var(--gray-50); }
        .ibx-item[aria-current=true] { background: var(--gray-100); }
        .ibx-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; min-width: 0; }
        .ibx-cut { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
        .ibx-name { font-weight: 600; font-size: .9rem; }
        .ibx-muted { color: var(--gray-500); font-size: .8rem; }
        .ibx-count { background: var(--primary-600); color: #fff; border-radius: 999px; font-size: .7rem; font-weight: 600; padding: .05rem .45rem; }
        .ibx-main { display: flex; flex-direction: column; min-height: 0; min-width: 0; }
        .ibx-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; padding: .7rem 1rem; border-bottom: 1px solid var(--gray-200); }
        .ibx-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .ibx-alert { padding: .6rem 1rem; font-size: .875rem; background: var(--warning-50); color: var(--warning-900); border-bottom: 1px solid var(--warning-200); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem; }
        .ibx-thread { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: .75rem; background: var(--gray-50); }
        .ibx-msg { max-width: min(36rem, 82%); align-self: flex-start; }
        .ibx-msg.out { align-self: flex-end; }
        .ibx-body { padding: .55rem .8rem; border-radius: .75rem; background: #fff; border: 1px solid var(--gray-200); white-space: pre-wrap; overflow-wrap: anywhere; font-size: .9rem; }
        .out .ibx-body { background: var(--primary-50); border-color: var(--primary-200); }
        .out.human .ibx-body { background: var(--primary-700); border-color: var(--primary-700); color: #fff; }
        .out.failed .ibx-body { border-color: var(--danger-500); }
        .ibx-meta { font-size: .72rem; color: var(--gray-500); margin-top: .2rem; }
        .out .ibx-meta { text-align: end; }
        .ibx-err { color: var(--danger-600); }
        .ibx-compose { border-top: 1px solid var(--gray-200); padding: .75rem 1rem; display: grid; gap: .5rem; }
        .ibx-compose textarea { resize: vertical; min-height: 4.2rem; }
        .ibx-empty { margin: auto; text-align: center; padding: 2rem; max-width: 26rem; display: grid; gap: .75rem; justify-items: center; }
        .ibx-back { display: none; }
        .dark .ibx { background: var(--gray-900); }
        .dark .ibx, .dark .ibx-side, .dark .ibx-tools, .dark .ibx-head, .dark .ibx-compose { border-color: rgb(255 255 255 / .1); }
        .dark .ibx-field, .dark .ibx-tab { border-color: rgb(255 255 255 / .2); }
        .dark .ibx-tab[aria-pressed=true] { border-color: var(--primary-600); }
        .dark .ibx-item { border-color: rgb(255 255 255 / .05); }
        .dark .ibx-item:hover, .dark .ibx-item[aria-current=true] { background: rgb(255 255 255 / .06); }
        .dark .ibx-muted, .dark .ibx-meta { color: var(--gray-400); }
        .dark .ibx-thread { background: var(--gray-950); }
        .dark .ibx-body { background: var(--gray-800); border-color: rgb(255 255 255 / .1); }
        .dark .out:not(.human) .ibx-body { background: var(--primary-950); border-color: var(--primary-800); }
        .dark .ibx-alert { background: var(--warning-950); color: var(--warning-100); border-color: var(--warning-800); }
        .dark .ibx-err { color: var(--danger-400); }
        @media (max-width: 900px) {
            .ibx { grid-template-columns: minmax(0, 1fr); }
            .ibx.has-current .ibx-side, .ibx:not(.has-current) .ibx-main { display: none; }
            .ibx-back { display: inline-flex; }
        }
    </style>

    @php($current = $this->current)

    <div class="ibx {{ $current ? 'has-current' : '' }}" wire:poll.5s="refreshInbox"
        x-data="{
            sync() { fetch(@js(route('filament.admin.inbox.sync')), { method: 'POST', headers: { 'X-CSRF-TOKEN': @js(csrf_token()), Accept: 'application/json' } }).catch(() => {}) },
            bottom() { this.$nextTick(() => { const t = this.$root.querySelector('.ibx-thread'); if (t) t.scrollTop = t.scrollHeight }) },
        }"
        x-init="sync(); const timer = setInterval(() => sync(), 60000); bottom(); return () => clearInterval(timer)"
        x-on:inbox-opened.window="bottom()">
        <div class="ibx-side">
            <div class="ibx-tools">
                <input class="ibx-field" type="search" wire:model.live.debounce.400ms="search" placeholder="Rechercher un client" aria-label="Rechercher un client">
                <div class="ibx-tabs" role="group" aria-label="Filtrer">
                    @foreach (['' => 'Tout', 'waiting' => 'À traiter', 'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail'] as $value => $label)
                        <button type="button" class="ibx-tab" aria-pressed="{{ $channel === $value ? 'true' : 'false' }}" wire:click="$set('channel', '{{ $value }}')">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <div class="ibx-list">
                @forelse ($this->conversations as $item)
                    <button type="button" class="ibx-item" wire:key="c{{ $item->id }}" wire:click="open({{ $item->id }})" aria-current="{{ $item->id === $conversationId ? 'true' : 'false' }}">
                        <span class="ibx-row">
                            <span class="ibx-name ibx-cut">{{ $item->display_name }}</span>
                            <span class="ibx-muted">{{ $item->last_message_at?->timezone(config('codyng.defaults.timezone'))->isoFormat($item->last_message_at->isToday() ? 'HH:mm' : 'D MMM') }}</span>
                        </span>
                        <span class="ibx-row">
                            <span class="ibx-muted ibx-cut">{{ $item->last_message_preview }}</span>
                            @if ($item->unread_count)
                                <span class="ibx-count" aria-label="{{ $item->unread_count }} non lus">{{ $item->unread_count }}</span>
                            @endif
                        </span>
                        <span class="ibx-row" style="justify-content: flex-start">
                            <x-filament::badge size="sm" :color="$item->channel->type->getColor()">{{ $item->channel->type->label() }}</x-filament::badge>
                            @if ($item->needs_human)
                                <x-filament::badge size="sm" color="danger">À traiter</x-filament::badge>
                            @endif
                        </span>
                    </button>
                @empty
                    <p class="ibx-muted" style="padding: 1rem">Aucune conversation{{ $search !== '' || $channel !== '' ? ' pour ce filtre' : '' }}.</p>
                @endforelse
            </div>
        </div>

        <div class="ibx-main">
            @if ($current)
                <div class="ibx-head">
                    <div style="min-width: 0">
                        <div class="ibx-name ibx-cut">{{ $current->display_name }}</div>
                        <div class="ibx-muted ibx-cut">
                            {{ collect([$current->channel->type->label(), $current->contact_phone, $current->contact_handle, $current->subject])->filter()->unique()->implode(' · ') }}
                        </div>
                    </div>
                    <div class="ibx-actions">
                        <span class="ibx-back"><x-filament::button size="sm" color="gray" wire:click="close">Retour</x-filament::button></span>
                        @if ($current->channel->type->supportsAutoReply())
                            @if (! $current->channel->auto_reply)
                                <span class="ibx-muted">Réponses automatiques coupées pour ce canal</span>
                            @elseif ($current->agent_enabled)
                                <x-filament::badge color="success">L'agent répond</x-filament::badge>
                                <x-filament::button size="sm" color="gray" wire:click="toggleAgent">Mettre en pause</x-filament::button>
                            @else
                                <x-filament::badge color="gray">Agent en pause</x-filament::badge>
                                <x-filament::button size="sm" wire:click="toggleAgent">Rendre la main à l'agent</x-filament::button>
                            @endif
                        @endif
                    </div>
                </div>
                @if ($current->needs_human)
                    <div class="ibx-alert" role="status">
                        <span><strong>À traiter :</strong> {{ $current->needs_human_reason }}</span>
                        <x-filament::button size="xs" color="warning" wire:click="markHandled">C'est réglé</x-filament::button>
                    </div>
                @endif
                <div class="ibx-thread" wire:key="t{{ $current->id }}" x-init="new MutationObserver(() => bottom()).observe($el, { childList: true })" tabindex="0" aria-label="Messages">
                    @foreach ($this->thread as $message)
                        <div wire:key="m{{ $message->id }}" @class(['ibx-msg', 'out' => $message->author !== 'customer', 'human' => $message->author === 'human', 'failed' => $message->status === 'failed'])>
                            <div class="ibx-body">{{ $message->body }}</div>
                            <div class="ibx-meta">
                                {{ $this->authorLabel($message) }} · {{ $message->created_at->timezone(config('codyng.defaults.timezone'))->isoFormat($message->created_at->isToday() ? 'HH:mm' : 'D MMM, HH:mm') }}
                                @if ($message->status === 'failed')
                                    <span class="ibx-err">· Non envoyé : {{ $message->error }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($current->replyWindowClosed())
                    <div class="ibx-compose ibx-muted">WhatsApp interdit de répondre plus de 24 heures après le dernier message du client. Vous pourrez répondre dès qu'il réécrira.</div>
                @else
                    <form class="ibx-compose" wire:submit="send">
                        <textarea class="ibx-field" wire:model="reply" rows="3" maxlength="4000" placeholder="Votre réponse" aria-label="Votre réponse"></textarea>
                        @error('reply') <span class="ibx-err ibx-meta">{{ $message }}</span> @enderror
                        <div class="ibx-row">
                            <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-sparkles" wire:click="suggest">Proposer une réponse</x-filament::button>
                            <x-filament::button type="submit" size="sm" icon="heroicon-o-paper-airplane">Envoyer</x-filament::button>
                        </div>
                    </form>
                @endif
            @elseif (! $this->hasChannels)
                <div class="ibx-empty">
                    <strong>Connectez votre premier canal</strong>
                    <p class="ibx-muted">Les messages Telegram, WhatsApp et e-mail de vos clients arriveront tous ici.</p>
                    @if (\App\Filament\Resources\InboxChannels\InboxChannelResource::canCreate())
                        <x-filament::button tag="a" :href="\App\Filament\Resources\InboxChannels\InboxChannelResource::getUrl('create')">Ajouter un canal</x-filament::button>
                    @endif
                </div>
            @else
                <div class="ibx-empty"><p class="ibx-muted">Choisissez une conversation pour la lire et y répondre.</p></div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
