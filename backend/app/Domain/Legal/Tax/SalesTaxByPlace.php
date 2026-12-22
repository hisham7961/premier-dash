<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales tax for one set of books, by the place that charges it.
 *
 * Some countries charge tax on a sale by the state or the town it was made to, and several of them
 * may charge the same one. Which places a sale was made to is read from the customer's address as
 * Odoo has it, by the exact name of a place in this platform's own register. A customer with no
 * state recorded, or in a place no approved rule covers, is a line with no amount: the tax on it is
 * not known, which is not the same as none.
 *
 * A country whose approved rules tax sales through value added tax has no such regime, and the
 * answer there is that this does not apply.
 */
final class SalesTaxByPlace
{
    public const KIND = 'sales_tax';

    public const TOTAL = 'sales_tax_due';

    public const FIGURES = [self::TOTAL];

    /** Which part of an address names a place of each level. Anything else is the whole country. */
    private const READ_FROM = [
        'state' => 'state_name', 'province' => 'state_name', 'emirate' => 'state_name',
        'governorate' => 'state_name', 'region' => 'state_name',
        'municipality' => 'city', 'local' => 'city', 'free_zone' => 'city',
    ];

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RateDecision $decision = new RateDecision,
    ) {}

    public function of(Company $book, LegalEntity $entity, string $from, string $to): TaxComputation
    {
        $currency = strtoupper((string) $book->currency_code);
        $home = $entity->jurisdiction_id === null ? null : Jurisdiction::query()->find($entity->jurisdiction_id);

        if (! $home instanceof Jurisdiction) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $country = strtoupper((string) $home->country_code);
        $places = $this->chargingPlaces($country, $to);

        if ($places === []) {
            return $this->noRegime($home, $from, $to, $currency);
        }

        $lines = [];

        foreach ($places as $place) {
            $lines = [...$lines, ...$this->chargedBy($place, $book, $country, $from, $to, $currency)];
        }

        $lines = [...$lines, ...$this->elsewhere($places, $book, $country, $from, $to, $currency)];

        return new TaxComputation(self::KIND, $from, $to, $currency, [
            ...$lines,
            new TaxComputationLine(self::TOTAL, TaxComputationLine::TOTAL, 'Sales tax', 'ضريبة المبيعات', TaxComputation::total(
                $lines, $currency,
                'Each place\'s rate on what was sold to customers there.',
                'نسبة كل مكان على ما بيع لعملائه.',
            )),
        ]);
    }

    /**
     * The places in a country with an approved sales tax rate, each with its rules.
     *
     * @return list<array{place: Jurisdiction, rules: list<array{0: LegalRule, 1: LegalRuleVersion}>, clashes: list<string>}>
     */
    private function chargingPlaces(string $country, string $on): array
    {
        $covered = Jurisdiction::query()
            ->where('country_code', $country)
            ->whereIn('id', CountryPack::query()->real()->select('jurisdiction_id'))
            ->orderBy('code')->get();
        $places = [];

        foreach ($covered as $place) {
            $found = $this->rules->governingOn((int) $place->id, $on, [RuleOutcome::RATE]);
            $rules = array_values(array_filter($found['governing'], static fn (array $pair): bool => self::isSalesTax($pair[1], (string) $pair[0]->key)));
            $clashes = [];

            foreach ($found['ambiguous'] as $clash) {
                $version = LegalRuleVersion::query()->find($clash['version_ids'][0] ?? 0);

                if ($version instanceof LegalRuleVersion && self::isSalesTax($version, $clash['rule_key'])) {
                    $clashes[] = $clash['rule_key'];
                }
            }

            if ($rules !== [] || $clashes !== []) {
                $places[] = ['place' => $place, 'rules' => $rules, 'clashes' => $clashes];
            }
        }

        return $places;
    }

    private static function isSalesTax(LegalRuleVersion $version, string $key): bool
    {
        $outcome = (array) ($version->outcome ?? []);

        return ($outcome['unit'] ?? null) === 'percent' && isset($outcome['rate'])
            && TaxType::of($outcome, $key) === TaxType::SALES && RateBasis::of($outcome) === null;
    }

    /** No approved sales tax here: because the country taxes sales another way, or because nobody has said. */
    private function noRegime(Jurisdiction $home, string $from, string $to, string $currency): TaxComputation
    {
        foreach ($this->rules->governingOn((int) $home->id, $to, [RuleOutcome::RATE])['governing'] as [$rule, $version]) {
            $outcome = (array) ($version->outcome ?? []);

            if (TaxType::of($outcome, (string) $rule->key) === TaxType::VAT && RateBasis::of($outcome) === null) {
                return new TaxComputation(self::KIND, $from, $to, $currency, notApplicable: [
                    'en' => 'Not applicable. The approved rules here tax sales through value added tax (rule '.$rule->key.', version '.$version->id.'), and state no sales tax.',
                    'ar' => 'لا ينطبق. تفرض القواعد المعتمدة هنا الضريبة على المبيعات عبر ضريبة القيمة المضافة (القاعدة '.$rule->key.'، الإصدار '.$version->id.')، ولا تنصّ على ضريبة مبيعات.',
                ]);
            }
        }

        return TaxComputation::refused(
            self::KIND, $from, $to, $currency, 'no_approved_rate',
            'No approved rule says whether a sales tax is charged here in this period.',
            'لا توجد قاعدة معتمدة تبيّن هل تُفرض هنا ضريبة مبيعات في هذه الفترة.',
        );
    }

    /**
     * @param  array{place: Jurisdiction, rules: list<array{0: LegalRule, 1: LegalRuleVersion}>, clashes: list<string>}  $charging
     * @return list<TaxComputationLine>
     */
    private function chargedBy(array $charging, Company $book, string $country, string $from, string $to, string $currency): array
    {
        $place = $charging['place'];
        $names = [(string) $place->name, (string) ($place->name_ar ?? $place->name)];
        $lines = [];

        foreach ($charging['clashes'] as $rule) {
            $lines[] = new TaxComputationLine(
                $place->code.':clash:'.$rule, TaxComputationLine::LINE, 'Sales under '.$rule, 'المبيعات الخاضعة للقاعدة '.$rule,
                Metric::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Two approved versions of '.$rule.' start on one day and neither replaces the other.', [],
                    'نسختان معتمدتان من '.$rule.' تبدآن في يوم واحد ولا تحلّ إحداهما محلّ الأخرى.',
                ),
                place: $names[0], placeAr: $names[1],
            );
        }

        $decision = $this->decision->over(
            [(int) $book->id], $from, $to, $charging['rules'], $currency,
            fn (Builder $sales): Builder => $this->madeTo($sales, $place, $country),
        );

        if ($decision['problem'] !== null) {
            $lines[] = new TaxComputationLine(
                $place->code.':too_many', TaxComputationLine::LINE, 'Sales', 'المبيعات',
                Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $decision['problem'], [], $decision['problem_ar']),
                place: $names[0], placeAr: $names[1],
            );
        }

        foreach ($decision['groups'] as $at => $group) {
            $money = $group['base']->money()?->rounded();
            $decided = $group['rate'] !== null && $money !== null;

            $lines[] = new TaxComputationLine(
                $place->code.':'.$at, TaxComputationLine::LINE,
                SaleAttribute::describe($group['attributes'], false), SaleAttribute::describe($group['attributes'], true),
                $decided
                    ? Metric::estimated(TaxComputation::shareOf($money, (string) $group['rate']), 'The approved rate on these sales.', [], 'النسبة المعتمدة على هذه المبيعات.')
                    : ($group['base']->isAvailable() ? Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $group['reason'], [], $group['reason_ar']) : $group['base']),
                $group['base'], $group['rate'], $group['rule_key'], $group['rule_version_id'],
                $decided ? $money->toDecimalString().' '.$currency.' at '.$group['rate'].'% by rule '.$group['rule_key'].', version '.$group['rule_version_id'].'.' : null,
                $decided ? $money->toDecimalString().' '.$currency.' بنسبة '.$group['rate'].'% وفق القاعدة '.$group['rule_key'].'، الإصدار '.$group['rule_version_id'].'.' : null,
                $names[0], $names[1],
            );
        }

        return $lines;
    }

    /**
     * Sales no place above charged: abroad, to an address that names no place, or to a place no
     * approved rule covers.
     *
     * @param  list<array{place: Jurisdiction, rules: list<mixed>, clashes: list<string>}>  $places
     * @return list<TaxComputationLine>
     */
    private function elsewhere(array $places, Company $book, string $country, string $from, string $to, string $currency): array
    {
        $names = [];

        foreach ($places as $charging) {
            $column = self::READ_FROM[(string) $charging['place']->level] ?? null;

            if ($column !== null) {
                $names[$column] = [...($names[$column] ?? []), ...self::namesOf($charging['place'])];
            }
        }

        $lines = [];

        foreach ($names as $column => $known) {
            $what = $column === 'city' ? ['town', 'مدينة'] : ['state', 'ولاية أو محافظة'];

            foreach ($this->sales($book, $from, $to)
                ->whereRaw('upper(pa.country_code) = ?', [$country])
                ->whereRaw("(coalesce(trim(pa.{$column}), '') = '' or lower(trim(pa.{$column})) not in (".implode(',', array_fill(0, count($known), '?')).'))', $known)
                ->groupByRaw("coalesce(trim(pa.{$column}), '')")
                ->selectRaw("coalesce(trim(pa.{$column}), '') as named")
                ->orderBy('named')->get() as $row) {
                $named = (string) $row->named;
                $base = $this->base($this->sales($book, $from, $to)
                    ->whereRaw('upper(pa.country_code) = ?', [$country])
                    ->whereRaw("coalesce(trim(pa.{$column}), '') = ?", [$named]), $currency);

                $lines[] = $named === ''
                    ? new TaxComputationLine(
                        'unplaced:'.$column, TaxComputationLine::LINE,
                        'Customers with no '.$what[0].' recorded', 'عملاء لم تُسجَّل لهم '.$what[1],
                        Metric::unavailable(
                            Unavailable::DATA_NOT_AVAILABLE,
                            'Which place charges these sales depends on the customer\'s '.$what[0].', and Odoo holds none for them.', [],
                            'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على '.$what[1].' العميل، ولا يحمل أودو لهم شيئاً منها.',
                        ), $base,
                    )
                    : new TaxComputationLine(
                        'uncovered:'.$column.':'.$named, TaxComputationLine::LINE, 'Sales', 'المبيعات',
                        Metric::unavailable(
                            Unavailable::NO_RATE_RULE_IN_FORCE,
                            'No approved rule says whether '.$named.' charges a sales tax.', [],
                            'لا توجد قاعدة معتمدة تبيّن هل تفرض '.$named.' ضريبة مبيعات.',
                        ), $base, place: $named, placeAr: $named,
                    );
            }
        }

        foreach ([
            ['no_country', "coalesce(trim(pa.country_code), '') = ''", [], 'Customers with no country recorded', 'عملاء لم تُسجَّل لهم دولة'],
            ['abroad', "coalesce(trim(pa.country_code), '') <> '' and upper(pa.country_code) <> ?", [$country], 'Customers in other countries', 'عملاء في دول أخرى'],
        ] as [$key, $where, $with, $label, $labelAr]) {
            $sales = fn (): Builder => $this->sales($book, $from, $to)->whereRaw('('.$where.')', $with);

            if (! $sales()->exists()) {
                continue;
            }

            $lines[] = $key === 'abroad'
                ? new TaxComputationLine($key, TaxComputationLine::MEMO, $label, $labelAr, null, $this->base($sales(), $currency),
                    how: 'Made outside this country, so none of its places charges them.', howAr: 'أُبرمت خارج هذه الدولة، فلا يفرض عليها أيٌّ من أماكنها ضريبة.')
                : new TaxComputationLine($key, TaxComputationLine::LINE, $label, $labelAr, Metric::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Which place charges these sales depends on where the customer is, and Odoo holds no country for them.', [],
                    'يتوقف المكان الذي يفرض الضريبة على هذه المبيعات على مكان العميل، ولا يحمل أودو لهم دولة.',
                ), $this->base($sales(), $currency));
        }

        return $lines;
    }

    private function madeTo(Builder $sales, Jurisdiction $place, string $country): Builder
    {
        $column = self::READ_FROM[(string) $place->level] ?? null;
        $sales->whereRaw('upper(pa.country_code) = ?', [$country]);

        if ($column !== null) {
            $names = self::namesOf($place);
            $sales->whereRaw("lower(trim(pa.{$column})) in (".implode(',', array_fill(0, count($names), '?')).')', $names);
        }

        return $sales;
    }

    /**
     * The names an address may give a place, compared whole. One that is nearly the same is another place.
     *
     * @return list<string>
     */
    private static function namesOf(Jurisdiction $place): array
    {
        return array_values(array_unique(array_filter([
            mb_strtolower(trim((string) $place->name)),
            mb_strtolower(trim((string) $place->name_ar)),
        ])));
    }

    /** Posted sales lines of the period with the customer beside them. */
    private function sales(Company $book, string $from, string $to): Builder
    {
        return InvoiceItem::commercialLineCondition(DB::table('invoice_items as li')
            ->leftJoin('invoices as inv', static fn ($join) => $join
                ->on('inv.odoo_id', '=', 'li.move_odoo_id')->on('inv.odoo_connection_id', '=', 'li.odoo_connection_id'))
            ->leftJoin('partners as pa', static fn ($join) => $join
                ->on('pa.odoo_id', '=', 'inv.partner_odoo_id')->on('pa.odoo_connection_id', '=', 'inv.odoo_connection_id'))
            ->where('li.company_id', $book->id)
            ->whereNull('li.removed_at')
            ->whereIn('li.move_type', Invoice::CUSTOMER_TYPES)
            ->where('li.move_state', 'posted')
            ->whereNotNull('li.invoice_date')
            ->whereBetween('li.invoice_date', [$from, $to]), 'li.display_type');
    }

    private function base(Builder $sales, string $currency): Metric
    {
        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach ($sales->groupBy('li.currency_code', 'li.invoice_date')
            ->selectRaw('li.currency_code as code, li.invoice_date as day, sum(li.price_subtotal * li.sign) as amount')->get() as $row) {
            $sum->add((string) $row->amount, (string) $row->code, CarbonImmutable::parse((string) $row->day));
        }

        return $sum->isComplete()
            ? Metric::ok($sum->total())
            : Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary());
    }
}
