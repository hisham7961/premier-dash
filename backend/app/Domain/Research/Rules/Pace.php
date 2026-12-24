<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

use App\Domain\Research\Allowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\ResearchVisit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Sleep;

/**
 * How often one site is asked, and when it is left alone.
 *
 * Between two requests lies the longest of three waits: ours, the one a person set for the host, and the
 * one its robots file asks for. After an error the wait doubles; after several in a row the host rests, and
 * the first request after the rest is a trial. The turn is taken in the database, so two workers do not
 * have one each.
 */
final class Pace
{
    private const LONGEST_REST_HOURS = 24;

    /**
     * Takes the next turn at a host, waiting a little for it where it is near.
     *
     * @return array{string, string}|null state and reason where there is none
     */
    public function turnAt(ResearchHost $host, ?int $robotsSeconds, Allowance $allowance): ?array
    {
        $host->refresh();

        if ($host->rests_until?->isFuture() === true) {
            return [PageRead::PAUSED, Why::HOST_RESTS];
        }

        $aDay = $host->pages_a_day ?? (int) config('premier.research.pages_a_day');

        if (ResearchVisit::query()->where('research_host_id', $host->id)->where('what', '!=', ResearchVisit::ROBOTS)
            ->where('at', '>=', now()->startOfDay())->where('status', '>', 0)->count() >= $aDay) {
            return [PageRead::OVER_BUDGET, Why::HOST_DAY];
        }

        $every = max((int) config('premier.research.seconds_between'), (int) $host->seconds_between, (int) $robotsSeconds);
        $patience = CarbonImmutable::now()->addSeconds(max(0, (int) config('premier.research.longest_wait')));

        while (! $this->took($host, $every)) {
            $next = $host->refresh()->next_at ?? CarbonImmutable::now();
            $wait = max(1, (int) ceil(CarbonImmutable::now()->diffInSeconds($next)));

            if ($next->isAfter($patience)) {
                return [PageRead::PAUSED, Why::HOST_WAITS];
            }

            if (! $allowance->take(Allowance::SECONDS, $wait)) {
                return [PageRead::OVER_BUDGET, (string) $allowance->why()];
            }

            Sleep::for($wait)->seconds();
        }

        return null;
    }

    public function wentWell(ResearchHost $host): void
    {
        ResearchHost::query()->whereKey($host->id)->update(['failures' => 0, 'rests_until' => null, 'last_success_at' => now()]);
    }

    /** @param  int|null  $asked  seconds the site itself asked us to stay away */
    public function wentWrong(ResearchHost $host, string $why, ?int $asked = null): void
    {
        $failures = min(1_000, $host->refresh()->failures + 1);
        $enough = max(1, (int) config('premier.research.breaker_failures'));
        $rests = $failures < $enough ? null
            : min(self::LONGEST_REST_HOURS * 60, (int) config('premier.research.breaker_minutes') * 2 ** min(10, $failures - $enough));
        $wait = max(min(900, 30 * 2 ** min(5, $failures - 1)), min(self::LONGEST_REST_HOURS * 3_600, (int) $asked));

        ResearchHost::query()->whereKey($host->id)->update([
            'failures' => $failures, 'last_error_at' => now(), 'last_error' => $why,
            'next_at' => now()->addSeconds($wait),
            'rests_until' => $rests === null ? null : now()->addMinutes($rests),
        ]);
    }

    private function took(ResearchHost $host, int $every): bool
    {
        return ResearchHost::query()->whereKey($host->id)
            ->where(static fn ($query) => $query->whereNull('next_at')->orWhere('next_at', '<=', now()))
            ->update(['next_at' => now()->addSeconds($every)]) === 1;
    }
}
