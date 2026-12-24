<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\PositionAbroad;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SalesUnderAnotherTax;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Statements\BalanceSheet;
use App\Domain\Reporting\Statements\CashMovement;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\ProfitAndLoss;
use App\Domain\Reporting\Statements\Statement;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxonomyMapping;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The figures a filing may name, read from the workings and the statements that already give them.
 *
 * Nothing is worked out here. A figure on a form is the one on the report of the same name.
 */
final class BooksFilingFigures implements FilingFigures
{
    private const POSITION = 'tax_position';

    /** @var array<string, array{0: string, 1: string}> */
    private const GROUPS = [
        VatReturn::KIND => ['Value added tax, from approved rules', 'ضريبة القيمة المضافة وفق القواعد المعتمدة'],
        SalesTaxByPlace::KIND => ['Sales tax, from approved rules', 'ضريبة المبيعات وفق القواعد المعتمدة'],
        CorporateTaxComputation::KIND => ['Tax on profit, from approved rules', 'الضريبة على الأرباح وفق القواعد المعتمدة'],
        WithholdingReturn::KIND => ['Withholding, from approved rules', 'ضريبة الاستقطاع وفق القواعد المعتمدة'],
        self::POSITION => ['Tax as recorded in the books', 'الضريبة كما سُجّلت في الدفاتر'],
        FinancialStatements::BALANCE_SHEET => ['Balance sheet', 'الميزانية العمومية'],
        FinancialStatements::PROFIT_AND_LOSS => ['Profit and loss', 'قائمة الأرباح والخسائر'],
        FinancialStatements::CASH_FLOW => ['Cash flow statement', 'قائمة التدفقات النقدية'],
    ];

    /** After the name of a statement's line: the same line for the same days a year earlier. */
    private const YEAR_BEFORE = '@year_before';

    /** Names that were given to lines before each went by the statement's own key. */
    private const ALSO_CALLED = [
        FinancialStatements::BALANCE_SHEET => ['total:assets' => 'total_assets', 'total:liabilities' => 'total_liabilities', 'total:equity' => 'total_equity'],
    ];

