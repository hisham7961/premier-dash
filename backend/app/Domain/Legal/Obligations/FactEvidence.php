<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\HeldSet;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RulePlace;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\SetCompleteness;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;

/**
 * What this platform actually knows about an entity, in the shape a rule may read.
 *
 * {@see RuleInputs} declares where each input comes from - `fact`, `derived`, `supplied`, `sale`,
 * `record` or `entity` - and this is the entity half: it reads dated rows from `legal_entity_facts` and renders
 * them as evidence for {@see RuleEvaluator}, it hands a `derived` input to {@see DerivedFigures}, which
 * adds up what the entity's books say over the window the rule named, and it hands an `entity` input to
 * {@see CompanyEvidence}, which reads its form, its registrations and its places. `supplied` belongs to whoever
 * is asking (a simulator), and neither `sale` nor `record` is a question asked of an entity at all.
 *
 * ## An input nobody can answer is left out, deliberately
 *
 * The temptation is to fill a gap with a zero, an empty string or a `false`. Every one of those is a
 * claim: "this entity has no employees" is a different statement from "nobody recorded how many
 * employees this entity has", and a threshold rule reading the first would answer `no` where the
 * truth is `unknown`. So a gap is an absence here, the evaluator lists it under `missing`, and the
 * verdict comes back `unknown` - which §9 requires and §4 repeats ("No coverage means unknown, not
 * 100% compliance"). Every gap is returned with a named reason, so a screen can say which fact is
 * wanted instead of showing an unexplained shrug.
 *
 * ## Only facts somebody stands behind
 *
 * `authoritative()` excludes `ai_proposed`, so an AI's reading of a document cannot answer a rule
 * that decides an obligation. §7 keeps a proposal apart from a verified fact, and the whole value of
 * that separation is lost if the engine reads both. A proposal a person verifies becomes `verified`
 * and is then read like any other fact - the gate is review, not provenance for its own sake.
 *
 * ## Which field of a fact answers which input
 *
 * A rule input names a `fact_key` but not a field, and {@see RuleInputs} will not accept one: its key
 * list is closed. So the mapping lives here, in {@see self::ANSWERS}, as a written table rather than a
 * guess made per call - one field per fact kind and type, chosen because it is the field that
 * identifies the thing rather than describes it. `licensed_activity` answers a string from `code` and
 * never from `label`, because comparing a free-text label is the assumed classification §7 forbids.
 *
 * ## One row, or several
 *
 * Three fact kinds record one state over time - how many employees, which tax classification, which
 * fiscal period - and for those the newest row in force is the answer. The other fourteen record one
 * row per thing: four shareholders are four rows. Asking such a kind for a single value is
 * ambiguous, and answering from the newest row would let "do you sell to Germany?" come back `no`
 * because Germany was recorded second. So a scalar read of a multi-row kind is answered only when
 * exactly one row is in force; otherwise it is a gap. Those kinds still answer `integer` - how many -
 * which is what a threshold on them actually asks.
 *
 * A rule that needs "any of ours is in this list" cannot be written at all today: the evaluator's
 * `in` compares one held value against a list of literals, not a set against a set. That is a limit
 * of the expression language, recorded in the tracker, not something evidence gathering can paper
 * over.
 *
 * ## A fact of one country is no answer to a rule of another
 *
 * How an entity is classified for tax, how many people it employs, what it is licensed to do: each
 * is recorded for a place, and several stand side by side. So the evidence is asked with the place of
 * the rule. What was recorded for that place answers, else what was recorded for no place, and where
 * there is only something about elsewhere the answer is that nobody has said it for here.
 *
 * ## The legal clock
 *
 * Facts are read as of a date, not as of now. An obligation for Q1 is decided on what was true in Q1,
 * which is the only way §9's "Preserve obligations already filed under historical versions" can mean
 * anything: re-running the engine for a past period must give the same answer it gave then, and it
 * can only do that if both the rule version and the facts are read at that date.
 */
