<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Models\Jurisdiction;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * The stored shape of a legal supposition, checked again every time it is read — V4 R20.17, R20.26.
 *
 * A definition is validated twice: once by the request before it is written, and once here every
 * time a row comes back out. The second check is the one that matters, because the world moves
 * between a save and a replay — a scenario type can stop being modelled, a jurisdiction's pack can
 * be withdrawn, and the rule version the answer rested on can be superseded. When that happens the
 * scenario is reported **unrunnable, with the reason named**, rather than run with the offending
 * part quietly dropped.
 *
 * `ScenarioDefinition::fromRow()` (in `Domain\Intelligence\WhatIf`) does exactly this for the
 * financial half, and this is deliberately its shape: bilingual problem codes accumulated rather
 * than an exception, `isRunnable()` meaning `problems === []`, and the raw stored rows published
 * beside the parsed ones so an author looking at a scenario they can no longer run can see what
 * they wrote in order to change it.
 *
 * ## Nothing in a definition is an authority
 *
 * There is no company list here, no permission and no stored figure. A replay resolves the
 * companies, the legal entities and the guards against whoever is running it — which is R20.26's
 * rule and the reason a shared scenario shares the supposition and never the money. The one thing
 * a definition pins is the rule versions the answer rested on, and `PinnedRuleVersions` explains at
 * length why that is part of the question rather than part of the answer.
 *
 * ## Why `as_of` is required and not defaulted to today
 *
 * Every §20 answer rests on the rules in force on a date. A scenario that did not carry one would be
 * answered under today's rules each time it was opened, and would therefore change its answer
 * silently on the day a pack was published — with nothing on the screen to say which of the two
 * readings the owner is looking at. The date is part of the question, so it is stored with it.
 */
