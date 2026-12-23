<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\FactField;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\CompanyEvidence;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of an entity's dated facts.
 *
 * A fact is never edited. It is replaced by one that begins later, corrected by one that says the
 * first was wrong, ended where nothing follows it, or taken back. Each leaves the earlier row where
 * it was, closed, so that a past day still reads as it did and a filing that cited the row can still
 * be read against it.
 */
final class FactRegister
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * Record a fact, and close the row it replaces or corrects.
     *
     * @param  array<string, mixed>  $value
     * @param  ?int  $replaces  the row this one follows or corrects. For a kind that records one
     *                          state over time it is found where it is not named.
     * @return array{0: ?LegalEntityFact, 1: list<string>, 2: array<string, mixed>} the row, or what
     *                                                                              is wrong and the figures behind it
     */
    public function record(
        int $entityId,
        string $key,
        array $value,
        Statement $said,
        User $by,
        ?int $replaces = null,
        ?string $effectiveTo = null,
    ): array {
        $entity = $this->entity($entityId);

        if ($entity === null) {
            return [null, ['unknown:legal_entity'], []];
        }

        $problems = [
            ...LegalFactKey::problemsWith($key, $value),
            ...self::permissionProblems($key, $value, $by),
            ...self::provenanceProblems($said),
            ...$said->problemsFor($entityId, self::decisionsBehind($key)),
        ];

        if ($effectiveTo !== null) {
            $problems = [...$problems, ...match (true) {
                ! Statement::isDate($effectiveTo) => ['not_a_date:effective_to'],
                $effectiveTo < $said->effectiveOn => ['out_of_order:effective_to'],
                default => [],
            }];
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems)), []];
        }

        $value = FactField::written($key, $value);
        $problems = $this->referenceProblems($entity, $key, $value, $by) ?: self::againstTheRecord($entity, $key, $value, $said);

        if ($problems !== []) {
            return [null, $problems, []];
        }

        return $this->alone($entity, function (LegalEntity $entity) use ($key, $value, $said, $by, $replaces, $effectiveTo): array {
            [$earlier, $problems] = $this->whatItFollows($entity, $key, $value, $said, $replaces);

            if ($problems === []) {
                $problems = $this->capitalProblems($entity, $key, $value, $said, $earlier);
            }

            if ($problems !== []) {
                return [null, $problems, []];
            }

            // Correcting a row that something later already followed: the right one takes its place
            // in the middle, and ends where the wrong one did.
            $effectiveTo ??= $said->isCorrection ? $earlier?->effective_to?->toDateString() : null;
            // Filling in what was true before something already on record: it ran until that began.
            $next = $said->isCorrection ? null : $this->stateAfter($entity, $key, $value, $said->effectiveOn);
            $until = $next === null ? null : CarbonImmutable::parse($next->effective_from)->subDay()->toDateString();

            if ($until !== null && $effectiveTo !== null && $effectiveTo > $until) {
                return [null, ['out_of_order:effective_to'], []];
            }

            $effectiveTo ??= $until;

            $over = $key === LegalFactKey::SHAREHOLDER
                ? $this->overTheWhole($entity, $value, $said, $effectiveTo, $earlier)
                : null;

            if ($over !== null) {
                return [null, ['over_one_hundred:percentage'], $over];
            }

            $fact = $this->insert($entity, $key, $value, $said, $by, $effectiveTo);
            $action = LegalEntityChange::RECORDED;

            if ($earlier !== null) {
                $action = $this->close($earlier, $fact, $said, $by);
            }

            if ($next !== null) {
                $fact->forceFill(['superseded_by_id' => $next->id])->save();
            }

            $this->changes->write(
                $entity, LegalEntityChange::FACT, (int) $fact->id, $key, $action, $said, $by, material: true,
            );

            return [$fact, [], []];
        });
    }

    /**
     * A fact stopped being true, and nothing followed it: somebody left, a market was given up.
     *
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    public function end(int $entityId, int $factId, string $lastDay, ?string $note, User $by, ?int $causedByActId = null): array
    {
        return $this->closing($entityId, $factId, $by, function (LegalEntity $entity, LegalEntityFact $fact) use ($lastDay, $note, $by, $causedByActId): array {
            $said = new Statement($lastDay, sourceNote: $note, causedByActId: $causedByActId, dateField: 'effective_to');
            $problems = $said->problemsFor((int) $entity->id, self::decisionsBehind((string) $fact->fact_key));

            if ($problems === []) {
                $problems = match (true) {
                    $fact->superseded_by_id !== null => ['already_replaced:fact'],
                    $lastDay < $fact->effective_from->toDateString() => ['out_of_order:effective_to'],
                    default => [],
                };
            }

            if ($problems !== []) {
                return [null, $problems];
            }

            $fact->forceFill(['effective_to' => $lastDay, 'closed_by' => $by->id, 'closing_note' => $note])->save();
            $this->changes->write(
                $entity, LegalEntityChange::FACT, (int) $fact->id, (string) $fact->fact_key, LegalEntityChange::ENDED, $said, $by, material: true,
            );

            return [$fact->fresh(), []];
        });
    }

    /**
     * A fact was recorded in error and was never true, so what it replaced stands again.
     *
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    public function withdraw(int $entityId, int $factId, string $reason, User $by): array
    {
        return $this->closing($entityId, $factId, $by, function (LegalEntity $entity, LegalEntityFact $fact) use ($reason, $by): array {
            // Asked once it is known whose fact this is, or the answer would tell a fact that is not
            // here from one that is.
            if (trim($reason) === '') {
                return [null, ['missing:reason']];
            }

            $dayBefore = $fact->effective_from->copy()->subDay()->toDateString();
            // What this row closed runs on to wherever this row ran. One that had already ended
            // before this began ended for a reason of its own.
            [$closedByThis, $endedBefore] = $this->replacedBy($fact)->partition(
                static fn (LegalEntityFact $before): bool => $before->effective_to?->toDateString() === $dayBefore,
            );

            if ($this->wouldPassTheWhole($entity, $closedByThis, $fact)) {
                return [null, ['over_one_hundred:fact']];
            }

            $closedByThis->each(static fn (LegalEntityFact $before): bool => $before->forceFill([
                'superseded_by_id' => $fact->superseded_by_id, 'effective_to' => $fact->effective_to,
            ])->save());
            $endedBefore->each(static fn (LegalEntityFact $before): bool => $before->forceFill([
                'superseded_by_id' => $fact->superseded_by_id,
            ])->save());

            $fact->forceFill(['withdrawn_at' => CarbonImmutable::now(), 'closed_by' => $by->id, 'closing_note' => trim($reason)])->save();
            $this->changes->write(
                $entity, LegalEntityChange::FACT, (int) $fact->id, (string) $fact->fact_key, LegalEntityChange::WITHDRAWN,
                new Statement($fact->effective_from->toDateString()), $by, material: true,
            );

            return [$fact->fresh(), []];
        });
    }

    /**
     * Somebody checked a recorded fact against its evidence.
     *
     * Not a new fact: the same row, with the name of who checked it beside the name of who wrote it.
     * A model's proposal is not checked into being true. A person records what they read.
     *
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    public function verify(int $entityId, int $factId, User $by, ?int $evidenceDocumentId = null): array
    {
        return $this->closing($entityId, $factId, $by, function (LegalEntity $entity, LegalEntityFact $fact) use ($by, $evidenceDocumentId): array {
            $said = new Statement($fact->effective_from->toDateString(), LegalFactKey::VERIFIED, evidenceDocumentId: $evidenceDocumentId);
            $problems = match (true) {
                $fact->isProposal() => ['a_proposal_is_recorded_by_a_person:provenance'],
                $fact->provenance === LegalFactKey::VERIFIED => ['already_verified:provenance'],
                default => $said->problemsFor((int) $entity->id),
            };

            if ($problems !== []) {
                return [null, $problems];
            }

            $fact->forceFill([
                'provenance' => LegalFactKey::VERIFIED,
                'verified_by' => $by->id,
                'verified_at' => CarbonImmutable::now(),
                'evidence_document_id' => $evidenceDocumentId ?? $fact->evidence_document_id,
            ])->save();
            // A rule reads most facts alike whoever stands behind them. What a business does and where
            // it sells it reads only once somebody has checked, so checking one of those changes answers.
            $this->changes->write(
                $entity, LegalEntityChange::FACT, (int) $fact->id, (string) $fact->fact_key, LegalEntityChange::VERIFIED, $said, $by,
                material: LegalFactKey::needsVerification((string) $fact->fact_key),
            );

            return [$fact->fresh(), []];
        });
    }

    /**
     * The kinds of decision that can lead to a fact of this kind.
     *
     * @return list<string>
     */
    public static function decisionsBehind(string $key): array
    {
        return array_values(array_filter(
            GovernanceActKind::all(),
            static fn (string $kind): bool => in_array($key, GovernanceActKind::mayCause($kind), true),
        ));
    }

    /**
     * Do this with nobody else writing to the entity, so that two people adding a holding at once
     * are each measured against the other's.
     *
     * @template T
     *
     * @param  Closure(LegalEntity): T  $work
     * @return T
     */
    public function alone(LegalEntity $entity, Closure $work): mixed
    {
        return DB::transaction(static fn (): mixed => $work(
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->firstOrFail(),
        ));
    }

    /** One of the entity's own facts, as the reader's scope reaches it. What a document says is decided with the document. */
    public function find(int $entityId, int $factId): ?LegalEntityFact
    {
        return LegalEntityFact::query()->where('legal_entity_id', $entityId)->aboutTheEntity()->whereKey($factId)->first();
    }

    /** Write the row. The caller has checked it, and holds the entity. */
    public function insert(LegalEntity $entity, string $key, array $value, Statement $said, User $by, ?string $effectiveTo = null): LegalEntityFact
    {
        $now = CarbonImmutable::now();

        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => $said->provenance,
            'effective_from' => $said->effectiveOn,
            'effective_to' => $effectiveTo,
            'recorded_at' => $now,
            'recorded_by' => $by->id,
            'source_note' => $said->sourceNote,
            'evidence_document_id' => $said->evidenceDocumentId,
            'caused_by_act_id' => $said->causedByActId,
            'verified_by' => $said->isVerified() ? $by->id : null,
            'verified_at' => $said->isVerified() ? $now : null,
        ]);

        return $fact;
    }

    /** Close the row a new one follows or corrects, and say which it was. */
    public function close(LegalEntityFact $earlier, LegalEntityFact $by, Statement $said, User $person): string
    {
        if ($earlier->isProposal()) {
            $earlier->forceFill(['superseded_by_id' => $by->id])->save();

            return LegalEntityChange::RECORDED;
        }

        if (! $said->isCorrection) {
            $earlier->forceFill([
                'superseded_by_id' => $by->id,
                'effective_to' => min($earlier->effective_to?->toDateString() ?? $said->dayBefore(), $said->dayBefore()),
                'closed_by' => $person->id,
            ])->save();

            return LegalEntityChange::REPLACED;
        }

        $replaced = $this->replacedBy($earlier);

        if ($earlier->superseded_by_id !== null) {
            $by->forceFill(['superseded_by_id' => $earlier->superseded_by_id])->save();
        }

        $earlier->forceFill([
            'superseded_by_id' => $by->id,
            'withdrawn_at' => CarbonImmutable::now(),
            'closed_by' => $person->id,
            'closing_note' => $said->reason,
        ])->save();

        // What the wrong row had replaced ran until the right one begins.
        $replaced->each(static fn (LegalEntityFact $before): bool => $before->forceFill([
            'superseded_by_id' => $by->id,
            'effective_to' => $said->dayBefore(),
        ])->save());

        return LegalEntityChange::CORRECTED;
    }

    /** The entity, where the reader's scope reaches it. */
    public function entity(int $entityId): ?LegalEntity
    {
        return $this->entities->allows($entityId) ? LegalEntity::query()->whereKey($entityId)->first() : null;
    }

    /** @return list<string> */
    private static function provenanceProblems(Statement $said): array
    {
        return match (true) {
            ! in_array($said->provenance, LegalFactKey::PROVENANCES, true) => ['unknown:provenance'],
            // A model extracted it and no person has looked. A write by a person cannot say so.
            $said->provenance === LegalFactKey::AI_PROPOSED => ['not_recordable_by_a_person:ai_proposed'],
            default => [],
        };
    }

    /**
     * Whether what the value points at exists, and whether this person may point at it.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    public function referenceProblems(LegalEntity $entity, string $key, array $value, User $by): array
    {
        $problems = [];

        foreach ($value as $field => $given) {
            if ($given === null || $given === '') {
                continue;
            }

            $found = match (FactField::typeOf($key, (string) $field)) {
                // One company naming another as its owner is a statement about both, so the writer
                // has to reach both. An id out of reach and one that never existed read alike.
                FactField::ENTITY => (int) $given !== (int) $entity->id && $this->entities->isGranted((int) $given),
                FactField::USER => User::query()->whereKey((int) $given)->exists(),
                FactField::JURISDICTION => Jurisdiction::query()->where('code', (string) $given)->exists(),
                FactField::RULE_VERSION => LegalRuleVersion::query()->real()->whereIn('status', LegalRuleVersion::READABLE)->whereKey((int) $given)->exists(),
                default => true,
            };

            if (! $found) {
                $problems[] = 'unknown:'.$field;
            }
        }

        return $problems === [] ? self::placeProblems($value) : $problems;
    }

    /**
     * Whether what is said takes a right that recording a fact does not bring.
     *
     * That a company is registered for no such tax is said by whoever may say that it is. A duty can
     * fall away on either.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    private static function permissionProblems(string $key, array $value, User $by): array
    {
        return $key === LegalFactKey::HAS_NONE && LegalRegistrationKind::isTax(is_string($value['what'] ?? null) ? $value['what'] : '')
            && ! $by->hasPermission(Permissions::TAX_MANAGE_REGISTRATIONS)
                ? ['takes_the_right_to_manage_tax_registrations:what']
                : [];
    }

    /**
     * Whether somebody says the company has none of what is on its own record that day.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    private static function againstTheRecord(LegalEntity $entity, string $key, array $value, Statement $said): array
    {
        return $key === LegalFactKey::HAS_NONE && Statement::isDate($said->effectiveOn) && CompanyEvidence::isOnRecord($entity, $value, $said->effectiveOn)
            ? ['it_is_on_record:what']
            : [];
    }

    /**
     * A place inside a country, and that country: they have to be the same one.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    private static function placeProblems(array $value): array
    {
        if (($value['country'] ?? null) === null || ($value['jurisdiction_code'] ?? null) === null) {
            return [];
        }

        $country = Jurisdiction::query()->where('code', $value['jurisdiction_code'])->value('country_code');

        return $country === null || strtoupper((string) $country) === strtoupper((string) $value['country'])
            ? []
            : ['not_in_that_country:jurisdiction_code'];
    }

    /**
     * The row a new one follows, and why it cannot follow it.
     *
     * @param  array<string, mixed>  $value
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    private function whatItFollows(LegalEntity $entity, string $key, array $value, Statement $said, ?int $replaces): array
    {
        $earlier = $replaces === null
            ? $this->stateInForce($entity, $key, $value, $said->effectiveOn)
            : $this->find((int) $entity->id, $replaces);

        if ($replaces !== null && ($earlier === null || (string) $earlier->fact_key !== $key)) {
            return [null, ['unknown:supersedes']];
        }

        if ($earlier === null) {
            return $said->isCorrection ? [null, ['missing:supersedes']] : [null, []];
        }

        // Named by the writer, a row that something has followed is not the one they mean. Found by the
        // day, it is the one that stood then, and what is recorded now goes in after it.
        if ($earlier->withdrawn_at !== null || ($replaces !== null && $earlier->superseded_by_id !== null && ! $said->isCorrection)) {
            return [null, ['already_replaced:supersedes']];
        }

        if ($earlier->isProposal()) {
            return [$earlier, []];
        }

        if ($said->isCorrection && $earlier->superseded_by_id !== null && $said->effectiveOn > $earlier->effective_to?->toDateString()) {
            return [null, ['out_of_order:effective_from']];
        }

        if (! $said->isCorrection && $said->effectiveOn <= $earlier->effective_from->toDateString()) {
            // It cannot have been true until the day before it began. Either the date is wrong or
            // the earlier row was, and only the person writing knows which.
            return [null, ['dated_on_or_before_what_it_replaces:effective_from']];
        }

        $began = $said->isCorrection
            ? $this->replacedBy($earlier)->max(static fn (LegalEntityFact $before): string => $before->effective_from->toDateString())
            : null;

        if ($began !== null && $said->effectiveOn <= $began) {
            return [null, ['dated_on_or_before_what_it_replaces:effective_from']];
        }

        return [$earlier, []];
    }

    /**
     * The row in force of the same state, for a kind that records one.
     *
     * @param  array<string, mixed>  $value
     */
    private function stateInForce(LegalEntity $entity, string $key, array $value, string $on): ?LegalEntityFact
    {
        if (! LegalFactKey::recordsOneStateOverTime($key)) {
            return null;
        }

        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($key)
            ->authoritative()
            ->effectiveOn($on)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->first(static fn (LegalEntityFact $row): bool => LegalFactKey::isTheSameState($key, $row->value ?? [], $value));
    }

    /** The first row of the same state that begins after a day, for the kinds that keep one state. */
    private function stateAfter(LegalEntity $entity, string $key, array $value, string $on): ?LegalEntityFact
    {
        if (! LegalFactKey::recordsOneStateOverTime($key)) {
            return null;
        }

        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($key)
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->whereDate('effective_from', '>', $on)
            ->orderBy('effective_from')->orderBy('id')
            ->get()
            ->first(static fn (LegalEntityFact $row): bool => LegalFactKey::isTheSameState($key, $row->value ?? [], $value));
    }

    /**
     * The rows a given one had replaced. More than one where a holding passed whole to somebody who
     * already held something: both of theirs became this.
     *
     * @return Collection<int, LegalEntityFact>
     */
    private function replacedBy(LegalEntityFact $fact): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $fact->legal_entity_id)
            ->where('superseded_by_id', $fact->id)
            ->whereNull('withdrawn_at')
            ->where('provenance', '!=', LegalFactKey::AI_PROPOSED)
            ->orderBy('id')
            ->get()->toBase();
    }

    /**
     * Whether holdings that stand again, because what replaced them is taken back, no longer fit.
     *
     * Half of a transfer taken back on its own would leave the same shares with both of them.
     *
     * @param  Collection<int, LegalEntityFact>  $again
     */
    private function wouldPassTheWhole(LegalEntity $entity, Collection $again, LegalEntityFact $taken): bool
    {
        if ($taken->fact_key !== LegalFactKey::SHAREHOLDER || $again->isEmpty()) {
            return false;
        }

        $together = $again->reduce(
            static fn (BigDecimal $sum, LegalEntityFact $row): BigDecimal => $sum->plus(FactField::decimal($row->value['percentage'] ?? null) ?? 0),
            BigDecimal::zero(),
        );

        return OwnershipRegister::overTheWhole(
            (int) $entity->id,
            ['percentage' => (string) $together] + ($again->first()->value ?? []),
            $taken->effective_from->toDateString(),
            $taken->effective_to?->toDateString(),
            [(int) $taken->id, ...$again->map(static fn (LegalEntityFact $row): int => (int) $row->id)->all()],
        ) !== null;
    }

    /**
     * A company's capital is stated in its own currency, and changes because somebody decided it.
     *
     * The first figure recorded needs no decision here: it is what the company's papers already say.
     * A correction needs none either, only its reason.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    private function capitalProblems(LegalEntity $entity, string $key, array $value, Statement $said, ?LegalEntityFact $earlier): array
    {
        if ($key !== LegalFactKey::SHARE_CAPITAL) {
            return [];
        }

        $problems = [];

        if ($entity->functional_currency === null) {
            $problems[] = 'the_currency_of_its_books_is_not_recorded';
        } elseif ($value['currency'] !== $entity->functional_currency) {
            $problems[] = 'not_the_functional_currency:currency';
        }

        $issued = FactField::decimal($value['amount'] ?? null);
        $authorised = FactField::decimal($value['authorised_amount'] ?? null);
        $paid = FactField::decimal($value['paid_up_amount'] ?? null);

        if ($issued !== null && $authorised !== null && $issued->isGreaterThan($authorised)) {
            $problems[] = 'more_than_was_authorised:amount';
        }

        if ($issued !== null && $paid !== null && $paid->isGreaterThan($issued)) {
            $problems[] = 'more_than_was_issued:paid_up_amount';
        }

        if ($earlier !== null && ! $said->isCorrection && $said->causedByActId === null) {
            $problems[] = 'missing:caused_by_act_id';
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{class: ?string, on: string, total: string, limit: string}|null
     */
    private function overTheWhole(LegalEntity $entity, array $value, Statement $said, ?string $effectiveTo, ?LegalEntityFact $earlier): ?array
    {
        $corrected = $earlier !== null && $said->isCorrection;
        // What will end the day before: the row this follows, or those the wrong row had.
        $ending = $corrected ? $this->replacedBy($earlier) : collect($earlier === null ? [] : [$earlier]);

        return OwnershipRegister::overTheWhole(
            (int) $entity->id,
            $value,
            $said->effectiveOn,
            $effectiveTo,
            $corrected ? [(int) $earlier->id] : [],
            $ending->mapWithKeys(static fn (LegalEntityFact $row): array => [(int) $row->id => $said->dayBefore()])->all(),
        );
    }

    /**
     * Find a row nobody has taken back, and do this to it.
     *
     * @param  Closure(LegalEntity, LegalEntityFact): array{0: ?LegalEntityFact, 1: list<string>}  $work
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    private function closing(int $entityId, int $factId, User $by, Closure $work): array
    {
        $entity = $this->entity($entityId);

        if ($entity === null) {
            return [null, ['unknown:legal_entity']];
        }

        return $this->alone($entity, function (LegalEntity $entity) use ($factId, $by, $work): array {
            $fact = $this->find((int) $entity->id, $factId);
            $problems = match (true) {
                $fact === null => ['unknown:fact'],
                $fact->withdrawn_at !== null => ['already_withdrawn:fact'],
                default => self::permissionProblems((string) $fact->fact_key, (array) $fact->value, $by),
            };

            return $problems !== [] || $fact === null ? [null, $problems] : $work($entity, $fact);
        });
    }
}