final class FactEvidence
{
    /**
     * The field of each fact kind that answers an input of each type.
     *
     * Absence is deliberate: a kind that cannot honestly answer a type is not listed for it, and an
     * input asking for it gets a named gap. `integer` is absent throughout except where the kind
     * carries a real count, because for the multi-row kinds the count is the row count, not a field.
     *
     * @var array<string, array<string, string>>
     */
    private const ANSWERS = [
        LegalFactKey::SHAREHOLDER => [
            RuleInputs::STRING => 'name',
            RuleInputs::DECIMAL => 'percentage',
            RuleInputs::BOOLEAN => 'is_entity',
            RuleInputs::COUNTRY_CODE => 'country',
        ],
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => [
            RuleInputs::STRING => 'name',
            RuleInputs::DECIMAL => 'percentage',
            RuleInputs::COUNTRY_CODE => 'nationality',
        ],
        LegalFactKey::DIRECTOR => [
            RuleInputs::STRING => 'role',
            RuleInputs::DATE => 'appointed_on',
            RuleInputs::COUNTRY_CODE => 'nationality',
        ],
        LegalFactKey::BANK_ACCOUNT => [
            RuleInputs::STRING => 'bank_name',
            RuleInputs::COUNTRY_CODE => 'country',
        ],
        LegalFactKey::ACCOUNTING_SOURCE => [
            RuleInputs::STRING => 'kind',
        ],
        LegalFactKey::ASSIGNED_ADVISOR => [
            RuleInputs::STRING => 'discipline',
            RuleInputs::DATE => 'engaged_on',
        ],
        LegalFactKey::LICENSED_ACTIVITY => [
            RuleInputs::STRING => 'code',
        ],
        LegalFactKey::ACTUAL_ACTIVITY => [
            RuleInputs::STRING => 'code',
        ],
        LegalFactKey::MARKET => [
            RuleInputs::COUNTRY_CODE => 'country',
            RuleInputs::DATE => 'since',
        ],
        LegalFactKey::CUSTOMER_COUNTRY => [
            RuleInputs::COUNTRY_CODE => 'country',
        ],
        LegalFactKey::SUPPLIER_COUNTRY => [
            RuleInputs::COUNTRY_CODE => 'country',
        ],
        LegalFactKey::EMPLOYEE_COUNT => [
            RuleInputs::INTEGER => 'count',
        ],
        LegalFactKey::TAX_CLASSIFICATION => [
            RuleInputs::STRING => 'classification',
            RuleInputs::COUNTRY_CODE => 'jurisdiction_code',
        ],
        LegalFactKey::TAX_RESIDENCY => [
            RuleInputs::STRING => 'basis',
            RuleInputs::COUNTRY_CODE => 'country',
        ],
        LegalFactKey::FISCAL_PERIOD => [
            RuleInputs::INTEGER => 'start_month',
        ],
        LegalFactKey::LICENCE => [
            RuleInputs::STRING => 'label',
            // `expires_on` rather than `issued_on`: a rule about a licence asks whether it is still
            // current far more often than when it began, and a kind gets one date here.
            RuleInputs::DATE => 'expires_on',
        ],
        LegalFactKey::CERTIFICATE => [
            RuleInputs::STRING => 'label',
            RuleInputs::DATE => 'expires_on',
        ],
        LegalFactKey::RELATED_PARTY => [
            RuleInputs::STRING => 'relationship',
            RuleInputs::COUNTRY_CODE => 'country',
        ],
    ];

    /**
     * The unit a field is denominated in, where the catalogue's meaning fixes it.
     *
     * A `percentage` field is a percentage - that is what the catalogue declares it to be - so
     * answering a `percent` input from it states the catalogue's meaning rather than assuming one.
     * No fact kind records a currency amount, so a `currency:AED` input is never answered from a
     * fact and comes back as a gap. When M4 adds derived figures, they arrive through the `derived`
     * branch with a unit of their own, not through here.
     *
     * @var array<string, string>
     */
    private const FIELD_UNITS = [
        'percentage' => 'percent',
    ];

    /**
     * The questions each kind answers only for the place it was recorded for.
     *
     * Where a kind says in which countries something is so, the country is the answer and not a limit
     * on who may read it, so that question is not here: a market in Kuwait is as true for a rule of
     * the Emirates as for one of Kuwait. Since when the entity sells there is.
     *
     * @var array<string, list<string>>
     */
    private const HOLDS_WHERE_RECORDED = [
        LegalFactKey::EMPLOYEE_COUNT => [RuleInputs::INTEGER],
        LegalFactKey::TAX_CLASSIFICATION => [RuleInputs::STRING],
        LegalFactKey::TAX_RESIDENCY => [RuleInputs::STRING],
        LegalFactKey::LICENSED_ACTIVITY => [RuleInputs::STRING, RuleInputs::INTEGER],
        LegalFactKey::ACTUAL_ACTIVITY => [RuleInputs::STRING, RuleInputs::INTEGER],
        LegalFactKey::LICENCE => [RuleInputs::STRING, RuleInputs::DATE, RuleInputs::INTEGER],
        LegalFactKey::CERTIFICATE => [RuleInputs::STRING, RuleInputs::DATE, RuleInputs::INTEGER],
        LegalFactKey::MARKET => [RuleInputs::DATE],
    ];

