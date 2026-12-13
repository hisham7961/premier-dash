<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Models\DeviceToken;

interface PushTransport
{
    /**
     * Deliver one message to one device.
     *
     * Implementations never throw for an ordinary delivery failure: a push that did not
     * arrive is a recorded outcome, not an exception. They throw only when asked to do
     * something impossible, such as signing with a malformed service account.
     */
    public function send(DeviceToken $device, PushMessage $message): PushResult;

    /** Whether this transport can actually reach a device right now. */
    public function isConfigured(): bool;

    /** For the admin screen and the logs. */
    public function name(): string;
}
