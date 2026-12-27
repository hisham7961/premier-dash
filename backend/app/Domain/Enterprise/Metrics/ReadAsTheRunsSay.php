<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\ReadAsFarAsItTells;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How far a source was read, as its readings say it. So a day without sales is told from a day nobody read, and a shop
 * that was read whole and sold nothing sold nothing.
 *
 * What is brought in by other ways than a reading is told by what arrived. A first reading that never came to its end
 * covers nothing yet: half of a past is not a figure of it, and beside others it is named as what is missing.
 */
final readonly class ReadAsTheRunsSay implements SaysHowFarItIsRead
{
    /** Before anything a source could hand out: it was read from its beginning. */
    private const string FROM_THE_BEGINNING = '1970-01-01';

    public function __construct(private TellsHowFarASourceGoes $runs, private ReadAsFarAsItTells $arrived) {}

    public function of(array $companies, string $dataset): array
    {
        sort($companies);

        return ReadOnce::of('how far the runs read '.$dataset.' of '.implode(',', $companies), function () use ($companies, $dataset): array {
            $found = [];

            foreach ($this->arrived->of($companies, $dataset) as $one) {
                $found[$one->source] = $one;
            }

            $said = array_filter($this->runs->among($companies, $dataset), static fn (Covered $one): bool => $one->state !== Covered::NOT_READ);
            $sources = $said === [] ? [] : ReadOnce::of('names of the sources of '.implode(',', $companies), static fn () => DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->get(['id', 'legal_entity_id', 'name'])->keyBy('id'));

            foreach ($said as $one) {
                $days = self::days($one);
                unset($found[$one->source]);

                if (isset($sources[$one->source])) {
                    $source = $sources[$one->source];
                    $its = [(int) $source->legal_entity_id, $one->source, (string) $source->name];
                    $found[$one->source] = $days === null ? Reach::nothingYet(...$its) : new Reach(...$its, ...$days);
                }
            }

            ksort($found);

            return array_values($found);
        });
    }

    public function ahead(array $companies, array $datasets): void
    {
        $this->arrived->ahead($companies, $datasets);
    }

    /**
     * The whole days without a hole up to the last that was read. What lies before a hole was read too, but a figure over
     * both sides of it would be short of what happened in between.
     *
     * @return array{0: string, 1: string, 2: string}|null the third is the day it was last read whole on, be it in the middle of it
     */
    private static function days(Covered $covered): ?array
    {
        if ($covered->to === null) {
            return null;
        }

        $from = $covered->from;

        foreach ($covered->holes as $hole) {
            $from = $from === null || $hole['to']->greaterThan($from) ? $hole['to'] : $from;
        }

        $zone = BusinessTime::zone();
        $first = $from?->setTimezone($zone);
        // A day that was read from its middle on is not a whole day, and neither is one that was read up to its middle.
        $first = $first === null || $first->equalTo($first->startOfDay()) ? $first : $first->addDay();
        $last = $covered->to->setTimezone($zone);
        $last = $last->isSameDay(CarbonImmutable::now($zone)) || $last->greaterThanOrEqualTo($last->endOfDay()->startOfSecond()) ? $last : $last->subDay();
        $days = [$first?->toDateString() ?? self::FROM_THE_BEGINNING, $last->toDateString(), $covered->to->setTimezone($zone)->toDateString()];

        return $days[0] <= $days[1] ? $days : null;
    }
}