    /** Which part of a recorded fact answers a rule that asks for this type, or null where none does. */
    public static function fieldRead(string $factKey, string $type): ?string
    {
        return self::ANSWERS[$factKey][$type] ?? null;
    }

    /**
     * Whether the answer to this input depends on whose rule is asking.
     *
     * @param  array<string, mixed>  $input
     */
    public static function readsByPlace(array $input): bool
    {
        return match ($input['source'] ?? null) {
            RuleInputs::FROM_FACT => in_array($input['type'] ?? null, self::HOLDS_WHERE_RECORDED[(string) ($input['fact_key'] ?? '')] ?? [], true),
            RuleInputs::FROM_ENTITY => ($input['where'] ?? null) === EntityAttribute::HERE || ($input['entity_key'] ?? null) === EntityAttribute::LEGAL_FORM,
            default => false,
        };
    }

    /** @return list<string> the types a rule may ask this kind of fact for */
    public static function typesOf(string $factKey): array
    {
        if ($factKey === LegalFactKey::HAS_NONE) {
            // It says why a register is empty, and a rule asks the register: how many warehouses there
            // are, or whether the company is registered.
            return [];
        }

        $types = array_keys(self::ANSWERS[$factKey] ?? []);

        // A kind with a row for each thing also answers how many there are.
        if (! LegalFactKey::recordsOneStateOverTime($factKey) && ! in_array(RuleInputs::INTEGER, $types, true)) {
            $types[] = RuleInputs::INTEGER;
        }

        return $types;
    }

    /**
     * Evidence for a rule's declared inputs, from what is recorded about this entity on a date.
     *
     * Returns only the inputs it could answer, and a reason for every one it could not. The caller
     * passes the first straight to the evaluator, which reports the rest as `missing`, and keeps the
     * second so a person can be told which fact is wanted.
     *
     * @param  array<string, mixed>  $declared  the rule version's `inputs`, as stored
     * @param  array<string, mixed>  $supplied  values for `supplied` inputs, from a simulator
     * @param  ?DerivedFigures  $derived  the computer for `derived` inputs. One that asks who is
     *                                    reading, where a person is told what came of it by degrees,
     *                                    as in a simulator: moving a supposition until the answer
     *                                    turns would spell the figure out
     * @param  Jurisdiction|LegalRuleVersion|null  $place  whose rule is asking. Without it only what
     *                                                     was recorded for no place is read
     * @param  LimitCurrency|null  $in  how a figure is brought into the currency of a limit, where the
     *                                  rule is one and only its place was given above
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, list<array{code: string, day: string|null, count: int|null}>>}
     *                                                                                                                                                  the last is everything the books lack for an input, where they do
     */
    public static function gather(
        LegalEntity $entity,
        array $declared,
        CarbonImmutable $asOf,
        array $supplied = [],
        ?DerivedFigures $derived = null,
        Jurisdiction|LegalRuleVersion|null $place = null,
        ?LimitCurrency $in = null,
    ): array {
        $evidence = [];
        $gaps = [];
        $lacks = [];
        $in ??= $place instanceof LegalRuleVersion ? LimitCurrency::of($place, $asOf) : null;

        foreach ($declared as $name => $input) {
            if (! is_string($name) || ! is_array($input)) {
                continue;
            }

            $source = (string) ($input['source'] ?? '');

            if ($source === RuleInputs::FROM_SUPPLIED) {
                if (array_key_exists($name, $supplied)) {
                    $evidence[$name] = $supplied[$name];
                } else {
                    $gaps[$name] = 'nobody_supplied_it';
                }

                continue;
            }

            if ($source === RuleInputs::FROM_SALE) {
                // A sale attribute is a property of one invoice line, and an obligation is owed by
                // an entity over a period. There is no sale to read here, and picking one would
                // decide an entity's obligation from whichever line the query happened to return.
                // {@see \App\Domain\Legal\Tax\SaleEvidence} answers these, per line group.
                $gaps[$name] = 'this_question_is_not_asked_of_a_sale';

                continue;
            }

            if ($source === RuleInputs::FROM_RECORD) {
                // The same for a field of one recorded row: `RecordQuestion` reads the row and
                // answers it, and there is no row here to pick one from.
                $gaps[$name] = 'this_question_is_asked_of_a_record';

                continue;
            }

            if ($source === RuleInputs::FROM_ENTITY) {
                [$value, $gap] = CompanyEvidence::answer($entity, $input, $asOf, $place);

                if ($gap !== null) {
                    $gaps[$name] = $gap;
                } else {
                    $evidence[$name] = $value;
                }

                continue;
            }

            if ($source === RuleInputs::FROM_DERIVED) {
                [$value, $gap, $short] = [...self::compute($entity, $input, $asOf, $derived ??= DerivedFigures::forARule(), $in), []];

                if ($short !== []) {
                    $lacks[$name] = $short;
                }

                // Both, for a figure that is certain up to a point: the gap says why there may be more.
                if ($gap !== null) {
                    $gaps[$name] = $gap;
                }

                if ($value !== null) {
                    $evidence[$name] = $value;
                }

                continue;
            }

            [$value, $gap] = self::answer($entity, $input, $asOf, $place);

            // Both, for a set some of whose rows could not be given.
            if ($gap !== null) {
                $gaps[$name] = $gap;
            }

            if ($value !== null) {
                $evidence[$name] = $value;
            }
        }

        return [$evidence, $gaps, $lacks];
    }

