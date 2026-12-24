<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * What one version of a plan says that another does not, line by line by the keys that stay. A target that became
 * easier is named as such, so that nobody mistakes it for success, and so is a goal that is measured in another way
 * or from another start: what it reaches now says nothing beside what it reached before.
 */
final class PlanDifference
{
    /** What makes a change one that strategy rests on. */
    private const WEIGHTY = ['countries', 'segment_keys', 'offer_keys', 'starts_on', 'ends_on', 'priority', 'target', 'target_on', 'budget', 'country', 'project', 'expected', 'tolerance', ...self::MEASURES];

    /** What makes a goal another goal under the same name. */
    private const MEASURES = ['metric', 'over', 'better', 'unit', 'currency', 'baseline', 'baseline_on'];

    /**
     * @return array{changes: list<array{part: string, key: string|null, name: string|null, how: string, fields: list<array{field: string, was: mixed, now: mixed}>, is_material: bool, counted_in?: array{was: array{unit: string, currency: string|null}|null, now: array{unit: string, currency: string|null}|null}}>, easier_targets: list<array{key: string, name: string, was: string, now: string}>, measured_otherwise: list<array{key: string, name: string, fields: list<string>}>, is_material: bool, withheld: bool}
     */
    public static function between(Knowledge $who, StrategyPlanVersion $was, StrategyPlanVersion $now, User $reader): array
    {
        [$before, $after] = [self::told($was, $reader), self::told($now, $reader)];
        $name = self::namer($who, $before, $after);
        [$countedBefore, $countedAfter] = [self::countedIn($was, $reader), self::countedIn($now, $reader)];
        $changes = [];
        $frame = array_map($name, self::fields($before['frame'], $after['frame']));

        if ($frame !== []) {
            $changes[] = ['part' => 'frame', 'key' => null, 'name' => null, 'how' => 'changed', 'fields' => $frame, 'is_material' => self::weighs($frame)];
        }

        foreach (['themes', 'objectives', 'key_results', 'initiatives', 'assumptions', 'risks'] as $part) {
            foreach ($before[$part] + $after[$part] as $key => $line) {
                [$old, $new] = [$before[$part][$key] ?? null, $after[$part][$key] ?? null];
                $fields = array_map($name, self::fields($old ?? [], $new ?? []));

                if ($fields !== []) {
                    $how = $old === null ? 'added' : ($new === null ? 'removed' : 'changed');
                    $changes[] = [
                        'part' => $part, 'key' => (string) $key, 'name' => ($new ?? $old)['name'] ?? ($new ?? $old)['text'] ?? null, 'how' => $how, 'fields' => $fields,
                        'is_material' => $how === 'changed' ? self::weighs($fields) : in_array($part, ['themes', 'objectives', 'key_results', 'initiatives'], true),
                        // It may watch another figure now, and what was expected then was counted in what the other one is.
                        ...($part === 'assumptions' ? ['counted_in' => ['was' => $countedBefore[$key] ?? null, 'now' => $countedAfter[$key] ?? null]] : []),
                    ];
                }
            }
        }

        return [
            'changes' => $changes, 'easier_targets' => self::easier($before['key_results'], $after['key_results']),
            'measured_otherwise' => self::otherwise($before['key_results'], $after['key_results']),
            'is_material' => array_any($changes, static fn (array $one): bool => $one['is_material']),
            'withheld' => ! PlanApproval::isShownWhole($was, $reader) || ! PlanApproval::isShownWhole($now, $reader),
        ];
    }

