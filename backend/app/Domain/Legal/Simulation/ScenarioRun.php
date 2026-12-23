<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Closure;
use InvalidArgumentException;

/**
 * One scenario being answered for one reader: the rules it asks, and what they asked back.
 *
 * Every type of scenario puts situations to approved rules through {@see ScenarioRun::read()} and
 * through nothing else, so four things are true of all of them without each having to remember: the
 * rules are the ones governing the scenario's date, every version consulted is recorded for pinning
 * (including the ones that answered *no*, because a different answer from one of those would change
 * the result just as much), a rule two approved versions disagree about is reported and not chosen
 * between, and a rule that could not be settled leaves a question somebody can answer.
 */
final class ScenarioRun
{
    /** The figures of a business that change with what it sells. */
    public const SOLD = [DerivedFigure::TURNOVER, DerivedFigure::TAXABLE_TURNOVER];

    private const NOTHING_IS_TAXED = 'untaxed_sales_are_taxable';

    /** @var array<int, LegalRuleVersion> */
    private array $versions = [];

    /** @var array<string, array<string, mixed>> what a rule asked and nothing answered */
    private array $questions = [];

    /** @var array<string, array<string, mixed>> what a rule asked and the author answered */
    private array $answered = [];

    /** @var array<string, array<string, mixed>> */
    private array $contested = [];

    /** @var array<string, array<string, mixed>> what a rule asked and this scenario settled by taking one figure for another */
    private array $assumed = [];

    /** @var array<string, array{en: string, ar: string}> */
    private array $takenAs = [];

    /** @var array<int, Jurisdiction|null> */
    private array $places = [];

    public readonly ScenarioRecord $record;

    public function __construct(
        public readonly LegalScenarioDefinition $definition,
        public readonly SimulationDisclosure $disclosure,
        private readonly RuleSource $rules,
        public readonly ?LegalEntity $entity = null,

        ?ScenarioRecord $record = null,

        /**
         * One of an entity's own figures over a window, as it is and as the scenario would leave it.
         * `untaxed` says that every sale was counted because the books put no tax on any of them.
         *
         * Handed in, because the arithmetic of a supposition is the what-if engine's and this module
         * may not reach it.
         *
         * @var (Closure(LegalEntity, string, string): array{before: Metric, after: Metric, untaxed: bool})|null
         */
        private readonly ?Closure $restated = null,
        private readonly ActivityNames $activities = new ActivityNames,
    ) {
        $this->record = $record ?? ScenarioRecord::live();
    }

    public function asOf(): string
    {
        return (string) $this->definition->asOf;
    }

    public function date(): CarbonImmutable
    {
        return $this->definition->day();
    }

    /** @return list<int> */
    public function places(): array
    {
        return $this->definition->jurisdictionIds;
    }

    public function place(int $jurisdictionId): ?Jurisdiction
    {
        if (! array_key_exists($jurisdictionId, $this->places)) {
            $this->places[$jurisdictionId] = Jurisdiction::query()->find($jurisdictionId);
        }

        return $this->places[$jurisdictionId];
    }

    public function countryOf(int $jurisdictionId): ?string
    {
        $code = $this->place($jurisdictionId)?->country_code;

        return is_string($code) && $code !== '' ? mb_strtoupper($code) : null;
    }

    /** Whether this scenario changes what an entity's own books hold. */
    public function restates(): bool
    {
        return $this->restated !== null;
    }

    /**
     * One of an entity's own figures over the window a rule measures, before the scenario and after.
     *
     * @param  array{country?: string|null, state?: string|null}  $there  where it is counted, if it is of one place
     * @return array{before: Metric, after: Metric, untaxed: bool}|null
     */
    public function over(LegalEntity $entity, string $figure, string $window, array $there = []): ?array
    {
        if ($this->restated === null) {
            return null;
        }

        $at = ($this->restated)($entity, $figure, $window, $there);

        if ($at['untaxed']) {
            $this->takeAs(
                self::NOTHING_IS_TAXED,
                'No sale in these books carries a tax, so all of them are counted as taxable.',
                'لا تحمل أي مبيعات في هذه الدفاتر ضريبة، فاحتُسبت كلها خاضعة لها.',
            );
        }

        return $at;
    }

