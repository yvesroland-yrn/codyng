<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Types de messages commerciaux.
 */
enum MessageType: string implements HasLabel
{
    case FirstContact = 'first_contact';
    case ProductPresentation = 'product_presentation';
    case CommercialOffer = 'commercial_offer';
    case FollowUpAfterContact = 'follow_up_after_contact';
    case FollowUpNoReply = 'follow_up_no_reply';
    case ThankYou = 'thank_you';
    case Loyalty = 'loyalty';
    case ReferralRequest = 'referral_request';
    case PresentationInvite = 'presentation_invite';

    /** Libellé français affiché dans l'application. */
    public function label(): string
    {
        return match ($this) {
            self::FirstContact => 'Premier contact',
            self::ProductPresentation => "Présentation d'un produit",
            self::CommercialOffer => 'Proposition commerciale',
            self::FollowUpAfterContact => 'Relance après premier contact',
            self::FollowUpNoReply => 'Relance après absence de réponse',
            self::ThankYou => 'Remerciement après achat',
            self::Loyalty => 'Fidélisation',
            self::ReferralRequest => 'Demande de recommandation',
            self::PresentationInvite => 'Invitation à une présentation',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Libellé utilisé par l'administration web (Filament). */
    public function getLabel(): string
    {
        return $this->label();
    }
}