final class LegalScenarioDefinition implements JsonSerializable
{
    /**
     * What each modelled type asks its author to suppose, beyond the date and the jurisdictions.
     *
     * `[kind, required]`, as `RuleOutcome::FIELDS` declares a rule outcome's fields and for the same
     * reason: one table that the reader and the writer both consult, rather than two validators that
     * will one day disagree about whether a field was optional. The kinds are {@see ScenarioInput}'s.
     *
     * @var array<string, array<string, array{0: string, 1: bool}>>
     */
    public const FIELDS = [
        /*
         * Nothing beyond the common fields. The supposition itself is the V3 lever assumptions on
         * the same row — selling price, discount, sales volume — and duplicating them here as legal
         * inputs would be a second engine for one question.
         */
        LegalScenarioType::SALES_GROWTH => [],

        LegalScenarioType::NEW_ENTITY => [
            'entity_form' => [ScenarioInput::CODE, true],
            'activity_codes' => [ScenarioInput::CODES, false],
            'supposed_turnover' => [ScenarioInput::DECIMAL, false],
            'running_costs' => [ScenarioInput::DECIMAL, false],
            'formation_cost' => [ScenarioInput::DECIMAL, false],
            'yearly_fees' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'headcount' => [ScenarioInput::INTEGER, false],
            'yearly_costs_from' => [ScenarioInput::DATE, false],
        ],

        LegalScenarioType::NEW_BRANCH => [
            'activity_codes' => [ScenarioInput::CODES, false],
            'supposed_turnover' => [ScenarioInput::DECIMAL, false],
            'running_costs' => [ScenarioInput::DECIMAL, false],
            'formation_cost' => [ScenarioInput::DECIMAL, false],
            'yearly_fees' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'headcount' => [ScenarioInput::INTEGER, false],
            'yearly_costs_from' => [ScenarioInput::DATE, false],
        ],

        // What the licence costs is asked for because nothing else here knows it: unless an approved
        // rule states a fee, an activity whose price nobody typed is one of unknown price.
        LegalScenarioType::NEW_ACTIVITY => [
            'activity_codes' => [ScenarioInput::CODES, true],
            'added_sales' => [ScenarioInput::DECIMAL, false],
            'running_costs' => [ScenarioInput::DECIMAL, false],
            'licence_fee' => [ScenarioInput::DECIMAL, false],
            'licence_renewal' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'yearly_costs_from' => [ScenarioInput::DATE, false],
        ],

        LegalScenarioType::NEW_MARKET => [
            'sales_by_jurisdiction' => [ScenarioInput::AMOUNTS, false],
            'costs_by_jurisdiction' => [ScenarioInput::AMOUNTS, false],
            'entry_cost_by_jurisdiction' => [ScenarioInput::AMOUNTS, false],
            'currency' => [ScenarioInput::CURRENCY, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'product_kind' => [ScenarioInput::PRODUCT_KIND, false],
            'supply_country' => [ScenarioInput::COUNTRY, false],
            'customers_are_businesses' => [ScenarioInput::BOOLEAN, false],
        ],

        LegalScenarioType::RELOCATION => [
            'from_legal_entity_id' => [ScenarioInput::ENTITY, true],
            'to_legal_entity_id' => [ScenarioInput::ENTITY, true],
            'moved_share_percent' => [ScenarioInput::PERCENT, true],
            'rate_between_the_two' => [ScenarioInput::RATE, false],
        ],

        LegalScenarioType::IMPORT => [
            'customs_value' => [ScenarioInput::DECIMAL, true],
            'currency' => [ScenarioInput::CURRENCY, true],
            'resale_value' => [ScenarioInput::DECIMAL, false],
            'other_costs' => [ScenarioInput::DECIMAL, false],
            'import_tax_is_recovered' => [ScenarioInput::BOOLEAN, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            // Optional, because an owner who does not yet know it is asking a real question — and
            // the answer to it is an unavailable duty that says so, never a duty of nought.
            'classification_code' => [ScenarioInput::CODE, false],
            'origin_country' => [ScenarioInput::COUNTRY, false],
        ],

        LegalScenarioType::CROSS_BORDER_SAAS => [
            'sales_by_jurisdiction' => [ScenarioInput::AMOUNTS, true],
            'costs_by_jurisdiction' => [ScenarioInput::AMOUNTS, false],
            'entry_cost_by_jurisdiction' => [ScenarioInput::AMOUNTS, false],
            'currency' => [ScenarioInput::CURRENCY, true],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'supply_country' => [ScenarioInput::COUNTRY, false],
            'customers_are_businesses' => [ScenarioInput::BOOLEAN, false],
        ],

        // When each is paid is asked apart: people start on one day, are paid on another, and what an
        // employer owes on top of the pay goes to an authority on a third.
        LegalScenarioType::HIRING => [
            'salary_bands' => [ScenarioInput::BANDS, true],
            'added_sales' => [ScenarioInput::DECIMAL, false],
            'other_costs' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, true],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'salaries_paid_from' => [ScenarioInput::DATE, false],
            'contributions_paid_from' => [ScenarioInput::DATE, false],
        ],

        LegalScenarioType::DIVIDENDS => [
            'distribution_amount' => [ScenarioInput::DECIMAL, true],
            'currency' => [ScenarioInput::CURRENCY, true],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'recipient_country' => [ScenarioInput::COUNTRY, false],
            'recipient_is_a_business' => [ScenarioInput::BOOLEAN, false],
            'recipient_is_in_the_group' => [ScenarioInput::BOOLEAN, false],
            'recipient_share_percent' => [ScenarioInput::PERCENT, false],
            'distributable_reserves' => [ScenarioInput::DECIMAL, false],
        ],

        LegalScenarioType::STRUCTURE_CHANGE => [
            'from_form' => [ScenarioInput::CODE, true],
            'to_form' => [ScenarioInput::CODE, true],
            'joins_a_tax_group' => [ScenarioInput::BOOLEAN, false],
            'adds_a_holding_company' => [ScenarioInput::BOOLEAN, false],
            'supposed_turnover' => [ScenarioInput::DECIMAL, false],
            'running_costs' => [ScenarioInput::DECIMAL, false],
            'formation_cost' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, false],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'headcount' => [ScenarioInput::INTEGER, false],
        ],

        LegalScenarioType::THRESHOLD_CROSSING => [
            'supposed_turnover' => [ScenarioInput::DECIMAL, true],
            'running_costs' => [ScenarioInput::DECIMAL, false],
            'currency' => [ScenarioInput::CURRENCY, true],
            'exchange_rate' => [ScenarioInput::RATE, false],
            'supposed_monthly_turnover' => [ScenarioInput::DECIMAL, false],
        ],
    ];

    /**
     * What any scenario may carry, whatever its type.
     *
     * `expected_on` is when the thing supposed would happen. It is separate from `as_of`, which is
     * the date the law is read on: an owner may ask today's law about something planned for March,
     * and a cost placed on the cash flow under the date of a rule reading would be a date nobody gave.
     *
     * @var array<string, array{0: string, 1: bool}>
     */
    public const COMMON = [
        'expected_on' => [ScenarioInput::DATE, false],
    ];

    /** Inputs that are money, and so mean nothing until the scenario names a currency. */
    private const MONEY = [
        'supposed_turnover', 'supposed_monthly_turnover', 'sales_by_jurisdiction', 'distributable_reserves',
        'added_sales', 'running_costs', 'other_costs', 'formation_cost', 'yearly_fees', 'licence_fee', 'licence_renewal',
        'costs_by_jurisdiction', 'entry_cost_by_jurisdiction', 'resale_value',
    ];

