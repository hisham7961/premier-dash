<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What a value added tax return for one set of books would say, worked out from approved rules.
 *
 * Tax on sales, less the part of the tax on purchases a rule lets the business recover, less the
 * credits somebody recorded and approved. Each line names the rule version it was worked out from
 * and how, so that an accountant can redo it.
 *
 * It is not what Odoo recorded. The recorded tax is what somebody posted; this is what the rules
 * make of the same sales, and the two are kept in two places so that they can disagree.
 *
 * ## What stops it
 *
 * Nothing, where a line cannot be settled: the line says why and the totals under it are not given.
 * It is refused only where there is no approved rate for any day of the period, because then there
 * is no return to draw and a table of blanks would look like one.
 */
final class VatReturn
{
    public const KIND = 'vat_return';

    public const OUTPUT_TAX = 'output_tax';

    public const INPUT_TAX = 'input_tax';

    public const ADJUSTMENTS = 'adjustments';

    public const NET = 'net_tax';

    /** The figures of it that something else may name. */
    public const FIGURES = [self::OUTPUT_TAX, self::INPUT_TAX, self::ADJUSTMENTS, self::NET];

    public function __construct(
        private readonly TaxPosition $position = new TaxPosition,
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RatesForEntity $rates = new RatesForEntity,
        private readonly CreditLines $credits = new CreditLines,
    ) {}

