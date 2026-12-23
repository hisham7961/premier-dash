<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Models\AppSetting;

/**
 * How long each part of a recovery lasts, and how often one may be opened.
 *
 * The owner may make people wait longer before a link works. Nothing makes them wait less than what is
 * written here: the wait is the time in which the person whose account it is can say that they never
 * asked for it. A stored number below the least is read as the least.
 */
final readonly class RecoveryTerms
{
    public const KEY = 'security.account_recovery';

    /** From opening until the link works. */
    public const LEAST_WAIT = 30;

    /** The same, where a second person had to agree. */
    public const LEAST_WAIT_PRIVILEGED = 120;

    public const LONGEST_WAIT = 4320;

    /** A link, from the moment it works. */
    public const LINK_MINUTES = 60;

    /** Setting up the new second factor, once the link was used. */
    public const SESSION_MINUTES = 20;

    /** Wrong passwords or told numbers on one link, or wrong codes in one session. */
    public const WRONG_AT_MOST = 5;

    public const LINKS_AT_MOST = 5;

    /** From the moment its link works until a recovery nobody finished is over. */
    public const STANDS_HOURS = 24;

    /** How long the second person has to answer. The account is shut meanwhile, so it is not long. */
    public const SECOND_PERSON_HOURS = 24;

    public const OPENED_PER_PERSON = 3;

    public const PER_PERSON_DAYS = 7;

    public const OPENED_PER_ADMINISTRATOR = 10;

    public const PER_ADMINISTRATOR_HOURS = 24;

    /** After a recovery the person stopped, the next one needs somebody else to agree for this long. */
    public const CONTESTED_DAYS = 30;

    /** The same, after somebody else gave the person a password or another name to sign in with. */
    public const CHANGED_DAYS = 14;

    private function __construct(
        public int $wait,
        public int $waitPrivileged,
    ) {}

    public static function current(): self
    {
        $stored = AppSetting::get(self::KEY);

        return self::of(is_array($stored) ? $stored : []);
    }

    /** @param  array<string, mixed>  $asked */
    public static function of(array $asked): self
    {
        $minutes = static fn (string $key, int $least): int => min(self::LONGEST_WAIT, max($least, is_numeric($asked[$key] ?? null) ? (int) $asked[$key] : $least));
        $wait = $minutes('wait_minutes', self::LEAST_WAIT);

        // Two people agreeing is never the quicker way in.
        return new self($wait, max($wait, $minutes('wait_minutes_privileged', self::LEAST_WAIT_PRIVILEGED)));
    }

    public function save(int $userId): void
    {
        AppSetting::set(self::KEY, $this->toArray(), group: 'security', userId: $userId);
    }

    /** @return array{wait_minutes: int, wait_minutes_privileged: int} */
    public function toArray(): array
    {
        return ['wait_minutes' => $this->wait, 'wait_minutes_privileged' => $this->waitPrivileged];
    }
}
