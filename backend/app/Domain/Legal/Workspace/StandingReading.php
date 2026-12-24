<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;

/**
 * "What is this company's legal standing?" — answered from the records, or declared unknown.
 *
 * §27's R27.6 asks for the registrations, licences, establishments and dated legal facts an
 * entity holds, each with its provenance and its validity dates, and — the part that is the whole
 * point — *"naming explicitly which required registrations are absent rather than reporting
 * standing as clear."*
 *
 * ## The verdict this reading will not produce
 *
 * There is no `compliant`. Spec §35 is flat about it: *unknown is not compliant*. So the best
 * verdict available here is `no_open_items_on_record`, it is reachable only when every
 * jurisdiction the entity touches has an approved rule pack behind it, and the moment one does
 * not, the verdict is `unknown` with `no_legal_coverage` as its reason. A reader who is told
 * "nothing found" for a jurisdiction this platform has never researched has been told something
 * false in the most expensive possible way.
 *
 * ## Why the gap is named by topic and jurisdiction and not by a registration kind
 *
 * A registration's `kind` is free text by design — §6's reason: *"a jurisdiction can require a
 * registration kind nobody has met before, and adding one must not be a migration"* — and nothing
 * in a `registration_threshold` rule's payload names one (its payload is amount, unit,
 * measured_over, basis). So there is no recorded mapping from "this duty applies" to "this named
 * registration is required", and inventing one here would be inventing a legal obligation, which
 * is the first thing the owner's standing rules forbid.
 *
 * What *is* recorded is the pair the obligation engine wrote: a topic, a jurisdiction, and an
 * applicability of `yes` determined from a rule version in force. So a gap is reported as exactly
 * that pair — *a duty applies for this topic in this jurisdiction and no registration is on
 * record there* — which a reader can act on and which no step of invented.
 *
 * ## Sensitive facts are absent, not masked
 *
 * A shareholder, an ultimate beneficial owner, a director, a bank account, an accounting source
 * and an assigned advisor are `LegalFactKey::sensitiveKeys()`, and this reading carries **no
 * value and no count** for any of them — for any reader, whatever permissions they hold. It is
 * the same decision `ProtectedEvidence` took for stored rule traces and for the same reason: the
 * output of a reading on the AI path reaches a model prompt, a stored tool result, a log and an
 * export, and *"do not expose raw sensitive evidence values through stored rule traces, ordinary
 * API responses, logs, reports, exports or AI tools."* Masking on permission would be the wrong
 * shape here — the entitled reader's own screen is where they read a shareholder, through a
 * scoped permissioned read of the facts themselves, and the assistant is not that screen.
 *
 * The count goes too. `ProtectedEvidence`'s docblock says why in one line: *"a count of an
 * entity's shareholders discloses as surely as one of their names."* So the kind is reported as
 * on record and nothing further.
 */
final class StandingReading
{
    /** Every jurisdiction in scope has an approved pack and nothing is open against it. */
    public const NO_OPEN_ITEMS = 'no_open_items_on_record';

    /** Something is open: a lapsed registration, a breach, or a duty with no registration. */
    public const OPEN_ITEMS = 'open_items_on_record';