    public function of(Company $book, LegalEntity $entity, string $from, string $to): TaxComputation
    {
        $currency = strtoupper((string) $book->currency_code);

        if ($entity->jurisdiction_id === null) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $position = $this->position->for($entity, $from, $to, new TaxDisclosure(recorded: true, modelled: true), $book);

        if ($position['basis']['rates_in_force'] === [] && $position['basis']['rules_ambiguous'] === []) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate',
                'No approved rule states a value added tax rate for this place in this period.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة لضريبة القيمة المضافة في هذا المكان خلال هذه الفترة.',
            );
        }

        $sales = $this->onSales($position, $currency);
        $output = TaxComputation::total(
            $sales, $currency,
            'Each kind of sale at the rate the rule approved for it.',
            'كل نوع من المبيعات بالنسبة التي اعتمدتها القاعدة له.',
        );

        $purchases = $this->onPurchases($book, $entity, $from, $to, $currency);
        $input = TaxComputation::total(
            $purchases, $currency,
            'The tax suppliers charged, in the part an approved rule lets the business recover.',
            'الضريبة التي حمّلها الموردون، بالقدر الذي تسمح قاعدة معتمدة باسترداده.',
        );

        [$adjustments, $adjusted, $net] = $this->settle($entity, $from, $to, $currency, $output, $input);

        return new TaxComputation(self::KIND, $from, $to, $currency, [
            TaxComputationLine::heading('sales', 'Tax on sales', 'الضريبة على المبيعات'),
            ...$sales,
            new TaxComputationLine(self::OUTPUT_TAX, TaxComputationLine::TOTAL, 'Output tax', 'ضريبة المخرجات', $output, $position['figures']['sales_base']),
            TaxComputationLine::heading('purchases', 'Tax on purchases', 'الضريبة على المشتريات'),
            ...$purchases,
            new TaxComputationLine(self::INPUT_TAX, TaxComputationLine::TOTAL, 'Input tax that may be recovered', 'ضريبة المدخلات القابلة للاسترداد', $input),
            TaxComputationLine::heading('credits', 'Adjustments', 'التعديلات'),
            ...$adjustments,
            new TaxComputationLine(self::ADJUSTMENTS, TaxComputationLine::TOTAL, 'Adjustments counted', 'التعديلات المحتسبة', $adjusted),
            TaxComputationLine::heading('result', 'Result', 'النتيجة'),
            $net,
        ]);
    }

    /**
     * One line for each kind of sale, and again for the days after a rate changed.
     *
     * @param  array<string, mixed>  $position
     * @return list<TaxComputationLine>
     */
    private function onSales(array $position, string $currency): array
    {
        $cut = $position['basis']['rate_changed_on'] !== [];
        $shapes = $position['classification']['shapes'];
        $lines = [];

        foreach ($shapes as $place => $shape) {
            [$during, $duringAr] = self::during($shape['from'], $shape['to'], $cut);

            /** @var Metric $base */
            $base = $shape['base'];
            $money = $base->money()?->rounded();
            $decided = $shape['rate'] !== null && $money !== null;

            $lines[] = new TaxComputationLine(
                'sales:'.$place, TaxComputationLine::LINE,
                SaleAttribute::describe($shape['attributes'], false).$during,
                SaleAttribute::describe($shape['attributes'], true).$duringAr,
                match (true) {
                    $decided => Metric::estimated(TaxComputation::shareOf($money, (string) $shape['rate']), 'The approved rate on these sales.', [], 'النسبة المعتمدة على هذه المبيعات.'),
                    $shape['rate'] === null => Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $shape['reason'], [], $shape['reason_ar']),
                    default => $base,
                },
                $base, $shape['rate'], $shape['rule_key'], $shape['rule_version_id'],
                $decided ? self::worked($money, (string) $shape['rate'], (string) $shape['rule_key'], (int) $shape['rule_version_id'], false) : null,
                $decided ? self::worked($money, (string) $shape['rate'], (string) $shape['rule_key'], (int) $shape['rule_version_id'], true) : null,
            );
        }

        /** @var Metric $covered */
        $covered = $position['figures']['base_at_a_decided_rate'];

        // More kinds of sale than are worked out at once: sold, and on no line above.
        if (count($shapes) < $position['basis']['sale_shapes']) {
            $lines[] = new TaxComputationLine('sales:not_classified', TaxComputationLine::LINE, 'Sales not worked out here', 'مبيعات لم تُحتسب هنا', $covered);
        }

        return $lines !== [] ? $lines : [new TaxComputationLine(
            'sales:none', TaxComputationLine::LINE, 'No sale was posted in this period', 'لم تُرحَّل مبيعات في هذه الفترة',
            Metric::estimated(Money::zero($currency), 'There is nothing for a rate to apply to.', [], 'لا يوجد ما تُطبَّق عليه نسبة.'),
        )];
    }

    /**
     * What suppliers charged and how much of it comes back, cut where that rule changed.
     *
     * @return list<TaxComputationLine>
     */
    private function onPurchases(Company $book, LegalEntity $entity, string $from, string $to, string $currency): array
    {
        $jurisdiction = (int) $entity->jurisdiction_id;
        $stretches = $this->rules->stretchesOf($jurisdiction, $from, $to, [RuleOutcome::RATE], RatesForEntity::about(TaxType::VAT, RateBasis::INPUT_TAX));
        $lines = [];

        foreach ($stretches as ['from' => $first, 'to' => $last]) {
            [$during, $duringAr] = self::during($first, $last, count($stretches) > 1);
            $charged = $this->charged((int) $book->id, $first, $last, $currency);
            $money = $charged->money()?->rounded();

            $lines[] = new TaxComputationLine(
                'purchases:'.$first.':charged', TaxComputationLine::MEMO,
                'Charged by suppliers, as recorded'.$during, 'ما حمّله الموردون كما هو مسجَّل'.$duringAr, $charged,
            );

            // Nothing was charged, so there is nothing for a rule to give back.
            $rate = $money?->isZero() === true ? null : $this->rates->one($entity, $jurisdiction, $last, TaxType::VAT, RateBasis::INPUT_TAX, [
                'No approved rule states how much of the tax on purchases may be recovered.',
                'لا توجد قاعدة معتمدة تبيّن كم يمكن استرداده من الضريبة على المشتريات.',
            ]);

            $lines[] = match (true) {
                $money === null => self::recoverable($first, $during, $duringAr, $charged, $charged),
                $rate instanceof Metric => self::recoverable($first, $during, $duringAr, $rate, $charged),
                $rate === null => self::recoverable($first, $during, $duringAr, Metric::estimated(
                    $money, 'No tax was charged on purchases in these days.', [], 'لم تُحمَّل ضريبة على المشتريات في هذه المدة.',
                ), $charged),
                default => self::recoverable($first, $during, $duringAr, Metric::estimated(
                    TaxComputation::shareOf($money, $rate['rate']),
                    'The approved share of the tax suppliers charged.', [],
                    'النسبة المعتمدة من الضريبة التي حمّلها الموردون.',
                ), $charged, $rate, $money),
            };
        }

        return $lines;
    }

    /** @param  array{rate: string, rule_key: string, rule_version_id: int, title: string, title_ar: string}|null  $rate */
    private static function recoverable(string $from, string $during, string $duringAr, Metric $amount, Metric $charged, ?array $rate = null, ?Money $money = null): TaxComputationLine
    {
        return new TaxComputationLine(
            'purchases:'.$from.':recoverable', TaxComputationLine::LINE,
            'Recoverable'.$during, 'القابل للاسترداد'.$duringAr,
            $amount, $charged,
            $rate['rate'] ?? null, $rate['rule_key'] ?? null, $rate['rule_version_id'] ?? null,
            $rate === null || $money === null ? null : self::worked($money, $rate['rate'], $rate['rule_key'], $rate['rule_version_id'], false),
            $rate === null || $money === null ? null : self::worked($money, $rate['rate'], $rate['rule_key'], $rate['rule_version_id'], true),
        );
    }

    /** The tax on supplier documents of these days, or why it cannot be added up. */
    private function charged(int $companyId, string $from, string $to, string $currency): Metric
    {
        $short = PostedTax::whyIncomplete([$companyId], $from, $to, Invoice::SUPPLIER_TYPES);

        if ($short !== null) {
            return $short;
        }

        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach (PostedTax::rows([$companyId], $from, $to, Invoice::SUPPLIER_TYPES) as $row) {
            $sum->add((string) $row->tax, (string) $row->code, CarbonImmutable::parse((string) $row->date));
        }

        return $sum->isComplete()
            ? Metric::ok($sum->total())
            : Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary(), [], $sum->failureSummaryAr());
    }

    /**
     * The credits that count, and what is left to pay or to have back.
     *
     * @return array{0: list<TaxComputationLine>, 1: Metric, 2: TaxComputationLine}
     */
    private function settle(LegalEntity $entity, string $from, string $to, string $currency, Metric $output, Metric $input): array
    {
        $before = $output->money() === null || $input->money() === null
            ? Metric::unavailable(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'The output tax or the input tax above is not settled, so what is due is not known.',
                [],
                'ضريبة المخرجات أو المدخلات أعلاه غير محسومة، فلا يُعرف المستحق.',
            )
            : Metric::estimated(
                $output->money()->minus($input->money()),
                'Output tax less the input tax that may be recovered.',
                [],
                'ضريبة المخرجات ناقص ضريبة المدخلات القابلة للاسترداد.',
            );

        [$lines, $adjusted] = $this->credits->against($entity, TaxType::VAT, $from, $to, $currency, $before);
        $books = count(EntityBooks::verifiedCompanies($entity));

        $net = match (true) {
            $before->money() === null => $before,
            $adjusted->money() === null => $adjusted,
            default => Metric::estimated(
                $before->money()->minus($adjusted->money()),
                'Output tax less input tax less the adjustments counted.'.($books > 1 ? ' For these books alone: the entity keeps '.$books.' sets, and a return covers all of them.' : ''),
                [],
                'ضريبة المخرجات ناقص المدخلات ناقص التعديلات المحتسبة.'.($books > 1 ? ' لهذه الدفاتر وحدها، فالكيان يمسك '.$books.' مجموعات من الدفاتر والإقرار يشملها جميعاً.' : ''),
            ),
        };

        [$label, $labelAr] = match (true) {
            $net->money() === null => ['Net payable or reclaimable', 'الصافي المستحق أو المسترد'],
            $net->money()->isNegative() => ['Net reclaimable', 'الصافي القابل للاسترداد'],
            default => ['Net payable', 'الصافي المستحق'],
        };

        return [$lines, $adjusted, new TaxComputationLine(self::NET, TaxComputationLine::TOTAL, $label, $labelAr, $net, how: $net->basis, howAr: $net->basisAr)];
    }

    /** @return array{0: string, 1: string} */
    private static function during(string $from, string $to, bool $cut): array
    {
        return $cut ? [', '.$from.' to '.$to, '، من '.$from.' إلى '.$to] : ['', ''];
    }

    private static function worked(Money $base, string $rate, string $rule, int $version, bool $arabic): string
    {
        return $arabic
            ? $base->toDecimalString().' '.$base->currency.' بنسبة '.$rate.'% وفق القاعدة '.$rule.'، الإصدار '.$version.'.'
            : $base->toDecimalString().' '.$base->currency.' at '.$rate.'% by rule '.$rule.', version '.$version.'.';
    }
}
