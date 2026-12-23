<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushTransport;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Every registered device a person has, through whichever push transport is installed.
 *
 * A token the push service calls dead is revoked rather than tried again. Retrying a token for an
 * app that has been uninstalled means sending to nothing until somebody notices.
 */
final class PushChannel implements Channel
{
    public function __construct(private readonly PushTransport $transport) {}

    public function key(): string
    {
        return Channels::PUSH;
    }

    public function name(): string
    {
        return $this->transport->name();
    }

    public function isConfigured(): bool
    {
        return $this->transport->isConfigured();
    }

    public function unavailableBecause(): ?array
    {
        return $this->isConfigured() ? null : [
            'en' => 'No push service is connected to this installation, so nothing can reach a phone that is not open on the app.',
            'ar' => 'لا توجد خدمة إشعارات موصولة بهذه النسخة، فلا يصل شيء إلى هاتف لا يفتح التطبيق.',
        ];
    }

    public function hasAnAddressFor(Notification $notification, User $recipient): bool
    {
        return self::devicesOf($notification, $recipient)->exists();
    }

    public function send(Notification $notification, User $recipient): array
    {
        if (! $this->isConfigured()) {
            return [DeliveryAttempt::notConfigured()];
        }

        $devices = self::devicesOf($notification, $recipient)->get();

        if ($devices->isEmpty()) {
            return [DeliveryAttempt::noAddress()];
        }

        $attempts = [];

        foreach ($devices as $device) {
            $result = $this->transport->send($device, PushMessage::from($notification, $this->localeFor($device)));

            if ($result->wasSent()) {
                $device->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
                $attempts[] = DeliveryAttempt::accepted($result->detail);

                continue;
            }

            if ($result->tokenIsDead) {
                $device->forceFill(['revoked_at' => CarbonImmutable::now()])->save();

                Log::info('push.token_revoked', [
                    'user_id' => $recipient->id,
                    'platform' => $device->platform,
                    'reason' => $result->detail,
                ]);

                $attempts[] = DeliveryAttempt::deadAddress($result->detail);

                continue;
            }

            $attempts[] = DeliveryAttempt::failed($result->detail, $result->retryable);
        }

        return $attempts;
    }

    /** @return Builder<DeviceToken> */
    private static function devicesOf(Notification $notification, User $recipient): Builder
    {
        $signedOutBy = self::recoveryIn($notification);

        return DeviceToken::query()
            ->where('user_id', $recipient->id)
            ->where(static fn (Builder $q): Builder => $q->whereNull('revoked_at')
                ->when($signedOutBy !== null, static fn (Builder $q): Builder => $q->orWhere('account_recovery_id', $signedOutBy)));
    }

    /**
     * The recovery a notice is about, whose opening signed the person's devices out.
     *
     * Those are the devices this person is known to have, and the news that somebody is being let into
     * their account is the one thing that still goes to them.
     */
    private static function recoveryIn(Notification $notification): ?int
    {
        $recovery = $notification->type === NotificationTypes::ACCOUNT_RECOVERY ? ($notification->data['recovery_id'] ?? null) : null;

        return is_int($recovery) ? $recovery : null;
    }

    /**
     * The language the push should speak: the device's own, falling back to the application
     * default. A notification in the wrong language is read as spam.
     */
    private function localeFor(DeviceToken $device): string
    {
        $locale = substr((string) ($device->locale ?? ''), 0, 2);

        return in_array($locale, (array) config('premier.supported_locales', ['ar', 'en']), true)
            ? $locale
            : (string) config('app.locale', 'ar');
    }
}