    /**
     * Which dated rows the declared inputs were answered from, by id.
     *
     * What an evaluation keeps so that somebody can find the facts it rested on. Ids and kinds
     * only: the kind says where to look, and what the row holds is read there by somebody allowed
     * to. A kind that is itself disclosive names no rows, because a list of four ids says how many
     * shareholders there are. A registration or a place that was read is named as {@see CompanyEvidence}
     * names it.
     *
     * @param  array<string, mixed>  $declared
     * @param  Jurisdiction|LegalRuleVersion|null  $place  as {@see self::gather()} was asked with
     * @return list<array<string, mixed>>
     */
    public static function rowsRead(LegalEntity $entity, array $declared, CarbonImmutable $asOf, Jurisdiction|LegalRuleVersion|null $place = null): array
    {
        $read = [];

        foreach ($declared as $name => $input) {
            if (is_string($name) && is_array($input) && ($input['source'] ?? '') === RuleInputs::FROM_ENTITY) {
                $read[] = CompanyEvidence::rowsRead($entity, $name, $input, $asOf);

                continue;
            }

            $key = is_array($input) ? (string) ($input['fact_key'] ?? '') : '';

            if (! is_string($name) || $key === '' || ($input['source'] ?? '') !== RuleInputs::FROM_FACT || ! LegalFactKey::exists($key)) {
                continue;
            }

            $withheld = LegalFactKey::isSensitive($key);

            $read[] = [
                'input' => $name,
                'fact_key' => $key,
                'fact_ids' => $withheld ? [] : array_map(
                    static fn (LegalEntityFact $fact): int => (int) $fact->id,
                    self::holdingAt($place, $key, (string) ($input['type'] ?? ''), self::factsFor($entity, $key, $asOf)),
                ),
                'withheld' => $withheld,
            ];
        }

        return $read;
    }

    /**
     * The gaps still worth telling somebody once the rule has answered.
     *
     * A row left out of a set may settle a question the others left open. It changes nothing about
     * one they have settled, and naming it there would ask for work that alters no answer.
     *
     * @param  array<string, string>  $gaps
     * @param  array<string, mixed>  $evidence
     * @return array<string, string>
     */
    public static function outstanding(RuleVerdict $verdict, array $gaps, array $evidence): array
    {
        return $verdict->isUnknown() ? $gaps : array_diff_key($gaps, $evidence);
    }

