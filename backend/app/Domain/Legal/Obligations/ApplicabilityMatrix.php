<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Industries\ActivityCoverage;
use App\Domain\Legal\Industries\ConfirmedActivities;
use App\Domain\Legal\Tower\TowerScope;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which duties each thing a company does brings it in each place: one line for a company, a place and
 * an activity, with how many duties were given each answer.
 *
 * It is read from the duties on record and the rules behind them, never worked out again, and counts
 * what {@see WhatApplies} counts: a duty nobody closed, under its own answer. What two activities both
 * call for stands under each of them and is one duty all the same. What a rule asks of every business
 * has a line of its own, because putting it under one activity would give a reason no rule gave.
 *
 * What nobody can say keeps a count of its own. An activity no approved rule names has no line of
 * noughts: it is told apart, with the places nobody has researched it for.
 */
final readonly class ApplicabilityMatrix
{
    /** The answers a line counts, in the order they are read. */
    public const ANSWERS = ['yes', 'unknown', 'exempt', 'no'];

    /** No approved rule of the place asks about it. That is not an answer of no. */
    public const NOTHING_NAMES_IT = 'no_approved_rules_name_this_activity';

    public function __construct(private ActivityNames $names) {}

    /**
     * @param  list<int>  $entityIds  only these companies, or every one in scope where none is named
     * @param  list<int>  $jurisdictionIds  only these places, or every one
     * @return list<array<string, mixed>>
     */
    public function rows(array $entityIds = [], array $jurisdictionIds = []): array
    {
        $held = ConfirmedActivities::of($entityIds === [] ? null : LegalEntity::query()->with('jurisdiction')->whereKey($entityIds)->get());

        return self::counted(self::duties($held, $entityIds === [] ? null : $entityIds, $jurisdictionIds === [] ? null : $jurisdictionIds));
    }

    /**
     * The whole grid for the companies and the place in view, everything in it called by its name.
     *
     * @param  list<int>  $entityIds  of those in view, only these, or all of them where none is named
     * @param  list<int>  $jurisdictionIds
     * @return array{rows: list<array<string, mixed>>, not_confirmed: list<array<string, mixed>>, not_researched: list<array<string, mixed>>}
     */
    public function grid(TowerScope $scope, array $entityIds, array $jurisdictionIds, ?string $activity): array
    {
        $companies = ($entityIds === [] ? $scope->everyone : $scope->everyone->only($entityIds))->keyBy('id');
        $held = ConfirmedActivities::of($companies);
        $within = match (true) {
            $jurisdictionIds === [] => $scope->within,
            $scope->within === null => $jurisdictionIds,
            default => array_values(array_intersect($scope->within, $jurisdictionIds)),
        };
        $duties = self::duties($held, $companies->modelKeys(), $within);
        $about = static fn (string $code): bool => $activity === null || $code === $activity;

        $rows = array_values(array_filter(self::counted($duties), static fn (array $row): bool => $about($row['activity_code'])));
        $others = self::notConfirmed($duties, $activity);
        $silent = self::notResearched($scope, $companies, $within, array_filter(array_map(
            static fn (array $codes): array => array_values(array_filter($codes, $about)), $held,
        )), $rows);

        return $this->called($companies, $rows, $others, $silent);
    }

    /**
     * Every duty nobody closed, with the activities its rules are about.
     *
     * `counted_under` are the ones it has a line under: what a rule read it for, and whatever else of
     * the company's a rule names. `asks_about` are the ones nobody confirmed for the company, and
     * `is_general` says that a rule asks for it whatever the business does, or that no rule stands
     * behind it at all.
     *
     * @param  array<int, list<string>>  $held
     * @param  list<int>|null  $entityIds
     * @param  list<int>|null  $jurisdictionIds
     * @return Collection<int, array{legal_entity_id: int, jurisdiction_id: int, topic: string, answer: string, read_for: list<string>, counted_under: list<string>, held: list<string>, asks_about: list<string>, is_general: bool}>
     */
    private static function duties(array $held, ?array $entityIds, ?array $jurisdictionIds): Collection
    {
        $duties = LegalObligation::query()
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            // What was looked back at is on the company's own page, and is not what the rules of today ask.
            ->exceptUntold()
            ->when($entityIds !== null, static fn (Builder $q): Builder => $q->whereIn('legal_entity_id', $entityIds))
            ->when($jurisdictionIds !== null, static fn (Builder $q): Builder => $q->whereIn('jurisdiction_id', $jurisdictionIds));

        $lines = LegalObligationContribution::query()
            ->whereIn('legal_obligation_id', $duties->clone()->select('id'))
            ->toBase()
            ->get(['legal_obligation_id', 'legal_rule_version_id', 'activity_code']);
        $named = DutiesOfAnActivity::namedBy(LegalRuleVersion::query()->whereKey($lines->pluck('legal_rule_version_id')->unique()->values()->all()));
        $of = $lines->groupBy('legal_obligation_id');

        return $duties->toBase()
            ->get(['id', 'legal_entity_id', 'jurisdiction_id', 'topic', 'applicability'])
            ->map(static function (object $duty) use ($of, $named, $held): array {
                $its = $of->get($duty->id, new Collection);
                $read = $its->pluck('activity_code')->map(strval(...))
                    ->reject(static fn (string $code): bool => $code === LegalObligationContribution::NO_ACTIVITY)->unique()->values()->all();
                $asked = array_values(array_unique([...$read, ...$its->flatMap(static fn (object $line): array => $named[(int) $line->legal_rule_version_id] ?? [])->all()]));
                $own = array_values(array_intersect($asked, $held[(int) $duty->legal_entity_id] ?? []));

                return [
                    'legal_entity_id' => (int) $duty->legal_entity_id,
                    'jurisdiction_id' => (int) $duty->jurisdiction_id,
                    'topic' => (string) $duty->topic,
                    'answer' => (string) $duty->applicability,
                    'read_for' => $read,
                    'counted_under' => array_values(array_unique([...$read, ...$own])),
                    'held' => $own,
                    'asks_about' => array_values(array_diff($asked, $own)),
                    'is_general' => $its->isEmpty() || $its->contains(
                        static fn (object $line): bool => ($named[(int) $line->legal_rule_version_id] ?? []) === [],
                    ),
                ];
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $duties
     * @return list<array<string, mixed>>
     */
    private static function counted(Collection $duties): array
    {
        $rows = [];

        foreach ($duties as $duty) {
            foreach ([...$duty['counted_under'], ...($duty['is_general'] ? [LegalObligationContribution::NO_ACTIVITY] : [])] as $code) {
                $row = &$rows[$duty['legal_entity_id'].':'.$duty['jurisdiction_id'].':'.$code];
                $row ??= [
                    'legal_entity_id' => $duty['legal_entity_id'],
                    'jurisdiction_id' => $duty['jurisdiction_id'],
                    'activity_code' => $code,
                    'applies_regardless_of_activity' => $code === LegalObligationContribution::NO_ACTIVITY,
                    'is_confirmed' => in_array($code, $duty['held'], true),
                    ...self::nothing(),
                    'topics' => [],
                ];
                self::count($row, $duty['answer']);
                $row['topics'][$duty['topic']] = true;
                unset($row);
            }
        }

        usort($rows, static fn (array $one, array $other): int => [$one['legal_entity_id'], $one['jurisdiction_id'], $one['activity_code']]
            <=> [$other['legal_entity_id'], $other['jurisdiction_id'], $other['activity_code']]);

        return array_map(static fn (array $row): array => [...$row, 'topics' => count($row['topics'])], $rows);
    }

    /**
     * What is asked only of businesses that do something nobody confirmed for this one. One line for a
     * company and a place, or every activity some rule there names would have a line for each company
     * that has nothing to do with it. Of one activity it is whatever a rule read for it.
     *
     * @param  Collection<int, array<string, mixed>>  $duties
     * @return list<array<string, mixed>>
     */
    private static function notConfirmed(Collection $duties, ?string $activity): array
    {
        $rows = [];

        foreach ($duties as $duty) {
            $about = match (true) {
                $activity !== null => array_values(array_diff(array_intersect([$activity], $duty['read_for']), $duty['held'])),
                $duty['is_general'], $duty['held'] !== [] => [],
                default => $duty['asks_about'],
            };

            if ($about === []) {
                continue;
            }

            $row = &$rows[$duty['legal_entity_id'].':'.$duty['jurisdiction_id']];
            $row ??= [
                'legal_entity_id' => $duty['legal_entity_id'],
                'jurisdiction_id' => $duty['jurisdiction_id'],
                'activity_codes' => [],
                ...self::nothing(),
            ];
            self::count($row, $duty['answer']);
            $row['activity_codes'] = array_values(array_unique([...$row['activity_codes'], ...$about]));
            unset($row);
        }

        ksort($rows, SORT_NATURAL);

        return array_values($rows);
    }

    /**
     * Each confirmed activity in the places where the company is and no approved rule names it, with
     * whether anything about it is held there at all.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<int>|null  $within
     * @param  array<int, list<string>>  $held
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function notResearched(TowerScope $scope, Collection $companies, ?array $within, array $held, array $rows): array
    {
        $places = [];

        foreach ($companies->only(array_keys($held)) as $company) {
            $places[(int) $company->id] = array_values(array_filter(
                array_map(static fn (Jurisdiction $place): int => (int) $place->id, $scope->placesOf($company)),
                static fn (int $place): bool => $within === null || in_array($place, $within, true),
            ));
        }

        $coverage = ActivityCoverage::of(
            array_values(array_unique(array_merge(...array_values($places)))),
            array_values(array_unique(array_merge(...array_values($held)))),
            $scope->now->toDateString(),
        );
        $asked = array_fill_keys(array_map(
            static fn (array $row): string => $row['legal_entity_id'].':'.$row['jurisdiction_id'].':'.$row['activity_code'], $rows,
        ), true);
        $silent = [];

        foreach ($places as $company => $its) {
            foreach ($held[$company] as $code) {
                foreach ($its as $place) {
                    $research = $coverage[$place]['activities'][$code]['reason'];

                    if ($research === ActivityCoverage::RULES_APPROVED || isset($asked[$company.':'.$place.':'.$code])) {
                        continue;
                    }

                    $silent[$company.':'.$code.':'.$research] ??= [
                        'legal_entity_id' => $company,
                        'activity_code' => $code,
                        'reason' => self::NOTHING_NAMES_IT,
                        'research' => $research,
                        'jurisdiction_ids' => [],
                    ];
                    $silent[$company.':'.$code.':'.$research]['jurisdiction_ids'][] = $place;
                }
            }
        }

        return array_values($silent);
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $others
     * @param  list<array<string, mixed>>  $silent
     * @return array{rows: list<array<string, mixed>>, not_confirmed: list<array<string, mixed>>, not_researched: list<array<string, mixed>>}
     */
    private function called(Collection $companies, array $rows, array $others, array $silent): array
    {
        $codes = array_values(array_unique(array_filter([
            ...array_column($rows, 'activity_code'), ...array_column($silent, 'activity_code'), ...array_merge(...array_column($others, 'activity_codes')),
        ], static fn (string $code): bool => $code !== LegalObligationContribution::NO_ACTIVITY)));
        $names = $this->names->of($codes);
        $places = Jurisdiction::query()->whereKey(array_unique([
            ...array_column($rows, 'jurisdiction_id'), ...array_column($others, 'jurisdiction_id'), ...array_merge(...array_column($silent, 'jurisdiction_ids')),
        ]))->get()->keyBy('id');

        $company = static fn (array $row): array => TowerScope::named($companies->get($row['legal_entity_id']));
        $place = static fn (int $id): ?array => TowerScope::placed($places->get($id));

        return [
            'rows' => array_map(static fn (array $row): array => [
                ...$row,
                'company' => $company($row), 'place' => $place($row['jurisdiction_id']), 'activity' => $names[$row['activity_code']] ?? null,
            ], $rows),
            'not_confirmed' => array_map(static fn (array $row): array => [
                ...$row,
                'company' => $company($row), 'place' => $place($row['jurisdiction_id']), 'activities' => ActivityNames::among($names, $row['activity_codes']),
            ], $others),
            'not_researched' => array_map(static fn (array $row): array => [
                ...$row,
                'company' => $company($row), 'places' => array_map($place, $row['jurisdiction_ids']), 'activity' => $names[$row['activity_code']],
            ], $silent),
        ];
    }

    /** @return array{counts: array<string, int>, obligations: int} */
    private static function nothing(): array
    {
        return ['counts' => array_fill_keys(self::ANSWERS, 0), 'obligations' => 0];
    }

    /** @param  array<string, mixed>  $row */
    private static function count(array &$row, string $answer): void
    {
        $row['counts'][$answer]++;
        $row['obligations']++;
    }
}
