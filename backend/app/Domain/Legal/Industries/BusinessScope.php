<?php

declare(strict_types=1);

namespace App\Domain\Legal\Industries;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Rules\RuleReach;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a legal entity does and which countries it deals with, on a date.
 *
 * The five kinds of fact a rule may only be answered from once somebody has checked them. They are
 * ordinary dated facts and stay in the one table; what is here is the reading that keeps a licence
 * apart from a practice, and the three things a person does to them: record one, confirm it against
 * something, and say when it stopped.
 */
final readonly class BusinessScope
{
    public const LICENSED_AND_CARRIED_ON = 'licensed_and_carried_on';

    /** Carried on, and no confirmed licence says it may be. A gap in the record, not an offence. */
    public const NO_LICENCE_ON_RECORD = 'no_licence_on_record';

    public const LICENSED_ONLY = 'licensed_only';

    /** Recorded by somebody and checked by nobody, so no rule reads it yet. */
    public const NOT_CONFIRMED = 'not_confirmed';

    /** @var list<string> */
    public const STANDINGS = [
        self::LICENSED_AND_CARRIED_ON, self::NO_LICENCE_ON_RECORD, self::LICENSED_ONLY, self::NOT_CONFIRMED,
    ];

    public function __construct(private FactRegister $facts, private ChangeLog $changes, private AuditLogger $audit) {}

    /**
     * What the entity does, one row for each activity, the licence and the practice kept apart.
     *
     * @return list<array{code: string|null, label: string, standing: string, licensed: list<LegalEntityFact>, actual: list<LegalEntityFact>}>
     */
    public static function activities(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $rows = [];

        foreach (self::facts($entity, $asOf, RuleReach::ACTIVITY_FACTS) as $fact) {
            $value = is_array($fact->value) ? $fact->value : [];
            $code = is_string($value['code'] ?? null) && trim($value['code']) !== '' ? trim($value['code']) : null;
            $label = trim((string) ($value['label'] ?? ''));
            $key = $code ?? 'uncoded:'.mb_strtolower($label);

            $rows[$key] ??= ['code' => $code, 'label' => $label, 'licensed' => [], 'actual' => []];
            $rows[$key][$fact->fact_key === LegalFactKey::LICENSED_ACTIVITY ? 'licensed' : 'actual'][] = $fact;
        }

        ksort($rows);

        return array_map(static fn (array $row): array => [
            ...$row,
            'standing' => self::standing(self::confirmed($row['licensed']), self::confirmed($row['actual'])),
        ], array_values($rows));
    }

    /**
     * The activities a rule may be answered from: coded, and checked by somebody.
     *
     * @param  list<array{code: string|null, standing: string}>  $activities
     * @return list<string>
     */
    public static function readByRules(array $activities): array
    {
        return array_values(array_filter(array_map(
            static fn (array $row): ?string => $row['standing'] === self::NOT_CONFIRMED ? null : $row['code'],
            $activities,
        )));
    }

    /**
     * The countries it sells into and buys from.
     *
     * @return Collection<int, LegalEntityFact>
     */
    public static function markets(LegalEntity $entity, CarbonImmutable $asOf): Collection
    {
        return self::facts($entity, $asOf, RuleReach::MARKET_FACTS);
    }

    /**
     * Record something the entity does, or a country it deals with.
     *
     * @param  array<string, mixed>  $value
     * @return array{0: LegalEntityFact|null, 1: list<string>}
     */
    public function record(
        LegalEntity $entity,
        string $kind,
        array $value,
        CarbonImmutable $from,
        ?string $checkedAgainst,
        User $by,
    ): array {
        if (! LegalFactKey::needsVerification($kind)) {
            return [null, ['the_kind_is_not_one_of_ours']];
        }

        $problems = array_map(
            static fn (string $problem): string => match (explode(':', $problem)[0]) {
                'missing' => 'something_required_is_missing:'.explode(':', $problem)[1],
                'not_a_country_code' => 'the_country_is_not_a_code',
                default => $problem,
            },
            LegalFactKey::problemsWith($kind, $value),
        );

        if ($problems === [] && self::alreadyOnRecord($entity, $kind, $value, $from)) {
            $problems[] = 'it_is_already_on_record_for_that_date';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        [$fact, $refused] = $this->facts->record((int) $entity->id, $kind, $value, new Statement(
            $from->toDateString(),
            $checkedAgainst === null ? LegalFactKey::ASSERTED : LegalFactKey::VERIFIED,
            $checkedAgainst,
        ), $by);

        if ($fact instanceof LegalEntityFact) {
            $this->audit->log('legal.fact.recorded', $fact, [], [
                'legal_entity_id' => (int) $entity->id,
                'fact_key' => $kind,
                'provenance' => $fact->provenance,
            ], $by);
        }

        // The register names a region it does not know by the box it was typed in.
        return [$fact, array_map(
            static fn (string $problem): string => $problem === 'unknown:jurisdiction_code' ? 'the_region_is_not_on_the_register' : $problem,
            $refused,
        )];
    }

    /**
     * Say that somebody checked a recorded fact, and against what.
     *
     * The same row, because the fact has not changed: who stands behind it has. What a model
     * proposed is another matter, and a person records that as a fact of their own beside it.
     *
     * @return array{0: LegalEntityFact|null, 1: list<string>}
     */
    public function confirm(LegalEntityFact $fact, ?string $checkedAgainst, User $by): array
    {
        $against = trim((string) $checkedAgainst);

        $problems = array_keys(array_filter([
            'it_is_already_confirmed' => $fact->provenance === LegalFactKey::VERIFIED,
            'say_what_it_was_checked_against' => $against === '',
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $entity = LegalEntity::query()->findOrFail($fact->legal_entity_id);

        return [$this->facts->alone($entity, function (LegalEntity $entity) use ($fact, $against, $by): LegalEntityFact {
            $was = $fact->provenance;
            $signed = [
                'provenance' => LegalFactKey::VERIFIED,
                'confidence' => null,
                // What it was checked against first, and whatever was noted when it was recorded.
                'source_note' => trim($against."\n".$fact->source_note),
                'verified_by' => $by->id,
                'verified_at' => CarbonImmutable::now(),
            ];

            if ($fact->isProposal()) {
                $kept = $fact->replicate(['superseded_by_id'])
                    ->forceFill([...$signed, 'recorded_by' => $by->id, 'recorded_at' => CarbonImmutable::now()]);
                $kept->save();
                $fact->forceFill(['superseded_by_id' => $kept->id])->save();
                $fact = $kept;
            } else {
                $fact->forceFill($signed)->save();
            }

            // A rule reads these once somebody has checked them, and not before.
            $this->changes->write(
                $entity, LegalEntityChange::FACT, (int) $fact->id, (string) $fact->fact_key,
                $was === LegalFactKey::AI_PROPOSED ? LegalEntityChange::RECORDED : LegalEntityChange::VERIFIED,
                new Statement($fact->effective_from->toDateString(), LegalFactKey::VERIFIED, $against), $by, material: true,
            );

            $this->audit->log('legal.fact.confirmed', $fact, [], [
                'legal_entity_id' => (int) $fact->legal_entity_id,
                'fact_key' => $fact->fact_key,
                'was' => $was,
            ], $by);

            return $fact;
        }), []];
    }

    /**
     * Say when it stopped. The row stays: what was true in March stays true of March.
     *
     * @return array{0: LegalEntityFact|null, 1: list<string>}
     */
    public function end(LegalEntityFact $fact, CarbonImmutable $lastDay, User $by): array
    {
        $on = $lastDay->toDateString();

        $problems = array_keys(array_filter([
            'it_has_already_ended' => $fact->effective_to !== null,
            'it_ended_before_it_began' => $fact->effective_from?->toDateString() > $on,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        [$ended] = $this->facts->end((int) $fact->legal_entity_id, (int) $fact->id, $on, null, $by);

        // Followed or taken back by somebody else since this was read: it has ended all the same.
        if (! $ended instanceof LegalEntityFact) {
            return [null, ['it_has_already_ended']];
        }

        $this->audit->log('legal.fact.ended', $ended, [], [
            'legal_entity_id' => (int) $fact->legal_entity_id,
            'fact_key' => $fact->fact_key,
            'effective_to' => $on,
        ], $by);

        return [$ended, []];
    }

    private static function standing(bool $licensed, bool $actual): string
    {
        return match (true) {
            $licensed && $actual => self::LICENSED_AND_CARRIED_ON,
            $actual => self::NO_LICENCE_ON_RECORD,
            $licensed => self::LICENSED_ONLY,
            default => self::NOT_CONFIRMED,
        };
    }

    /** @param  list<LegalEntityFact>  $facts */
    private static function confirmed(array $facts): bool
    {
        foreach ($facts as $fact) {
            if ($fact->provenance === LegalFactKey::VERIFIED) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function alreadyOnRecord(LegalEntity $entity, string $kind, array $value, CarbonImmutable $from): bool
    {
        $names = static fn (array $of): array => array_map(
            static fn (string $field): string => mb_strtolower(trim((string) ($of[$field] ?? ''))),
            in_array($kind, RuleReach::ACTIVITY_FACTS, true)
                ? [($of['code'] ?? '') === '' ? 'label' : 'code']
                : ['country', 'jurisdiction_code'],
        );

        return self::facts($entity, $from, [$kind])->contains(
            static fn (LegalEntityFact $fact): bool => ! $fact->isProposal()
                && $names(is_array($fact->value) ? $fact->value : []) === $names($value),
        );
    }

    /**
     * Every row of these kinds in force on a date, a proposal somebody has settled left out.
     *
     * @param  list<string>  $kinds
     * @return Collection<int, LegalEntityFact>
     */
    private static function facts(LegalEntity $entity, CarbonImmutable $asOf, array $kinds): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', $kinds)
            ->effectiveOn($asOf)
            ->where(static fn ($open) => $open
                ->where('provenance', '<>', LegalFactKey::AI_PROPOSED)
                ->orWhereNull('superseded_by_id'))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();
    }
}
