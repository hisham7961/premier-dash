<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Log;

/**
 * Writes what would have been sent to the log, for development.
 *
 * The device token is never logged in full — only its platform and the last six characters,
 * enough to tell two devices apart in a log and not enough to send to one.
 */
final class LogPushTransport implements PushTransport
{
    public function send(DeviceToken $device, PushMessage $message): PushResult
    {
        Log::info('push.would_send', [
            'device' => $device->platform.':…'.substr((string) $device->token_hash, -6),
            'title' => $message->title,
            'body' => $message->body,
            'data' => $message->data,
        ]);

        return PushResult::sent('Logged rather than sent (log transport).');
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'log';
    }
}
