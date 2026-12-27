<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Technology\ServiceLevel;
use Carbon\CarbonImmutable;

/** What a service did against what somebody promised of it, over the days it was watched. */
final readonly class HowItHeld
{
    /** @param  int  $excused  seconds of these days the promise leaves out */
    private function __construct(public ServiceLevel $level, public int $excused) {}

    /**
     * @param  CarbonImmutable  $from  where the first of the days begins by the clock of the company
     * @param  CarbonImmutable  $to  where the last of them ends
     * @param  string  $zone  of the company, by whose clock the hours of a week are meant
     */
    public static function of(int $company, Promised $one, WatchedService $service, CarbonImmutable $from, CarbonImmutable $to, string $zone): self
    {
        $spans = [...$one->excused, ...self::everyWeek($one->windows, $from->setTimezone($zone), $to)];
        $excused = array_sum(array_map(static fn (Span $span): int => self::overlap($span->from, $span->to, $from, $to), $spans));

        return new self(ServiceLevel::of($service->whole, $service->watched, $service->down, $one->percent, $excused, $spans === [] ? 0 : min($service->down, self::downExcused($company, $one, $spans, $from, $to))), $excused);
    }

    /**
     * @param  list<array{day: int, from: string, to: string}>  $windows
     * @return list<Span>
     */
    private static function everyWeek(array $windows, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $spans = [];

        for ($day = $from->startOfDay(); $windows !== [] && $day->lessThan($to); $day = $day->addDay()) {
            foreach ($windows as $one) {
                if ($day->dayOfWeek === $one['day']) {
                    $spans[] = new Span($day->setTimeFromTimeString($one['from']), $day->setTimeFromTimeString($one['to']));
                }
            }
        }

        return $spans;
    }

    /**
     * Of what was told to be down, the seconds that lie in announced maintenance.
     *
     * @param  list<Span>  $spans
     */
    private static function downExcused(int $company, Promised $one, array $spans, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $sum = 0;

        foreach (Troubles::of($company, $from, $to, ['outage']) as $its) {
            if ((int) $its->connect_source_id === $one->source && $its->service_key === $one->service) {
                foreach ($spans as $span) {
                    $sum += self::overlap($span->from, $span->to, CarbonImmutable::parse($its->opened_at)->max($from), $its->closed_at === null ? $to : CarbonImmutable::parse($its->closed_at)->min($to));
                }
            }
        }

        return $sum;
    }

    private static function overlap(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $first, CarbonImmutable $last): int
    {
        return max(0, (int) $from->max($first)->diffInSeconds($to->min($last), false));
    }
}
