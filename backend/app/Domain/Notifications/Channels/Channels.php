<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

/**
 * The channels there are, written down once.
 *
 * The rule a person saves and the resolver that reads it back both take the list from here, so a
 * channel cannot be accepted by one and dropped by the other. `NotificationChannelVocabularyTest`
 * fails when a second list appears.
 */
final class Channels
{
    public const IN_APP = 'in_app';

    public const PUSH = 'push';

    public const EMAIL = 'email';

    public const WHATSAPP = 'whatsapp';

    /** @var list<string> */
    public const ALL = [self::IN_APP, self::PUSH, self::EMAIL, self::WHATSAPP];

    /**
     * What a person gets who has never said.
     *
     * @var list<string>
     */
    public const DEFAULTS = [self::IN_APP, self::PUSH];

    /** @return array{en: string, ar: string} */
    public static function label(string $channel): array
    {
        return match ($channel) {
            self::IN_APP => ['en' => 'In the app', 'ar' => 'داخل التطبيق'],
            self::PUSH => ['en' => 'Push to the phone', 'ar' => 'إشعار على الهاتف'],
            self::EMAIL => ['en' => 'E-mail', 'ar' => 'البريد الإلكتروني'],
            self::WHATSAPP => ['en' => 'WhatsApp', 'ar' => 'واتساب'],
            default => ['en' => $channel, 'ar' => $channel],
        };
    }
}
