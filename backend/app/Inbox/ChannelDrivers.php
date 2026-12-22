<?php

namespace App\Inbox;

use App\Enums\InboxChannelType;
use App\Inbox\Drivers\ChannelDriver;
use App\Inbox\Drivers\EmailDriver;
use App\Inbox\Drivers\TelegramDriver;
use App\Inbox\Drivers\WhatsAppDriver;

class ChannelDrivers
{
    public function for(InboxChannelType $type): ChannelDriver
    {
        return app(match ($type) {
            InboxChannelType::Telegram => TelegramDriver::class,
            InboxChannelType::Whatsapp => WhatsAppDriver::class,
            InboxChannelType::Email => EmailDriver::class,
        });
    }
}