    /** The most questions a scenario may carry its author's own answers to. */
    public const MAX_ANSWERS = 60;

    private const ANSWER_NAME = '/^[a-z][a-z0-9_]{1,62}$/';

    private function __construct(
        public readonly string $type,
        /** The date the rules are read on. Part of the question, never defaulted on read. */
        public readonly ?string $asOf,
        /** @var list<int> jurisdictions the question names, in the order it named them */
        public readonly array $jurisdictionIds,
        /** @var array<string, mixed> the type's own inputs, each in the form {@see ScenarioInput} reads it to */
        public readonly array $inputs,
        /** @var list<array{code: string, en: string, ar: string}> */
        public readonly array $problems,
        /**
         * The definition exactly as the row holds it.
         *
         * Published beside the parsed inputs because a definition that cannot run drops what it
         * could not parse, and an author looking at a scenario they can no longer run needs to see
         * what they wrote. A client filling an edit form reads this; a client showing figures reads
         * the parsed inputs.
         *
         * @var array<string, mixed>
         */
        public readonly array $stored = [],
        /**
         * The author's own answers to questions the rules asked, by the name the rule declares.
         *
         * An approved rule may read something no form anticipated. The answer names it as an open
         * question, and what the author says to it is stored here: their supposition, beside the
         * others, and published as theirs.
         *
         * @var array<string, bool|int|string|list<string>>
         */
        public readonly array $answers = [],
    ) {}

    /**
     * Read a stored row, reporting everything that would stop it running.
     *
     * @param  array<string, mixed>  $definition  the `legal_definition` column
     */
    public static function fromRow(string $type, int $version, array $definition): self
    {
        $problems = [];

        if (! LegalScenarioType::declared($type)) {
            // Withdrawn from the catalogue, or never in it. Either way nothing may be computed, and
            // the refusal names the type rather than saying "invalid scenario".
            $problems[] = LegalScenarioType::refusal($type);
        } elseif (! LegalScenarioType::modelled($type)) {
            /*
             * Declared and not modelled. This is reachable on a replay even though the writer
             * refuses it, because a type can STOP being modelled: a reviewer finds the rules behind
             * it wanting and the list shrinks. A scenario saved while it was modelled must then stop
             * producing figures, which is the same discipline
             * `ScenarioDefinition::fromRow()` applies to a lever that stops being modelled.
             */
            $problems[] = LegalScenarioType::refusal($type);
        }

        if (! LegalScenarioVersion::replayable($version)) {
            $problems[] = self::problem(
                'a_catalogue_version_is_no_longer_replayable',
                'This scenario was written against version '.$version.' of the scenario catalogue, '
                    .'which this platform no longer replays.',
                'كُتب هذا السيناريو على النسخة '.$version.' من فهرس السيناريوهات، ولم تعد المنصّة '
                    .'تعيد تشغيلها.',
            );
        }

        [$asOf, $dateProblems] = self::readAsOf($definition);
        $problems = [...$problems, ...$dateProblems];

        [$jurisdictions, $jurisdictionProblems] = self::readJurisdictions($definition);
        $problems = [...$problems, ...$jurisdictionProblems];

        [$inputs, $inputProblems] = self::readInputs($type, $definition, $jurisdictions);
        $problems = [...$problems, ...$inputProblems];

        [$answers, $answerProblems] = self::readAnswers($definition);
        $problems = [...$problems, ...$answerProblems];

        return new self($type, $asOf, $jurisdictions, $inputs, $problems, $definition, $answers);
    }

    /**
     * A definition being written, with the same reading applied.
     *
     * One reader for both directions. A writer that validated differently from the replay is how a
     * row comes to be storable and unrunnable in the same breath.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function of(string $type, array $definition): self
    {
        return self::fromRow($type, LegalScenarioVersion::CURRENT, $definition);
    }

    /**
     * The problems, plus anything wrong with the jurisdictions this platform no longer holds.
     *
     * Separate from `fromRow()` because it needs the database, and `fromRow()` is a pure reading of
     * a stored array that a unit test can exercise without one. R20.7's own acceptance is that a
     * jurisdiction merely added to the registry is not reported as covered; this is the weaker and
     * more basic check that one the question named is still there at all.
     *
     * @return list<array{code: string, en: string, ar: string}>
     */
    public function missingJurisdictions(): array
    {
        if ($this->jurisdictionIds === []) {
            return [];
        }

        /** @var list<int> $present */
        $present = Jurisdiction::query()
            ->whereIn('id', $this->jurisdictionIds)
            ->pluck('id')
            ->map(intval(...))
            ->all();

        $problems = [];

        foreach ($this->jurisdictionIds as $id) {
            if (! in_array($id, $present, true)) {
                /*
                 * Named rather than dropped. A scenario quietly missing a jurisdiction answers a
                 * different question from the one asked, and the jurisdiction that went is the one
                 * the owner may have been most interested in.
                 */
                $problems[] = self::problem(
                    'a_jurisdiction_is_gone',
                    'This scenario asks about jurisdiction #'.$id.', which this platform no longer '
                        .'holds.',
                    'يسأل هذا السيناريو عن الولاية القضائية رقم '.$id.' ولم تعد المنصّة تحتفظ بها.',
                );
            }
        }

        return $problems;
    }

