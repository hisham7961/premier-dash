<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use App\Domain\Fabric\Contracts\SaysWhatIsClosed;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who speaks on which days as long as nobody decided. One that is believed sooner takes the word from the day it is known
 * from and told anything on, and leaves the days before to whoever told them. On the days of a period that was closed those
 * speak that were there when it was closed: whoever came later changes nothing of it, and is named as left out.
 */
final readonly class UsualOnes
{
    public function __construct(private SaysWhatIsClosed $closed) {}

    /**
     * @param  array<int, string>  $kinds  the kind of each source that tells of it, by its number
     * @param  array<int, string>  $read  the first day each of them is known from; one that is not named is known from ever
     * @param  array<int, string>  $ended  the day those ended here that did
     * @return list<array{source: int, from: ?string, to: ?string, later: list<int>}>
     */
    public function of(int $company, string $fact, string $dataset, array $kinds, array $read = [], array $ended = []): array
    {
        if ($kinds === []) {
            return [];
        }

        $ranks = array_unique(array_map(static fn (string $kind): int => Facts::rank($dataset, $kind), $kinds));
        $told = count($ranks) < 2 ? [] : self::toldSince($company, $fact);
        $began = count($ranks) < 2 ? [] : array_map(static fn (int $one): array => ['read' => $read[$one] ?? '', 'told' => $told[$one] ?? null], array_combine(array_keys($kinds), array_keys($kinds)));
        $found = [];

        foreach (WhichHolds::divided($this->asItWasClosed($company, $dataset, array_keys($kinds), $read)) as $part) {
            $its = $part['what'] === null ? $kinds : array_intersect_key($kinds, array_flip($part['what']));
            $later = array_values(array_diff(array_keys($kinds), array_keys($its)));

            foreach (Facts::usual($dataset, $its, $ended, $began) as [$source, $from, $to]) {
                [$from, $to] = [WhichHolds::later($from, $part['from']), WhichHolds::earlier($to, $part['to'])];

                if ($from === null || $to === null || $from <= $to) {
                    $found[] = ['source' => $source, 'from' => $from, 'to' => $to, 'later' => $later];
                }
            }
        }

        return $found;
    }

    /** @return array<int, string> the moment since which a source of this company can have told of it here, by its number */
    public static function since(int $company, string $dataset): array
    {
        return ReadOnce::of("since when who tells {$dataset} of {$company} is here", static fn (): array => DB::table('connect_sources as s')
            ->leftJoin('connect_streams as t', static fn ($on) => $on->on('t.connect_source_id', '=', 's.id')->on('t.legal_entity_id', '=', 's.legal_entity_id')->where('t.dataset', '=', $dataset))
            ->where('s.legal_entity_id', $company)
            ->selectRaw('s.id, greatest(coalesce((s.held_before->0->>0)::timestamptz, s.given_at, s.created_at), (select min(r.created_at) from (select created_at from connect_runs where connect_stream_id = t.id and legal_entity_id = s.legal_entity_id order by id limit 1) r), t.created_at) as since')
            ->pluck('since', 'id')->map(static fn (string $one): string => CarbonImmutable::parse($one)->utc()->format('Y-m-d H:i:s.u'))->all());
    }

    /**
     * The closed periods somebody has joined since, each with those that were there. One nobody was there for has nothing
     * that could be changed. Of two that hold the same day the one that was closed first is what stands.
     *
     * @param  list<int>  $sources
     * @param  array<int, string>  $read
     * @return list<array{from: string, to: string, what: non-empty-list<int>}>
     */
    private function asItWasClosed(int $company, string $dataset, array $sources, array $read): array
    {
        $periods = count($sources) < 2 ? [] : ReadOnce::of('what is closed of '.$company, fn (): array => $this->closed->among($company, '0001-01-01', null));

        if ($periods === []) {
            return [];
        }

        usort($periods, static fn (array $one, array $other): int => $other['at'] <=> $one['at']);
        [$since, $found] = [self::since($company, $dataset), []];

        foreach ($periods as $one) {
            $there = array_values(array_filter($sources, static fn (int $its): bool => ($since[$its] ?? '') <= $one['at'] && ($read[$its] ?? '') <= $one['to']));

            if ($there !== [] && count($there) < count($sources)) {
                $found[] = ['from' => $one['from'], 'to' => $one['to'], 'what' => $there];
            }
        }

        return $found;
    }

    /** @return array<int, string> the first day a source told anything of the fact, in whichever of its datasets; one that told nothing is not named */
    private static function toldSince(int $company, string $fact): array
    {
        return ReadOnce::of("the first day of {$fact} of {$company}", static function () use ($company, $fact): array {
            $days = [];

            foreach (Facts::datasetsOf($fact) as $dataset) {
                $rows = DB::table('connect_sources as s')->joinLateral(DB::table('fabric_'.$dataset.' as t')->selectRaw('min(t.on_day)::text as first_day')->whereColumn('t.connect_source_id', 's.id'), 'days')
                    ->where('s.legal_entity_id', $company)->whereNotNull('days.first_day')->pluck('days.first_day', 's.id')->all();

                foreach ($rows as $source => $day) {
                    $days[(int) $source] = min($days[(int) $source] ?? $day, $day);
                }
            }

            return $days;
        });
    }
}