    /**
     * One `derived`-sourced input, computed or explained.
     *
     * A derived input names the figure it means and the window it means it over, and either can
     * be absent from a rule stored before the catalogue existed. Both are named gaps rather than
     * guesses: a threshold decided over a window nobody chose is an obligation asserted on the
     * wrong day, and one decided over a figure nobody chose is an obligation asserted about the
     * wrong number.
     *
     * The value is handed to the evaluator in the shape a decimal input takes — `['value' =>
     * ..., 'unit' => ...]` — and the unit is the figure's **own** currency, or a count, not the one
     * the rule declared. A threshold stated in dirhams against a figure in dinars is refused by the
     * evaluator rather than converted here, which is the whole reason units are declared: a
     * conversion needs a rate, and a threshold test decided by an unstated rate is a figure this
     * engine invented. Where the limit says at which rate, a figure asked for in its currency is given in it.
     *
     * A figure about whom an entity dealt with and in what may be certain only up to a point. It is handed
     * over with the other end beside it, and with the gap that says why there may be more.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: mixed, 1: string|null, 2?: list<array{code: string, day: string|null, count: int|null}>}
     */
    private static function compute(
        LegalEntity $entity,
        array $input,
        CarbonImmutable $asOf,
        DerivedFigures $derived,
        ?LimitCurrency $in,
    ): array {
        $key = $input['derived_key'] ?? null;
        $window = $input['period'] ?? null;

        if (! is_string($key) || $key === '') {
            return [null, 'the_rule_does_not_say_which_figure_it_means'];
        }

        if (OwnershipFigure::exists($key)) {
            [$share, $gap] = OwnershipFigure::of($entity, $key, $asOf);

            return $gap === null ? [['value' => $share, 'unit' => OwnershipFigure::UNIT], null] : [null, $gap];
        }

        if ((! is_string($window) || $window === '') && ! DealingFigure::isOfADay($key)) {
            return [null, 'the_rule_does_not_say_over_what_window'];
        }

        if ((string) ($input['type'] ?? '') !== RuleInputs::DECIMAL) {
            // Every figure in the catalogue is an amount, or says how many. An input asking for a
            // word or a date from one would be comparing it against something it is not.
            return [null, 'no_computed_figure_answers_this_type'];
        }

        [$country, $state] = [$input['country'] ?? null, $input['state'] ?? null];
        $answer = $derived->keptTo(PartOfTrade::read($input))->for(
            $entity, $key, (string) $window, $asOf, is_string($country) ? $country : null, is_string($state) ? $state : null,
            ($input['unit'] ?? null) === 'currency:'.$in?->code ? $in : null,
        );

        /** @var Metric $metric */
        $metric = $answer['metric'];

        $lacks = array_map(static fn (array $one): array => array_intersect_key($one, array_flip(['code', 'day', 'count'])), $answer['lacks'] ?? []);

        if (! $metric->isAvailable()) {
            return [null, $answer['gap'] ?? 'the_figure_could_not_be_computed', $lacks];
        }

        if (isset($answer['known'])) {
            return [$answer['known']->toEvidence(DealingFigure::unitOf($key, $answer['currency'])), $answer['gap'], $lacks];
        }

        return [
            ['value' => $metric->decimal(), 'unit' => 'currency:'.$answer['currency']],
            null,
        ];
    }