    /**
     * What an entity's books would hold after the scenario, for whichever window a rule asks about.
     *
     * Nothing for a figure the scenario leaves as it is, which the record answers.
     *
     * @return Closure(string, string): (array{value: string, unit: string}|'not_known'|null)
     */
    public function soldAfter(LegalEntity $entity): Closure
    {
        return function (string $figure, string $window) use ($entity): array|string|null {
            $at = in_array($figure, self::SOLD, true) ? $this->over($entity, $figure, $window) : null;

            if ($at === null) {
                return null;
            }

            $after = $at['after']->money();

            return $after === null ? Supposition::NOT_KNOWN : Supposition::money($after->toDecimalString(), $after->currency);
        };
    }

    /**
     * Put one situation to every governing rule of these kinds.
     *
     * @param  list<string>  $kinds
     * @param  LegalEntity|null  $entity  whose record answers what nobody supposed, if it is about one
     * @param  bool  $asks  whether an unsettled rule should become a question to the author
     * @param  (Closure(LegalRuleVersion): bool)|null  $about  the rules this question is about, where it is not every one
     * @return list<RuleReading>
     */
    public function read(
        int $jurisdictionId,
        array $kinds,
        Supposition $supposition,
        ?LegalEntity $entity = null,
        bool $asks = true,
        ?Closure $about = null,
    ): array {
        $evidence = new SupposedEvidence(
            $supposition,
            $this->date(),
            $this->definition->answers,
            $entity,
            $this->disclosure->figures,
            $this->record,
        );

        $settled = $this->rules->governingOn($jurisdictionId, $this->asOf(), $kinds);

        foreach ($settled['ambiguous'] as $clash) {
            $this->contested[$jurisdictionId.':'.$clash['rule_id']] = ['jurisdiction_id' => $jurisdictionId, ...$clash];
        }

        $readings = [];

        foreach ($settled['governing'] as [$rule, $version]) {
            if ($about !== null && ! $about($version)) {
                continue;
            }

            $this->versions[(int) $version->id] = $version;
            $answers = $evidence->for($version);

            try {
                $verdict = RuleEvaluator::evaluate($version->expression, $answers['declared'], $answers['evidence']);
            } catch (InvalidArgumentException) {
                // Changed outside the registry, so it no longer validates. One unreadable rule is an
                // unknown in the answer, not a reason to refuse every other.
                $verdict = RuleVerdict::couldNotBeEvaluated();
            }

            $reading = new RuleReading(
                $jurisdictionId,
                $rule,
                $version,
                $verdict,
                array_intersect_key($answers['basis'], array_flip($this->readBy($version))),
                $answers['gaps'],
                $answers['declared'],
            );

            $this->hear($reading, $supposition);

            if ($asks && $verdict->isUnknown()) {
                $this->ask($reading);
            }

            $readings[] = $reading;
        }

        return $readings;
    }

    /**
     * What was typed as a turnover, set against a limit on taxable sales.
     *
     * The author may know that some of it is not taxable, and can say so where a rule asks.
     */
    public function takeTurnoverAsTaxable(): void
    {
        $this->takeAs(
            'turnover_is_taxable',
            'The turnover supposed is counted as taxable in full.',
            'يُحتسب الإيراد المفترَض خاضعاً للضريبة كله.',
        );
    }

    /** Something the answer had to take a position on, said in the open. */
    public function takeAs(string $key, string $en, string $ar): void
    {
        $this->takenAs[$key] = ['en' => $en, 'ar' => $ar];
    }

    /** @return list<LegalRuleVersion> */
    public function versions(): array
    {
        return array_values($this->versions);
    }

    /** @return list<array<string, mixed>> */
    public function questions(): array
    {
        return self::listed($this->questions);
    }

