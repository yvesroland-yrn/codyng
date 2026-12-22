<?php

namespace App\Services;

use App\Models\CustomerOrder;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Droits des personnes (loi ivoirienne n° 2013-450 relative à la protection
 * des données à caractère personnel) : export et suppression des données.
 */
class PrivacyService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /** Toutes les données de l'utilisateur, au format JSON portable. */
    public function export(User $user): array
    {
        $user->refresh();
        $this->logger->log('privacy.exported', $user, [], $user);

        return [
            'generated_at' => now()->toIso8601String(),
            'account' => $user->only(['id', 'name', 'email', 'phone', 'locale', 'timezone', 'created_at', 'last_login_at']),
            'prospects' => $user->prospects()->withTrashed()->with(['interactions', 'notes', 'reminders'])->get()->toArray(),
            'customers' => $user->customers()->withTrashed()->get()->toArray(),
            'sales' => $user->sales()->with('items')->get()->toArray(),
            'campaigns' => $user->campaigns()->withTrashed()->with('products:id,name')->get()->toArray(),
            'messages' => Message::where('user_id', $user->id)->get()->toArray(),
            'inbox_conversations' => InboxConversation::where('user_id', $user->id)->with('messages')->get()->toArray(),
            'customer_orders' => CustomerOrder::where('user_id', $user->id)->with('items')->get()->toArray(),
            'ai_conversations' => $user->aiConversations()->with('messages')->get()->toArray(),
        ];
    }

    /**
     * Supprime le compte : révoque les accès, efface les données commerciales
     * personnelles et anonymise la fiche utilisateur (conservée pour l'audit).
     */
    public function deleteAccount(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->logger->log('privacy.account_deleted', $user, [], $user);
            $user->tokens()->delete();
            // Débranche les canaux clients et efface leurs conversations.
            CustomerOrder::where('user_id', $user->id)->delete();
            InboxChannel::where('user_id', $user->id)->delete();
            $user->deviceTokens()->delete();
            $user->prospects()->withTrashed()->get()->each->forceDelete();
            $user->aiConversations()->delete();
            Message::where('user_id', $user->id)->delete();
            $user->forceFill([
                'name' => 'Compte supprimé',
                'email' => "deleted-{$user->id}@codyng.invalid",
                'phone' => null,
                'is_active' => false,
            ])->save();
            $user->delete();
        });
    }
}