    /**
     * One `fact`-sourced input, answered or explained.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: mixed, 1: string|null}
     */
    private static function answer(LegalEntity $entity, array $input, CarbonImmutable $asOf, Jurisdiction|LegalRuleVersion|null $place): array
    {
        $key = (string) ($input['fact_key'] ?? '');
        $type = (string) ($input['type'] ?? '');

        if ($key === '' || ! LegalFactKey::exists($key)) {
            // The registry refuses an input of source `fact` with no known key, so this is a row
            // changed outside it. Reported as a gap rather than thrown: one corrupted input should
            // make one obligation unknown, not abort an entity's whole evaluation.
            return [null, 'input_declares_no_known_fact_key'];
        }

        /*
         * §15's verification standard, before anything is read.
         *
         * Asked of the whole kind rather than of what survived the filter, because of the
         * half-verified case. An entity with a verified `trading` and an asserted `cosmetics`,
         * read as one value, would answer `trading`, and a rule asking whether that is a cosmetics
         * activity would say **no** — a `no` reached by ignoring something the owner had told us,
         * which is exactly the implicit conversion of unknown into not-applicable that §9 forbids.
         *
         * A set is another matter. It says of itself that the record is open, so no rule can reach
         * a `no` by what is not in it, and what is in it has been checked. Withholding all of it
         * would make one unchecked claim take away every duty the confirmed activities bring.
         *
         * The reason says which door to knock on. "Nobody recorded it" sends a reader to
         * onboarding; "recorded, not verified" sends them to the person who can check it against
         * the licence.
         */
        $claimed = LegalFactKey::needsVerification($key) ? self::unverified($entity, $key, $asOf) : [];
        $unchecked = self::holdingAt($place, $key, $type, $claimed) === [] ? null : 'recorded_but_not_verified';
        $isASet = ($input['reads'] ?? RuleInputs::READS_ONE) === RuleInputs::READS_SET;

        if ($unchecked !== null && ! $isASet) {
            return [null, $unchecked];
        }

        $recorded = self::factsFor($entity, $key, $asOf);
        $facts = self::holdingAt($place, $key, $type, $recorded);

        if ($facts === [] && $unchecked === null && [...$recorded, ...$claimed] !== []) {
            return [null, 'it_is_recorded_only_for_another_place'];
        }

        if ($facts === []) {
            return [null, $unchecked ?? 'nobody_recorded_it'];
        }

        if (($input['reads'] ?? RuleInputs::READS_ONE) === RuleInputs::READS_ORDERED_SET) {
            /*
             * An ordered set needs a figure per member to order by, and `legal_entity_facts` holds
             * no such column: a `shareholder` row carries a percentage and a `licensed_activity`
             * row carries nothing comparable, so there is no field this path could project as a
             * position for an arbitrary kind. Said as a named gap rather than left to fall through
             * to the scalar read, which would report `the_entity_has_several_and_the_rule_reads_one`
             * — a true sentence about the wrong problem, and one that sends a curator to fix the
             * rule's reading when the reading is right and the evidence is not there.
             *
             * It is also not a gap worth closing from here while it stands: `SetCompleteness`
             * permits `fact` only `the_record_is_open`, and an ordered question over an open record
             * is unknown in both directions, so an ordered set assembled from facts would answer
             * unknown however the positions were filled in. The route that uses the ordered
             * quantifier today is the simulator, where the caller states both the positions and
             * that the list is whole.
             */
            return [null, 'the_record_states_no_order_for_this_kind'];
        }

        if ($isASet) {
            return self::set($key, $type, $facts, $input, $unchecked);
        }

        if ($type === RuleInputs::INTEGER && ! isset(self::ANSWERS[$key][RuleInputs::INTEGER])) {
            // A kind that records one row per thing answers "how many" with how many rows are in
            // force. Restricted to kinds where a row really is a thing: counting rows of a kind that
            // records one state over time would count revisions, not things.
            return LegalFactKey::recordsOneStateOverTime($key)
                ? [null, 'the_recorded_fact_does_not_answer_this_input']
                : [count($facts), null];
        }

        $field = self::ANSWERS[$key][$type] ?? null;

        if ($field === null) {
            return [null, 'no_recorded_fact_answers_this_type'];
        }

        if (LegalFactKey::recordsOneStateOverTime($key) ? self::areOfSeveralPlaces($key, $type, $facts) : count($facts) > 1) {
            // Several rows in force and the rule reads one value. Answering from the newest would be
            // an arbitrary pick presented as the entity's position. One state is recorded once for
            // each place, so a rule that asks which place is it meets several of them there.
            return [null, 'the_entity_has_several_and_the_rule_reads_one'];
        }

        /** @var array<string, mixed> $value */
        $value = is_array($facts[0]->value) ? $facts[0]->value : [];

        if (! array_key_exists($field, $value) || $value[$field] === null) {
            // The fact exists and does not carry the field this input needs - an activity with no
            // code, a licence with no expiry. Kept apart from "nobody recorded it", because one is a
            // gap in the record and the other a gap in what was recorded.
            return [null, 'the_recorded_fact_does_not_answer_this_input'];
        }

        return self::render($type, $field, $value[$field], $input);
    }

