<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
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
 * ## A rate that changed inside the period
 *
 * The period is cut where a rule about this tax started or stopped, and each part is worked out
 * under its own law. Applying the closing day's rate to the whole of it would charge the first
 * weeks at a rate that did not exist yet.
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
        $jurisdiction = $entity->jurisdiction_id;

        if ($jurisdiction === null) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $spans = [];

        foreach ($this->spans((int) $jurisdiction, $from, $to) as [$first, $last]) {
            $spans[] = [$first, $last, $this->position->for(
                $entity, $first, $last, new TaxDisclosure(recorded: true, modelled: true), governingOn: $last, book: $book,
            )];
        }

        $anyRate = array_filter($spans, static fn (array $span): bool => $span[2]['basis']['rates_in_force'] !== [] || $span[2]['basis']['rules_ambiguous'] !== []);

        if ($anyRate === []) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate',
                'No approved rule states a value added tax rate for this place in this period.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة لضريبة القيمة المضافة في هذا المكان خلال هذه الفترة.',
            );
        }

        $sales = $purchases = [];

        foreach ($spans as [$first, $last, $position]) {
            $whole = count($spans) === 1;
            $sales = [...$sales, ...$this->onSales($position, $first, $last, $whole)];
            $purchases = [...$purchases, ...$this->onPurchases($entity, (int) $jurisdiction, $position, $first, $last, $whole)];
        }

        $output = TaxComputation::total(
            $sales, $currency,
            'Each kind of sale at the rate the rule approved for it.',
            'كل نوع من المبيعات بالنسبة التي اعتمدتها القاعدة له.',
        );
        $input = TaxComputation::total(
            $purchases, $currency,
            'The tax suppliers charged, in the part an approved rule lets the business recover.',
            'الضريبة التي حمّلها الموردون، بالقدر الذي تسمح قاعدة معتمدة باسترداده.',
        );

        [$adjustments, $adjusted, $net] = $this->settle($entity, $from, $to, $currency, $output, $input);

        return new TaxComputation(self::KIND, $from, $to, $currency, [
            TaxComputationLine::heading('sales', 'Tax on sales', 'الضريبة على المبيعات'),
            ...$sales,
            new TaxComputationLine(self::OUTPUT_TAX, TaxComputationLine::TOTAL, 'Output tax', 'ضريبة المخرجات', $output),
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
     * The period cut at every day a rule about this tax changed.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function spans(int $jurisdiction, string $from, string $to): array
    {
        $starts = [$from];

        foreach ($this->rules->changesWithin($jurisdiction, $from, $to, [RuleOutcome::RATE]) as $change) {
            $version = LegalRuleVersion::query()->find($change['rule_version_id']);

            if (TaxType::of((array) ($version->outcome ?? []), $change['rule_key']) !== TaxType::VAT) {
                continue;
            }

            // A rule that stops does so at the end of the day it is given.
            $starts[] = $change['edge'] === 'ceases'
                ? CarbonImmutable::parse($change['date'])->addDay()->toDateString()
                : $change['date'];
        }

        $starts = array_values(array_unique(array_filter($starts, static fn (string $day): bool => $day <= $to)));
        sort($starts);
        $spans = [];

        foreach ($starts as $place => $first) {
            $next = $starts[$place + 1] ?? null;
            $spans[] = [$first, $next === null ? $to : CarbonImmutable::parse($next)->subDay()->toDateString()];
        }

        return $spans;
    }

    /**
     * @param  array<string, mixed>  $position
     * @return list<TaxComputationLine>
     */
    private function onSales(array $position, string $from, string $to, bool $whole): array
    {
        [$during, $duringAr] = self::during($from, $to, $whole);
        $lines = [];

        foreach ($position['basis']['rules_ambiguous'] as $clash) {
            $lines[] = new TaxComputationLine(
                'sales:'.$from.':clash:'.$clash['rule_key'], TaxComputationLine::LINE,
                'Sales under '.$clash['rule_key'].$during, 'المبيعات الخاضعة للقاعدة '.$clash['rule_key'].$duringAr,
                Metric::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Two approved versions of '.$clash['rule_key'].' start on one day and neither replaces the other.',
                    [],
                    'نسختان معتمدتان من '.$clash['rule_key'].' تبدآن في يوم واحد ولا تحلّ إحداهما محلّ الأخرى.',
                ),
            );
        }

        if ($position['basis']['rates_in_force'] === [] && $lines === []) {
            return [new TaxComputationLine(
                'sales:'.$from.':no_rate', TaxComputationLine::LINE,
                'Sales'.$during, 'المبيعات'.$duringAr,
                Metric::unavailable(
                    Unavailable::NO_RATE_RULE_IN_FORCE,
                    'No approved rate covers '.$from.' to '.$to.'.',
                    [],
                    'لا توجد نسبة معتمدة تغطي المدة من '.$from.' إلى '.$to.'.',
                ),
            )];
        }

        foreach ($position['classification']['shapes'] as $place => $shape) {
            /** @var Metric $base */
            $base = $shape['base'];
            $money = $base->money()?->rounded();
            $decided = $shape['rate'] !== null && $money !== null;

            $lines[] = new TaxComputationLine(
                'sales:'.$from.':'.$place, TaxComputationLine::LINE,
                SaleAttribute::describe($shape['attributes'], false).$during,
                SaleAttribute::describe($shape['attributes'], true).$duringAr,
                $decided
                    ? Metric::estimated(TaxComputation::shareOf($money, (string) $shape['rate']), 'The approved rate on these sales.', [], 'النسبة المعتمدة على هذه المبيعات.')
                    : ($base->isAvailable() ? Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $shape['reason'], [], $shape['reason_ar']) : $base),
                $base,
                $shape['rate'],
                $shape['rule_key'],
                $shape['rule_version_id'],
                $decided ? self::worked($money, (string) $shape['rate'], (string) $shape['rule_key'], (int) $shape['rule_version_id'], false) : null,
                $decided ? self::worked($money, (string) $shape['rate'], (string) $shape['rule_key'], (int) $shape['rule_version_id'], true) : null,
            );
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $position
     * @return list<TaxComputationLine>
     */
    private function onPurchases(LegalEntity $entity, int $jurisdiction, array $position, string $from, string $to, bool $whole): array
    {
        [$during, $duringAr] = self::during($from, $to, $whole);

        /** @var Metric $charged */
        $charged = $position['figures']['tax_paid'];
        $money = $charged->money()?->rounded();

        $memo = new TaxComputationLine(
            'purchases:'.$from.':charged', TaxComputationLine::MEMO,
            'Charged by suppliers, as recorded'.$during, 'ما حمّله الموردون كما هو مسجَّل'.$duringAr,
            $charged,
        );

        // Nothing was charged, so there is nothing for a rule to give back.
        $rate = $money?->isZero() === true ? null : $this->rates->one($entity, $jurisdiction, $to, TaxType::VAT, RateBasis::INPUT_TAX, [
            'No approved rule states how much of the tax on purchases may be recovered.',
            'لا توجد قاعدة معتمدة تبيّن كم يمكن استرداده من الضريبة على المشتريات.',
        ]);

        $label = ['Recoverable'.$during, 'القابل للاسترداد'.$duringAr];

        if ($money === null || $rate instanceof Metric) {
            return [$memo, new TaxComputationLine('purchases:'.$from.':recoverable', TaxComputationLine::LINE, $label[0], $label[1], $money === null ? $charged : $rate, $charged)];
        }

        return [$memo, new TaxComputationLine(
            'purchases:'.$from.':recoverable', TaxComputationLine::LINE, $label[0], $label[1],
            Metric::estimated(
                $rate === null ? $money : TaxComputation::shareOf($money, $rate['rate']),
                $rate === null ? 'No tax was charged on purchases in these days.' : 'The approved share of the tax suppliers charged.',
                [],
                $rate === null ? 'لم تُحمَّل ضريبة على المشتريات في هذه المدة.' : 'النسبة المعتمدة من الضريبة التي حمّلها الموردون.',
            ),
            $charged,
            $rate['rate'] ?? null,
            $rate['rule_key'] ?? null,
            $rate['rule_version_id'] ?? null,
            $rate === null ? null : self::worked($money, $rate['rate'], $rate['rule_key'], $rate['rule_version_id'], false),
            $rate === null ? null : self::worked($money, $rate['rate'], $rate['rule_key'], $rate['rule_version_id'], true),
        )];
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
                Unavailable::RATE_NOT_SETTLED,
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
    private static function during(string $from, string $to, bool $whole): array
    {
        return $whole ? ['', ''] : [', '.$from.' to '.$to, '، من '.$from.' إلى '.$to];
    }

    private static function worked(Money $base, string $rate, string $rule, int $version, bool $arabic): string
    {
        return $arabic
            ? $base->toDecimalString().' '.$base->currency.' بنسبة '.$rate.'% وفق القاعدة '.$rule.'، الإصدار '.$version.'.'
            : $base->toDecimalString().' '.$base->currency.' at '.$rate.'% by rule '.$rule.', version '.$version.'.';
    }
}
