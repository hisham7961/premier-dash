<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Facts;
use App\Domain\Fabric\Authority\Origins;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Trust\Targets;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\FabricAuthority;
use App\Models\FabricConflict;
use App\Models\FabricDrift;
use App\Models\FabricTrustTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the pages of trust are told: who is believed, what contradicts, what changed and what is expected, in words. */
final readonly class TrustDesk
{
    public function __construct(private Authorities $authorities) {}

    /** @return list<array<string, mixed>> every fact, who speaks today, what waits and what was decided before */
    public function facts(int $company, User $reader): array
    {
        return ReadOnce::during(fn (): array => $this->eachFact($company, $reader));
    }

    /** @return list<array<string, mixed>> */
    private function eachFact(int $company, User $reader): array
    {
        $rows = FabricAuthority::query()->where('legal_entity_id', $company)->with(['voices', 'proposedBy:id,name', 'decidedBy:id,name'])->orderByDesc('id')->get()->groupBy('fact');
        $today = CarbonImmutable::now(BusinessTime::zone())->toDateString();
        $may = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_SET_AUTHORITY, $company);
        $found = [];

        foreach (array_keys(Facts::ALL) as $fact) {
            $windows = $this->authorities->over([$company], $fact)[$company];
            $choices = $this->authorities->choices($company, $fact);
            $now = array_find($windows, static fn (Speaks $one): bool => $one->holdsOn($today));
            $found[] = [
                'fact' => $fact, 'title' => Said::of('enterprise_trust.facts.'.$fact), 'is_told' => $choices['sources'] !== [] || $choices['accounts'] !== [],
                'now' => $now === null ? null : self::window($now), 'days' => array_map(self::window(...), $windows),
                'choices' => [
                    ...array_map(static fn (array $one): array => ['value' => 'source:'.$one['id'], 'title' => $one['name']], $choices['sources']),
                    ...array_map(static fn (array $one): array => ['value' => 'odoo:'.$one['id'], 'title' => Said::of('enterprise_trust.books_of', ['name' => $one['name']])], $choices['accounts']),
                ],
                'history' => ($rows[$fact] ?? collect())->map(fn (FabricAuthority $one): array => self::authority($one, $reader))->values()->all(), 'may_propose' => $may,
            ];
        }

        return $found;
    }

    /** @return array<string, mixed> */
    public static function authority(FabricAuthority $one, User $reader): array
    {
        $said = Authorities::said($one);

        return [
            'id' => (int) $one->id, 'fact' => $one->fact, 'version' => $one->version, 'state' => $one->state, 'state_title' => Said::of('enterprise_trust.authority_states.'.$one->state),
            'from' => $one->from_day->toDateString(), 'to' => $one->to_day?->toDateString(), 'is_usual' => $one->is_usual, 'origins' => self::origins($said), 'because' => $one->because,
            'proposed_by' => $one->proposedBy?->name, 'proposed_at' => $one->created_at?->toIso8601String(), 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(),
            'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id, 'looked_at' => $one->looked_at, 'compared' => WhatItWouldChange::shownTo($reader, (array) $one->compared),
        ];
    }

    /** @return array<string, mixed> */
    public static function target(FabricTrustTarget $one): array
    {
        return [
            'id' => (int) $one->id, 'version' => $one->version, 'state' => $one->state, 'state_title' => Said::of('enterprise_trust.authority_states.'.$one->state), 'title' => Said::of('enterprise_facts.datasets.'.$one->dataset),
            ...Targets::expected($one), 'because' => $one->because, 'proposed_by' => $one->proposedBy?->name, 'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id,
        ];
    }

    /** @return array<string, mixed> as a line of the list, or whole */
    public static function conflict(FabricConflict $one, bool $isWhole = false): array
    {
        $line = [
            'id' => (int) $one->id, 'kind' => $one->kind, 'kind_title' => Said::of('enterprise_trust.conflict_kinds.'.$one->kind), 'state' => $one->state, 'state_title' => Said::of('enterprise_trust.conflict_states.'.$one->state),
            'dataset' => $one->dataset, 'dataset_title' => Said::of('enterprise_facts.datasets.'.$one->dataset), 'key' => $one->key, 'day' => $one->on_day?->toDateString(), 'amount' => $one->amount === null ? null : (string) $one->amount, 'currency' => $one->currency,
            'is_material' => $one->is_material, 'weight' => Said::of('enterprise_trust.'.($one->is_material ? 'material' : 'not_material')), 'source' => $one->connectSource?->name, 'other_source' => $one->otherSource?->name, 'found_at' => $one->created_at?->toIso8601String(),
        ];

        return ! $isWhole ? $line : [
            ...$line, 'seen_at' => $one->seen_at?->toIso8601String(), 'other_key' => $one->other_key, 'other_seen_at' => $one->other_seen_at?->toIso8601String(),
            'fields' => array_map(static fn (string $field, ?array $said): array => [
                'field' => $field, 'title' => FieldNames::inBoth($field), 'is_shown' => $said !== null, 'counts' => self::value($one->dataset, $field, $said[0] ?? null), 'other' => self::value($one->dataset, $field, $said[1] ?? null),
            ], array_keys((array) $one->said), array_values((array) $one->said)),
            'believed' => $one->believed, 'believed_title' => $one->believed === null ? null : Said::of('enterprise_trust.believed.'.$one->believed), 'why' => $one->why, 'decided_by' => $one->decidedBy?->name, 'ended_at' => $one->ended_at?->toIso8601String(),
            'ways' => $one->state === FabricConflict::OPEN ? array_map(static fn (string $way): array => ['key' => $way, 'title' => Said::of('enterprise_trust.believed.'.$way), 'says' => Said::of('enterprise_trust.believed_says.'.$way)], [FabricConflict::COUNTS, FabricConflict::OTHER, FabricConflict::NEITHER]) : [],
            'touches' => self::namesOf($one->dataset, array_keys((array) $one->said)), 'lock' => $one->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function drift(FabricDrift $one): array
    {
        $isOfADay = in_array($one->kind, [FabricDrift::COUNT, FabricDrift::AMOUNT], true);

        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'kind_title' => Said::of('enterprise_trust.drift_kinds.'.$one->kind), 'state' => $one->state, 'state_title' => Said::of('enterprise_trust.drift_states.'.$one->state),
            'dataset' => $one->dataset, 'dataset_title' => Said::of('enterprise_facts.datasets.'.$one->dataset), 'source' => $one->connectSource?->name, 'day' => $one->from_day->toDateString(),
            'says' => Said::of('enterprise_trust.drift_says.'.$one->kind, [
                'field' => FieldNames::inBoth($one->field), 'word' => $one->word, 'found' => self::number($one->found, $isOfADay ? $one->kind : null), 'usual' => self::number($one->usual, $isOfADay ? $one->kind : null), 'currency' => (string) $one->connectSource?->currency,
            ]),
            'mend' => Said::of('enterprise_trust.drift_mends.'.$one->kind), 'touches' => $isOfADay ? self::namesOf($one->dataset, null) : self::namesOf($one->dataset, [$one->field]),
            'why' => $one->why, 'looked_by' => $one->lookedBy?->name, 'looked_at' => $one->looked_at?->toIso8601String(), 'may_look' => $one->state === FabricDrift::OPEN,
        ];
    }

    /**
     * The figures that rest on these fields of a dataset, or on the dataset at all, each by its name.
     *
     * @param  ?list<string>  $fields
     * @return list<array{en: string, ar: string}>
     */
    public static function namesOf(string $dataset, ?array $fields): array
    {
        $found = array_filter(MetricRegistry::all(), static function (MetricDefinition $one) use ($dataset, $fields): bool {
            $told = ToldSources::find($one->source);

            return $told !== null && $told->dataset === $dataset && ! $one->isDerived() && ($fields === null || array_intersect($fields, DoubtsOfAFigure::fieldsOf($one, $told)) !== []);
        });

        return array_values(array_map(static fn (MetricDefinition $one): array => ['en' => $one->label, 'ar' => $one->labelAr], $found));
    }

    /** @return array<string, mixed> */
    private static function window(Speaks $one): array
    {
        return ['from' => $one->from, 'to' => $one->to, 'is_approved' => $one->isApproved(), 'version' => $one->version, 'origins' => self::origins($one), 'standing' => Said::of('enterprise_trust.'.($one->isApproved() ? 'approved' : 'usual'))];
    }

    /** @return list<array{value: string, title: Said|string}> */
    private static function origins(Speaks $one): array
    {
        $names = Origins::names($one->company, $one->origins());

        return array_map(static fn (string $origin, string $name): array => ['value' => $origin, 'title' => str_starts_with($origin, 'odoo:') ? Said::of('enterprise_trust.books_of', ['name' => $name]) : $name], array_keys($names), $names);
    }

    private static function value(string $dataset, string $field, string|int|bool|null $value): Said|string|null
    {
        $words = is_string($value) ? array_find(["enterprise_facts.of.{$dataset}.{$field}.{$value}", 'enterprise_facts.words.'.$value], static fn (string $key): bool => trans()->has($key, 'en', false)) : null;

        return match (true) {
            $value === null => null,
            is_bool($value) => Said::of('enterprise_links.there.'.($value ? 'yes' : 'no')),
            $words !== null && (Datasets::get($dataset)->fields[$field]->type ?? null) === 'one_of' => Said::of($words),
            default => (string) $value,
        };
    }

    private static function number(mixed $value, ?string $kind): string
    {
        return $value === null || $kind === null ? '' : ($kind === FabricDrift::COUNT ? bcadd((string) $value, '0', 0) : rtrim(rtrim((string) $value, '0'), '.'));
    }
}