    /**
     * What each tax states, by the name it goes by in the working.
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    private const FIGURES = [
        VatReturn::KIND => [
            'sales' => ['Sales the output tax is worked out on', 'المبيعات التي احتُسبت عليها ضريبة المخرجات'],
            VatReturn::OUTPUT_TAX => ['Output tax', 'ضريبة المخرجات'],
            VatReturn::INPUT_TAX => ['Input tax that may be recovered', 'ضريبة المدخلات القابلة للاسترداد'],
            VatReturn::ADJUSTMENTS => ['Adjustments counted', 'التعديلات المحتسبة'],
            VatReturn::NET => ['Net payable or reclaimable', 'الصافي المستحق أو المسترد'],
        ],
        SalesTaxByPlace::KIND => [
            SalesTaxByPlace::TOTAL => ['Sales tax due', 'ضريبة المبيعات المستحقة'],
        ],
        CorporateTaxComputation::KIND => [
            CorporateTaxComputation::ACCOUNTING_PROFIT => ['Accounting profit', 'الربح المحاسبي'],
            CorporateTaxComputation::TAXED_HERE => ['Part of the profit taxed in this place', 'ما يخضع من الربح للضريبة في هذا المكان'],
            CorporateTaxComputation::LOSSES => ['Losses of earlier periods set against it', 'خسائر فترات سابقة مخصومة منه'],
            CorporateTaxComputation::TAXABLE_PROFIT => ['Taxable profit', 'الربح الخاضع للضريبة'],
            CorporateTaxComputation::CHARGE => ['Tax on profit', 'الضريبة على الأرباح'],
            CorporateTaxComputation::CREDITS => ['Credits counted', 'الائتمانات المحتسبة'],
            CorporateTaxComputation::DUE => ['Tax on profit after credits', 'الضريبة على الأرباح بعد الائتمانات'],
        ],
        WithholdingReturn::KIND => [
            WithholdingReturn::TOTAL => ['Withholding due', 'ضريبة الاستقطاع المستحقة'],
        ],
    ];

    public function __construct(
        private readonly RuleWorkings $workings,
        private readonly FinancialStatements $statements,
        private readonly PositionAbroad $position,
        private readonly OwnStatements $own,
    ) {}

    public function catalogue(): array
    {
        $catalogue = [];

        foreach (self::GROUPS as $kind => [$group, $groupAr]) {
            if (in_array($kind, FinancialStatements::ALL, true)) {
                $catalogue += self::statable($kind, $group, $groupAr);

                continue;
            }

            $figures = $kind === self::POSITION
                ? array_map(static fn (array $line): array => [$line['label'], $line['label_ar']], FilingDraft::lines())
                : self::FIGURES[$kind];

            foreach ($figures as $name => [$label, $labelAr]) {
                $catalogue[$kind.'.'.$name] = ['label' => $label, 'label_ar' => $labelAr, 'group' => $group, 'group_ar' => $groupAr];
            }
        }

        return $catalogue;
    }

    /**
     * The lines of one statement for the period, and after them the same lines for the year before.
     *
     * @return array<string, array{label: string, label_ar: string, group: string, group_ar: string, period_type: string}>
     */
    private static function statable(string $kind, string $group, string $groupAr): array
    {
        $catalogue = [];

        foreach (['' => ['', ''], self::YEAR_BEFORE => [', the year before', '، السنة السابقة']] as $when => [$added, $addedAr]) {
            foreach (self::linesOf($kind) as $name => [$key, $label, $labelAr]) {
                $catalogue[$kind.'.'.$name.$when] = [
                    'label' => $label.$added, 'label_ar' => $labelAr.$addedAr,
                    'group' => $group.$added, 'group_ar' => $groupAr.$addedAr,
                    'period_type' => self::isOfADay($kind, $key) ? LegalTaxonomyMapping::INSTANT : LegalTaxonomyMapping::DURATION,
                ];
            }
        }

        return $catalogue;
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> name => [the statement's key, label, label in Arabic] */
    private static function linesOf(string $kind): array
    {
        $lines = [];

        foreach (match ($kind) {
            FinancialStatements::BALANCE_SHEET => BalanceSheet::lines(),
            FinancialStatements::PROFIT_AND_LOSS => ProfitAndLoss::lines(),
            FinancialStatements::CASH_FLOW => CashMovement::lines(),
            default => [],
        } as $key => [$label, $labelAr]) {
            // Away from its statement, "fixed assets" alone would be read as what is held and not as what was paid.
            $moved = $kind === FinancialStatements::CASH_FLOW && ! self::isOfADay($kind, $key);
            $lines[self::ALSO_CALLED[$kind][$key] ?? $key] = [
                $key, $moved ? 'Cash movement: '.$label : $label, $moved ? 'حركة النقد: '.$labelAr : $labelAr,
            ];
        }

        return $lines;
    }

    /** What is held at the end of a day, and not what happened over several. */
    private static function isOfADay(string $kind, string $key): bool
    {
        return $kind === FinancialStatements::BALANCE_SHEET || ($kind === FinancialStatements::CASH_FLOW && in_array($key, ['opening', 'closing'], true));
    }

    public function of(array $names, Company|LegalEntity $book, string $from, string $to, ?Jurisdiction $place = null): array
    {
        $figures = [];
        $rules = [];
        $days = [];
        $unsettled = [];

        foreach (self::byKind($names) as $kind => $asked) {
            [$found, $behind, $on, $open] = match (true) {
                $kind === self::POSITION => $this->positions($asked, $book, $from, $to, $place),
                in_array($kind, RuleWorkings::KINDS, true) => $this->worked($kind, $asked, $book, $from, $to, $place),
                default => $this->stated($kind, $asked, $book, $from, $to),
            } + [2 => [], 3 => []];

            $figures = [...$figures, ...$found];
            $rules = [...$rules, ...$behind];
            $days = [...$days, ...$on];
            $unsettled = [...$unsettled, ...$open];
        }

        sort($rules);

        return [
            'figures' => $figures,
            'currency' => self::currencyOf($figures) ?? ($book instanceof LegalEntity ? OwnBooks::currencyOf($book) : strtoupper((string) $book->currency_code)),
            'rule_version_ids' => array_values(array_unique($rules)),
            'days' => $days,
            // Sales these figures hold that no rule of this country settles, for whoever fills the form in.
            'unsettled' => SalesUnderAnotherTax::questions(array_values(array_unique($unsettled, SORT_REGULAR))),
        ];
    }

    /**
     * A law may say its tax is worked out in a currency the books are not kept in, and the form is
     * filled in that one. Where the figures are in more than one, each line names its own.
     *
     * @param  array<string, Metric>  $figures
     */
    private static function currencyOf(array $figures): ?string
    {
        $stated = array_values(array_unique(array_filter(array_map(
            static fn (Metric $figure): ?string => $figure->money()?->currency, $figures,
        ))));

        return count($stated) === 1 ? $stated[0] : null;
    }

    public function reportsBehind(array $names): array
    {
        return array_values(array_unique(array_map(
            // What the books recorded and what the rules make of it cost the same two grants.
            static fn (string $kind): string => $kind === self::POSITION ? VatReturn::KIND : $kind,
            array_keys(self::byKind($names)),
        )));
    }

    public function mayReadAFiling(User $reader, array $names): bool
    {
        return ReportPackages::mayBeRead(ReportPackages::FILING, $reader, $this->reportsBehind($names));
    }

    public function mayRead(User $reader, array $names): bool
    {
        foreach ($this->reportsBehind($names) as $report) {
            if (! ReportCatalogue::get($report)->permits($reader)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $asked
     * @return array{0: array<string, Metric>, 1: list<int>}
     */
    private function worked(string $kind, array $asked, Company|LegalEntity $book, string $from, string $to, ?Jurisdiction $place): array
    {
        $abroad = $place === null ? null : self::registeredIn($place, $kind, $book, $from, $to);

        // Another country's form is given that country's own working, or why there is none, and never
        // a figure of the country the entity is in.
        if ($abroad instanceof Metric) {
            return [array_fill_keys(array_map(static fn (string $name): string => $kind.'.'.$name, $asked), $abroad), []];
        }

        $working = $abroad === null ? $this->workings->of($kind, $book, $from, $to) : $this->workings->in($abroad, $kind, $book, $from, $to);
        $figures = [];

        foreach ($asked as $name) {
            $figures[$kind.'.'.$name] = match (true) {
                $place !== null && $abroad === null => $this->inPlace($kind, $name, $working, $place, $book, $to),
                $kind === VatReturn::KIND && $name === 'sales' => $working->base(VatReturn::OUTPUT_TAX),
                default => $working->figure($name),
            };
        }

        $ofSales = $kind === VatReturn::KIND && array_intersect($asked, ['sales', VatReturn::OUTPUT_TAX, VatReturn::NET]) !== [];

        return [$figures, $working->ruleVersionIds(), [], $ofSales ? array_map(
            static fn (TaxComputationLine $line): array => [(int) explode(':', $line->key)[1], explode(':', $line->key)[3]],
            $working->abroad(SalesUnderAnotherTax::UNSETTLED),
        ) : []];
    }

    /**
     * The registration a form of this place is about where that is another country, why there is none, or
     * null where the entity's own working answers: at home, and for a tax on profit, whose places
     * {@see ProfitTaxPlaces} settles.
     */
    private static function registeredIn(Jurisdiction $place, string $kind, Company|LegalEntity $book, string $from, string $to): RegisteredPlace|Metric|null
    {
        $entity = $kind === CorporateTaxComputation::KIND ? null : self::entityOf($book);

        return $entity instanceof LegalEntity ? RuleWorkings::registeredIn($place, $kind, $entity, $from, $to) : null;
    }

    /**
     * The figure of the place whose form it is, of the places the entity's own working speaks for.
     *
     * A state's form states that state's tax and never what its neighbours charge beside it.
     */
    private function inPlace(string $kind, string $name, TaxComputation $working, Jurisdiction $place, Company|LegalEntity $book, string $to): Metric
    {
        $entity = self::entityOf($book);
        $home = $entity instanceof LegalEntity ? $entity->jurisdiction : null;

        // The working says itself why it is not there.
        if (! $entity instanceof LegalEntity || $home === null || $working->refused !== null) {
            return $working->figure($name);
        }

        if ($kind === SalesTaxByPlace::KIND) {
            return SalesTaxByPlace::chargedBy($working, $place);
        }

        if ($kind === CorporateTaxComputation::KIND) {
            $key = CorporateTaxComputation::keyIn(ProfitTaxPlaces::of($entity, $to), $place, $name);

            return $key === null ? self::notWorkedOutThere($place) : $working->figure($key);
        }

        return $name === 'sales' ? $working->base(VatReturn::OUTPUT_TAX) : $working->figure($name);
    }

    /** Whose books they are, or why that is not known of a company. */
    private static function entityOf(Company|LegalEntity $book): LegalEntity|Metric
    {
        return $book instanceof LegalEntity ? $book : EntityBooks::entityOf($book);
    }

    private static function notWorkedOutThere(Jurisdiction $place): Metric
    {
        return Metric::unavailable(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            'No approved rule works out this tax for '.$place->name.' from these books.',
            [],
            'لا توجد قاعدة معتمدة تحتسب هذه الضريبة في '.($place->name_ar ?? $place->name).' من هذه الدفاتر.',
        );
    }

    /**
     * @param  list<string>  $asked
     * @return array{0: array<string, Metric>, 1: list<int>}
     */
    private function positions(array $asked, Company|LegalEntity $book, string $from, string $to, ?Jurisdiction $place): array
    {
        $entity = self::entityOf($book);
        $lines = FilingDraft::lines();
        $figures = [];

        if (! $entity instanceof LegalEntity) {
            foreach ($asked as $name) {
                $figures[self::POSITION.'.'.$name] = $entity;
            }

            return [$figures, []];
        }

        $position = $this->position->statedTo($place, $entity, $from, $to, new TaxDisclosure(recorded: true, modelled: true), $book instanceof Company ? $book : null);

        foreach ($asked as $name) {
            $figures[self::POSITION.'.'.$name] = $position['figures'][$lines[$name]['figure']];
        }

        $rows = array_filter($asked, static fn (string $name): bool => $lines[$name]['figure'] !== 'tax_paid') === [] ? [] : $position['sales_under_another_tax']['rows'];

        return [
            $figures,
            [
                ...array_map(static fn (array $rate): int => (int) $rate['rule_version_id'], $position['basis']['rates_in_force']),
                ...array_merge(...array_map(static fn (array $row): array => array_column($row['rules'], 'rule_version_id'), $rows)),
            ],
            [],
            array_map(
                static fn (array $row): array => [$row['place']['id'], $row['documents_digest']],
                array_filter($rows, static fn (array $row): bool => $row['treatment'] === SalesUnderAnotherTax::UNSETTLED),
            ),
        ];
    }

    /**
     * @param  list<string>  $asked
     * @return array{0: array<string, Metric>, 1: list<int>, 2: array<string, array{from: string, to: string}>}
     */
    private function stated(string $kind, array $asked, Company|LegalEntity $book, string $from, string $to): array
    {
        $lines = self::linesOf($kind);
        /** @var array<string, Statement> $drawn by the span each is for */
        $drawn = [];
        $figures = [];
        $days = [];

        foreach ($asked as $name) {
            $before = str_ends_with($name, self::YEAR_BEFORE);
            [$first, $last] = $before ? self::aYearEarlier($from, $to) : [$from, $to];
            [$key] = $lines[$before ? substr($name, 0, -strlen(self::YEAR_BEFORE)) : $name];

            $figures[$kind.'.'.$name] = $book instanceof LegalEntity
                ? OwnStatements::figure($drawn[$first.$last] ??= $this->own->of($kind, $book, $first, $last), $key)
                : self::fromStatement($drawn[$first.$last] ??= $this->statements->of($kind, $book, $first, $last), $key);

            // What was there when the first day began is what was there when the day before it ended.
            $opening = $kind === FinancialStatements::CASH_FLOW && $key === 'opening';
            $last = $opening ? CarbonImmutable::parse($first)->subDay()->toDateString() : $last;

            if ($before || $opening) {
                $days[$kind.'.'.$name] = ['from' => self::isOfADay($kind, $key) ? $last : $first, 'to' => $last];
            }
        }

        return [$figures, [], $days];
    }

    /**
     * The same days a year earlier. The end of a month stays the end of a month, so the February of
     * a leap year stands beside the whole of the February before it.
     *
     * @return array{0: string, 1: string}
     */
    private static function aYearEarlier(string $from, string $to): array
    {
        $end = CarbonImmutable::parse($to);
        $then = $end->subYearNoOverflow();

        return [
            CarbonImmutable::parse($from)->subYearNoOverflow()->toDateString(),
            ($end->isLastOfMonth() ? $then->endOfMonth() : $then)->toDateString(),
        ];
    }

    private static function fromStatement(Statement $statement, string $key): Metric
    {
        $line = $statement->kind === FinancialStatements::PROFIT_AND_LOSS && str_starts_with($key, 'type:')
            ? ProfitAndLoss::kind($statement, substr($key, strlen('type:')))
            : $statement->line($key);
        $amount = $line?->amount('amount');

        if ($amount !== null) {
            $money = Money::of($amount, (string) $statement->currency);

            return $line->isEstimate
                ? Metric::estimated($money, (string) $line->note, [], (string) $line->noteAr)
                : Metric::ok($money);
        }

        // A line it does not have is not a line of nought. Whoever files it says which of the two it is.
        $because = $statement->withheldBecause ?? [
            'en' => $line->note ?? 'The statement for these days has no such line.',
            'ar' => $line->noteAr ?? 'لا يوجد هذا السطر في قائمة هذه الأيام.',
        ];

        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, $because['en'], [], $because['ar']);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, list<string>>
     */
    private static function byKind(array $names): array
    {
        $kinds = [];

        foreach ($names as $name) {
            [$kind, $figure] = explode('.', $name, 2) + [1 => ''];
            $known = match (true) {
                $kind === self::POSITION => array_key_exists($figure, FilingDraft::lines()),
                isset(self::FIGURES[$kind]) => isset(self::FIGURES[$kind][$figure]),
                default => isset(self::linesOf($kind)[str_ends_with($figure, self::YEAR_BEFORE) ? substr($figure, 0, -strlen(self::YEAR_BEFORE)) : $figure]),
            };

            if ($known) {
                $kinds[$kind][] = $figure;
            }
        }

        return $kinds;
    }
}