    /**
     * Every row in force, projected through the same field the scalar read uses.
     *
     * The query is `factsFor()` unchanged — the same one the scalar path already makes and then
     * throws all but `$facts[0]` away from, and the same `(legal_entity_id, fact_key,
     * effective_from)` index. In particular `->current()` is **not** added to it: supersession
     * closes a row by writing `effective_to`, and `effectiveOn($asOf)` is what reads the record as
     * it stood. Narrowing by `superseded_by_id is null` as well would drop, for a past date,
     * exactly the row that was in force then — which is §9's "preserve obligations already filed
     * under historical versions" broken for every fact read, the scalar ones included.
     *
     * The claim is always {@see SetCompleteness::THE_RECORD_IS_OPEN}, hard-coded, with no
     * condition that could make it anything else. Nothing in `legal_entity_facts` can say more:
     * `effective_to` and `superseded_by_id` close a row, `verified_by` and `verified_at` attest a
     * row, and no column, index or constraint anywhere attests a *list*. An entity with four
     * recorded shareholders and an entity with four recorded out of six are the same four rows.
     * `RuleEvaluator` enforces the same restriction a second time from the declared source, because
     * `LegalRuleRegistry::simulate()` never comes through here at all.
     *
     * A row that cannot be put into the set — an activity recorded by name, with no code a rule
     * could compare — is left out and named beside it. The open claim is what makes that safe: the
     * rows given can establish that a rule reaches the entity, and never that it does not.
     *
     * @param  list<LegalEntityFact>  $facts
     * @param  array<string, mixed>  $input
     * @param  ?string  $left  why some rows of this kind are not among `$facts`, if any are not
     * @return array{0: mixed, 1: string|null}
     */
    private static function set(string $key, string $type, array $facts, array $input, ?string $left = null): array
    {
        if (LegalFactKey::recordsOneStateOverTime($key)) {
            // Refused at authoring by `RuleInputs::problemsWithReading()`, so this is a row changed
            // outside the registry. One line, and no claim that it degrades gracefully.
            return [null, 'this_kind_records_one_state_and_not_a_set'];
        }

        $field = self::ANSWERS[$key][$type] ?? null;

        if ($field === null) {
            return [null, 'no_recorded_fact_answers_this_type'];
        }

        $members = [];

        foreach ($facts as $fact) {
            /** @var array<string, mixed> $value */
            $value = is_array($fact->value) ? $fact->value : [];

            [$member, $gap] = ($value[$field] ?? null) === null
                ? [null, 'the_recorded_fact_does_not_answer_this_input']
                : self::render($type, $field, $value[$field], $input);

            if ($gap !== null) {
                $left ??= $gap;

                continue;
            }

            $members[] = (string) $member;
        }

        return [
            $members === [] ? null : (new HeldSet($members, SetCompleteness::THE_RECORD_IS_OPEN))->toEvidence(),
            $left,
        ];
    }

    /**
     * One field as a value of the declared type, or a gap.
     *
     * The shape the evaluator wants is decided by the declaration, not the type: an input with a
     * declared unit must be answered by `['value' => ..., 'unit' => ...]` and anything else by a bare
     * scalar. {@see RuleInputs} requires a unit on every `decimal` and forbids one everywhere else,
     * so those two facts line up exactly.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: mixed, 1: string|null}
     */
    private static function render(string $type, string $field, mixed $raw, array $input): array
    {
        return match ($type) {
            RuleInputs::DECIMAL => self::decimal($field, $raw, (string) ($input['unit'] ?? '')),
            RuleInputs::INTEGER => self::integer($raw),
            RuleInputs::BOOLEAN => is_bool($raw) ? [$raw, null] : [null, 'the_recorded_fact_does_not_answer_this_input'],
            RuleInputs::DATE => self::date($raw),
            RuleInputs::COUNTRY_CODE => self::country($raw),
            RuleInputs::STRING => is_string($raw) && trim($raw) !== ''
                ? [trim($raw), null]
                : [null, 'the_recorded_fact_does_not_answer_this_input'],
            default => [null, 'no_recorded_fact_answers_this_type'],
        };
    }

    /**
     * An exact decimal with the unit the catalogue fixes for this field.
     *
     * The value travels as a string. A float cannot represent 0.1, and a rate of 0.1 is ordinary
     * law - §7's exact decimals are not a preference here, they are the difference between a
     * threshold met and a threshold missed.
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function decimal(string $field, mixed $raw, string $declaredUnit): array
    {
        $unit = self::FIELD_UNITS[$field] ?? null;

        if ($unit === null || $unit !== $declaredUnit) {
            // Either the field has no fixed unit, or the rule wants a different one. Converting is
            // not this class's business: a currency threshold answered from a percentage, or a
            // euro threshold answered from a dirham figure, would be a statutory comparison decided
            // by an assumption.
            return [null, 'no_recorded_fact_states_this_unit'];
        }

        if (is_float($raw)) {
            return [null, 'the_recorded_figure_is_not_exact'];
        }

        if (! is_int($raw) && ! is_string($raw)) {
            return [null, 'the_recorded_fact_does_not_answer_this_input'];
        }

        try {
            $decimal = BigDecimal::of(is_int($raw) ? (string) $raw : $raw);
        } catch (MathException) {
            return [null, 'the_recorded_fact_does_not_answer_this_input'];
        }

        return [['value' => (string) $decimal, 'unit' => $unit], null];
    }

    /** @return array{0: mixed, 1: string|null} */
    private static function integer(mixed $raw): array
    {
        if (is_int($raw)) {
            return [$raw, null];
        }

        if (is_string($raw) && preg_match('/^\d{1,9}$/', trim($raw)) === 1) {
            return [(int) trim($raw), null];
        }

        return [null, 'the_recorded_fact_does_not_answer_this_input'];
    }