    /**
     * A person, a theme or a figure is told by its name. The key it is kept by is nothing to read.
     *
     * @param  array<string, array<int|string, mixed>>  $before
     * @param  array<string, array<int|string, mixed>>  $after
     * @return \Closure(array{field: string, was: mixed, now: mixed}): array{field: string, was: mixed, now: mixed}
     */
    private static function namer(Knowledge $who, array $before, array $after): \Closure
    {
        $people = User::query()->withTrashed()->pluck('name', 'id')->all();
        $of = static fn (string $part): array => array_map(static fn (array $one): string => (string) $one['name'], $after[$part] + $before[$part]);
        $named = static fn (array $names, mixed $keys): mixed => is_array($keys) ? array_map(static fn (string $key): string => $names[$key] ?? $key, $keys) : ($keys === null ? null : $names[$keys] ?? $keys);
        $lists = ['owner_id' => $people, 'person_id' => $people, 'theme_key' => $of('themes'), 'objective_keys' => $of('objectives'), 'waits_for' => $of('initiatives')];
        $tell = static fn (string $field, mixed $value): mixed => match (true) {
            isset($lists[$field]) => $named($lists[$field], $value),
            in_array($field, ['offer_keys', 'segment_keys'], true) => NamedInProfile::of($who, $value),
            $field === 'metric' && is_string($value) => MeasuredBy::said($value),
            default => $value,
        };

        return static fn (array $one): array => ['field' => $one['field'], 'was' => $tell($one['field'], $one['was']), 'now' => $tell($one['field'], $one['now'])];
    }

    /** @return array<string, array<int|string, mixed>> */
    private static function told(StrategyPlanVersion $version, User $reader): array
    {
        $company = (int) $version->legal_entity_id;
        $by = static fn (array $lines): array => array_column(array_map(static fn (array $one): array => array_diff_key($one, ['needs' => 1, 'was' => 1, 'was_on' => 1]), $lines), null, 'key');
        $rows = static fn (string $part, \Closure $tell): array => $version->{$part}()->orderBy('position')->get()->keyBy('key')->map(static fn (Model $one): array => $tell($one))->all();

        return [
            'frame' => ['starts_on' => $version->starts_on?->toDateString(), 'ends_on' => $version->ends_on?->toDateString(), 'owner_id' => $version->owner_id, ...$version->only(['name', 'summary', 'countries', 'segment_keys', 'offer_keys'])],
            'themes' => $by($version->themes), 'risks' => $by($version->risks), 'assumptions' => $by(Needed::for($version->assumptions, $reader, $company)),
            'objectives' => $rows('objectives', static fn (StrategyObjective $one): array => ['name' => $one->name, 'theme_key' => $one->theme_key, 'why' => $one->why, 'due_on' => $one->due_on?->toDateString(), 'person_id' => $one->person_id]),
            'key_results' => $rows('keyResults', static fn (StrategyKeyResult $one): array => [
                'name' => $one->name, 'metric' => $one->metric, 'over' => $one->over, 'unit' => $one->unit, 'currency' => $one->currency, 'better' => $one->better, 'target' => (string) BigDecimal::of($one->target)->strippedOfTrailingZeros(),
                'target_on' => $one->target_on->toDateString(), 'person_id' => $one->person_id, 'baseline' => self::began($one), 'baseline_on' => $one->baseline_on?->toDateString(), 'note' => $one->note,
            ]),
            'initiatives' => $rows('initiatives', static fn (StrategyInitiative $one): array => array_diff_key([
                'name' => $one->name, 'what' => $one->what, 'theme_key' => $one->theme_key, 'objective_keys' => $one->objective_keys, 'starts_on' => $one->starts_on?->toDateString(), 'due_on' => $one->due_on?->toDateString(), 'person_id' => $one->person_id,
                'country' => $one->country, 'budget' => $one->budget_amount === null ? null : BigDecimal::of($one->budget_amount)->strippedOfTrailingZeros().' '.$one->budget_currency,
                'budget_basis' => $one->budget_basis, 'budget_source' => $one->budget_source, 'means' => $one->means, 'waits_for' => $one->waits_for,
                'milestones' => array_map(static fn (array $stone): string => $stone['on'].' '.$stone['name'], $one->milestones), 'project' => $one->project === null ? null : hash('sha256', (string) json_encode($one->project)),
            ], PlanStanding::showsMoney($reader, $company) ? [] : ['budget' => 1, 'budget_basis' => 1, 'budget_source' => 1, 'project' => 1])),
        ];
    }

