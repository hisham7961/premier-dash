<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\PositionAbroad;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\Statement;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;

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
    ];

    /**
     * By kind and name: what it is called, and where it stands in the working or the statement.
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string}>>
     */
    private const FIGURES = [
        VatReturn::KIND => [
            'sales' => ['Sales the output tax is worked out on', 'المبيعات التي احتُسبت عليها ضريبة المخرجات', ''],
            VatReturn::OUTPUT_TAX => ['Output tax', 'ضريبة المخرجات', ''],
            VatReturn::INPUT_TAX => ['Input tax that may be recovered', 'ضريبة المدخلات القابلة للاسترداد', ''],
            VatReturn::ADJUSTMENTS => ['Adjustments counted', 'التعديلات المحتسبة', ''],
            VatReturn::NET => ['Net payable or reclaimable', 'الصافي المستحق أو المسترد', ''],
        ],
        SalesTaxByPlace::KIND => [
            SalesTaxByPlace::TOTAL => ['Sales tax due', 'ضريبة المبيعات المستحقة', ''],
        ],
        CorporateTaxComputation::KIND => [
            CorporateTaxComputation::ACCOUNTING_PROFIT => ['Accounting profit', 'الربح المحاسبي', ''],
            CorporateTaxComputation::TAXABLE_PROFIT => ['Taxable profit', 'الربح الخاضع للضريبة', ''],
            CorporateTaxComputation::CHARGE => ['Tax on profit', 'الضريبة على الأرباح', ''],
            CorporateTaxComputation::DUE => ['Tax on profit after credits', 'الضريبة على الأرباح بعد الائتمانات', ''],
        ],
        WithholdingReturn::KIND => [
            WithholdingReturn::TOTAL => ['Withholding due', 'ضريبة الاستقطاع المستحقة', ''],
        ],
        FinancialStatements::BALANCE_SHEET => [
            'total_assets' => ['Total assets', 'إجمالي الأصول', 'total:assets'],
            'total_liabilities' => ['Total liabilities', 'إجمالي الالتزامات', 'total:liabilities'],
            'total_equity' => ['Total equity', 'إجمالي حقوق الملكية', 'total:equity'],
        ],
        FinancialStatements::PROFIT_AND_LOSS => [
            'revenue' => ['Total income', 'إجمالي الإيرادات', 'revenue'],
            'cost_of_sales' => ['Total cost of sales', 'إجمالي تكلفة المبيعات', 'cost_of_sales'],
            'gross_profit' => ['Gross profit', 'مجمل الربح', 'gross_profit'],
            'operating_expenses' => ['Total operating expenses', 'إجمالي المصروفات التشغيلية', 'operating_expenses'],
            'net_profit' => ['Net profit', 'صافي الربح', 'net_profit'],
        ],
    ];

    public function __construct(
        private readonly RuleWorkings $workings,
        private readonly FinancialStatements $statements,
        private readonly PositionAbroad $position,
    ) {}

    public function catalogue(): array
    {
        $catalogue = [];

        foreach (self::GROUPS as $kind => [$group, $groupAr]) {
            $figures = $kind === self::POSITION
                ? array_map(static fn (array $line): array => [$line['label'], $line['label_ar']], FilingDraft::lines())
                : self::FIGURES[$kind];

            foreach ($figures as $name => [$label, $labelAr]) {
                $catalogue[$kind.'.'.$name] = ['label' => $label, 'label_ar' => $labelAr, 'group' => $group, 'group_ar' => $groupAr];
            }
        }

        return $catalogue;
    }

    public function of(array $names, Company $book, string $from, string $to, ?Jurisdiction $place = null): array
    {
        $figures = [];
        $rules = [];

        foreach (self::byKind($names) as $kind => $asked) {
            [$found, $behind] = match (true) {
                $kind === self::POSITION => $this->positions($asked, $book, $from, $to, $place),
                in_array($kind, RuleWorkings::KINDS, true) => $this->worked($kind, $asked, $book, $from, $to, $place),
                default => $this->stated($kind, $asked, $book, $from, $to),
            };

            $figures = [...$figures, ...$found];
            $rules = [...$rules, ...$behind];
        }

        sort($rules);

        return [
            'figures' => $figures,
            'currency' => self::currencyOf($figures) ?? strtoupper((string) $book->currency_code),
            'rule_version_ids' => array_values(array_unique($rules)),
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
    private function worked(string $kind, array $asked, Company $book, string $from, string $to, ?Jurisdiction $place): array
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

        return [$figures, $working->ruleVersionIds()];
    }

    /**
     * The registration a form of this place is about where that is another country, why there is none, or
     * null where the entity's own working answers: at home, and for a tax on profit, whose places
     * {@see ProfitTaxPlaces} settles.
     */
    private static function registeredIn(Jurisdiction $place, string $kind, Company $book, string $from, string $to): RegisteredPlace|Metric|null
    {
        $entity = $kind === CorporateTaxComputation::KIND ? null : EntityBooks::entityOf($book);
        $home = $entity instanceof LegalEntity ? RegisteredPlaces::homeOf($entity) : '';

        return $home === '' || strtoupper((string) $place->country_code) === $home
            ? null
            : RegisteredPlaces::holding(RuleWorkings::placesAbroad($kind, $entity, $from, $to), $place) ?? RegisteredPlaces::whyNone($place);
    }

    /**
     * The figure of the place whose form it is, of the places the entity's own working speaks for.
     *
     * A state's form states that state's tax and never what its neighbours charge beside it.
     */
    private function inPlace(string $kind, string $name, TaxComputation $working, Jurisdiction $place, Company $book, string $to): Metric
    {
        $entity = EntityBooks::entityOf($book);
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
    private function positions(array $asked, Company $book, string $from, string $to, ?Jurisdiction $place): array
    {
        $entity = EntityBooks::entityOf($book);
        $lines = FilingDraft::lines();
        $figures = [];

        if (! $entity instanceof LegalEntity) {
            foreach ($asked as $name) {
                $figures[self::POSITION.'.'.$name] = $entity;
            }

            return [$figures, []];
        }

        $position = $this->position->statedTo($place, $entity, $from, $to, new TaxDisclosure(recorded: true, modelled: true), $book);

        foreach ($asked as $name) {
            $figures[self::POSITION.'.'.$name] = $position['figures'][$lines[$name]['figure']];
        }

        return [$figures, array_map(static fn (array $rate): int => (int) $rate['rule_version_id'], $position['basis']['rates_in_force'])];
    }

    /**
     * @param  list<string>  $asked
     * @return array{0: array<string, Metric>, 1: list<int>}
     */
    private function stated(string $kind, array $asked, Company $book, string $from, string $to): array
    {
        $statement = $this->statements->of($kind, $book, $from, $to);
        $figures = [];

        foreach ($asked as $name) {
            $figures[$kind.'.'.$name] = self::fromStatement($statement, self::FIGURES[$kind][$name][2]);
        }

        return [$figures, []];
    }

    private static function fromStatement(Statement $statement, string $line): Metric
    {
        $amount = $statement->amount($line);

        if ($amount !== null) {
            return Metric::ok(Money::of($amount, (string) $statement->currency));
        }

        $because = $statement->withheldBecause ?? [
            'en' => $statement->line($line)->note ?? 'The statement gives no figure for this line.',
            'ar' => $statement->line($line)->noteAr ?? 'لا يعطي البيان رقماً لهذا السطر.',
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
            $known = $kind === self::POSITION ? array_key_exists($figure, FilingDraft::lines()) : isset(self::FIGURES[$kind][$figure]);

            if ($known) {
                $kinds[$kind][] = $figure;
            }
        }

        return $kinds;
    }
}
