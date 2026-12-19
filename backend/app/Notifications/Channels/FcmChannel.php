<?php

namespace App\Notifications\Channels;

use App\Models\DeviceToken;
use App\Services\Push\FcmClient;
use Illuminate\Notifications\Notification;

/**
 * Canal de notification push : envoie à chaque appareil enregistré de
 * l'utilisateur et supprime les jetons que Firebase déclare invalides.
 */
class FcmChannel
{
    public function __construct(private readonly FcmClient $client) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $this->client->isConfigured() || ! method_exists($notification, 'toFcm')) {
            return;
        }
        $tokens = (array) $notifiable->routeNotificationFor('fcm', $notification);
        if ($tokens === []) {
            return;
        }
        ['title' => $title, 'body' => $body, 'data' => $data] = $notification->toFcm($notifiable);

        foreach ($tokens as $token) {
            $status = $this->client->send($token, $title, $body, $data);
            if ($status === FcmClient::INVALID_TOKEN) {
                DeviceToken::where('token', $token)->delete();
            } elseif ($status === FcmClient::SENT) {
                DeviceToken::where('token', $token)->update(['last_used_at' => now()]);
            }
        }
    }
}