    /** At least one jurisdiction has no approved rule pack, so nothing can be concluded. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const VERDICTS = [self::NO_OPEN_ITEMS, self::OPEN_ITEMS, self::UNKNOWN];

    /** What a gap says in place of the kind of registration, where which tax it is for is kept back. */
    public const SOME_TAX = 'tax';

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly RulesInForce $rules,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Read standing for the legal entities in the caller's own scope.
     *
     * No entity-id argument. The scope is `LegalEntityContext` as the request resolved it, which
     * is the only thing that may decide which entities are read — §29's rule that a jurisdiction
     * filter is not an authorisation grant cuts both ways, and an argument naming an entity would
     * be an authorisation claim arriving from the model.
     *
     * @param  RegistrationDisclosure|null  $taxes  what whoever is answered may be told of registrations
     *                                              with tax authorities. Without it their list says of
     *                                              none which tax it is, and a gap still names the kind
     *                                              that lapsed, which is a duty and not the register.
     * @return array{as_of: string, verdict: string, reason: ?string, entities: list<array<string, mixed>>,
     *               gaps: list<array<string, mixed>>, coverage_unknown: list<array<string, mixed>>,
     *               evidence_complete: bool}
     */
    public function read(?CarbonImmutable $asOf = null, ?RegistrationDisclosure $taxes = null): array
    {
        $date = ($asOf ?? BusinessTime::today())->toDateString();

        $ids = $this->entities->ids();

        if ($ids === []) {
            return [
                'as_of' => $date,
                'verdict' => self::UNKNOWN,
                'reason' => 'no_legal_entity_in_scope',
                'entities' => [],
                'gaps' => [],
                'coverage_unknown' => [],
                'evidence_complete' => false,
            ];
        }

        /** @var list<LegalEntity> $entities */
        $entities = LegalEntity::query()
            ->with(['jurisdiction', 'registrations.jurisdiction', 'establishments'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->all();

        $read = [];
        $gaps = [];
        $uncovered = [];

        foreach ($entities as $entity) {
            // Each on its own day, where nobody asked about one.
            $day = $asOf === null ? $this->clock->date($entity) : CarbonImmutable::parse($date);
            $read[] = $this->oneEntity($entity, $day, $day->toDateString(), $gaps, $uncovered, $taxes);
        }

        // Coverage decides the verdict before any finding does. An entity whose jurisdiction this
        // platform has not researched cannot be reported as having nothing open, however empty
        // its own record looks, so this test comes first and `UNKNOWN` wins outright.
        $verdict = match (true) {
            $uncovered !== [] => self::UNKNOWN,
            $gaps !== [] => self::OPEN_ITEMS,
            default => self::NO_OPEN_ITEMS,
        };

        return [
            'as_of' => $date,
            'verdict' => $verdict,
            'reason' => $uncovered === [] ? null : 'no_legal_coverage',
            'entities' => $read,
            'gaps' => $gaps,
            'coverage_unknown' => $uncovered,
            // What `GroundingGate` is handed. Complete means every jurisdiction this entity
            // touches has an approved pack behind it — not that the answer is favourable.
            'evidence_complete' => $uncovered === [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $gaps
     * @param  list<array<string, mixed>>  $uncovered
     * @return array<string, mixed>
     */
    private function oneEntity(
        LegalEntity $entity,
        CarbonImmutable $asOf,
        string $date,
        array &$gaps,
        array &$uncovered,
        ?RegistrationDisclosure $taxes,
    ): array {
        $registrations = [];
        $registeredJurisdictions = [];

        foreach ($entity->registrations as $registration) {
            $lapsed = $this->hasLapsed($registration, $asOf);
            $isTax = LegalRegistrationKind::isTax((string) $registration->kind);
            $opens = ! $isTax || $taxes?->opensAt((int) $entity->id) === true;

            if ($registration->jurisdiction_id !== null) {
                $registeredJurisdictions[(int) $registration->jurisdiction_id] = true;
            }

            $registrations[] = ! $opens ? ['is_tax' => true, 'withheld' => $taxes?->why((int) $entity->id)['en'] ?? true] : [
                'registration_id' => (int) $registration->id,
                'kind' => (string) $registration->kind,
                // The number itself is a registration identifier an authority issued, not a
                // commercial secret, and a reader checking a filing needs it. It is `internal`
                // rather than `confidential`: it names a company's registration, not a person.
                'number' => $registration->number === null ? null : (string) $registration->number,
                'status' => (string) $registration->status,
                'jurisdiction' => $registration->jurisdiction?->code,
                'registered_on' => $registration->registered_on?->toDateString(),
                'effective_from' => $registration->effective_from?->toDateString(),
                'effective_to' => $registration->effective_to?->toDateString(),
                'in_force_on' => $lapsed === false,
                'lapsed' => $lapsed,
            ];

            if ($lapsed) {
                $gaps[] = [
                    'gap' => 'registration_lapsed',
                    'legal_entity_id' => (int) $entity->id,
                    'topic' => null,
                    'jurisdiction' => $registration->jurisdiction?->code,
                    'detail' => $opens || $taxes === null ? (string) $registration->kind : self::SOME_TAX,
                ];
            }
        }

        $establishments = [];

        foreach ($entity->establishments as $establishment) {
            $establishments[] = [
                'establishment_id' => (int) $establishment->id,
                'name' => (string) $establishment->name,
                'kind' => (string) $establishment->kind,
                'opened_on' => $establishment->opened_on?->toDateString(),
                'closed_on' => $establishment->closed_on?->toDateString(),
            ];
        }

        $jurisdictionIds = $this->jurisdictionsOf($entity);

        /*
         * The scope is not lifted here, and lifting it would have been the easy mistake.
         *
         * A country pack, its versions, its rules and the jurisdictions they govern are PUBLIC
         * legal knowledge — none of them carries `LegalEntityScoped`, as
         * `LegalEntityIsolationTest`'s own list of scoped models shows — so there is no scope over
         * them to lift. Lifting it would have widened every other read inside the callback for no
         * gain at all, and `LegalEntityScopeOptOutTest` keeps the set of places permitted to do
         * that deliberately short.
         */
        if ($jurisdictionIds === []) {
            // Nobody has said where it is, so there is no law to hold it against. A record with no
            // place on it looks as clean as one can, and it is the one about which least is known.
            $uncovered[] = [
                'legal_entity_id' => (int) $entity->id,
                'jurisdiction_id' => null,
                'why' => 'no_jurisdiction_is_on_record_for_this_entity',
            ];
        }

        foreach ($jurisdictionIds as $jurisdictionId) {
            if (! $this->rules->covers($jurisdictionId, $date)) {
                $uncovered[] = [
                    'legal_entity_id' => (int) $entity->id,
                    'jurisdiction_id' => $jurisdictionId,
                    'why' => 'no_approved_rule_pack_covers_this_jurisdiction_on_this_date',
                ];
            }
        }

        foreach ($this->dutiesWithoutARegistration($entity, $registeredJurisdictions) as $duty) {
            $gaps[] = $duty;
        }

        return [
            'legal_entity_id' => (int) $entity->id,
            'name' => $entity->displayName(),
            'kind' => (string) $entity->kind,
            'status' => (string) $entity->status,
            'country_code' => (string) $entity->country_code,
            'registrations' => $registrations,
            'establishments' => $establishments,
            'facts_on_record' => $this->factKindsOnRecord($entity, $asOf, $taxes),
        ];
    }

    /**
     * Which dated fact kinds this entity has on record, with provenance and validity dates — and
     * for a sensitive kind, that it is on record and nothing else.
     *
     * `ai_proposed` is reported as its own provenance rather than folded in with the rest.
     * `LegalFactKey::AUTHORITATIVE` deliberately excludes it, and §35's *an AI suggestion is not
     * law* is exactly this case: a fact this platform's own assistant proposed must never come
     * back as the company's standing on the next question.
     *
     * @return list<array<string, mixed>>
     */
    private function factKindsOnRecord(LegalEntity $entity, CarbonImmutable $asOf, ?RegistrationDisclosure $taxes): array
    {
        /** @var list<LegalEntityFact> $facts */
        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->effectiveOn($asOf)
            ->orderBy('fact_key')
            ->orderBy('effective_from')
            ->get()
            ->all();

        $out = [];

        foreach ($facts as $fact) {
            $key = (string) $fact->fact_key;

            $row = [
                'fact_key' => $key,
                'provenance' => (string) $fact->provenance,
                'is_proposal' => $fact->isProposal(),
                'effective_from' => $fact->effective_from?->toDateString(),
                'effective_to' => $fact->effective_to?->toDateString(),
                'verified_at' => $fact->verified_at?->toDateTimeString(),
            ];

            if (LegalFactKey::isSensitive($key)) {
                // On record, and that is the whole of it. No value, no count, no keys of the
                // value object — the shape of a shareholding discloses how many shareholders
                // there are.
                $row['value'] = null;
                $row['withheld'] = 'sensitive_party_not_carried_on_the_assistant_path';
                $out[] = $row;

                continue;
            }

            // That it is registered for no such tax is as much a matter of that register as that it is.
            $aboutATax = $key === LegalFactKey::HAS_NONE && LegalRegistrationKind::isTax((string) ($fact->value['what'] ?? ''))
                && $taxes?->opensAt((int) $entity->id) !== true;

            $row['value'] = $aboutATax ? null : $fact->value;
            $row['withheld'] = $aboutATax ? $taxes?->why((int) $entity->id)['en'] ?? true : null;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Topics the engine determined apply in a jurisdiction where this entity holds no
     * registration at all.
     *
     * Read off `legal_obligations` rather than recomputed: the engine decided applicability from
     * a rule version in force and wrote the determination down, and a second opinion here would
     * be a second engine. `applicability = 'yes'` only — an obligation the engine could not
     * evaluate is `unknown` and is a gap of a different kind, reported by `ObligationReading`.
     *
     * @param  array<int, true>  $registeredJurisdictions
     * @return list<array<string, mixed>>
     */
    private function dutiesWithoutARegistration(LegalEntity $entity, array $registeredJurisdictions): array
    {
        /** @var list<LegalObligation> $duties */
        $duties = LegalObligation::query()
            ->with('jurisdiction')
            ->where('legal_entity_id', $entity->id)
            ->where('applicability', 'yes')
            ->whereNotIn('jurisdiction_id', array_keys($registeredJurisdictions) ?: [0])
            ->orderBy('jurisdiction_id')
            ->orderBy('topic')
            ->get()
            ->all();

        $seen = [];
        $out = [];

        foreach ($duties as $duty) {
            $signature = $duty->jurisdiction_id.':'.$duty->topic;

            if (isset($seen[$signature])) {
                continue;
            }

            $seen[$signature] = true;

            $out[] = [
                'gap' => 'duty_applies_with_no_registration_on_record',
                'legal_entity_id' => (int) $entity->id,
                'topic' => (string) $duty->topic,
                'jurisdiction' => $duty->jurisdiction?->code,
                'detail' => null,
            ];
        }

        return $out;
    }

    /**
     * Where this entity is, legally: its own jurisdiction, its establishments' and its
     * registrations'.
     *
     * @return list<int>
     */
    private function jurisdictionsOf(LegalEntity $entity): array
    {
        $ids = [];

        if ($entity->jurisdiction_id !== null) {
            $ids[(int) $entity->jurisdiction_id] = true;
        }

        foreach ($entity->establishments as $establishment) {
            if ($establishment->jurisdiction_id !== null) {
                $ids[(int) $establishment->jurisdiction_id] = true;
            }
        }

        foreach ($entity->registrations as $registration) {
            if ($registration->jurisdiction_id !== null) {
                $ids[(int) $registration->jurisdiction_id] = true;
            }
        }

        return array_map(intval(...), array_keys($ids));
    }

    /**
     * Whether a registration has stopped covering the entity by the as-of date.
     *
     * A status of `expired`, `deregistered` or `suspended`, or an `effective_to` that has passed.
     * Both are checked because they are written by different hands: the status is a curator's
     * judgement and the date is the authority's, and a registration whose end date passed last
     * month while its status still says `active` is precisely the gap a reader needs to see.
     */
    private function hasLapsed(LegalEntityRegistration $registration, CarbonImmutable $asOf): bool
    {
        if (in_array((string) $registration->status, ['expired', 'deregistered', 'suspended'], true)) {
            return true;
        }

        $until = $registration->effective_to;

        return $until !== null && $until->lessThan($asOf);
    }
}
