<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Models\Notification;
use App\Models\User;

/**
 * Named, and not available.
 *
 * Sending through WhatsApp needs a business account and message templates its operator has
 * approved, and this installation has neither. The channel is listed so that the settings can say
 * so in a sentence, and there is no switch here that would turn it on: a switch with no transport
 * behind it is how a channel comes to be chosen and never heard from.
 */
final class WhatsAppChannel implements Channel
{
    public function key(): string
    {
        return Channels::WHATSAPP;
    }

    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function unavailableBecause(): ?array
    {
        return [
            'en' => 'WhatsApp needs a business account and approved message templates, and none is connected.',
            'ar' => 'يحتاج واتساب إلى حساب أعمال ونماذج رسائل معتمدة، ولا يوجد حساب موصول.',
        ];
    }

    public function hasAnAddressFor(Notification $notification, User $recipient): bool
    {
        return false;
    }

    public function send(Notification $notification, User $recipient): array
    {
        return [DeliveryAttempt::notConfigured()];
    }
}
