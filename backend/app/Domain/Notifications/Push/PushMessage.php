<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Domain\Notifications\NotificationTypes;
use App\Models\Notification;

/**
 * What actually leaves the server for a phone.
 *
 * Deliberately thin. A push goes to a device's operating system, through a third party, and
 * sits in a notification shade that anyone holding the phone can read — so it carries a
 * headline chosen per *type*, never per notification, and an identifier. The figures stay
 * behind the lock screen in the app. The `data` payload is what the app uses to open the
 * right screen, nothing more.
 */
final readonly class PushMessage
{
    /**
     * @param  array<string, string>  $data
     */
    private function __construct(
        public string $title,
        public string $body,
        public array $data,
        public ?string $collapseKey = null,
    ) {}

    public static function from(Notification $notification, string $locale = 'ar'): self
    {
        // The row's own `title` and `body` are never read here, and that is the whole
        // substance of this class. They are written for a screen that has already asked who
        // is looking — "KWD 40,000.000 from Ministry of Health" — and a push has not. An
        // earlier version passed them straight through, so every amount, payer and product
        // name was displayed on a lock screen and handed to Google and Apple on the way.
        $text = NotificationTypes::pushTextFor((string) $notification->type, $locale);

        return new self(
            title: $text['title'],
            body: $text['body'],
            // Strings only: the push services reject nested structures in a data payload,
            // and the figures themselves belong in the app, not in the shade.
            data: array_filter([
                'notification_id' => (string) $notification->id,
                'type' => (string) $notification->type,
                'severity' => (string) $notification->severity,
                'deep_link' => (string) ($notification->deep_link ?? ''),
                'company_id' => $notification->company_id !== null ? (string) $notification->company_id : '',
            ], static fn (string $value): bool => $value !== ''),
            // One alert replacing the last of its kind on the device, rather than a stack
            // of eleven low-stock notices.
            collapseKey: (string) $notification->type,
        );
    }
}
