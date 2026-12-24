<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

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
 *
 * ## Sales that fall under a registration abroad
 *
 * On the return of the entity's own country they stand beneath the total, each with what an approved rule
 * makes of it. One that is settled to leave is on no line above. The rest are, and say so.
 *
 * ## For a place abroad
 *
 * The same return, worked out by that place's rules from the documents that fall under it. The ones
 * nobody can place are a line with no figure, so the totals are not given until somebody settles them.
 */
final class VatReturn
{
    public const KIND = 'vat_return';

    public const OUTPUT_TAX = 'output_tax';

    public const INPUT_TAX = 'input_tax';

    public const ADJUSTMENTS = 'adjustments';

    public const NET = 'net_tax';

    /** How the lines of sales under a registration abroad begin: the place and the treatment follow. */
    public const ABROAD = 'abroad:';

    /** The figures of it that something else may name. */
    public const FIGURES = [self::OUTPUT_TAX, self::INPUT_TAX, self::ADJUSTMENTS, self::NET];

    public function __construct(
        private readonly TaxPosition $position = new TaxPosition,
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RatesForEntity $rates = new RatesForEntity,
        private readonly CreditLines $credits = new CreditLines,
    ) {}

    /**
     * @param  bool  $naming  whether each working names the lines it read, for one that is to be kept
     * @param  ?DocumentsThere  $there  for the return of a place abroad: its documents, beside the entity as
     *                                  {@see RegisteredPlace::seen()} gives it
     */
    public function of(Company $book, LegalEntity $entity, string $from, string $to, bool $naming = false, ?DocumentsThere $there = null): TaxComputation
    {
        $currency = strtoupper((string) $book->currency_code);

        if ($entity->jurisdiction_id === null) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $position = $this->position->for($entity, $from, $to, new TaxDisclosure(recorded: true, modelled: true), $book, $naming, $there);

        if ($position['basis']['rates_in_force'] === [] && $position['basis']['rules_ambiguous'] === []) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate',
                'No approved rule states a value added tax rate for this place in this period.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة لضريبة القيمة المضافة في هذا المكان خلال هذه الفترة.',
            );
        }

        /** @var TaxCurrency|null $in */
        $in = $position['tax_currency'];
        $currency = $in->code ?? $currency;

        if ($position['tax_currency_problem'] !== null) {
            $why = $position['tax_currency_problem'];

            return TaxComputation::refused(self::KIND, $from, $to, $currency, 'currency_not_settled', (string) $why->detail, (string) $why->detailAr, (string) $why->reason);
        }

        $in ??= TaxCurrency::ofTheBooks($currency, $to);
        [$purchases, $selfAssessed] = $this->onPurchases($book, $entity, (string) $position['tax'], $from, $to, $in, $naming, $there?->purchases);
        $sales = [...$this->onSales($position, $currency, $there), ...$selfAssessed];

        if ($there !== null) {
            $sales = [...$sales, ...$this->notPlaced($there, $book, $from, $to, $in)];
            $purchases = [...$purchases, ...$this->notPlaced($there, $book, $from, $to, $in, ofSales: false)];
        }

        $output = TaxComputation::total(
            $sales, $currency,
            'Each kind of sale at the rate the rule approved for it'.($selfAssessed === [] ? '.' : ', and the tax the business owes on its own purchases.'),
            'كل نوع من المبيعات بالنسبة التي اعتمدتها القاعدة له'.($selfAssessed === [] ? '.' : '، والضريبة المستحقة على المنشأة عن مشترياتها.'),
        );

        $input = TaxComputation::total(
            $purchases, $currency,
            'The tax suppliers charged, in the part an approved rule lets the business recover.',
            'الضريبة التي حمّلها الموردون، بالقدر الذي تسمح قاعدة معتمدة باسترداده.',
        );

        [$adjustments, $adjusted, $net] = $this->settle(
            $entity, (string) $position['tax'], $from, $to, $currency, $output, $input,
            // One claimed in a place abroad stands on the return of that place.
            $there === null ? RegisteredPlaces::idsAbroad($entity, (string) $position['tax'], $from, $to) : null,
        );

        return new TaxComputation(self::KIND, $from, $to, $currency, [
            TaxComputationLine::heading('sales', 'Tax on sales', 'الضريبة على المبيعات'),
            ...$sales,
            new TaxComputationLine(self::OUTPUT_TAX, TaxComputationLine::TOTAL, 'Output tax', 'ضريبة المخرجات', $output, $position['figures']['sales_base'], madeOf: TaxComputation::adding($sales)),
            ...self::besideTheBooks($position),
            ...self::underAnotherTax($position),
            TaxComputationLine::heading('purchases', 'Tax on purchases', 'الضريبة على المشتريات'),
            ...$purchases,
            new TaxComputationLine(self::INPUT_TAX, TaxComputationLine::TOTAL, 'Input tax that may be recovered', 'ضريبة المدخلات القابلة للاسترداد', $input, madeOf: TaxComputation::adding($purchases)),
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
    private function onSales(array $position, string $currency, ?DocumentsThere $there): array
    {
        $cut = $position['basis']['rate_changed_on'] !== [];
        $shapes = $position['classification']['shapes'];
        $lines = [];

        foreach ($shapes as $place => $shape) {
            $lines[] = TaxComputationLine::ofSales('sales:'.$place, $shape, ...self::during($shape['from'], $shape['to'], $cut));
        }

        /** @var Metric $covered */
        $covered = $position['figures']['base_at_a_decided_rate'];

        // More kinds of sale than are worked out at once: sold, and on no line above.
        if (count($shapes) < $position['basis']['sale_shapes']) {
            $lines[] = new TaxComputationLine('sales:not_classified', TaxComputationLine::LINE, 'Sales not worked out here', 'مبيعات لم تُحتسب هنا', $covered);
        }

        if ($lines !== []) {
            return $lines;
        }

        [$name, $nameAr] = $there?->place->names() ?? ['', ''];

        return [new TaxComputationLine(
            'sales:none', TaxComputationLine::LINE,
            $there === null ? 'No sale was posted in this period' : 'No sale of this period is settled to fall under '.$name,
            $there === null ? 'لم تُرحَّل مبيعات في هذه الفترة' : 'لم يُحسم خضوع أي مبيعات في هذه الفترة للضريبة في '.$nameAr,
            Metric::estimated(Money::zero($currency), 'There is nothing for a rate to apply to.', [], 'لا يوجد ما تُطبَّق عليه نسبة.'),
        )];
    }

    /**
     * Documents that may fall under this place and may not, with what they come to and no tax.
     *
     * Of what was bought, only what carries tax is left open: a document without any brings nothing here
     * wherever it belongs.
     *
     * @return list<TaxComputationLine>
     */
    private function notPlaced(DocumentsThere $there, Company $book, string $from, string $to, TaxCurrency $in, bool $ofSales = true): array
    {
        $why = $there->whyOpen($ofSales);

        if ($why === null) {
            return [];
        }

        $books = [(int) $book->id];
        [$name, $nameAr] = $there->place->names();

        if ($ofSales) {
            $rows = app(TradeLines::class)->by([], $books, $from, $to, SoldTo::on($there->openSales, $there->place->country()));

            return [new TaxComputationLine(
                'sales:open', TaxComputationLine::LINE, 'Sales not settled to fall under '.$name, 'مبيعات لم يُحسم خضوعها للضريبة في '.$nameAr,
                Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, $why[0], $why[1], ['documents' => count($there->openSales)]),
                $this->added($rows, 'base', $in),
            )];
        }

        $rows = PostedTax::onPurchases($books, $from, $to, documents: $there->openPurchases);
        $short = PostedTax::whyIncomplete($books, $from, $to, onSales: false, documents: $there->openPurchases);

        return $short === null && ! self::holdsTax($rows) ? [] : [new TaxComputationLine(
            'purchases:open', TaxComputationLine::LINE, 'Purchases not settled to fall under '.$name, 'مشتريات لم يُحسم خضوعها للضريبة في '.$nameAr,
            Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, $why[0], $why[1], ['documents' => count($there->openPurchases)]),
            $short ?? $this->added($rows, 'base', $in),
        )];
    }

    /**
     * What the books recorded on the same sales and how far it is from the total above.
     *
     * Beside it and in no total: one was posted by Odoo and the other is worked out here.
     *
     * @param  array<string, mixed>  $position
     * @return list<TaxComputationLine>
     */
    private static function besideTheBooks(array $position): array
    {
        return [
            new TaxComputationLine(
                'sales:recorded', TaxComputationLine::MEMO,
                'Tax on these sales, as recorded in the books', 'الضريبة على هذه المبيعات كما سُجّلت في الدفاتر',
                $position['figures']['tax_collected'], $position['figures']['taxable_base'],
            ),
            new TaxComputationLine(
                'sales:difference', TaxComputationLine::MEMO,
                'Worked out here less what is recorded', 'المحتسب هنا ناقص المسجَّل', $position['figures']['estimate_difference'],
            ),
        ];
    }

    /**
     * Sales of these books that fall under a registration in another country, beside the total and in none.
     *
     * @param  array<string, mixed>  $position
     * @return list<TaxComputationLine>
     */
    private static function underAnotherTax(array $position): array
    {
        $lines = [];

        foreach ($position['sales_under_another_tax']['rows'] as $row) {
            $rule = $row['rules'][0] ?? null;
            $lines[] = new TaxComputationLine(
                self::ABROAD.$row['place']['id'].':'.$row['treatment'].':'.$row['documents_digest'], TaxComputationLine::MEMO,
                'Sales under '.$row['place']['name'].'. '.$row['label']['en'], 'مبيعات خاضعة للضريبة في '.$row['place']['name_ar'].'. '.$row['label']['ar'],
                $row['tax_at_home'], $row['base'],
                ruleVersionId: $rule['rule_version_id'] ?? null,
                how: $row['why']['en'], howAr: $row['why']['ar'],
            );
        }

        return $lines;
    }

    /**
     * What purchases bring to the return, cut where the rule on recovering it changed.
     *
     * What the owner declared of each tax decides which line it is on: one that may not be recovered
     * is shown and left out, one withheld from a supplier is no part of this return, and a reverse
     * charge is owed on one side and recovered on the other.
     *
     * @param  list<int>|null  $documents  the documents that are meant and no other, or null for all of them
     * @return array{0: list<TaxComputationLine>, 1: list<TaxComputationLine>} what is recovered, and
     *                                                                         what the business owes on its own purchases
     */
    private function onPurchases(Company $book, LegalEntity $entity, string $tax, string $from, string $to, TaxCurrency $in, bool $naming, ?array $documents): array
    {
        $places = LawOfAPlace::reaching((int) $entity->jurisdiction_id);
        $stretches = $this->rules->stretchesOf($places, $from, $to, [RuleOutcome::RATE], RatesForEntity::about($tax, RateBasis::INPUT_TAX));
        $lines = [];
        $owed = [];

        foreach ($stretches as ['from' => $first, 'to' => $last]) {
            [$during, $duringAr] = self::during($first, $last, count($stretches) > 1);
            $parts = PostedTax::onPurchases([(int) $book->id], $first, $last, $naming, $documents)->groupBy('part');
            $short = PostedTax::whyIncomplete([(int) $book->id], $first, $last, onSales: false, documents: $documents);
            $of = static fn (string ...$named): Collection => $parts->only($named)->flatten(1)->sortBy('date')->values();
            $come = fn (Collection $rows, string $side = 'tax'): Metric => $short ?? $this->added($rows, $side, $in);

            $lines[] = new TaxComputationLine(
                'purchases:'.$first.':charged', TaxComputationLine::MEMO,
                'Charged by suppliers, as recorded'.$during, 'ما حمّله الموردون كما هو مسجَّل'.$duringAr,
                $come($of(PostedTax::RECOVERABLE, PostedTax::UNDECLARED, PostedTax::NOT_RECOVERABLE)),
                $come($of(PostedTax::RECOVERABLE, PostedTax::UNDECLARED, PostedTax::NOT_RECOVERABLE), 'base'),
            );

            foreach (self::apartFromIt() as $part => [$label, $labelAr]) {
                $rows = $of($part);

                if (self::holdsTax($rows)) {
                    $lines[] = new TaxComputationLine(
                        'purchases:'.$first.':'.$part, TaxComputationLine::MEMO, $label.$during, $labelAr.$duringAr, $come($rows), $come($rows, 'base'),
                    );
                }
            }

            $asked = [PostedTax::RECOVERABLE => $of(PostedTax::RECOVERABLE, PostedTax::UNDECLARED)];
            $reverse = $of(PostedTax::REVERSE_CHARGE);

            if (self::holdsTax($reverse)) {
                $asked[PostedTax::REVERSE_CHARGE] = $reverse;
            }

            foreach ($asked as $part => $rows) {
                $lines[] = $this->recovered($entity, $places, $tax, $part, $first, $last, $during, $duringAr, $rows, $come($rows), $in);
            }

            $due = $of(PostedTax::REVERSE_CHARGE_DUE);

            if (self::holdsTax($due)) {
                $owed[] = $this->owedByTheBuyer($first, $during, $duringAr, $due, $come($due), $come($reverse, 'base'));
            }
        }

        return [$lines, $owed];
    }

    /**
     * The parts of what suppliers' documents carry that are named and recovered nowhere.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function apartFromIt(): array
    {
        return [
            PostedTax::NOT_RECOVERABLE => ['Of it, tax declared not recoverable, left out', 'منها ضريبة مُصرَّح بأنها غير قابلة للاسترداد، وهي مستبعدة'],
            PostedTax::UNDECLARED => ['Of it, under taxes nobody has sorted onto a line of the return', 'منها ما هو تحت ضرائب لم يحدد أحد بندها في الإقرار'],
            PostedTax::UNDECLARED_TAKEN_OFF => ['Taken off suppliers\' documents under taxes nobody has sorted, and left out', 'ما خُصم من مستندات الموردين تحت ضرائب لم يحدد أحد بندها، وهو مستبعد'],
            PostedTax::WITHHELD => ['Withheld from suppliers, and no part of this return', 'ما استُقطع من الموردين، وليس جزءاً من هذا الإقرار'],
        ];
    }

    /**
     * One kind of tax on purchases at the share an approved rule lets the business recover.
     *
     * @param  list<int>  $places
     * @param  Collection<int, \stdClass>  $rows
     */
    private function recovered(LegalEntity $entity, array $places, string $tax, string $part, string $first, string $last, string $during, string $duringAr, Collection $rows, Metric $charged, TaxCurrency $in): TaxComputationLine
    {
        $money = $charged->money()?->rounded();

        // Nothing was charged, so there is nothing for a rule to give back.
        $rate = $money?->isZero() === true ? null : $this->rates->one($entity, $places, $last, $tax, RateBasis::INPUT_TAX, [
            'No approved rule states how much of the tax on purchases may be recovered.',
            'لا توجد قاعدة معتمدة تبيّن كم يمكن استرداده من الضريبة على المشتريات.',
        ]);

        return match (true) {
            $money === null => self::recoverable($part, $first, $during, $duringAr, $charged, $charged),
            $rate instanceof Metric => self::recoverable($part, $first, $during, $duringAr, $rate, $charged),
            $rate === null => self::recoverable($part, $first, $during, $duringAr, Metric::estimated(
                $money, 'No tax was charged on purchases in these days.', [], 'لم تُحمَّل ضريبة على المشتريات في هذه المدة.',
            ), $charged),
            default => self::recoverable($part, $first, $during, $duringAr, null, $charged, $rate, TaxWorking::at(
                $rows->map(static fn (\stdClass $row): array => [
                    'amount' => (string) $row->tax, 'code' => (string) $row->code,
                    'date' => (string) $row->date, 'company_id' => (int) $row->company_id,
                ])->all(),
                PostedTax::named($rows), $in, $rate,
            )),
        };
    }

    /**
     * Tax the business owes on its own purchases because the supplier charged none.
     *
     * Read and not worked out: Odoo posted it, and no rule about sales speaks to a purchase.
     *
     * @param  Collection<int, \stdClass>  $rows
     */
    private function owedByTheBuyer(string $first, string $during, string $duringAr, Collection $rows, Metric $posted, Metric $base): TaxComputationLine
    {
        $owed = $posted->money()?->negated();
        $count = (int) $rows->sum('lines');

        return new TaxComputationLine(
            'purchases:'.$first.':'.PostedTax::REVERSE_CHARGE_DUE, TaxComputationLine::LINE,
            'Owed on purchases under reverse charge'.$during, 'المستحق على المشتريات بالتكليف العكسي'.$duringAr,
            $owed === null ? $posted : Metric::estimated(
                $owed, 'As the books recorded it on '.$count.' tax '.Str::plural('line', $count).' of supplier documents.', [],
                'كما سجّلته الدفاتر في سطور ضريبية من مستندات الموردين، وعددها '.$count.'.',
            ),
            $base,
            how: $owed === null ? null : 'Recorded in the books: the supplier charged no tax and the business accounts for it.',
            howAr: $owed === null ? null : 'مسجَّل في الدفاتر: لم يحمّل المورد ضريبة، وتحتسبها المنشأة بنفسها.',
        );
    }

    /** @param  array{rate: string, rule_key: string, rule_version_id: int, title: string, title_ar: string}|null  $rate */
    private static function recoverable(string $part, string $from, string $during, string $duringAr, ?Metric $amount, Metric $charged, ?array $rate = null, TaxWorking|Metric|null $working = null): TaxComputationLine
    {
        $worked = $working instanceof TaxWorking ? $working : null;
        [$how, $howAr] = $worked?->inWords() ?? [null, null];

        [$label, $labelAr] = $part === PostedTax::REVERSE_CHARGE
            ? ['Recoverable of the reverse charge', 'القابل للاسترداد من التكليف العكسي']
            : ['Recoverable', 'القابل للاسترداد'];

        return new TaxComputationLine(
            'purchases:'.$from.':'.$part, TaxComputationLine::LINE,
            $label.$during, $labelAr.$duringAr,
            $amount ?? ($worked === null ? $charged : Metric::estimated(
                $worked->tax, 'The approved share of the tax suppliers charged.', [],
                'النسبة المعتمدة من الضريبة التي حمّلها الموردون.',
            )),
            $charged, $rate['rate'] ?? null, $rate['rule_key'] ?? null, $rate['rule_version_id'] ?? null,
            $how, $howAr, working: $worked,
        );
    }

    /**
     * One side of these tax lines added up in the currency of the tax, or why it cannot be.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @param  string  $side  `tax`, or the `base` it was charged on
     */
    private function added(Collection $rows, string $side, TaxCurrency $in): Metric
    {
        $refused = $in->refusal($rows->pluck('code')->all());

        if ($refused !== null) {
            return $refused;
        }

        $sum = new MoneySum($in->code, $in->rates());

        foreach ($rows as $row) {
            $sum->add((string) $row->{$side}, (string) $row->code, $in->dayFor((string) $row->date), (int) $row->company_id);
        }

        return Metric::summed($sum);
    }

    /** @param  Collection<int, \stdClass>  $rows */
    private static function holdsTax(Collection $rows): bool
    {
        return $rows->contains(static fn (\stdClass $row): bool => ! BigDecimal::of((string) $row->tax)->isZero());
    }

    /**
     * The credits that count, and what is left to pay or to have back.
     *
     * @param  list<int>|null  $elsewhere  places whose credits stand on a return of their own, or null for every other
     * @return array{0: list<TaxComputationLine>, 1: Metric, 2: TaxComputationLine}
     */
    private function settle(LegalEntity $entity, string $tax, string $from, string $to, string $currency, Metric $output, Metric $input, ?array $elsewhere): array
    {
        $before = $output->money() === null || $input->money() === null
            ? Metric::unavailable(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'The output tax or the input tax is not settled, so what is due is not known.',
                [],
                'ضريبة المخرجات أو المدخلات غير محسومة، فلا يُعرف المستحق.',
            )
            : Metric::estimated(
                $output->money()->minus($input->money()),
                'Output tax less the input tax that may be recovered.',
                [],
                'ضريبة المخرجات ناقص ضريبة المدخلات القابلة للاسترداد.',
            );

        [$lines, $adjusted] = $this->credits->against($entity, $tax, $from, $to, $currency, $before, elsewhere: $elsewhere);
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

        return [$lines, $adjusted, new TaxComputationLine(
            self::NET, TaxComputationLine::TOTAL, $label, $labelAr, $net, how: $net->basis, howAr: $net->basisAr,
            madeOf: [self::OUTPUT_TAX => 1, self::INPUT_TAX => -1, self::ADJUSTMENTS => -1],
        )];
    }

    /** @return array{0: string, 1: string} */
    private static function during(string $from, string $to, bool $cut): array
    {
        return $cut
            ? [', '.PeriodName::between($from, $to, 'en', within: true), '، '.PeriodName::between($from, $to, 'ar')]
            : ['', ''];
    }
}