    public function isRunnable(): bool
    {
        return $this->problems === [];
    }

    /** One input as an exact decimal string, or null where it was not readable. */
    public function decimal(string $field): ?string
    {
        $value = $this->inputs[$field] ?? null;

        return is_string($value) ? $value : null;
    }

    /** One input that is a short text: a form, a tariff line, a country, a date. */
    public function text(string $field): ?string
    {
        return $this->decimal($field);
    }

    public function integer(string $field): ?int
    {
        $value = $this->inputs[$field] ?? null;

        return is_int($value) ? $value : null;
    }

    public function boolean(string $field): ?bool
    {
        $value = $this->inputs[$field] ?? null;

        return is_bool($value) ? $value : null;
    }

    /** @return list<string> */
    public function codes(string $field): array
    {
        $value = $this->inputs[$field] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /** The amount supposed for one jurisdiction, or null where the author gave none for it. */
    public function amountFor(string $field, int $jurisdictionId): ?string
    {
        $value = $this->inputs[$field][(string) $jurisdictionId] ?? null;

        return is_string($value) ? $value : null;
    }

    public function currency(): ?string
    {
        return $this->text('currency');
    }

    /**
     * Every short text a person typed into this scenario, for the guard that reads what was asked.
     *
     * The name and the description are not here; they are the row's, not the definition's.
     *
     * @return array<string, string>
     */
    public function typedText(): array
    {
        $texts = [];

        foreach ([...$this->inputs, ...$this->answers] as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $entry) {
                if (is_string($entry) && preg_match('/\p{L}{4,}/u', $entry) === 1) {
                    $texts[(string) $name] = trim(($texts[(string) $name] ?? '').' '.$entry);
                }
            }
        }

        return $texts;
    }

