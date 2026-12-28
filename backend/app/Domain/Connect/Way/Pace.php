<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * How fast one account may be asked. Every worker takes its turn from the same place, so ten of them together are no
 * faster than one. Kept by the number of the account and holds nothing but moments and counts.
 */
final class Pace
{
    /** Longer than this nobody waits: the work goes back and comes again. */
    private const MOST_WAIT_MS = 5_000;

    /**
     * @param  array<string, mixed>  $limits
     *
     * @throws Refused
     */
    public function take(int $account, array $limits): void
    {
        $now = self::now();
        $until = (int) Cache::get("connect:until:{$account}", 0);

        if ($until - $now > self::MOST_WAIT_MS) {
            throw new Refused(Refused::TOO_FAST, 'waits_for_the_provider', againAfter: intdiv($until - $now, 1_000) + 1);
        }

        try {
            $at = Cache::lock("connect:turn:{$account}", 5)->block(3, function () use ($account, $limits, $now, $until): int {
                $at = max($now, $until, (int) Cache::get("connect:next:{$account}", 0));

                // A turn that nobody waits for is not taken, or those who come back would push it further and further away.
                if ($at - $now > self::MOST_WAIT_MS) {
                    throw new Refused(Refused::TOO_FAST, 'too_many_at_once', againAfter: intdiv($at - $now, 1_000) + 1);
                }

                self::countTheDay($account, $limits['a_day'] ?? null);
                Cache::put("connect:next:{$account}", $at + (int) ($limits['every_ms'] ?? 0), 120);

                return $at;
            });
        } catch (LockTimeoutException) {
            throw new Refused(Refused::TOO_FAST, 'too_many_at_once', againAfter: 10);
        }

        if ($at > $now) {
            Sleep::usleep(($at - $now) * 1_000);
        }
    }

    /** One more of what a day allows, counted only where the question goes out. Under the lock of the turn. */
    private static function countTheDay(int $account, ?int $aDay): void
    {
        if ($aDay === null) {
            return;
        }

        $day = self::day($account);
        $asked = (int) Cache::get($day, 0);

        if ($asked >= $aDay) {
            throw new Refused(Refused::TOO_FAST, 'day_used_up', againAfter: (int) now('UTC')->diffInSeconds(now('UTC')->endOfDay(), true) + 1);
        }

        Cache::put($day, $asked + 1, 172_800);
    }

    /** How many questions of an account with a limit by the day were asked today. */
    public static function usedToday(int $account): int
    {
        return (int) Cache::get(self::day($account), 0);
    }

    private static function day(int $account): string
    {
        return 'connect:day:'.$account.':'.now('UTC')->format('Y-m-d');
    }

    /** The provider said when to come again. */
    public function hold(int $account, int $seconds): void
    {
        Cache::put("connect:until:{$account}", self::now() + $seconds * 1_000, $seconds + 1);
    }

    /**
     * What the provider says is left. Where nothing is, the next question waits before it is asked and not after it was refused.
     *
     * @param  array<string, mixed>  $limits
     */
    public function hear(int $account, array $limits, Raw $raw): void
    {
        $left = $limits['left'] ?? null;
        $said = is_array($left) ? $raw->header($left['header']) : null;

        if (! is_array($left) || $said === null) {
            return;
        }

        $isOut = $left['as'] === 'left'
            ? preg_match('/^\d+/', $said, $met) === 1 && (int) $met[0] < 1
            : preg_match('~^(\d+)\s*/\s*(\d+)$~D', trim($said), $met) === 1 && (int) $met[1] >= (int) $met[2] - 1;

        if (! $isOut) {
            return;
        }

        $resets = $raw->header($left['resets'] ?? null);
        $seconds = $resets !== null && preg_match('/^\d{1,10}/', $resets, $met) === 1 ? ((int) $met[0]) - (($left['resets_as'] ?? 'seconds') === 'unix' ? now()->getTimestamp() : 0) : 2;

        if ($seconds > 0) {
            $this->hold($account, min($seconds, Judged::LONGEST_WAIT));
        }
    }

    private static function now(): int
    {
        return (int) now()->getTimestampMs();
    }
}