    /**
     * The author's own answers that a rule read, in the shape of the question each one settles.
     *
     * An answer is one per name wherever it is asked, so one asked in two places is listed once.
     *
     * @return list<array<string, mixed>>
     */
    public function answered(): array
    {
        return self::listed($this->answered);
    }

    /**
     * What rules asked and this scenario settled by taking one figure for another, which the author
     * may answer instead.
     *
     * @return list<array<string, mixed>>
     */
    public function assumed(): array
    {
        return self::listed($this->assumed);
    }

    /**
     * @param  array<string, array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    private static function listed(array $questions): array
    {
        return array_map(
            static fn (array $question): array => [...$question, 'asked_by' => array_values($question['asked_by'])],
            array_values($questions),
        );
    }

    /** @return list<array<string, mixed>> */
    public function contested(): array
    {
        return array_map(static fn (array $clash): array => [
            ...$clash,
            'note' => 'Two approved versions of this rule both claim this date, so neither is used.',
            'note_ar' => 'تدّعي نسختان معتمدتان من هذه القاعدة هذا التاريخ، فلا تُستعمل أيٌّ منهما.',
        ], array_values($this->contested));
    }

    /**
     * What the author supposed, by the name each thing has on the form.
     *
     * `says` is what a value is called where the value itself is a code: a country, an activity, or
     * what is sold.
     * What they answered because a rule asked is in {@see ScenarioRun::answered()}.
     *
     * @return list<array{input: string, label: string, label_ar: string, kind: string, value: mixed, says: string|null, says_ar: string|null}>
     */
    public function stated(): array
    {
        $labels = ScenarioInput::labels();
        $fields = [...(LegalScenarioDefinition::FIELDS[$this->definition->type] ?? []), ...LegalScenarioDefinition::COMMON];
        $stated = [];

        foreach ($this->definition->inputs as $name => $value) {
            $kind = $fields[$name][0] ?? ScenarioInput::CODE;

            $stated[] = [
                'input' => $name,
                'label' => $labels[$name]['en'] ?? $name,
                'label_ar' => $labels[$name]['ar'] ?? $name,
                'kind' => $kind,
                'value' => $value,
                ...($name === 'activity_codes'
                    ? array_combine(['says', 'says_ar'], array_values(ActivityNames::listed($this->activitiesNamed((array) $value))))
                    : SuppositionName::says($name, ['type' => $kind === ScenarioInput::COUNTRY ? RuleInputs::COUNTRY_CODE : ''], $value)),
            ];
        }

        return $stated;
    }

    /**
     * What these activities are called.
     *
     * Kept with the run: a name read from a company's own file may be written differently next year.
     *
     * @param  list<string>  $codes  of the ones the scenario supposes
     * @return list<array{en: string, ar: string}>
     */
    public function activitiesNamed(array $codes): array
    {
        /** @var array<string, array{en: string, ar: string}> $names */
        $names = $this->record->remember('activities', fn (): array => $this->activities->of($this->definition->codes('activity_codes')));

        return ActivityNames::among($names, $codes);
    }

    /** @return list<array{en: string, ar: string}> */
    public function takenAs(): array
    {
        return array_values($this->takenAs);
    }

    /** @return list<string> */
    private function readBy(LegalRuleVersion $version): array
    {
        return RuleExpression::inputsRead($version->expression);
    }

    private function ask(RuleReading $reading): void
    {
        $names = $reading->verdict->missing;

        foreach ($reading->verdict->refused as $problem) {
            $name = explode(':', $problem, 2)[1] ?? '';

            if (isset($reading->declared[$name])) {
                $names[] = $name;
            }
        }

        foreach (array_unique($names) as $name) {
            $spec = $reading->declared[$name] ?? null;

            if (! is_array($spec)) {
                continue;
            }

            $key = implode(':', [$reading->jurisdictionId, $name, $spec['type'] ?? '', $spec['unit'] ?? '', $spec['reads'] ?? RuleInputs::READS_ONE]);

            $this->questions[$key] = $this->askedBy($reading, $name, $spec, $this->questions[$key] ?? null);
        }
    }

