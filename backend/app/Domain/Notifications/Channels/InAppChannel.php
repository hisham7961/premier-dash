<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Models\Notification;
use App\Models\User;

/** The inbox. Writing the row is the delivery, so its own number is the receipt. */
final class InAppChannel implements Channel
{
    public function key(): string
    {
        return Channels::IN_APP;
    }

    public function name(): string
    {
        return 'inbox';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function unavailableBecause(): ?array
    {
        return null;
    }

    public function hasAnAddressFor(Notification $notification, User $recipient): bool
    {
        return true;
    }

    public function send(Notification $notification, User $recipient): array
    {
        return [DeliveryAttempt::accepted('notification:'.$notification->id)];
    }
}
