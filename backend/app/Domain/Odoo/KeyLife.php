<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * When the key of an account ends, and what to ask for when one is installed, by the release of Odoo.
 *
 * Read in the source Odoo publishes (res_users.py and base_groups.xml of 14.0 to 20.0 and saas-20.1). Up to
 * 17.0 a key has no end. From 18.0 on an ordinary user has to give it one, at most as far ahead as their
 * group allows, which is 90 days unless an administrator of Odoo has changed it. An administrator may give
 * a later day or none, and a key made before an upgrade to 18.0 goes on having none. So the release says
 * what to ask for, and only whoever has the key in front of them knows the answer.
 *
 * Everybody who wants to know when a key ends asks here. A day recorded for a release whose keys have no
 * end was invented for a form that insisted on one, and holds nothing up.
 */
final class KeyLife
{
    public const ON_A_DAY = 'on_a_day';

    public const NEVER = 'never';

    /** Nobody has said, which is neither a day nor none. */
    public const NOT_RECORDED = 'not_recorded';

    /** Between these two lie releases of the online edition that nobody has read. */
    private const LAST_WITHOUT_END = 17.0;

    private const FIRST_WITH_END = 18.0;

    /**
     * Where a user makes a key: the first release that has it there, the page, the button, and the button or
     * the box for a key that only reads. In Arabic as Odoo's own translation has it, and in English where it
     * has none.
     *
     * @var list<array{since: float, page: array{en: string, ar: string}, button: array{en: string, ar: string}, reads: string|null, how: string|null}>
     */
    private const MADE = [
        ['since' => 20.1, 'page' => ['en' => 'Security', 'ar' => 'الأمن'], 'button' => ['en' => 'Create API Key', 'ar' => 'Create API Key'], 'reads' => 'Readonly', 'how' => 'ticked'],
        ['since' => 20.0, 'page' => ['en' => 'Security', 'ar' => 'الأمن'], 'button' => ['en' => 'Create API Key', 'ar' => 'Create API Key'], 'reads' => 'Create Read-only API Key', 'how' => 'pressed'],
        ['since' => 19.0, 'page' => ['en' => 'Security', 'ar' => 'الأمن'], 'button' => ['en' => 'Add API Key', 'ar' => 'إضافة مفتاح الواجهة البرمجية'], 'reads' => null, 'how' => null],
        ['since' => 14.0, 'page' => ['en' => 'Account Security', 'ar' => 'أمن الحساب'], 'button' => ['en' => 'New API Key', 'ar' => 'مفتاح API جديد'], 'reads' => null, 'how' => null],
    ];

    /** Null where the account has no key. */
    public static function state(OdooConnection $connection): ?string
    {
        return match (true) {
            ! $connection->hasApiKey() => null,
            self::keysEnd($connection) === false, $connection->api_key_without_end => self::NEVER,
            $connection->api_key_expires_at !== null => self::ON_A_DAY,
            default => self::NOT_RECORDED,
        };
    }

    public static function endsAt(OdooConnection $connection): ?CarbonImmutable
    {
        return self::state($connection) === self::ON_A_DAY ? CarbonImmutable::instance($connection->api_key_expires_at) : null;
    }

    public static function daysLeft(OdooConnection $connection): ?int
    {
        $end = self::endsAt($connection);

        return $end === null ? null : (int) CarbonImmutable::now()->startOfDay()->diffInDays($end->startOfDay(), false);
    }

    /** Odoo gives a key the beginning of the day it shows, so on that day it is refused already. */
    public static function isOver(OdooConnection $connection): bool
    {
        return self::endsAt($connection)?->isPast() ?? false;
    }

    /**
     * Whether the keys of this account's Odoo have an end. Null where its version is not known, or is one of
     * those nobody has read. What the server says of itself comes before what somebody typed.
     */
    public static function keysEnd(OdooConnection $connection): ?bool
    {
        $series = self::seriesOf($connection);

        return match (true) {
            $series === null => null,
            (float) $series <= self::LAST_WITHOUT_END => false,
            (float) $series >= self::FIRST_WITH_END => true,
            default => null,
        };
    }

    /**
     * What stands against recording this end for this account's key, or null.
     *
     * @param  ?CarbonImmutable  $on  the day given
     * @param  bool  $never  somebody says that Odoo shows none
     * @param  bool  $shownByOdoo  somebody says that Odoo does show this day, however far ahead it is
     * @param  ?string  $locale  the language to say it in, where that is not the reader's own
     */
    public static function objection(OdooConnection $connection, ?CarbonImmutable $on, bool $never, bool $shownByOdoo, ?string $locale = null): ?string
    {
        $say = static fn (string $key, array $with = []): string => (string) __('odoo.key.'.$key, $with, $locale);
        $days = self::usualDays();

        return match (true) {
            self::keysEnd($connection) === false => $on === null ? null : $say(
                $connection->server_series === null ? 'has_no_end_by_the_version_entered' : 'has_no_end_by_its_server',
                ['series' => (string) self::seriesOf($connection)],
            ),
            ($on !== null) === $never => $say('one_of_the_two'),
            // One day more: Odoo counts from its own day, and that may be tomorrow's here.
            $on !== null && ! $shownByOdoo && $on->greaterThan(CarbonImmutable::now()->addDays($days + 1)) => $say('further_ahead_than_usual', ['days' => $days]),
            default => null,
        };
    }

    /**
     * What a form asks for, and the words of this release for it.
     *
     * @return array{have_an_end: bool|null, usual_days: int, says: array{en: string, ar: string}, made: array{en: string, ar: string}|null}
     */
    public static function asks(OdooConnection $connection): array
    {
        $end = self::keysEnd($connection);
        $series = self::seriesOf($connection);
        $says = match ($end) {
            true => 'has_an_end',
            false => 'has_no_end',
            null => 'depends_on_the_version',
        };

        return [
            'have_an_end' => $end,
            'usual_days' => self::usualDays(),
            'says' => self::inBoth($says, static fn (): array => ['series' => (string) $series, 'days' => self::usualDays()]),
            'made' => self::whereItIsMade($series),
        ];
    }

    /** How far ahead the end of an ordinary user's key lies at most, where nobody has changed that in Odoo. */
    public static function usualDays(): int
    {
        return (int) config('odoo.key_max_lifetime_days', 90);
    }

    private static function seriesOf(OdooConnection $connection): ?string
    {
        return $connection->server_series ?? $connection->configured_series;
    }

    /** @return array{en: string, ar: string}|null */
    private static function whereItIsMade(?string $series): ?array
    {
        if ($series === null) {
            return null;
        }

        foreach (self::MADE as $there) {
            if ((float) $series >= $there['since']) {
                return self::inBoth(
                    $there['how'] === null ? 'made' : 'made_reading_'.$there['how'],
                    static fn (string $locale): array => ['page' => $there['page'][$locale], 'button' => $there['button'][$locale], 'reads' => (string) $there['reads']],
                );
            }
        }

        return null;
    }

    /**
     * @param  \Closure(string): array<string, mixed>  $with
     * @return array{en: string, ar: string}
     */
    private static function inBoth(string $key, \Closure $with): array
    {
        return ['en' => (string) trans('odoo.key.'.$key, $with('en'), 'en'), 'ar' => (string) trans('odoo.key.'.$key, $with('ar'), 'ar')];
    }
}