    /** Keep what the author said to a question this rule read, and what was taken for an answer to one. */
    private function hear(RuleReading $reading, Supposition $supposition): void
    {
        $turnoverForTaxable = isset($supposition->figures[DerivedFigure::TAXABLE_TURNOVER]);

        foreach (array_keys($reading->basis, SupposedEvidence::SUPPOSED, true) as $name) {
            $spec = $reading->version->inputs[$name] ?? null;

            if (! is_array($spec) || ($spec['derived_key'] ?? null) !== DerivedFigure::TAXABLE_TURNOVER) {
                continue;
            }

            if ($turnoverForTaxable) {
                $this->takeTurnoverAsTaxable();
            }

            if ($turnoverForTaxable || isset($this->takenAs[self::NOTHING_IS_TAXED])) {
                $this->assumed[$name] = $this->askedBy($reading, $name, $spec, $this->assumed[$name] ?? null);
            }
        }

        foreach (array_keys($reading->basis, SupposedEvidence::ANSWERED, true) as $name) {
            $spec = $reading->declared[$name] ?? null;

            if (! is_array($spec)) {
                continue;
            }

            $said = $this->definition->answers[$name];

            $this->answered[$name] = [
                ...$this->askedBy($reading, $name, $spec, $this->answered[$name] ?? null),
                'value' => $said,
                ...SuppositionName::says($name, $spec, $said),
            ];
        }
    }

    /**
     * One question, with this rule among those that ask it.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>|null  $already  the same question as an earlier rule put it
     * @return array<string, mixed>
     */
    private function askedBy(RuleReading $reading, string $name, array $spec, ?array $already): array
    {
        $question = $already ?? self::question($reading->jurisdictionId, $name, $spec, $reading->gaps[$name] ?? null);

        $question['asked_by'][(int) $reading->version->id] = [
            'rule_key' => $reading->key(),
            'rule_version_id' => (int) $reading->version->id,
            'title' => (string) $reading->rule->title,
            'title_ar' => (string) $reading->rule->title_ar,
        ];

        // The codes these rules compare with. Any other may be typed, and no rule will know it.
        if ($question['type'] === RuleInputs::STRING && $question['values'] === []) {
            $question['suggested'] = array_values(array_unique([
                ...$question['suggested'],
                ...RuleExpression::literalsFor($reading->version->expression, [$name]),
            ]));
        }

        return $question;
    }

    /**
     * One thing a rule asks, as a form puts it to somebody.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public static function question(int $jurisdictionId, string $name, array $spec, ?string $gap): array
    {
        [$label, $labelAr] = SuppositionName::called($name, $spec);
        $reads = (string) ($spec['reads'] ?? RuleInputs::READS_ONE);
        $protected = is_string($spec['fact_key'] ?? null) && LegalFactKey::isSensitive($spec['fact_key']);
        $ordered = $reads === RuleInputs::READS_ORDERED_SET;

        return [
            'jurisdiction_id' => $jurisdictionId,
            'input' => $name,
            'label' => $label,
            'label_ar' => $labelAr,
            'type' => (string) ($spec['type'] ?? ''),
            'unit' => $spec['unit'] ?? null,
            'values' => SuppositionName::choices($name, $spec),
            'suggested' => [],
            'reads' => $reads,
            'period' => $spec['period'] ?? null,
            'gap' => $gap,
            'answerable' => ! $protected && ! $ordered,
            'why_not' => $protected
                ? 'This is protected information about people. It is read from the entity\'s own record and never typed into a scenario.'
                : ($ordered ? 'This rule reads a list in order of size, which a scenario cannot state yet.' : null),
            'why_not_ar' => $protected
                ? 'هذه معلومات محمية عن أشخاص. تُقرأ من سجل الكيان نفسه ولا تُكتب في سيناريو.'
                : ($ordered ? 'تقرأ هذه القاعدة قائمةً مرتّبة بحسب الحجم، ولا يستطيع السيناريو ذكرها بعد.' : null),
            'asked_by' => [],
        ];
    }
}
