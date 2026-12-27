<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\RemembersWhatItRestsOn;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\ToldSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\Voice;
use Illuminate\Support\Facades\DB;

/** Whom a figure rested on and how far the records went, in a shape that can be kept and compared later. */
final readonly class WhoWasBelieved implements RemembersWhatItRestsOn
{
    public function __construct(private SaysWhoSpeaks $speaks) {}

    public function of(int $company, string $figure, string $from, string $to): array
    {
        return ['spoke' => $this->spoke($company, $figure, $from, $to), 'seen_to' => $this->seenTo($company, $figure)];
    }

    /** @return list<array{dataset: string, source: int, from: ?string, to: ?string, version: ?int}> */
    public function spoke(int $company, string $figure, string $from, string $to): array
    {
        $found = [];

        foreach (self::sourcesOf($figure) as $told) {
            foreach ($this->speaks->of([$company], $told->fact, $told->dataset) as $voice) {
                if ($voice->isWithin($from, $to)) {
                    $found[] = ['dataset' => $told->dataset, ...self::plain($voice)];
                }
            }
        }

        return array_values(array_unique($found, SORT_REGULAR));
    }

    /** @return array<string, int> by dataset, the last record there was */
    private function seenTo(int $company, string $figure): array
    {
        $found = [];

        foreach (self::sourcesOf($figure) as $told) {
            $found[$told->dataset] = (int) DB::table('fabric_records')->where('legal_entity_id', $company)->where('dataset', $told->dataset)->max('id');
        }

        return $found;
    }

    /** @return list<ToldSource> */
    private static function sourcesOf(string $figure): array
    {
        $metric = MetricRegistry::all()[$figure] ?? null;
        $all = $metric === null ? [] : array_map(static fn (string $one): string => MetricRegistry::get($one)->source, $metric->isDerived() ? $metric->componentIds() : [$figure]);

        return array_values(array_filter(array_map(ToldSources::find(...), array_values(array_unique($all)))));
    }

    /** @return array{source: int, from: ?string, to: ?string, version: ?int} */
    private static function plain(Voice $one): array
    {
        return ['source' => $one->source, 'from' => $one->from, 'to' => $one->to, 'version' => $one->version];
    }
}
