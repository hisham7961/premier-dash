<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Models\WorkforceEvent;

/** The words beside the picture, in both languages: colour and posture never stand alone. */
final class PictureWords
{
    public const WORDS = 'workforce_office';

    /** @var array<string, array<string, string>> sentences without a figure in them: three hundred who sit at their desks are told by the same few */
    private static array $said = [];

    /**
     * @param  array<string, int|string>  $with
     * @return array{en: string, ar: string}
     */
    public static function say(string $key, array $with = []): array
    {
        $say = static fn (): array => ['en' => (string) __(self::WORDS.'.'.$key, $with, 'en'), 'ar' => (string) __(self::WORDS.'.'.$key, $with, 'ar')];

        return $with === [] ? self::$said[$key] ??= $say() : $say();
    }

    /** @return array{key: string, en: string, ar: string}|null */
    public static function why(?string $reason): ?array
    {
        if ($reason === null) {
            return null;
        }

        $said = static fn (string $locale): string => trans()->has(self::WORDS.'.why.'.$reason, $locale, false)
            ? (string) __(self::WORDS.'.why.'.$reason, locale: $locale)
            : (WhyItStands::said($reason, $locale) ?? (string) __('workforce_board.why.another', locale: $locale));

        return self::$said['why '.$reason] ??= ['key' => $reason, 'en' => $said('en'), 'ar' => $said('ar')];
    }

    /** @return array{en: string, ar: string} what happened, in a sentence without a name in it */
    public static function event(WorkforceEvent $one): array
    {
        $key = 'events.'.str_replace('.', '_', $one->type->value);
        $facts = $one->facts;

        if ($one->type === EventType::OrderStage && Stage::tryFrom((string) ($facts['to'] ?? '')) !== null) {
            return ['en' => self::stage($key, (string) $facts['to'], 'en'), 'ar' => self::stage($key, (string) $facts['to'], 'ar')];
        }

        return $one->type === EventType::RunStep && isset($facts['steps_done'], $facts['steps_known'])
            ? self::say($key.'_of', ['done' => (int) $facts['steps_done'], 'known' => (int) $facts['steps_known']])
            : self::say($key);
    }

    private static function stage(string $key, string $stage, string $locale): string
    {
        return (string) __(self::WORDS.'.'.$key, ['stage' => __('workforce_base.words.stage.'.$stage, locale: $locale)], $locale);
    }
}
