<?php

namespace App\Ai\Customer\Tools;

use App\Models\InboxConversation;
use App\Services\PhoneNormalizer;

/** Nom et téléphone du client, exigés pour une commande ou un rendez-vous. */
trait ValidatesContact
{
    protected function contactProperties(): array
    {
        return [
            'customer_name' => ['type' => 'string', 'description' => 'Nom et prénom donnés par le client'],
            'customer_phone' => ['type' => 'string', 'description' => 'Téléphone du client. Facultatif s\'il est déjà connu.'],
        ];
    }

    protected function contactRules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'min:2', 'max:160'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    protected function phone(InboxConversation $conversation, array $input): string
    {
        $phone = app(PhoneNormalizer::class)->normalize(($input['customer_phone'] ?? null) ?: $conversation->contact_phone);
        if (! $phone || ! preg_match('/^\+\d{8,15}$/', $phone)) {
            $this->fail('Numéro de téléphone manquant ou incomplet : demande-le au client.');
        }

        return $phone;
    }
}
