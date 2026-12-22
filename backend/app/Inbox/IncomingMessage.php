<?php

namespace App\Inbox;

use Carbon\CarbonInterface;

/** Message reçu, dans un format commun à tous les canaux. */
final class IncomingMessage
{
    public function __construct(
        public readonly string $contactId,
        public readonly string $messageId,
        public readonly string $text,
        public readonly ?string $contactName = null,
        public readonly ?string $contactPhone = null,
        public readonly ?string $contactHandle = null,
        public readonly ?string $altContactId = null,
        public readonly ?string $subject = null,
        public readonly ?CarbonInterface $sentAt = null,
    ) {}
}
