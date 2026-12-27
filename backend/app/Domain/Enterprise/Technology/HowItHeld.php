<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Technology\ServiceLevel;
use App\Domain\Intelligence\Technology\Spans;
use App\Models\FabricIncident;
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
        $leftOut = Spans::joined(array_map(static fn (Span $span): array => [$span->from, $span->to], [...$one->excused, ...self::everyWeek($one->windows, $from->setTimezone($zone), $to)]), $from, $to);
        $excused = Spans::seconds($leftOut);

        return new self(ServiceLevel::of($service->whole, $service->watched, $service->down, $one->percent, $excused, $leftOut === [] ? 0 : min($service->down, Spans::shared(self::outages($company, $one, $from, $to), $leftOut))), $excused);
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

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> when it was told to be down, each time once however many alarms told of it */
    private static function outages(int $company, Promised $one, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Spans::joined(Troubles::of($company, $from, $to, ['outage'])->filter(static fn (FabricIncident $its): bool => (int) $its->connect_source_id === $one->source && $its->service_key === $one->service)
            ->map(static fn (FabricIncident $its): array => [CarbonImmutable::parse($its->opened_at), $its->closed_at === null ? $to : CarbonImmutable::parse($its->closed_at)])->values()->all(), $from, $to);
    }
}