    /** The date the rules are read on. */
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->asOf)->startOfDay();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'as_of' => $this->asOf,
            'jurisdiction_ids' => $this->jurisdictionIds,
            ...$this->inputs,
            ...($this->answers === [] ? [] : ['answers' => $this->answers]),
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'scenario_type' => $this->type,
            'version' => LegalScenarioVersion::CURRENT,
            'as_of' => $this->asOf,
            'jurisdiction_ids' => $this->jurisdictionIds,
            'inputs' => $this->inputs,
            'answers' => (object) $this->answers,
            'stored_definition' => $this->stored,
            'runnable' => $this->isRunnable(),
            'problems' => $this->problems,
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{0: ?string, 1: list<array{code: string, en: string, ar: string}>}
     */
    private static function readAsOf(array $definition): array
    {
        $raw = $definition['as_of'] ?? null;

        if (! is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1) {
            return [null, [self::problem(
                'a_scenario_names_no_date',
                'Say on which day the rules are read. The answer rests on the rules in force on that day.',
                'اذكر اليوم الذي تُقرأ فيه القواعد. فالجواب يقوم على القواعد النافذة في ذلك اليوم.',
            )]];
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $raw);
        } catch (\Throwable) {
            $parsed = null;
        }

        if ($parsed === null || $parsed->toDateString() !== $raw) {
            return [null, [self::problem(
                'a_scenario_date_is_not_a_date',
                'The day the rules are read on, "'.$raw.'", is not a date in the calendar.',
                'اليوم الذي تُقرأ فيه القواعد «'.$raw.'» ليس تاريخاً في التقويم.',
            )]];
        }

        return [$raw, []];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{0: list<int>, 1: list<array{code: string, en: string, ar: string}>}
     */
    private static function readJurisdictions(array $definition): array
    {
        $raw = $definition['jurisdiction_ids'] ?? [];

        if (! is_array($raw)) {
            return [[], [self::problem(
                'the_jurisdictions_are_not_readable',
                'The places this scenario asks about cannot be read.',
                'يتعذّر قراءة الأماكن التي يسأل عنها هذا السيناريو.',
            )]];
        }

        $ids = [];

        foreach ($raw as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $ids[] = (int) $value;
            }
        }

        // De-duplicated in the order they were written: the order is part of the question, and a
        // sort would lose which one the owner is minded towards.
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [[], [self::problem(
                'a_scenario_names_no_jurisdiction',
                'Choose at least one place. Without one there are no rules to answer from.',
                'اختر مكاناً واحداً على الأقل. فبدونه لا قواعد يُجاب منها.',
            )]];
        }

        return [$ids, []];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  list<int>  $jurisdictionIds
     * @return array{0: array<string, mixed>, 1: list<array{code: string, en: string, ar: string}>}
     */
    private static function readInputs(string $type, array $definition, array $jurisdictionIds): array
    {
        $fields = [...(self::FIELDS[$type] ?? []), ...self::COMMON];
        $labels = ScenarioInput::labels();
        $inputs = [];
        $problems = [];

        foreach ($fields as $name => [$kind, $required]) {
            $raw = $definition[$name] ?? null;

            if ($raw === null || $raw === '' || $raw === []) {
                if ($required) {
                    $problems[] = self::problem(
                        'a_required_input_is_missing',
                        '"'.($labels[$name]['en'] ?? $name).'" has to be filled in.',
                        'يلزم ملء «'.($labels[$name]['ar'] ?? $name).'».',
                    );
                }

                continue;
            }

            [$value, $problem] = ScenarioInput::read($kind, $name, $raw, $jurisdictionIds);

            if ($problem !== null) {
                $problems[] = $problem;

                continue;
            }

            $inputs[$name] = $value;
        }

        if (array_intersect(self::MONEY, array_keys($inputs)) !== [] && ! isset($inputs['currency'])) {
            $problems[] = self::problem(
                'an_amount_has_no_currency',
                'Choose the currency of the amount. Without it the amount cannot be set against a limit.',
                'اختر عملة المبلغ. فبدونها لا يمكن مقارنته بحدّ.',
            );
        }

        if (isset($inputs['from_legal_entity_id'], $inputs['to_legal_entity_id'])
            && $inputs['from_legal_entity_id'] === $inputs['to_legal_entity_id']) {
            $problems[] = self::problem(
                'a_move_needs_two_entities',
                'Sales cannot move from a company to itself. Choose two different companies.',
                'لا تنتقل المبيعات من شركة إلى نفسها. اختر شركتين مختلفتين.',
            );
        }

        if (isset($inputs['from_form'], $inputs['to_form']) && $inputs['from_form'] === $inputs['to_form']) {
            $problems[] = self::problem(
                'a_change_needs_two_forms',
                'The legal form considered is the one it has today. Name two different ones.',
                'الشكل القانوني قيد الدراسة هو شكلها اليوم. سمِّ شكلين مختلفين.',
            );
        }

        return [$inputs, $problems];
    }

    /**
     * The author's answers to questions the rules asked.
     *
     * Only the shape is checked here. Which type a question wants is the rule's to say, and the rule
     * is read when the scenario runs: an answer of the wrong type is refused by the evaluator there
     * and published as refused, rather than guessed at here against a rule that may have changed.
     *
     * @param  array<string, mixed>  $definition
     * @return array{0: array<string, bool|int|string|list<string>>, 1: list<array{code: string, en: string, ar: string}>}
     */
    private static function readAnswers(array $definition): array
    {
        $raw = $definition['answers'] ?? [];
        $answers = [];

        $unreadable = [[], [self::problem(
            'an_answer_is_not_readable',
            'An answer this scenario gives to a question from the rules cannot be read.',
            'يتعذّر قراءة إجابة يعطيها هذا السيناريو عن سؤال من القواعد.',
        )]];

        if (! is_array($raw) || count($raw) > self::MAX_ANSWERS) {
            return $unreadable;
        }

        foreach ($raw as $name => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (! is_string($name) || preg_match(self::ANSWER_NAME, $name) !== 1) {
                return $unreadable;
            }

            $entries = is_array($value) ? array_values($value) : [$value];

            if (count($entries) > 100) {
                return $unreadable;
            }

            foreach ($entries as $entry) {
                // A float is refused rather than rounded, whatever asked for it: a rate or a limit
                // met by a binary approximation is a statutory comparison decided by a rounding.
                if (is_array($entry) || is_float($entry) || (is_string($entry) && mb_strlen($entry) > 128)) {
                    return $unreadable;
                }
            }

            $answers[$name] = is_array($value) ? array_map(strval(...), $entries) : $value;
        }

        return [$answers, []];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function problem(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }
}
