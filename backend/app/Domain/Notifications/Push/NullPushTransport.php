<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Models\DeviceToken;

/**
 * The default: no push service is configured, so no push is sent.
 *
 * This is not a failure and is not reported as one. Until the owner creates a Firebase
 * project and installs its service account, the in-app notification is the whole delivery —
 * the app shows it on next open, and the record says plainly that no transport was available
 * rather than leaving a "sent" that never happened.
 */
final class NullPushTransport implements PushTransport
{
    public function send(DeviceToken $device, PushMessage $message): PushResult
    {
        return PushResult::notConfigured('No push transport is configured.');
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'null';
    }
}