    /** @return array{0: mixed, 1: string|null} */
    private static function date(mixed $raw): array
    {
        if (is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw)) === 1) {
            return [trim($raw), null];
        }

        return [null, 'the_recorded_fact_does_not_answer_this_input'];
    }

    /** @return array{0: mixed, 1: string|null} */
    private static function country(mixed $raw): array
    {
        if (is_string($raw) && preg_match('/^[A-Za-z]{2}$/', trim($raw)) === 1) {
            return [mb_strtoupper(trim($raw)), null];
        }

        return [null, 'the_recorded_fact_does_not_answer_this_input'];
    }

    /**
     * The authoritative facts of one kind in force on a date, newest first.
     *
     * This class never drops the scope itself. Read from a request it sees exactly what the
     * requester may see; read from {@see ObligationEngine}'s scheduled walk it sees the one entity
     * that walk is held to. A simulator that reaches this class from a controller cannot quietly
     * read another entity's facts either.
     *
     * @return list<LegalEntityFact>
     */
    private static function factsFor(LegalEntity $entity, string $key, CarbonImmutable $asOf): array
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($key)
            ->conclusive($key)
            ->effectiveOn($asOf)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    /**
     * What is on record of this kind for the entity and still unverified.
     *
     * Asked only of the kinds §15 holds to verification. A proposal does not count as recorded:
     * §7 keeps the AI's extractions out of every engine read, and a reader told that an activity
     * is recorded and awaiting verification would go looking for a person who had recorded
     * nothing. So this asks for the authoritative provenances that are not `verified` — what a
     * person put on record and nobody has checked.
     *
     * @return list<LegalEntityFact>
     */
    private static function unverified(LegalEntity $entity, string $key, CarbonImmutable $asOf): array
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($key)
            ->authoritative()
            ->where('provenance', '!=', LegalFactKey::VERIFIED)
            ->effectiveOn($asOf)
            ->get()
            ->all();
    }

    /**
     * Of these rows, the ones that hold where the rule is.
     *
     * A kind that records one state answers from the nearest place: the rule's own, the one that
     * lies above it, and then what was recorded for no place. A country's classification holds in its
     * emirates, but how many people work in the country is not how many work in one of them, so a
     * head count is never taken from a wider place. A list takes in what lies inside the place too.
     *
     * @param  list<LegalEntityFact>  $facts  newest first
     * @return list<LegalEntityFact>
     */
    public static function holdingAt(Jurisdiction|LegalRuleVersion|null $asking, string $key, string $type, array $facts): array
    {
        if (! in_array($type, self::HOLDS_WHERE_RECORDED[$key] ?? [], true)
            || array_filter($facts, static fn (LegalEntityFact $fact): bool => self::recordedFor($fact) !== null) === []) {
            return $facts;
        }

        $place = $asking === null ? null : RulePlace::of($asking);
        $isOneState = LegalFactKey::recordsOneStateOverTime($key);
        $byDistance = [];

        foreach ($facts as $fact) {
            $code = self::recordedFor($fact);
            $steps = $code === null ? PHP_INT_MAX : $place?->stepsUpTo($code);

            $holds = match (true) {
                $code === null, $steps === 0 => true,
                $isOneState => $steps !== null && $key !== LegalFactKey::EMPLOYEE_COUNT,
                default => $steps !== null || $place?->contains($code) === true,
            };

            if ($holds) {
                $byDistance[$isOneState ? $steps : 0][] = $fact;
            }
        }

        ksort($byDistance);

        return array_values($byDistance)[0] ?? [];
    }

    /** The code of the place a row was recorded for, or null where whoever recorded it named none. */
    private static function recordedFor(LegalEntityFact $fact): ?string
    {
        $value = is_array($fact->value) ? $fact->value : [];

        foreach (['jurisdiction_code', 'country'] as $field) {
            if (is_string($value[$field] ?? null) && trim($value[$field]) !== '') {
                return mb_strtoupper(trim($value[$field]));
            }
        }

        return null;
    }

    /** @param  list<LegalEntityFact>  $facts */
    private static function areOfSeveralPlaces(string $key, string $type, array $facts): bool
    {
        return ! in_array($type, self::HOLDS_WHERE_RECORDED[$key] ?? [], true)
            && count(array_unique(array_map(self::recordedFor(...), $facts))) > 1;
    }
}
