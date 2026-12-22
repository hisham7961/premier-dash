<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Employing people somewhere new: what the law adds to their pay, and what it asks of an employer.
 *
 * The salaries are the author's. Everything added to them comes from a rate rule on wages that says
 * who bears it, because a contribution an employer pays and one deducted from an employee's pay
 * change different figures, and a rule that does not say which changes neither.
 *
 * ## One unsettled contribution leaves the total unsaid
 *
 * The parts that are known are listed. The total is not drawn from them: a cost of employment with a
 * piece missing is lower than the real one, and it is the figure somebody would hire on.
 */
final class HiringScenario implements ScenarioBlocks
{
    /** How many times a year an amount stated per period is paid. */
    private const TIMES_A_YEAR = [
        'month' => 12, 'quarter' => 4, 'half_year' => 2, 'year' => 1, 'calendar_year' => 1, 'fiscal_year' => 1,
    ];

    /** Subjects that bear on an employer. */
    private const EMPLOYING = ['payroll_and_social', 'employment', 'corporate_tax', 'licensing'];

    public function __construct(private readonly ScenarioDuties $duties = new ScenarioDuties) {}

    public function blocks(ScenarioRun $run): array
    {
        $currency = (string) $run->definition->currency();
        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => [], 'employment' => []];
        $trace = [];

