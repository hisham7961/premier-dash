<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Domain\Legal\Governance\LifecycleCases;
use App\Domain\Legal\Governance\Promotion;
use App\Domain\Legal\LegalEntityDirectory;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes to who a company is: its name, its form, where it is formed, and its number there.
 *
 * Filling in what nobody had recorded is free, because it says what was already true. Changing what
 * is recorded is one of two things and the writer says which. Either the record was wrong, and they
 * give a reason; or the company changed, and then somebody decided it and an authority registered
 * it, and the change takes effect here only when both are on file. A platform where a new name could
 * be typed in would be saying a company was renamed because a form was submitted.
 *
 * Every change keeps the value before it, so a past day can still be read as it stood.
 */
final class IdentityRegister
{
    /** Ours, for reading the screen. Nothing legal follows from them and no history is kept. */
    private const OURS = ['short_name', 'accent_color', 'notes'];

    /** Dated, but nobody's registrar has to agree. */
    private const STATED = ['functional_currency', 'tax_residency_country'];

    /** What a company is in law, with the decisions that can change each. */
    private const IN_LAW = [
        'name' => [GovernanceActKind::NAME_CHANGE, GovernanceActKind::CONSTITUTIONAL_AMENDMENT],
        'name_ar' => [GovernanceActKind::NAME_CHANGE, GovernanceActKind::CONSTITUTIONAL_AMENDMENT],
        'entity_form' => [GovernanceActKind::CONSTITUTIONAL_AMENDMENT, GovernanceActKind::REORGANISATION],
        'country_code' => [GovernanceActKind::REORGANISATION],
        'jurisdiction_id' => [GovernanceActKind::REORGANISATION, GovernanceActKind::CONSTITUTIONAL_AMENDMENT],
        'registration_number' => [GovernanceActKind::REGISTRATION_CHANGE, GovernanceActKind::REORGANISATION],
        'tax_identification_number' => [GovernanceActKind::REGISTRATION_CHANGE],
        // A company is formed once. A different date is a correction or it is another company.
        'formation_date' => [],
    ];

    /** Moved by a recorded decision and, where the law wants one, the registrar's own proof. */
    private const LIFECYCLE = ['kind', 'status', 'dissolution_date'];

    /** Changing one of these can change what the company owes. A name cannot. */
    private const BEARS_ON_NO_DUTY = ['name', 'name_ar'];

