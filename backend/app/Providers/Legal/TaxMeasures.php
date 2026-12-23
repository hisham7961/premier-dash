<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The tax on one book's sales for one period, measure by measure: what the books recorded, what the
 * approved rules work out to, and how far apart the two are.
 *
 * Three columns that are never added to each other. What was recorded is read from what Odoo posted
 * and from nothing else, so no rule can move it; what is worked out is read from the working, so no
 * posting of tax can move that.
 *
 * What is still owed is the liability less what was paid to the authority. It is not the tax on sales
 * less the tax on purchases, which is what a period comes to and says nothing about paying it.
 */
final readonly class TaxMeasures
{
    public const CHARGED = 'charged';

    public const COLLECTED = 'collected';

    public const RECOVERABLE = 'recoverable';

    public const NET = 'net';

    public const PAID = 'paid';

    public const OUTSTANDING = 'outstanding';

    /** What purchases carry that the business has a claim to, as the owner sorted its taxes. */
    private const MAY_COME_BACK = [PostedTax::RECOVERABLE, PostedTax::UNDECLARED, PostedTax::REVERSE_CHARGE];

    public function __construct(
        private RecordedTax $recorded,
        private RuleWorkings $workings,
        private TaxBalances $balances,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own: an entry
     *                                     of those says no tax, so every recorded figure gives that as its reason
     * @return array<string, mixed>
     */
    public function of(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader): array
    {
        $may = TaxDisclosure::visibleTo($reader);
        $books = $book instanceof Company ? $this->recorded->of($book, $from, $to) : [
            'currency' => OwnBooks::currencyOf($book),
            'figures' => array_fill_keys(RecordedTax::FIGURES, EntityBooks::whyNotOnOdoo($book)),
            'accounts' => [],
        ];
        $purchases = $this->onPurchases($book, $from, $to, $books['figures'][RecordedTax::RECOVERABLE]);
        [$tax, $worked] = $this->worked($entity, $book, $from, $to);

        $recorded = [
            self::CHARGED => $books['figures'][RecordedTax::CHARGED],
            self::COLLECTED => $books['figures'][RecordedTax::COLLECTED],
            self::RECOVERABLE => self::sum(array_intersect_key($purchases, array_flip(self::MAY_COME_BACK))),
            self::PAID => $books['figures'][RecordedTax::PAID],
            self::OUTSTANDING => $books['figures'][RecordedTax::OUTSTANDING],
        ];
        $recorded[self::NET] = self::sum(
            [$recorded[self::CHARGED], $purchases[PostedTax::REVERSE_CHARGE_DUE]], [$recorded[self::RECOVERABLE]],
        );

        $periods = $may->modelled ? $this->balances->of($entity, $book, $from, $to, $reader, $tax) : [];
        $modelled = $this->modelled($worked);
        $restated = $worked->currency === $books['currency'] || $books['currency'] === null ? [] : $this->restated($worked);
        // What is owed in a place abroad stands in the list with its own authority. The measures are of
        // the tax of the entity's own country, and so is what is left of it.
        $abroad = RegisteredPlaces::idsAbroad($entity, $tax, $from, $to);
        $modelled[self::OUTSTANDING] = $this->outstanding(array_values(array_filter(
            $periods, static fn (array $row): bool => ! in_array($row['place']['id'], $abroad, true),
        )), $from, $to);

        $measures = [];

        foreach (self::said() as $key => [$label, $labelAr, $note, $noteAr]) {
            $asRecorded = $may->recorded ? $recorded[$key] : $may->withheldFromTheRecord();
            $asWorked = match (true) {
                ! array_key_exists($key, $modelled) => null,
                ! $may->modelled => $may->withheldFromTheEstimate(),
                default => $modelled[$key],
            };

            $measures[] = [
                'key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'note' => $note, 'note_ar' => $noteAr,
                'recorded' => $asRecorded,
                // The recorded figure in the currency the law works the tax out in, where that is
                // not the one the books are kept in. A difference is taken in one currency.
                'restated' => $may->recorded ? $restated[$key] ?? null : null,
                'modelled' => $asWorked,
                'difference' => in_array($key, [self::CHARGED, self::RECOVERABLE, self::NET], true) && $asWorked !== null
                    ? self::difference($asWorked, $may->recorded ? $restated[$key] ?? $asRecorded : $asRecorded, $key, $worked)
                    : null,
            ];
        }

        return [
            'company' => EntityBooks::told($book),
            'currency' => $books['currency'],
            'tax' => ['key' => $tax, 'label' => TaxDomain::label($tax), 'label_ar' => TaxDomain::labelAr($tax), 'currency' => $worked->currency],
            'measures' => $measures,
            'on_purchases' => $may->recorded ? $this->parts($purchases) : [],
            'accounts' => $may->recorded ? $books['accounts'] : [],
            'periods' => $periods,
        ];
    }

    /**
     * The working of the tax this entity charges on its sales: a sales tax where the approved rules
     * state that one and no tax on value added.
     *
     * @return array{0: string, 1: TaxComputation}
     */
    private function worked(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to): array
    {
        [$valueAdded, $rates] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);

        if ($rates->listed() === [] && $rates->ambiguous() === []) {
            $sales = $this->workings->of(SalesTaxByPlace::KIND, $book, $from, $to);

            if ($sales->refused === null && $sales->notApplicable === null) {
                return [TaxType::SALES, $sales];
            }
        }

        return [$valueAdded, $this->workings->of(VatReturn::KIND, $book, $from, $to)];
    }

    /** @return array<string, Metric> */
    private function modelled(TaxComputation $worked): array
    {
        if ($worked->kind === SalesTaxByPlace::KIND) {
            return [
                self::CHARGED => $worked->figure(SalesTaxByPlace::TOTAL),
                self::RECOVERABLE => Metric::unavailable(
                    Unavailable::NO_RATE_RULE_IN_FORCE,
                    'The approved rules here state a sales tax, and none of them gives back tax on purchases.', [],
                    'تنصّ القواعد المعتمدة هنا على ضريبة مبيعات، ولا تعيد أي منها الضريبة على المشتريات.',
                ),
                self::NET => $worked->figure(SalesTaxByPlace::TOTAL),
            ];
        }

        return [
            // The kinds of sale alone. The return's own total also holds what the business owes on
            // its purchases, which no customer was charged.
            self::CHARGED => $worked->refused !== null ? $worked->figure(VatReturn::OUTPUT_TAX) : TaxComputation::total(
                self::linesAbout($worked, 'sales:'), (string) $worked->currency,
                'Each kind of sale at the rate the rule approved for it.', 'كل نوع من المبيعات بالنسبة التي اعتمدتها القاعدة له.',
            ),
            self::RECOVERABLE => $worked->figure(VatReturn::INPUT_TAX),
            self::NET => $worked->figure(VatReturn::NET),
        ];
    }

    /**
     * What was recorded, as the return restates it in the currency of the tax.
     *
     * @return array<string, Metric>
     */
    private function restated(TaxComputation $worked): array
    {
        if ($worked->kind !== VatReturn::KIND || $worked->refused !== null) {
            return [];
        }

        $charged = $worked->figure('sales:recorded');
        $back = $owed = [];

        foreach (self::linesAbout($worked, 'purchases:') as $line) {
            if (str_ends_with($line->key, ':'.PostedTax::REVERSE_CHARGE_DUE)) {
                $owed[] = $line->amount;
            } else {
                $back[] = $line->base;
            }
        }

        $recoverable = self::sum(array_filter($back));

        return [self::CHARGED => $charged, self::RECOVERABLE => $recoverable, self::NET => self::sum([$charged, ...array_filter($owed)], [$recoverable])];
    }

    /** @return list<TaxComputationLine> the lines about one side that count towards its total */
    private static function linesAbout(TaxComputation $worked, string $side): array
    {
        return array_values(array_filter(
            $worked->lines,
            static fn (TaxComputationLine $line): bool => $line->level === TaxComputationLine::LINE && str_starts_with($line->key, $side),
        ));
    }

    /**
     * What suppliers' documents carry, apart by what the owner declared each tax to be.
     *
     * @return array<string, Metric>
     */
    private function onPurchases(Company|LegalEntity $book, string $from, string $to, Metric $whole): array
    {
        $parts = [...self::MAY_COME_BACK, PostedTax::NOT_RECOVERABLE, PostedTax::WITHHELD, PostedTax::UNDECLARED_TAKEN_OFF, PostedTax::REVERSE_CHARGE_DUE];

        // Tax lines that were never read, or arrived for some documents only, leave every part short.
        if (! $whole->isAvailable() || $book instanceof LegalEntity) {
            return array_fill_keys($parts, $whole);
        }

        $rows = PostedTax::onPurchases([(int) $book->id], $from, $to)->groupBy('part');
        $currency = strtoupper((string) $book->currency_code);
        $held = [];

        foreach ($parts as $part) {
            $sum = new MoneySum($currency, CurrencyConverter::make());

            foreach ($rows[$part] ?? new Collection as $row) {
                $sum->add((string) $row->tax, (string) $row->code, CarbonImmutable::parse((string) $row->date), (int) $row->company_id);
            }

            $held[$part] = Metric::summed($sum);
        }

        // Owed by the buyer: Odoo posts it with the opposite sign, and here it is an amount owed.
        $held[PostedTax::REVERSE_CHARGE_DUE] = self::sum([], [$held[PostedTax::REVERSE_CHARGE_DUE]]);

        return $held;
    }

    /**
     * @param  array<string, Metric>  $purchases
     * @return list<array{key: string, label: string, label_ar: string, amount: Metric}> those that hold something
     */
    private function parts(array $purchases): array
    {
        $names = [
            PostedTax::RECOVERABLE => ['Declared recoverable', 'مُصرَّح بأنها قابلة للاسترداد'],
            PostedTax::UNDECLARED => ['Under taxes nobody has sorted', 'تحت ضرائب لم يصنّفها أحد'],
            PostedTax::REVERSE_CHARGE => ['Reverse charge, on the side that may come back', 'تكليف عكسي، من الجانب القابل للاسترداد'],
            PostedTax::REVERSE_CHARGE_DUE => ['Reverse charge, on the side the business owes', 'تكليف عكسي، من الجانب المستحق على المنشأة'],
            PostedTax::NOT_RECOVERABLE => ['Declared not recoverable', 'مُصرَّح بأنها غير قابلة للاسترداد'],
            PostedTax::WITHHELD => ['Withheld from suppliers', 'مستقطع من الموردين'],
            PostedTax::UNDECLARED_TAKEN_OFF => ['Taken off suppliers\' documents under taxes nobody has sorted', 'مخصوم من مستندات الموردين تحت ضرائب لم يصنّفها أحد'],
        ];
        $parts = [];

        foreach ($names as $key => [$label, $labelAr]) {
            if ($purchases[$key]->money()?->isZero() !== true) {
                $parts[] = ['key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'amount' => $purchases[$key]];
            }
        }

        return $parts;
    }

    /**
     * The periods whose balance is something owed. What an authority owes back for one is no part of what
     * is owed for another, unless it is all there is to say.
     *
     * @param  list<array<string, mixed>>  $periods
     * @return list<array<string, mixed>>
     */
    private static function owed(array $periods): array
    {
        $owed = array_values(array_filter($periods, static fn (array $row): bool => $row['kind']['key'] !== TaxRecordKind::OWED_BACK));

        return $owed === [] ? $periods : $owed;
    }

    /**
     * What is still owed for the days asked about: the liability less what was paid, over the periods
     * on record where those cover exactly these days.
     *
     * @param  list<array<string, mixed>>  $periods
     */
    private function outstanding(array $periods, string $from, string $to): Metric
    {
        $places = array_unique(array_column(array_column($periods, 'place'), 'id'));

        if ($periods === [] || count($places) > 1) {
            return $periods === []
                ? Metric::unavailable(
                    Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                    'Nothing here states what is due for this period: no return was handed in and no approved rule states a rate.', [],
                    'لا شيء هنا يبيّن المستحق عن هذه الفترة، فلم يُقدَّم إقرار ولا توجد قاعدة معتمدة تنصّ على نسبة.',
                )
                : Metric::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'This tax is owed to '.count($places).' authorities. What is owed to each is listed below and is not added up.', [],
                    'هذه الضريبة مستحقة لأكثر من جهة، وعددها '.count($places).'. يرد المستحق لكل منها أدناه ولا يُجمع.',
                );
        }

        $next = $from;

        foreach (collect($periods)->sortBy('period.from') as $row) {
            if ($row['period']['from'] !== $next) {
                $next = null;

                break;
            }

            $next = CarbonImmutable::parse($row['period']['to'])->addDay()->toDateString();
        }

        return $next === CarbonImmutable::parse($to)->addDay()->toDateString()
            ? self::sum(array_column(self::owed($periods), 'outstanding'))
            : Metric::unavailable(
                Unavailable::NOTHING_TO_COMPARE,
                'The periods on record do not cover exactly these days. What is owed for each is listed below.', [],
                'لا تغطي الفترات المسجَّلة هذه الأيام بالضبط. يرد المستحق عن كل فترة أدناه.',
            );
    }

    /** What is worked out less what was recorded, where both are known and in one currency. */
    private static function difference(Metric $modelled, Metric $recorded, string $key, TaxComputation $worked): Metric
    {
        // Some of the sales may have no rate settled. The working already knows not to compare then.
        if ($key === self::CHARGED && $worked->kind === VatReturn::KIND && $worked->refused === null && $modelled->isAvailable() && $recorded->isAvailable()) {
            return $worked->figure('sales:difference');
        }

        $one = $modelled->money();
        $other = $recorded->money();

        return $one === null || $other === null || $one->currency !== $other->currency
            ? Metric::unavailable(
                $modelled->reason === Unavailable::NOT_PERMITTED || $recorded->reason === Unavailable::NOT_PERMITTED
                    ? Unavailable::NOT_PERMITTED : Unavailable::NOTHING_TO_COMPARE,
                'The difference is what is worked out less what was recorded, and needs both in one currency.', [],
                'الفرق هو المحتسب ناقص المسجَّل، ويلزم أن يكون كلاهما معروفاً وبعملة واحدة.',
            )
            : Metric::estimated(
                $one->minus($other), 'What the approved rules work out to less what the books recorded.', [],
                'ما تُفضي إليه القواعد المعتمدة ناقص ما سجّلته الدفاتر.',
            );
    }

    /**
     * Amounts of one currency put together, or the first reason one of them is not known.
     *
     * @param  array<array-key, Metric>  $plus
     * @param  array<array-key, Metric>  $less
     */
    private static function sum(array $plus, array $less = []): Metric
    {
        $total = null;
        $estimate = null;

        foreach ([...array_map(static fn (Metric $figure): array => [$figure, false], array_values($plus)), ...array_map(static fn (Metric $figure): array => [$figure, true], array_values($less))] as [$figure, $takenOff]) {
            $money = $figure->money();

            if ($money === null) {
                return $figure;
            }

            $estimate ??= $figure->state === Metric::OK ? null : $figure;
            $money = $takenOff ? $money->negated() : $money;
            $total = $total === null ? $money : $total->plus($money);
        }

        return match (true) {
            $total === null => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, 'There is nothing here to add up.', [], 'لا يوجد هنا ما يُجمع.'),
            $estimate === null => Metric::ok($total),
            default => Metric::estimated($total, (string) $estimate->basis, [], $estimate->basisAr),
        };
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    private static function said(): array
    {
        return [
            self::CHARGED => [
                'Tax on sales', 'الضريبة على المبيعات',
                'The tax lines of the period\'s posted sales documents, credit notes taken off.',
                'السطور الضريبية لمستندات البيع المرحَّلة في الفترة، بعد خصم الإشعارات الدائنة.',
            ],
            self::COLLECTED => [
                'Of it, paid by customers', 'منها ما سدّده العملاء',
                'The share of each invoice that had been settled by the last day. A rule says when tax is owed, not when a customer pays, so nothing is worked out beside it.',
                'بقدر ما سُدِّد من كل فاتورة حتى آخر يوم. تبيّن القاعدة متى تُستحق الضريبة لا متى يسدّد العميل، فلا يقابلها رقم محتسب.',
            ],
            self::RECOVERABLE => [
                'Tax on purchases that may be recovered', 'الضريبة القابلة للاسترداد على المشتريات',
                'What suppliers charged under taxes declared recoverable or not sorted yet. What was declared not recoverable is listed apart.',
                'ما حمّله الموردون تحت ضرائب مُصرَّح بأنها قابلة للاسترداد أو لم تُصنَّف بعد. ويرد على حدة ما صُرِّح بأنه غير قابل للاسترداد.',
            ],
            self::NET => [
                'Liability for the period', 'الالتزام عن الفترة',
                'The tax on sales less what may be recovered. Worked out, it also takes off the credits that count.',
                'الضريبة على المبيعات ناقص ما يمكن استرداده. ويُخصم من المحتسب أيضاً ما يُحتسب من الائتمانات.',
            ],
            self::PAID => [
                'Paid to the authority', 'المدفوع للجهة الضريبية',
                'What left the bank or the cash box against the tax accounts in these days, whichever period it was for.',
                'ما خرج من البنك أو الصندوق مقابل حسابات الضريبة في هذه الأيام، أياً كانت الفترة التي يخصها.',
            ],
            self::OUTSTANDING => [
                'Still owed', 'ما زال مستحقاً',
                'Recorded: what the tax accounts held on the last day, for every period up to then. Worked out: the liability for this period less the payments recorded for it. The two cover different periods, so no difference is taken.',
                'المسجَّل: رصيد حسابات الضريبة في آخر يوم عن كل ما سبقه من فترات. والمحتسب: الالتزام عن هذه الفترة ناقص المدفوعات المسجَّلة عنها. ولأنهما لا يغطيان الفترات نفسها لا يُحتسب بينهما فرق.',
            ],
        ];
    }
}