        foreach ($run->places() as $place) {
            $employer = $this->employer($run, $currency);
            $found = $this->duties->at($run, $place, $employer, topics: self::EMPLOYING);

            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->silences($run, $place, $found['readings'], ['payroll_and_social' => ScenarioEntries::EMPLOYMENT]),
                ...$this->duties->presence($run, $place, $found['asked']),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $employer, $found['entries'])];

            [$cost, $lines] = $this->cost($run, $place, $currency);
            $answer['employment'][] = $cost;
            $trace = [...$trace, ...$lines];
        }

        $only = count($answer['employment']) === 1 ? $answer['employment'][0] : null;

        return [
            ...$answer,
            'tax' => [
                'liability' => $only !== null ? $only['employer_contributions'] : SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'Hiring in two countries is two different costs. Each is listed by itself.',
                    'التوظيف في دولتين تكلفتان مختلفتان. وكلٌّ منهما مذكورة على حدة.',
                ),
                'trace' => $trace,
            ],
        ];
    }

    /**
     * What these people would cost an employer in one place.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function cost(ScenarioRun $run, int $place, string $currency): array
    {
        $salaries = BigDecimal::zero();
        $people = 0;

        /** @var array<int, array{reading: RuleReading, bears: string|null, amount: BigDecimal, open: array{0: string, 1: string}|null}> $lines */
        $lines = [];

        foreach ($this->bands($run) as $band) {
            $paid = BigDecimal::of($band['annual_salary'])->multipliedBy($band['headcount']);
            $salaries = $salaries->plus($paid);
            $people += $band['headcount'];

            $supposed = $this->employer($run, $currency)->with(new Supposition(named: [
                SuppositionName::ANNUAL_SALARY => Supposition::money($band['annual_salary'], $currency),
            ]));

            foreach (ScenarioRates::ofTax($run->read($place, [RuleOutcome::RATE], $supposed), TaxType::PAYROLL) as $reading) {
                $id = (int) $reading->version->id;
                $lines[$id] ??= ['reading' => $reading, 'bears' => self::bearerOf($reading), 'amount' => BigDecimal::zero(), 'open' => null];

                if ($reading->verdict->isNo()) {
                    continue;
                }

                [$amount, $open] = $reading->verdict->isUnknown()
                    ? [null, ['Whether this applies is not settled for every salary.', 'لم يُبَتّ في انطباق هذا على كل راتب.']]
                    : $this->contribution($reading, $paid, $band['headcount'], $currency);

                $lines[$id]['open'] ??= $open;
                $lines[$id]['amount'] = $lines[$id]['amount']->plus($amount ?? 0);
            }
        }

        $open = array_filter($lines, static fn (array $line): bool => $line['open'] !== null);
        $why = match (true) {
            $lines === [] => SimulatedBasis::noCoverage(
                'No approved rule states what employing people adds to their pay here on '.$run->asOf().'. That is unknown, which is not nothing.',
                'لا توجد هنا قاعدة معتمدة تنصّ على ما يضيفه التوظيف إلى الأجر في '.$run->asOf().'. وهذا غير معروف، وليس لا شيء.',
            ),
            $open !== [] => SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                count($open).' of '.count($lines).' contributions are not settled, so no total is given. A total without them would be too low.',
                'لم يُبَتّ في '.count($open).' من '.count($lines).' اشتراكات، فلا يُعطى إجمالي. والإجمالي من دونها يكون أقل من الحقيقة.',
            ),
            default => null,
        };

        $sum = static fn (string $bears): BigDecimal => array_reduce(
            array_filter($lines, static fn (array $line): bool => $line['bears'] === $bears),
            static fn (BigDecimal $total, array $line): BigDecimal => $total->plus($line['amount']),
            BigDecimal::zero(),
        );

        $byEmployer = $sum('employer');
        $figure = static fn (BigDecimal $amount): Metric => $why ?? $run->disclosure->modelled(
            SimulatedBasis::estimated(Money::of($amount, $currency), ['as_of' => $run->asOf(), 'headcount' => $people]),
        );

        $contributions = array_map(fn (array $line): array => $this->line($run, $line, $currency), array_values($lines));

        return [[
            'jurisdiction_id' => $place,
            'headcount' => $people,
            'currency' => $currency,
            'as_of' => $run->asOf(),
            'salaries' => SimulatedBasis::estimated(Money::of($salaries, $currency), ['is_an_assumption' => true]),
            'employer_contributions' => $figure($byEmployer),
            'employee_deductions' => $figure($sum('employee')),
            'employer_cost' => $figure($salaries->plus($byEmployer)),
            'contributions' => $contributions,
        ], array_values(array_filter($contributions, static fn (array $line): bool => $line['amount']->isAvailable()))];
    }

    /**
     * What one rule adds for one band of salaries, or why it cannot be worked out.
     *
     * @return array{0: BigDecimal|null, 1: array{0: string, 1: string}|null}
     */
    private function contribution(RuleReading $reading, BigDecimal $paid, int $people, string $currency): array
    {
        $outcome = $reading->outcome();
        $rate = isset($outcome['rate']) ? (string) $outcome['rate'] : null;
        $basis = $outcome['basis'] ?? null;
        $unit = $outcome['unit'] ?? null;

        if ($rate === null || self::bearerOf($reading) === null) {
            return [null, ['The rule does not say whether the employer or the employee bears this.', 'لا تذكر القاعدة أيتحمّل هذا صاحب العمل أم الموظف.']];
        }

        if ($unit === 'percent' && in_array($basis, [ChargeBasis::EMPLOYER_ON_SALARY, ChargeBasis::EMPLOYEE_ON_SALARY], true)) {
            return [ScenarioRates::percentOf($paid, $rate), null];
        }

        if ($unit === 'currency:'.$currency && in_array($basis, [ChargeBasis::EMPLOYER_PER_PERSON, ChargeBasis::EMPLOYEE_PER_PERSON], true)) {
            $times = self::TIMES_A_YEAR[$outcome['applies_per'] ?? ''] ?? null;

            return $times === null
                ? [null, ['The rule states an amount for each person and not how often it is paid.', 'تنصّ القاعدة على مبلغ لكل شخص ولا تذكر كم مرة يُدفع.']]
                : [BigDecimal::of($rate)->multipliedBy($people)->multipliedBy($times), null];
        }

        return [null, ['This is stated in a unit that cannot be set against these salaries.', 'هذا منصوص بوحدة لا يمكن مقارنتها بهذه الرواتب.']];
    }

    /**
     * @param  array{reading: RuleReading, bears: string|null, amount: BigDecimal, open: array{0: string, 1: string}|null}  $line
     * @return array<string, mixed>
     */
    private function line(ScenarioRun $run, array $line, string $currency): array
    {
        $outcome = $line['reading']->outcome();
        $percent = ($outcome['unit'] ?? null) === 'percent';

        return [
            ...ScenarioEntries::cite($line['reading']),
            'component' => 'contribution',
            'label' => (string) $line['reading']->rule->title,
            'label_ar' => (string) $line['reading']->rule->title_ar,
            'borne_by' => $line['bears'],
            'rate_percent' => $percent && isset($outcome['rate']) ? (string) $outcome['rate'] : null,
            'amount_per_person' => ! $percent && isset($outcome['rate']) ? (string) $outcome['rate'] : null,
            'per' => $outcome['applies_per'] ?? null,
            'amount' => $line['open'] !== null
                ? SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, $line['open'][0], $line['open'][1])
                : $run->disclosure->modelled(SimulatedBasis::estimated(
                    Money::of($line['amount'], $currency),
                    ['rule_version_id' => (int) $line['reading']->version->id, 'as_of' => $run->asOf()],
                )),
            'base_is_an_assumption' => true,
            'rate_is_from_an_approved_rule' => true,
        ];
    }

    private static function bearerOf(RuleReading $reading): ?string
    {
        return match ($reading->outcome()['basis'] ?? null) {
            ChargeBasis::EMPLOYER_ON_SALARY, ChargeBasis::EMPLOYER_PER_PERSON => 'employer',
            ChargeBasis::EMPLOYEE_ON_SALARY, ChargeBasis::EMPLOYEE_PER_PERSON => 'employee',
            default => null,
        };
    }

    /** The employer as a whole, before looking at any one salary. */
    private function employer(ScenarioRun $run, string $currency): Supposition
    {
        $bands = $this->bands($run);
        $people = array_sum(array_column($bands, 'headcount'));
        $payroll = array_reduce(
            $bands,
            static fn (BigDecimal $sum, array $band): BigDecimal => $sum->plus(
                BigDecimal::of($band['annual_salary'])->multipliedBy($band['headcount']),
            ),
            BigDecimal::zero(),
        );

        return new Supposition(
            named: [
                SuppositionName::HEADCOUNT => $people,
                SuppositionName::ANNUAL_PAYROLL => Supposition::money((string) $payroll, $currency),
            ],
            counts: [LegalFactKey::EMPLOYEE_COUNT => $people],
        );
    }

    /** @return list<array{headcount: int, annual_salary: string}> */
    private function bands(ScenarioRun $run): array
    {
        $bands = $run->definition->inputs['salary_bands'] ?? [];

        return is_array($bands) ? array_values($bands) : [];
    }
}