    /** @return list<string> every kind of decision that can change one of its particulars */
    public static function decisions(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::IN_LAW))));
    }

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly LegalEntityDirectory $directory,
        private readonly GovernanceRegistry $governance,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * Change what is recorded about an entity's identity.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalEntity, 1: list<string>, 2: array<string, array{from: mixed, to: mixed}>}
     *                                                                                                  the entity, what is wrong, and what moved
     */
    public function change(int $entityId, array $attributes, Statement $said, User $by): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity'], []];
        }

        return DB::transaction(function () use ($entityId, $attributes, $said, $by): array {
            $entity = LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first();

            if (! $entity instanceof LegalEntity) {
                return [null, ['unknown:legal_entity'], []];
            }

            $given = $this->directory->writable($attributes);
            $moved = $this->differences($entity, $given);
            $problems = [
                ...$this->directory->problemsWith($given, $entity),
                ...$this->placeProblems($entity, $given),
                ...$this->authorityProblems($entity, $moved, $said),
                ...$this->lifecycleProblems($entity, $moved),
                ...RecordHistory::orderProblems($entity, LegalEntityChange::IDENTITY, $moved, $said),
            ];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems)), []];
            }

            if ($moved !== []) {
                $entity->forceFill(array_map(static fn (array $move): mixed => $move['to'], $moved))->save();
                $this->remember($entity, $moved, $said, $by);
            }

            return [$entity->fresh(), [], $moved];
        });
    }

    /** The fields an entity's history is kept for, which is every one a reader can read as of a date. */
    public static function dated(): array
    {
        return [...array_keys(self::IN_LAW), ...self::STATED, ...self::LIFECYCLE];
    }

    /**
     * Whether an entity's jurisdiction is a place in its country.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    public function placeProblems(?LegalEntity $entity, array $given): array
    {
        $id = array_key_exists('jurisdiction_id', $given) ? $given['jurisdiction_id'] : $entity?->jurisdiction_id;

        if ($id === null || $id === '') {
            return [];
        }

        $place = is_numeric($id) ? Jurisdiction::query()->whereKey((int) $id)->first() : null;
        $country = strtoupper((string) ($given['country_code'] ?? $entity?->country_code ?? ''));

        return match (true) {
            $place === null => ['unknown:jurisdiction_id'],
            $place->country_code !== null && $country !== '' && strtoupper((string) $place->country_code) !== $country => ['not_in_that_country:jurisdiction_id'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function differences(LegalEntity $entity, array $given): array
    {
        $moved = [];

        foreach ($given as $field => $value) {
            $now = self::plain($entity->getAttribute($field));
            $then = self::plain($value);

            if ($now !== $then) {
                $moved[$field] = ['from' => $now, 'to' => $then];
            }
        }

        return $moved;
    }

    /**
     * What a change to a registered company's identity still needs.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     * @return list<string>
     */
    private function authorityProblems(LegalEntity $entity, array $moved, Statement $said): array
    {
        $changed = array_keys(array_filter(
            array_intersect_key($moved, self::IN_LAW),
            static fn (array $move): bool => $move['from'] !== null,
        ));

        // Nobody has registered a planned company yet, so there is nothing on a register to depart
        // from: its name and form are still being decided.
        if ($entity->isPlanned() || $changed === []) {
            return $said->problemsFor((int) $entity->id, GovernanceActKind::all());
        }

        if ($said->isCorrection) {
            return $said->problemsFor((int) $entity->id, GovernanceActKind::all());
        }

        if ($said->causedByActId === null) {
            return array_map(static fn (string $field): string => 'needs_a_reason_or_a_decision:'.$field, $changed);
        }

        $problems = [];

        foreach ($changed as $field) {
            $problems = [...$problems, ...$said->problemsFor((int) $entity->id, self::IN_LAW[$field])];
        }

        if ($problems !== []) {
            return $problems;
        }

        /** @var LegalGovernanceAct $act */
        $act = LegalGovernanceAct::query()->where('legal_entity_id', $entity->id)->whereKey($said->causedByActId)->firstOrFail();

        if ($act->superseded_by_act_id !== null) {
            $problems[] = 'act_is_not_recorded:caused_by_act_id';
        }

        if (! $act->isRegistered()) {
            // The company decided it and the registrar has not. Until then the old name is its name.
            $problems[] = 'no_authority_has_registered_it:caused_by_act_id';
        }

        return [...$problems, ...self::departuresFrom($act, $moved)];
    }

    /**
     * Where a change here says something other than the decision it cites.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     * @return list<string>
     */
    private static function departuresFrom(LegalGovernanceAct $act, array $moved): array
    {
        $decided = RegisteredAmendments::changesIn($act);

        // An amendment described only in words says what it changed to whoever reads it, and there
        // is nothing in it to compare.
        if ($decided === []) {
            return [];
        }

        $changed = array_filter(array_intersect_key($moved, self::IN_LAW), static fn (array $move): bool => $move['from'] !== null);

        return array_values(array_map(
            static fn (string $field): string => 'not_what_was_decided:'.$field,
            array_keys(array_filter(
                $changed,
                static fn (array $move, string $field): bool => ($decided[$field] ?? '') !== (string) $move['to'],
                ARRAY_FILTER_USE_BOTH,
            )),
        ));
    }

    /**
     * What a planned company still needs to be a registered one, and a state to follow another.
     *
     * The database refuses both without their proof. Asked here first, so the answer is the list of
     * what is missing and not a constraint.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     * @return list<string>
     */
    private function lifecycleProblems(LegalEntity $entity, array $moved): array
    {
        $problems = [];

        if (isset($moved['kind'])) {
            $problems = $moved['kind']['to'] === LegalEntity::KIND_PLANNED
                ? ['a_registered_company_is_not_planned_again:kind']
                : array_map(
                    static fn (string $why): string => $why.':kind',
                    Promotion::readiness($entity, $this->governance)['problems'],
                );
        }

        if (isset($moved['status'])) {
            $problems = [...$problems, ...array_map(
                static fn (string $why): string => $why.':status',
                $this->governance->lifecycleReadiness($entity, (string) $moved['status']['to'])['problems'],
            )];

            if ($moved['status']['to'] === 'dissolved') {
                $inTheWay = LifecycleCases::inTheWayOfClosing((int) $entity->id);
                $problems = [
                    ...$problems,
                    ...($inTheWay['registrations'] === [] ? [] : ['a_registration_is_still_open:status']),
                    ...($inTheWay['stages'] === [] ? [] : ['a_step_of_closing_is_still_open:status']),
                ];
            }
        }

        return $problems;
    }

    /** @param  array<string, array{from: mixed, to: mixed}>  $moved */
    private function remember(LegalEntity $entity, array $moved, Statement $said, User $by): void
    {
        $dated = array_diff_key($moved, array_flip(self::OURS));
        // What was filled in was true all along and was not known. What changed was true until then.
        $filled = array_filter($dated, static fn (array $move): bool => $move['from'] === null);
        $changed = array_diff_key($dated, $filled);

        foreach ([
            LegalEntityChange::RECORDED => $filled,
            $said->isCorrection ? LegalEntityChange::CORRECTED : LegalEntityChange::CHANGED => $changed,
        ] as $action => $fields) {
            if ($fields === []) {
                continue;
            }

            $this->changes->write(
                $entity, LegalEntityChange::IDENTITY, (int) $entity->id, null, $action, $said, $by,
                material: array_diff(array_keys($fields), self::BEARS_ON_NO_DUTY) !== [],
                before: array_map(static fn (array $move): mixed => $move['from'], $fields),
                after: array_map(static fn (array $move): mixed => $move['to'], $fields),
            );
        }
    }

    /** One value as it is compared and kept: a date as its day, a blank as nothing. */
    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_string($value) && trim($value) === '' => null,
            is_numeric($value) && ! is_string($value) => $value,
            is_string($value) => trim($value),
            default => $value,
        };
    }
}