    /**
     * What the expected value of each assumption is counted in, as its figure was when the line was written.
     *
     * @return array<string, array{unit: string, currency: string|null}>
     */
    private static function countedIn(StrategyPlanVersion $version, User $reader): array
    {
        $watched = array_filter(Needed::for($version->assumptions, $reader, (int) $version->legal_entity_id), static fn (array $one): bool => isset($one['metric']));

        return array_column(array_map(static fn (array $one): array => ['key' => $one['key'], 'in' => [
            'unit' => MeasuredBy::unit($one['metric']), 'currency' => is_array($one['was']['value'] ?? null) ? $one['was']['value']['currency'] ?? null : null,
        ]], $watched), 'in', 'key');
    }

    /**
     * @param  array<string, mixed>  $was
     * @param  array<string, mixed>  $now
     * @return list<array{field: string, was: mixed, now: mixed}>
     */
    private static function fields(array $was, array $now): array
    {
        $fields = [];

        foreach (array_diff(array_keys($was + $now), ['key']) as $field) {
            [$old, $new] = [$was[$field] ?? null, $now[$field] ?? null];

            if ($old !== $new && ! ($old === [] && $new === null) && ! ($old === null && $new === [])) {
                // Of a calculation it is said that it changed. What changed in it is read on the two versions.
                $fields[] = ['field' => (string) $field, 'was' => $field === 'project' ? null : $old, 'now' => $field === 'project' ? null : $new];
            }
        }

        return $fields;
    }

    /** @param  list<array{field: string, was: mixed, now: mixed}>  $fields */
    private static function weighs(array $fields): bool
    {
        return array_intersect(array_column($fields, 'field'), self::WEIGHTY) !== [];
    }

    /** Where a goal began, or null where nobody knew. */
    private static function began(StrategyKeyResult $one): ?string
    {
        $began = $one->baseline === null ? null : Metric::fromKept($one->baseline)->decimal();

        return $began === null ? null : BigDecimal::of($began)->strippedOfTrailingZeros().($one->currency === null ? '' : ' '.$one->currency);
    }

    /**
     * @param  array<string, array<string, mixed>>  $was
     * @param  array<string, array<string, mixed>>  $now
     * @return list<array{key: string, name: string, fields: list<string>}>
     */
    private static function otherwise(array $was, array $now): array
    {
        $told = [];

        foreach (array_intersect_key($now, $was) as $key => $one) {
            $fields = array_values(array_filter(self::MEASURES, static fn (string $field): bool => $one[$field] !== $was[$key][$field]));

            if ($fields !== []) {
                $told[] = ['key' => (string) $key, 'name' => $one['name'], 'fields' => $fields];
            }
        }

        return $told;
    }

    /**
     * @param  array<string, array<string, mixed>>  $was
     * @param  array<string, array<string, mixed>>  $now
     * @return list<array{key: string, name: string, was: string, now: string}>
     */
    private static function easier(array $was, array $now): array
    {
        $easier = [];

        foreach (array_intersect_key($now, $was) as $key => $one) {
            $old = $was[$key];
            $isSame = [$old['metric'], $old['over'], $old['unit'], $old['currency'], $old['better']] === [$one['metric'], $one['over'], $one['unit'], $one['currency'], $one['better']];
            $isLess = $one['better'] === StrategyKeyResult::UP ? BigDecimal::of($one['target'])->isLessThan($old['target']) : BigDecimal::of($one['target'])->isGreaterThan($old['target']);

            if ($isSame && ($isLess || $one['target_on'] > $old['target_on'])) {
                $easier[] = ['key' => (string) $key, 'name' => $one['name'], 'was' => $old['target'].' '.$old['target_on'], 'now' => $one['target'].' '.$one['target_on']];
            }
        }

        return $easier;
    }
}
