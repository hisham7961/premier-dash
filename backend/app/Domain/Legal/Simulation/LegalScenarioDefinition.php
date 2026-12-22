<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Models\Jurisdiction;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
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
     * What each modelled type needs, beyond the common `as_of`.
     *
     * `[type, required]`, as `RuleOutcome::FIELDS` declares a rule outcome's fields and for the same
     * reason: one table that the reader and the writer both consult, rather than two validators that
     * will one day disagree about whether a field was optional.
     *
     * An unmodelled type declares nothing, because a request naming one is refused before its inputs
     * are looked at. Declaring speculative fields for a type nobody can run would be publishing a
     * form for an answer that does not exist.
     *
     * @var array<string, array<string, array{0: string, 1: bool}>>
     */
    public const FIELDS = [
        /*
         * Nothing beyond the common fields. The supposition itself is the V3 lever assumptions on
         * the same row — selling price, discount, sales volume — and duplicating them here as legal
         * inputs is precisely the second engine §20 forbids.
         */
        LegalScenarioType::SALES_GROWTH => [],

        LegalScenarioType::THRESHOLD_CROSSING => [
            'supposed_turnover' => ['decimal', true],
            'currency' => ['currency', true],
        ],

        LegalScenarioType::DIVIDENDS => [
            'distribution_amount' => ['decimal', true],
            'currency' => ['currency', true],
        ],
    ];

    private function __construct(
        public readonly string $type,
        /** The date the rules are read on. Part of the question, never defaulted on read. */
        public readonly ?string $asOf,
        /** @var list<int> jurisdictions the question names, in the order it named them */
        public readonly array $jurisdictionIds,
        /** @var array<string, string> the type's own inputs, as exact decimal strings and codes */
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

        [$inputs, $inputProblems] = self::readInputs($type, $definition);
        $problems = [...$problems, ...$inputProblems];

        return new self($type, $asOf, $jurisdictions, $inputs, $problems, $definition);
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
        return $this->inputs[$field] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'as_of' => $this->asOf,
            'jurisdiction_ids' => $this->jurisdictionIds,
            ...$this->inputs,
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
                'This scenario does not say which date its rules are read on, so there is no answer '
                    .'it can be given. Every legal consequence rests on the rules in force on a day.',
                'لا يذكر هذا السيناريو التاريخ الذي تُقرأ عليه قواعده، فلا جواب يمكن أن يُعطى له. '
                    .'فكل أثر قانوني يقوم على القواعد النافذة في يوم بعينه.',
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
                'The stored date "'.$raw.'" is not a date in the calendar.',
                'التاريخ المحفوظ «'.$raw.'» ليس تاريخاً في التقويم.',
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
                'The stored jurisdictions of this scenario are not readable.',
                'الولايات القضائية المحفوظة لهذا السيناريو غير قابلة للقراءة.',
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
                'This scenario names no jurisdiction, so there is no law for it to be answered '
                    .'under.',
                'لا يسمّي هذا السيناريو ولاية قضائية، فلا قانون يُجاب بموجبه.',
            )]];
        }

        return [$ids, []];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{0: array<string, string>, 1: list<array{code: string, en: string, ar: string}>}
     */
    private static function readInputs(string $type, array $definition): array
    {
        $fields = self::FIELDS[$type] ?? [];
        $inputs = [];
        $problems = [];

        foreach ($fields as $name => [$kind, $required]) {
            $raw = $definition[$name] ?? null;

            if ($raw === null || $raw === '') {
                if ($required) {
                    $problems[] = self::problem(
                        'a_required_input_is_missing',
                        'This scenario needs "'.$name.'" and does not carry it.',
                        'يلزم هذا السيناريو «'.$name.'» ولا يحمله.',
                    );
                }

                continue;
            }

            if ($kind === 'currency') {
                if (! is_string($raw) || preg_match('/^[A-Za-z]{3}$/', $raw) !== 1) {
                    $problems[] = self::problem(
                        'a_currency_is_not_a_code',
                        'The stored currency of this scenario is not a three-letter code.',
                        'عملة هذا السيناريو المحفوظة ليست رمزاً من ثلاثة أحرف.',
                    );

                    continue;
                }

                $inputs[$name] = mb_strtoupper($raw);

                continue;
            }

            // `decimal`. Kept as an exact decimal string: a figure that will multiply money does not
            // pass through a float on its way out of a jsonb column.
            try {
                $decimal = BigDecimal::of(is_scalar($raw) ? (string) $raw : 'x');
            } catch (MathException) {
                $problems[] = self::problem(
                    'an_input_is_not_a_number',
                    'The stored "'.$name.'" of this scenario is not a number.',
                    'القيمة المحفوظة «'.$name.'» في هذا السيناريو ليست رقماً.',
                );

                continue;
            }

            if ($decimal->isNegative()) {
                /*
                 * A negative distribution or a negative turnover is not a supposition this platform
                 * knows how to answer, and silently taking its absolute value would answer a
                 * different question. Refused by name.
                 */
                $problems[] = self::problem(
                    'an_input_is_negative',
                    'The stored "'.$name.'" of this scenario is negative, and there is no reading of '
                        .'this scenario under which it can be.',
                    'القيمة المحفوظة «'.$name.'» في هذا السيناريو سالبة، ولا قراءة لهذا السيناريو '
                        .'تحتملها.',
                );

                continue;
            }

            $inputs[$name] = (string) $decimal;
        }

        return [$inputs, $problems];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function problem(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }
}
