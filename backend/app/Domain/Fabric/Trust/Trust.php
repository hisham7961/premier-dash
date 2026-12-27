<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Facts;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricDrift;
use App\Models\FabricTrustTarget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How far what a company was told can be trusted, dataset by dataset: how much of it is there, how much of it could be
 * read, how old it is, whether anything is there twice, and whether its other side says the same.
 *
 * Each of the five is told with what its whole is. Where nobody agreed on one it is not known, and that is told too.
 */
final readonly class Trust
{
    /** What a platform says of itself is its own claim, whoever else tells nothing of it. */
    private const array CLAIMED = ['ad_days', 'search_days'];

    public function __construct(private TellsHowFarASourceGoes $reach, private SaysWhatAgrees $agrees, private Targets $targets, private Authorities $authorities) {}

    /** @return array<string, TrustRead> by dataset, or the one that was asked for */
    public function of(int $company, ?string $dataset = null): array
    {
        return $this->over([$company], $dataset)[$company] ?? [];
    }

    /**
     * @param  list<int>  $companies
     * @return array<int, array<string, TrustRead>>
     */
    public function over(array $companies, ?string $dataset = null): array
    {
        $companies = array_values(array_unique($companies));
        $read = [];

        foreach ($companies === [] ? [] : $this->reach->among($companies, $dataset) as $one) {
            $read[$one->source][$one->dataset] = $one;
        }

        $whose = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->get(['id', 'legal_entity_id', 'kind', 'zone'])->keyBy('id');
        $facts = $companies === [] ? [] : self::facts($companies, $dataset);
        $told = [];

        foreach ($read as $source => $sets) {
            foreach ($sets as $set => $covered) {
                if (isset($whose[$source])) {
                    $told[(int) $whose[$source]->legal_entity_id][$set][] = $covered;
                }
            }
        }

        foreach ($facts as $company => $sets) {
            foreach ($sets as $set => $all) {
                $told[$company][$set] ??= [];
            }
        }

        $targets = $this->targets->standing($companies);
        $conflicts = self::counted(Conflicts::lowering($companies), static fn (object $one): int => (int) $one->of);
        $drifts = Drifts::lowering($companies);
        $amongTwo = Conflicts::amongTwo($companies);
        [$twice, $both] = isset(array_merge(...array_map(array_keys(...), array_values($told)))[0]) ? self::twice($companies) : [[], []];
        $speak = [];

        foreach (array_unique(array_merge(...array_map(Facts::allOf(...), array_keys(array_merge(...array_values($told)))))) as $fact) {
            $speak[$fact] = $this->authorities->over($companies, $fact);
        }

        $found = [];

        foreach ($companies as $company) {
            $sets = $told[$company] ?? [];
            ksort($sets);

            foreach ($sets as $set => $covered) {
                $found[$company][$set] = $this->read(
                    $company, $set, $covered, $facts[$company][$set] ?? 0, $targets[$company][$set] ?? null, $conflicts[$company][$set] ?? 0,
                    array_values(array_filter($drifts, static fn (object $one): bool => (int) $one->company === $company && $one->dataset === $set)),
                    $whose->all(), $set === 'orders' ? ($twice[$company] ?? 0) : null, $set === 'orders' ? [$both[$company] ?? 0, $amongTwo[$company] ?? 0] : [0, 0],
                    array_map(static fn (array $its): array => $its[$company], $speak),
                );
            }
        }

        return $found;
    }

    /**
     * @param  list<Covered>  $covered
     * @param  list<object>  $drifts
     * @param  array<int, object>  $whose
     * @param  array{0: int, 1: int}  $both  how many things two of them tell, and of how many of those they do not say the same
     * @param  array<string, list<Speaks>>  $days  who speaks for each fact, day by day
     */
    private function read(int $company, string $dataset, array $covered, int $facts, ?FabricTrustTarget $target, int $conflicts, array $drifts, array $whose, ?int $twice, array $both, array $days): TrustRead
    {
        $heard = array_values(array_filter($covered, static fn (Covered $one): bool => $one->state !== Covered::NOT_READ));
        $came = array_values(array_filter($heard, static fn (Covered $one): bool => $one->to !== null));
        $aside = array_sum(array_map(static fn (Covered $one): int => $one->keptAside, $heard));
        $isOnTime = static fn (Covered $one): bool => $one->lag !== null && $one->state !== Covered::HALTED && ($target?->fresh_minutes === null ? $one->state !== Covered::LATE : $one->lag <= 60 * $target->fresh_minutes);
        $late = count(array_filter($came, static fn (Covered $one): bool => ! $isOnTime($one)));
        $agreement = $this->agrees->of($company, $dataset);

        $completeness = $target?->whole_from === null ? Measure::none('no_agreed_whole') : self::days($heard, $target->whole_from, $whose);
        $validity = Measure::of($facts, $facts + $aside, 'rows_told');
        $freshness = Measure::of(count($came) - $late, count($heard), 'sources_read');
        $uniqueness = match (true) {
            $twice === null => Measure::none('by_its_key'),
            count($heard) < 2 => Measure::none('one_source'),
            default => Measure::of($facts - $twice, $facts, 'rows_that_stand'),
        };
        $consistency = match (true) {
            $agreement !== null => Measure::of($agreement->tied, $agreement->of, 'tied_to_its_other_side'),
            $both[0] > 0 => Measure::of($both[0] - min($both), $both[0], 'told_by_two'),
            default => Measure::none('nobody_else_tells_it'),
        };

        $today = CarbonImmutable::now(BusinessTime::zone())->toDateString();
        // A payout tells the fee and what was settled: each is somebody's to tell.
        $undecided = count(array_filter(Facts::allOf($dataset), static fn (string $fact): bool => array_find($days[$fact], static fn (Speaks $one): bool => $one->holdsOn($today))?->isApproved() !== true));
        $isSecondHand = in_array($dataset, self::CLAIMED, true) || ($heard !== [] && array_all($heard, static fn (Covered $one): bool => ! Facts::isFirstHand($dataset, (string) ($whose[$one->source]->kind ?? ''))));
        $count = static fn (string ...$kinds): int => count(array_filter($drifts, static fn (object $one): bool => in_array($one->kind, $kinds, true)));
        $in = static fn (string ...$states): int => count(array_filter($heard, static fn (Covered $one): bool => in_array($one->state, $states, true)));

        $limits = array_filter([
            'conflicts' => $conflicts, 'late' => count(array_filter($came, static fn (Covered $one): bool => $one->state !== Covered::HALTED && ! $isOnTime($one))), 'halted' => $in(Covered::HALTED), 'never_read' => $in(Covered::NEVER), 'holes' => $in(Covered::HOLES), 'broke_off' => $in(Covered::PARTIAL), 'refused_rows' => $aside,
            'field_gone' => $count(FabricDrift::FIELD), 'short_of_the_agreed' => $completeness->isKnown() && ! $completeness->reaches($target?->whole_percent === null ? null : (string) $target->whole_percent) ? 1 : 0,
            'second_hand' => $isSecondHand ? 1 : 0, 'unknown_words' => $count(FabricDrift::WORD, FabricDrift::STATE), 'unusual_days' => $count(FabricDrift::COUNT, FabricDrift::AMOUNT), 'told_twice' => (int) $twice,
            'usual_not_approved' => $undecided, 'no_agreed_whole' => $completeness->isKnown() ? 0 : 1, 'not_confirmed' => $consistency->isKnown() ? $consistency->whole - $consistency->part : 1,
        ], static fn (int $many): bool => $many > 0);
        $any = static fn (string ...$codes): bool => array_intersect_key($limits, array_flip($codes)) !== [];
        $behind = array_filter(array_map(static fn (Covered $one): ?int => $one->lag, $came), is_int(...));
        $newest = static fn (string $what, bool $oldest = false): ?CarbonImmutable => ($all = array_filter(array_map(static fn (Covered $one): ?CarbonImmutable => $one->{$what}, $heard))) === [] ? null : ($oldest ? min($all) : max($all));

        return new TrustRead(
            $company, $dataset, match (true) {
                $facts === 0 && $came === [] => TrustRead::UNAVAILABLE,
                $any('conflicts') => TrustRead::CONFLICTING,
                $any('late', 'halted') => TrustRead::STALE,
                $any('never_read', 'holes', 'broke_off', 'refused_rows', 'field_gone', 'short_of_the_agreed') => TrustRead::INCOMPLETE,
                $any('second_hand') => TrustRead::INFERRED,
                $limits !== [] => TrustRead::ESTIMATED,
                default => TrustRead::VERIFIED,
            },
            $facts, $completeness, $validity, $freshness, $uniqueness, $consistency, $limits, array_map(static fn (Covered $one): int => $one->source, $covered),
            $newest('askedAt'), $newest('wholeAt', true), $newest('toldAt'), $behind === [] ? null : max($behind), $target?->version,
        );
    }

    /**
     * Whole days that were read, of the days that should have been, source by source.
     *
     * @param  list<Covered>  $heard
     * @param  array<int, object>  $whose
     */
    private static function days(array $heard, CarbonImmutable $since, array $whose): Measure
    {
        [$part, $whole] = [0, 0];

        foreach ($heard as $one) {
            $zone = (string) ($whose[$one->source]->zone ?? 'UTC');
            $first = CarbonImmutable::parse($since->toDateString(), $zone)->startOfDay();
            $end = CarbonImmutable::now($zone)->startOfDay();
            $days = max(0, (int) CarbonImmutable::parse($since->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($end->toDateString(), 'UTC')));
            $whole += $days;

            for ($at = 0; $at < $days; $at++) {
                $day = $first->addDays($at);
                $part += $one->has($day, $day->endOfDay()->startOfSecond()) ? 1 : 0;
            }
        }

        return Measure::of($part, $whole, 'days_agreed');
    }

    /**
     * @param  list<int>  $companies
     * @return array<int, array<string, int>> how many facts stand
     */
    private static function facts(array $companies, ?string $only): array
    {
        $found = [];
        $list = implode(',', array_map(intval(...), $companies));
        $sets = array_map(static fn (string $set): string => "select '{$set}' as dataset, legal_entity_id, count(*) as facts from fabric_{$set} where legal_entity_id in ({$list}) and gone_at is null group by legal_entity_id", $only === null ? array_keys(Datasets::all()) : [Datasets::get($only)->key]);

        foreach (DB::select(implode(' union all ', $sets)) as $one) {
            $found[(int) $one->legal_entity_id][$one->dataset] = (int) $one->facts;
        }

        return $found;
    }

    /**
     * Orders that two sources tell of: how many are one that was told already, and how many things have two tellers.
     *
     * @param  list<int>  $companies
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private static function twice(array $companies): array
    {
        $rows = DB::table(DB::table('fabric_entity_links')->whereIn('legal_entity_id', $companies)->where('kind', 'order')->where('state', 'linked')->whereNull('valid_to')->whereNotNull('connect_source_id')
            ->groupBy('legal_entity_id', 'fabric_entity_id')->havingRaw('count(distinct connect_source_id) > 1')->selectRaw('legal_entity_id, count(*) as tellers'), 'things')
            ->groupBy('legal_entity_id')->selectRaw('legal_entity_id, sum(tellers - 1) as twice, count(*) as both_of')->get();

        return [$rows->pluck('twice', 'legal_entity_id')->map(intval(...))->all(), $rows->pluck('both_of', 'legal_entity_id')->map(intval(...))->all()];
    }

    /**
     * @param  list<object>  $rows
     * @return array<int, array<string, int>>
     */
    private static function counted(array $rows, \Closure $many): array
    {
        $found = [];

        foreach ($rows as $one) {
            $found[(int) $one->company][$one->dataset] = ($found[(int) $one->company][$one->dataset] ?? 0) + $many($one);
        }

        return $found;
    }
}
