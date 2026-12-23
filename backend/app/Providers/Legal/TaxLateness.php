<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Risk\PenaltyEstimates;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskMoney;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\FiledTax;
use App\Domain\Legal\Tax\Lateness;
use App\Domain\Legal\Tax\LatenessCharge;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalRisk;
use App\Models\LegalTaxPayment;
use App\Models\User;

/**
 * What it could cost that a return or a tax was late, for each tax and period of one set of books.
 *
 * Read from the register and from approved penalty rules, and kept nowhere. The law is the law of the
 * day it was due. Each rule is priced by itself and none are added together: a fixed penalty and a
 * daily one for one delay are usually alternatives, and nothing in a rule says otherwise.
 *
 * None of it has been charged. What an authority did charge is on the risk register, is listed beside
 * this under its own words, and is never worked out here.
 */
final readonly class TaxLateness
{
    /** The subjects a penalty on a tax is filed under, where the rule itself names no tax. */
    private const ABOUT_TAX = [
        'corporate_tax', 'value_added_tax', 'sales_tax', 'withholding_tax', 'payroll_and_social', 'customs_and_trade', 'governance_and_filings', 'penalties',
    ];

    public function __construct(
        private TaxBalances $balances,
        private TaxSettlements $register,
        private RulesInForce $rules,
        private ReadableBooks $books,
    ) {}

    /**
     * @param  string  $asOf  today, or a later day the business wants to know the price of
     * @return array{late: list<array<string, mixed>>, unplaced: list<array<string, mixed>>, contested: list<string>}
     */
    public function of(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, string $asOf, User $reader): array
    {
        $payments = $this->register->payments($entity, Book::of($book), $from, $to);
        $late = $unplaced = $contested = [];

        foreach ($this->balances->of($entity, $book, $from, $to, $reader) as $row) {
            if ($row['due_on'] === null || $row['due_on'] >= $asOf || ($row['duty']['untold'] ?? false)) {
                continue;
            }

            $paid = $payments->filter(static fn (LegalTaxPayment $one): bool => $one->jurisdiction_id === $row['place']['id'] && $one->tax_domain === $row['tax']
                && $one->hasAPaper() && $one->period_from->toDateString() === $row['period']['from'] && $one->period_to->toDateString() === $row['period']['to']);
            $delays = array_values(array_filter([
                Lateness::ofTheReturn($row['due_on'], $this->handedInOn($row, $book), $asOf, $row['due'], $paid),
                Lateness::ofThePayment($row['due_on'], $asOf, $row['due'], $paid),
            ]));

            if ($delays === []) {
                continue;
            }

            $found = $this->penaltiesOn($entity, $row);
            $contested = [...$contested, ...$found['contested']];
            $unplaced += $found['unplaced'];

            $late[] = [
                'place' => $row['place'],
                'tax' => $row['tax'],
                'label' => $row['label'],
                'label_ar' => $row['label_ar'],
                'period' => $row['period'],
                'due_on' => $row['due_on'],
                'duty' => $row['duty'],
                'due' => $row['due'],
                'basis' => $row['basis'],
                'kind' => $row['kind'],
                'delays' => array_map(static fn (Lateness $delay): array => self::told($delay, $found['rules'][$delay->breach] ?? [], $paid->isNotEmpty()), $delays),
                'charged_by_an_authority' => $this->alreadyCharged($row['duty']['id'] ?? null, $reader),
            ];
        }

        return ['late' => $late, 'unplaced' => array_values($unplaced), 'contested' => array_values(array_unique($contested))];
    }

    /** @param  array<string, mixed>  $row */
    private function handedInOn(array $row, Company|LegalEntity $book): ?string
    {
        if ($row['filing'] === null) {
            return null;
        }

        $filing = $this->books->opened(Book::of($book)->companyIds(), static fn (): LegalFiling => LegalFiling::query()->with('obligation')->findOrFail($row['filing']['id']));

        // One that was turned down is as if none had been handed in, for what a delay costs.
        return FiledTax::firstHandedInOn($filing) ?? ($row['turned_down'] ? null : $row['filing']['submitted_on']);
    }

    /**
     * The approved penalties of one place on one tax, by what each is for, as the law stood on the
     * day it was due. A country's penalty on its own tax says nothing about the tax of a state in it,
     * so the place that is owed is the only one asked.
     *
     * @param  array<string, mixed>  $row
     * @return array{rules: array<string, list<array<string, mixed>>>, unplaced: array<int, array<string, mixed>>, contested: list<string>}
     */
    private function penaltiesOn(LegalEntity $entity, array $row): array
    {
        $found = $this->rules->governingOn($row['place']['id'], $row['due_on'], [RuleOutcome::PENALTY]);
        $rules = $unplaced = [];

        foreach ($found['governing'] as [$rule, $version]) {
            $outcome = is_array($version->outcome) ? $version->outcome : [];
            $tax = TaxType::of($outcome, (string) $rule->key);
            $topic = (string) $version->packVersion?->pack?->topic;

            if ($tax !== $row['tax'] && ($tax !== TaxType::UNKNOWN || ! in_array($topic, self::ABOUT_TAX, true))) {
                continue;
            }

            [$verdict] = EntityVerdict::explained($entity, $version, $row['due_on']);

            if ($verdict->isNo()) {
                continue;
            }

            $version->loadMissing('sourceVersions');
            [$schedule] = PenaltySchedule::read($outcome);
            $breach = $outcome['breach'] ?? null;
            $said = [
                ...RuleCitation::of($rule, $version, $row['place']['id']),
                'terms' => $schedule?->terms(),
            ];

            if ($tax === TaxType::UNKNOWN || $breach === null) {
                $unplaced[(int) $version->id] = [...$said, ...self::doesNotSay($tax === TaxType::UNKNOWN)];
            } else {
                $rules[$breach][] = [
                    'said' => $said, 'schedule' => $schedule, 'applies' => $verdict->answer, 'waiting_for' => PenaltyEstimates::waitingFor($verdict, $version),
                    'group' => $rule->exclusivity_group,
                ];
            }
        }

        return [
            'rules' => $rules,
            'unplaced' => $unplaced,
            'contested' => array_column($found['ambiguous'], 'rule_key'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array<string, mixed>
     */
    private static function told(Lateness $delay, array $rules, bool $anyPaid): array
    {
        $charges = array_map(static fn (array $one): array => [
            ...$one['said'],
            'applies' => $one['applies'],
            'waiting_for' => $one['waiting_for'],
            'instead_of' => self::insteadOf($one, $rules),
            ...($one['schedule'] instanceof PenaltySchedule
                ? LatenessCharge::of($one['schedule'], $delay)
                : ['figure' => self::unreadable(), 'counted' => [], 'reached_the_cap' => 'no']),
        ], $rules);
        $filing = $delay->breach === RuleOutcome::LATE_FILING;

        return [
            'for' => $delay->breach,
            'label' => $filing ? 'Filing the return late' : 'Paying the tax late',
            'label_ar' => $filing ? 'التأخر في تقديم الإقرار' : 'التأخر في سداد الضريبة',
            'since' => $delay->since->toDateString(),
            'until' => $delay->until->toDateString(),
            'days_late' => $delay->days(),
            'goes_on' => $delay->goesOn,
            'rests_on' => self::restsOn($delay, $filing, $anyPaid),
            'charges' => $charges,
            'why_none' => $charges === [] ? Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                $filing
                    ? 'No approved rule here states what a late return of this tax costs. That does not say that it costs nothing.'
                    : 'No approved rule here states what paying this tax late costs. That does not say that it costs nothing.',
                [],
                $filing
                    ? 'لا توجد هنا قاعدة معتمدة تحدّد كلفة التأخر في إقرار هذه الضريبة، ولا يعني ذلك أنه بلا كلفة.'
                    : 'لا توجد هنا قاعدة معتمدة تحدّد كلفة التأخر في سداد هذه الضريبة، ولا يعني ذلك أنه بلا كلفة.',
            ) : null,
        ];
    }

    /**
     * The rules of which only one would be charged with this one, where a reviewer said so.
     *
     * @param  array<string, mixed>  $one
     * @param  list<array<string, mixed>>  $rules
     * @return list<array{title: string, title_ar: string}>
     */
    private static function insteadOf(array $one, array $rules): array
    {
        $others = array_filter($rules, static fn (array $other): bool => $one['group'] !== null
            && $other['group'] === $one['group'] && $other['said']['rule_version_id'] !== $one['said']['rule_version_id']);

        return array_map(static fn (array $other): array => ['title' => $other['said']['title'], 'title_ar' => $other['said']['title_ar']], array_values($others));
    }

    /**
     * What the delay is read from. Silence in a register is not proof, so it is said to be silence.
     *
     * @return list<array{en: string, ar: string}>
     */
    private static function restsOn(Lateness $delay, bool $filing, bool $anyPaid): array
    {
        return match (true) {
            $filing && $delay->goesOn => [[
                'en' => 'No return is recorded as handed in for this period. If one was, record it and this goes.',
                'ar' => 'لا يوجد إقرار مسجَّل على أنه قُدِّم عن هذه الفترة. وإن كان قد قُدِّم فسجّله ويزول هذا التقدير.',
            ]],
            $filing => [['en' => 'The day the return was recorded as handed in.', 'ar' => 'اليوم المسجَّل لتقديم الإقرار.']],
            $delay->late instanceof Metric => [Unavailable::because($delay->late)],
            ! $anyPaid => [[
                'en' => 'No payment with a document is recorded for this period, so all of the tax is taken as unpaid. If it was paid, record the payment with its document.',
                'ar' => 'لا يوجد سداد مسجَّل بمستنده عن هذه الفترة، فتُعدّ الضريبة كلها غير مسددة. وإن كانت قد سُدِّدت فسجّل السداد مع مستنده.',
            ]],
            default => [['en' => 'The payments recorded for this period, each on its day.', 'ar' => 'المدفوعات المسجَّلة عن هذه الفترة، كلٌّ في يومها.']],
        };
    }

    /**
     * What an authority has already charged over the same duty, from the risk register.
     *
     * @return list<array<string, mixed>>
     */
    private function alreadyCharged(?int $duty, User $reader): array
    {
        if ($duty === null) {
            return [];
        }

        $exposure = RiskDisclosure::visibleTo($reader)->exposure;

        return LegalRisk::query()->authoritative()
            ->where('legal_obligation_id', $duty)
            ->whereIn('penalty_basis', RiskVocabulary::IMPOSED_BASES)
            ->where('penalty_amount', '>', 0)
            ->orderBy('id')->get()
            ->map(static fn (LegalRisk $risk): array => [
                'risk_id' => (int) $risk->id,
                'label' => 'Imposed by an authority',
                'label_ar' => 'غرامة مفروضة من جهة رسمية',
                'penalty_basis' => (string) $risk->penalty_basis,
                'figure' => $exposure ? RiskMoney::penalty($risk) : TaxDisclosure::withheld('legal.view_financial_exposure'),
            ])->all();
    }

    /** @return array{why: string, why_ar: string} */
    private static function doesNotSay(bool $whichTax): array
    {
        return $whichTax
            ? ['why' => 'This rule does not say which tax it is on, so it is put against none.', 'why_ar' => 'لا تذكر هذه القاعدة الضريبة التي تخصها، فلا تُنسب إلى أي ضريبة.']
            : ['why' => 'This rule does not say whether it is for filing late or for paying late, so it is put against neither.', 'why_ar' => 'لا تذكر هذه القاعدة هل هي عن التأخر في التقديم أم في السداد، فلا تُنسب إلى أيهما.'];
    }

    private static function unreadable(): Metric
    {
        return Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE, 'This rule states an amount and a percentage together, so what it charges cannot be read from it.', [],
            'تذكر هذه القاعدة مبلغاً ونسبة معاً، فلا يمكن أن يُقرأ منها ما تفرضه.',
        );
    }
}
