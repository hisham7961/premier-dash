<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Fixtures;

use App\Domain\Odoo\Support\FixtureStore;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds the demo dataset in Odoo's record shape.
 *
 * Design goals, in priority order:
 *
 *  1. **Accounting integrity.** Every invoice and payment produces balanced double-entry
 *     lines on the correct account types. P&L, receivables and bank balances derived from
 *     this data tie out, so the KPI tests are testing arithmetic rather than agreeing with
 *     themselves.
 *  2. **Coverage of the hard cases.** Multi-currency, partial payments, credit notes with
 *     and without a matching physical return, cancelled orders, internal transfers, shared
 *     contacts across companies, archived records, draft invoices, missing product cost.
 *  3. **Volume.** Enough rows to make paging, indexes, charts and list virtualisation
 *     behave like production.
 *
 * Everything here is fictional. Names are invented; none of it resembles real data.
 */
final class DemoDatasetGenerator
{
    private const SEED = 20261213;

    /**
     * Where the invented invoice numbers begin.
     *
     * High enough that no book of a real business of this size reaches it, so an invented name cannot land on one
     * that somebody already issued. `NoLiveOdooHostTest` holds the two that were found this way and must never
     * appear again; this is what keeps a third from being found.
     */
    private const FIRST_NUMBER = 90001;

    /** @var array<string, list<array<string, mixed>>> */
    private array $out = [];

    private array $ids = [];

    private Randomizer $rng;

    public function __construct(
        private readonly FixtureStore $store,
        private readonly int $months = 26,
    ) {
        // Deterministic: the same dataset every time, so expected values in tests stay valid.
        $this->rng = new Randomizer(new Mt19937(self::SEED));
    }

    public function generate(): array
    {
        $this->out = [];
        $this->ids = [];

        $this->companies();
        $this->currencies();
        $this->accountsAndJournals();
        $this->taxConfiguration();
        $this->partners();
        $this->productCatalogue();
        $this->warehousesAndLocations();
        $this->transactions();
        $this->inventory();
        $this->bankStatements();
        $this->attachedFiles();

        foreach ($this->out as $model => $records) {
            $this->store->put($model, $records);
        }

        return array_map(fn (array $r) => count($r), $this->out);
    }

    // ── Reference data ───────────────────────────────────────────────────────────

    private function companies(): void
    {
        $this->out['res.company'] = [
            [
                'id' => 1,
                'name' => 'Cedarline Medical Supplies',
                'currency_id' => [1, 'KWD'],
                'country_id' => [114, 'Kuwait'],
                'parent_id' => false,
                'vat' => 'KW-DEMO-100001',
                'email' => 'ops@cedarline.invalid',
                'phone' => '+965 2222 0001',
                'sequence' => 1,
                'active' => true,
                'write_date' => $this->ts(CarbonImmutable::now()->subDays(3)),
            ],
            [
                'id' => 2,
                'name' => 'Cedarline Trading FZ',
                'currency_id' => [2, 'AED'],
                'country_id' => [233, 'United Arab Emirates'],
                'parent_id' => false,
                'vat' => 'AE-DEMO-200002',
                'email' => 'ops@cedarline-trading.invalid',
                'phone' => '+971 4 555 0002',
                'sequence' => 2,
                'active' => true,
                'write_date' => $this->ts(CarbonImmutable::now()->subDays(3)),
            ],
        ];
    }

    private function currencies(): void
    {
        $definitions = [
            ['id' => 1, 'name' => 'KWD', 'symbol' => 'د.ك', 'decimal_places' => 3, 'rounding' => 0.001],
            ['id' => 2, 'name' => 'AED', 'symbol' => 'د.إ', 'decimal_places' => 2, 'rounding' => 0.01],
            ['id' => 3, 'name' => 'USD', 'symbol' => '$', 'decimal_places' => 2, 'rounding' => 0.01],
            ['id' => 4, 'name' => 'SAR', 'symbol' => 'ر.س', 'decimal_places' => 2, 'rounding' => 0.01],
            ['id' => 5, 'name' => 'OMR', 'symbol' => 'ر.ع.', 'decimal_places' => 3, 'rounding' => 0.001],
            ['id' => 6, 'name' => 'EUR', 'symbol' => '€', 'decimal_places' => 2, 'rounding' => 0.01],
        ];

        $this->out['res.currency'] = array_map(fn (array $c) => [
            ...$c,
            'full_name' => $c['name'],
            'position' => 'before',
            'active' => true,
            'write_date' => $this->ts(CarbonImmutable::now()->subMonths(6)),
        ], $definitions);

        // Rates: "units of this currency per one unit of the company's base currency".
        // Company 1 base = KWD, company 2 base = AED. Rates drift slightly month to month
        // so historical conversion genuinely differs from today's rate.
        $anchors = [
            1 => ['AED' => '11.95', 'USD' => '3.254', 'SAR' => '12.20', 'OMR' => '1.252', 'EUR' => '2.995'],
            2 => ['KWD' => '0.0837', 'USD' => '0.2723', 'SAR' => '1.0208', 'OMR' => '0.1047', 'EUR' => '0.2506'],
        ];

        $currencyIdByCode = [];

        foreach ($this->out['res.currency'] as $c) {
            $currencyIdByCode[$c['name']] = $c['id'];
        }

        $rates = [];
        $id = 1;
        $start = CarbonImmutable::now()->subMonths($this->months + 1)->startOfMonth();

        for ($m = 0; $m <= $this->months + 1; $m++) {
            $date = $start->addMonths($m);

            foreach ($anchors as $companyId => $pairs) {
                foreach ($pairs as $code => $anchor) {
                    // ±2.5% deterministic drift
                    $drift = BigDecimal::of((string) (1 + (($this->int(-250, 250)) / 10000)));
                    $rate = BigDecimal::of($anchor)->multipliedBy($drift)->toScale(10, RoundingMode::HalfUp);

                    $rates[] = [
                        'id' => $id++,
                        'currency_id' => [$currencyIdByCode[$code], $code],
                        'name' => $date->toDateString(),
                        'rate' => (string) $rate,
                        'company_rate' => (string) $rate,
                        'inverse_company_rate' => (string) BigDecimal::one()->dividedBy($rate, 10, RoundingMode::HalfUp),
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'write_date' => $this->ts($date),
                    ];
                }
            }
        }

        $this->out['res.currency.rate'] = $rates;
    }

    private function accountsAndJournals(): void
    {
        $accounts = [];
        $journals = [];
        $accountId = 100;
        $journalId = 10;

        $chart = [
            ['code' => '1010', 'name' => 'Bank — Operating', 'account_type' => 'asset_cash', 'group' => 'asset'],
            ['code' => '1020', 'name' => 'Cash on Hand', 'account_type' => 'asset_cash', 'group' => 'asset'],
            ['code' => '1100', 'name' => 'Trade Receivables', 'account_type' => 'asset_receivable', 'group' => 'asset', 'reconcile' => true],
            ['code' => '1200', 'name' => 'Inventory', 'account_type' => 'asset_current', 'group' => 'asset'],
            ['code' => '2100', 'name' => 'Trade Payables', 'account_type' => 'liability_payable', 'group' => 'liability', 'reconcile' => true],
            ['code' => '2200', 'name' => 'Tax Payable', 'account_type' => 'liability_current', 'group' => 'liability'],
            ['code' => '3000', 'name' => 'Retained Earnings', 'account_type' => 'equity', 'group' => 'equity'],
            ['code' => '4000', 'name' => 'Product Sales', 'account_type' => 'income', 'group' => 'income'],
            ['code' => '4100', 'name' => 'Service Revenue', 'account_type' => 'income', 'group' => 'income'],
            ['code' => '5000', 'name' => 'Cost of Goods Sold', 'account_type' => 'expense_direct_cost', 'group' => 'expense'],
            ['code' => '6100', 'name' => 'Salaries & Wages', 'account_type' => 'expense', 'group' => 'expense'],
            ['code' => '6200', 'name' => 'Rent & Utilities', 'account_type' => 'expense', 'group' => 'expense'],
            ['code' => '6300', 'name' => 'Marketing', 'account_type' => 'expense', 'group' => 'expense'],
            ['code' => '6400', 'name' => 'Logistics & Freight', 'account_type' => 'expense', 'group' => 'expense'],
        ];

        foreach ([1, 2] as $companyId) {
            foreach ($chart as $row) {
                $accounts[] = [
                    'id' => $accountId,
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'account_type' => $row['account_type'],
                    'internal_group' => $row['group'],
                    'reconcile' => $row['reconcile'] ?? false,
                    'deprecated' => false,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'currency_id' => false,
                    'write_date' => $this->ts(CarbonImmutable::now()->subMonths(12)),
                ];
                $this->ids["account.{$companyId}.{$row['code']}"] = $accountId;
                $accountId++;
            }

            foreach ([
                ['code' => 'BNK1', 'name' => 'Bank', 'type' => 'bank', 'default' => '1010'],
                ['code' => 'CSH1', 'name' => 'Cash', 'type' => 'cash', 'default' => '1020'],
                ['code' => 'INV', 'name' => 'Customer Invoices', 'type' => 'sale', 'default' => '4000'],
                ['code' => 'BILL', 'name' => 'Vendor Bills', 'type' => 'purchase', 'default' => '5000'],
                ['code' => 'MISC', 'name' => 'Miscellaneous Operations', 'type' => 'general', 'default' => '6100'],
            ] as $j) {
                $journals[] = [
                    'id' => $journalId,
                    'name' => $j['name'],
                    'code' => $j['code'],
                    'type' => $j['type'],
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'currency_id' => false,
                    'default_account_id' => [$this->ids["account.{$companyId}.{$j['default']}"], $j['name']],
                    'active' => true,
                    'write_date' => $this->ts(CarbonImmutable::now()->subMonths(12)),
                ];
                $this->ids["journal.{$companyId}.{$j['type']}"] = $journalId;
                $journalId++;
            }
        }

        $this->out['account.account'] = $accounts;
        $this->out['account.journal'] = $journals;
    }

    // ── Master data ──────────────────────────────────────────────────────────────

    /**
     * The tax configuration, and deliberately not the same one twice.
     *
     * Kuwait has no value added tax, so Cedarline has no sales taxes at all and its
     * invoices carry none: `amount_tax` is zero because nothing was taxable, not because a
     * rate of zero was applied. The UAE company does charge 5%, and zero-rates its exports —
     * which is a tax, applied, at a rate of zero, and a different statement entirely.
     *
     * That difference is the point. A dataset where both companies charge a flat 5% can
     * never show a report confusing *no tax* with *zero-rated*, nor catch a figure that
     * applied one country's rate to another country's sales. This one can.
     */
    private function taxConfiguration(): void
    {
        $now = CarbonImmutable::now();

        // Only the UAE company files a return, so only it has a group to file it on.
        $this->out['account.tax.group'] = [
            [
                'id' => 400,
                'name' => 'VAT',
                'company_id' => [2, 'Company 2'],
                'country_id' => [233, 'United Arab Emirates'],
                'country_code' => 'AE',
                'sequence' => 10,
                'write_date' => $this->ts($now->subMonths(18)),
            ],
        ];

        $tax = static fn (int $id, string $name, string $use, string $amount, string $label): array => [
            'id' => $id,
            'name' => $name,
            'company_id' => [2, 'Company 2'],
            'type_tax_use' => $use,
            'amount_type' => 'percent',
            'amount' => $amount,
            'invoice_label' => $label,
            'tax_group_id' => [400, 'VAT'],
            'tax_scope' => false,
            'price_include' => false,
            'price_include_override' => 'tax_excluded',
            'include_base_amount' => false,
            'country_id' => [233, 'United Arab Emirates'],
            'country_code' => 'AE',
            'active' => true,
        ];

        $this->out['account.tax'] = [
            ['sequence' => 1, ...$tax(410, 'VAT 5%', 'sale', '5.0', 'VAT 5%'), 'write_date' => $this->ts($now->subMonths(18))],
            ['sequence' => 2, ...$tax(411, 'VAT 0% (Export)', 'sale', '0.0', 'VAT 0%'), 'write_date' => $this->ts($now->subMonths(18))],
            ['sequence' => 3, ...$tax(412, 'VAT 5% (Purchases)', 'purchase', '5.0', 'VAT 5%'), 'write_date' => $this->ts($now->subMonths(18))],
        ];

        $this->out['account.fiscal.position'] = [
            [
                'id' => 420,
                'name' => 'Domestic (UAE)',
                'company_id' => [2, 'Company 2'],
                'country_id' => [233, 'United Arab Emirates'],
                'country_code' => 'AE',
                // The registration itself, which is the only evidence the mirror holds that
                // this company is registered anywhere.
                'foreign_vat' => 'AE-DEMO-200002',
                'auto_apply' => true,
                'vat_required' => false,
                'active' => true,
                'sequence' => 1,
                'write_date' => $this->ts($now->subMonths(18)),
            ],
            [
                'id' => 421,
                'name' => 'Export — outside the UAE',
                'company_id' => [2, 'Company 2'],
                'country_id' => false,
                'country_code' => false,
                'foreign_vat' => false,
                'auto_apply' => false,
                'vat_required' => false,
                'active' => true,
                'sequence' => 2,
                'write_date' => $this->ts($now->subMonths(18)),
            ],
        ];
    }

    /**
     * Which sales tax applies, as a rate and the tax that carries it.
     *
     * Returns `null` for the tax id where no tax applies at all. A caller must not read that
     * as a rate of zero: the two produce different records and must keep producing them.
     *
     * @return array{tax:?int, group:?int, rate:string, position:int|false}
     */
    private function salesTax(int $companyId, bool $export): array
    {
        if ($companyId !== 2) {
            return ['tax' => null, 'group' => null, 'rate' => '0', 'position' => false];
        }

        return $export
            ? ['tax' => 411, 'group' => 400, 'rate' => '0', 'position' => 421]
            : ['tax' => 410, 'group' => 400, 'rate' => '0.05', 'position' => 420];
    }

    private function partners(): void
    {
        $firstAr = ['عبدالله', 'فاطمة', 'محمد', 'نورة', 'خالد', 'سارة', 'يوسف', 'مريم', 'سلطان', 'هدى', 'بدر', 'لطيفة', 'طارق', 'دانة', 'فهد'];
        $familyAr = ['العنزي', 'الرشيد', 'المطيري', 'الصباح', 'الحربي', 'الدوسري', 'القحطاني', 'السالم', 'العجمي', 'الشمري'];
        $orgEn = ['Vitalis', 'NordMed', 'AlNahda', 'Crescent', 'Gulfline', 'Medora', 'Sawa', 'Zenith', 'Pearl Bay', 'Orion', 'Delta Care', 'Khaleej'];
        $orgSuffix = ['Pharmacy', 'Medical Centre', 'Hospital', 'Trading Co.', 'Clinics Group', 'Distribution', 'Wellness', 'Polyclinic'];
        $cities = [
            'KW' => ['Kuwait City', 'Hawalli', 'Salmiya', 'Jahra', 'Farwaniya', 'Fahaheel'],
            'AE' => ['Dubai', 'Abu Dhabi', 'Sharjah', 'Ajman', 'Al Ain', 'Ras Al Khaimah'],
            'SA' => ['Riyadh', 'Jeddah', 'Dammam', 'Khobar'],
            'OM' => ['Muscat', 'Salalah', 'Sohar'],
        ];
        $countryIds = ['KW' => [114, 'Kuwait'], 'AE' => [233, 'United Arab Emirates'], 'SA' => [192, 'Saudi Arabia'], 'OM' => [166, 'Oman']];

        $partners = [];
        $id = 1000;

        // 8 contacts deliberately SHARED across both companies (company_id = false).
        // These are the ones that expose cross-company leakage if scoping is wrong.
        for ($i = 0; $i < 8; $i++) {
            $name = $this->pick($orgEn).' '.$this->pick($orgSuffix);
            $cc = $this->pick(['KW', 'AE']);
            $partners[] = $this->partnerRecord($id, $name, false, $cc, $cities, $countryIds, true, false, true);
            $this->ids['shared_partner.'.$i] = $id;
            $this->ids["partner_name.{$id}"] = $name;
            $id++;
        }

        foreach ([1, 2] as $companyId) {
            $cc = $companyId === 1 ? 'KW' : 'AE';

            // Customers
            for ($i = 0; $i < 46; $i++) {
                $isOrg = $this->int(0, 100) < 65;
                $name = $isOrg
                    ? $this->pick($orgEn).' '.$this->pick($orgSuffix)
                    : $this->pick($firstAr).' '.$this->pick($familyAr);
                $country = $this->int(0, 100) < 78 ? $cc : $this->pick(array_keys($cities));
                $partners[] = $this->partnerRecord($id, $name, $companyId, $country, $cities, $countryIds, true, false, $isOrg);
                $this->ids["customer.{$companyId}.".$i] = $id;
                $this->ids["partner_name.{$id}"] = $name;
                $id++;
            }

            // Suppliers
            for ($i = 0; $i < 12; $i++) {
                $name = $this->pick($orgEn).' '.$this->pick(['Supplies', 'Manufacturing', 'Imports', 'Labs', 'Logistics']);
                $partners[] = $this->partnerRecord($id, $name, $companyId, $this->pick(['AE', 'SA', 'KW']), $cities, $countryIds, false, true, true);
                $this->ids["supplier.{$companyId}.".$i] = $id;
                $this->ids["partner_name.{$id}"] = $name;
                $id++;
            }
        }

        $this->out['res.partner'] = $partners;
    }

    private function partnerRecord(int $id, string $name, int|false $companyId, string $cc, array $cities, array $countryIds, bool $customer, bool $supplier, bool $isOrg): array
    {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $name));
        $slug = trim((string) $slug, '.');
        // Some contacts deliberately have no email or phone, so empty-state handling is exercised.
        $hasEmail = $this->int(0, 100) < 86;
        $hasPhone = $this->int(0, 100) < 92;

        return [
            'id' => $id,
            'name' => $name,
            'display_name' => $name,
            'commercial_partner_id' => [$id, $name],
            'parent_id' => false,
            'company_id' => $companyId === false ? false : [$companyId, "Company {$companyId}"],
            'is_company' => $isOrg,
            'customer_rank' => $customer ? 1 : 0,
            'supplier_rank' => $supplier ? 1 : 0,
            'email' => $hasEmail ? substr($slug, 0, 28).'@example.invalid' : false,
            'phone' => $hasPhone ? '+'.($cc === 'KW' ? '965 ' : ($cc === 'AE' ? '971 ' : '966 ')).$this->int(2000, 9999).' '.$this->int(1000, 9999) : false,
            'mobile' => false,
            'vat' => $this->int(0, 100) < 60 ? $cc.'-'.$this->int(100000, 999999) : false,
            'street' => 'Block '.$this->int(1, 12).', Street '.$this->int(1, 80),
            'street2' => false,
            'city' => $this->pick($cities[$cc] ?? $cities['KW']),
            'state_id' => false,
            'zip' => (string) $this->int(10000, 99999),
            'country_id' => $countryIds[$cc] ?? $countryIds['KW'],
            'lang' => $this->int(0, 100) < 70 ? 'ar_001' : 'en_US',
            // ~4% archived, so the sync engine's archive handling is exercised.
            'active' => $this->int(0, 100) >= 4,
            'create_date' => $this->ts(CarbonImmutable::now()->subDays($this->int(40, 1100))),
            'write_date' => $this->ts(CarbonImmutable::now()->subDays($this->int(0, 60))),
        ];
    }

    private function productCatalogue(): void
    {
        $categories = [
            ['id' => 10, 'name' => 'Diagnostics', 'parent_id' => false],
            ['id' => 11, 'name' => 'Consumables', 'parent_id' => false],
            ['id' => 12, 'name' => 'Nutrition', 'parent_id' => false],
            ['id' => 13, 'name' => 'Devices', 'parent_id' => false],
            ['id' => 14, 'name' => 'Rapid Tests', 'parent_id' => [10, 'Diagnostics']],
            ['id' => 15, 'name' => 'Supplements', 'parent_id' => [12, 'Nutrition']],
            ['id' => 16, 'name' => 'Services', 'parent_id' => false],
        ];

        // Odoo's own unit table, as a real database has it: three categories, and inside each
        // one a reference unit of factor 1 with the rest expressed against it. Odoo will not let
        // a line be written in a unit from another category, so the mixing this dataset has to
        // exercise is the mixing that happens when a *total* crosses products — pieces and
        // kilograms in one ranking — not within one line.
        $this->out['uom.uom'] = [
            ['id' => 1, 'name' => 'Units', 'category_id' => [1, 'Unit'], 'factor' => 1.0, 'factor_inv' => 1.0, 'rounding' => 0.01, 'uom_type' => 'reference', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(18))],
            ['id' => 2, 'name' => 'Dozens', 'category_id' => [1, 'Unit'], 'factor' => 0.08333333333333333, 'factor_inv' => 12.0, 'rounding' => 0.01, 'uom_type' => 'bigger', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(18))],
            ['id' => 3, 'name' => 'Box of 24', 'category_id' => [1, 'Unit'], 'factor' => 0.041666666666666664, 'factor_inv' => 24.0, 'rounding' => 1.0, 'uom_type' => 'bigger', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(14))],
            ['id' => 11, 'name' => 'Kilograms', 'category_id' => [3, 'Weight'], 'factor' => 1.0, 'factor_inv' => 1.0, 'rounding' => 0.001, 'uom_type' => 'reference', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(18))],
            ['id' => 12, 'name' => 'Grams', 'category_id' => [3, 'Weight'], 'factor' => 1000.0, 'factor_inv' => 0.001, 'rounding' => 0.01, 'uom_type' => 'smaller', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(18))],
            ['id' => 21, 'name' => 'Hours', 'category_id' => [4, 'Working Time'], 'factor' => 1.0, 'factor_inv' => 1.0, 'rounding' => 0.01, 'uom_type' => 'reference', 'active' => true, 'write_date' => $this->ts(CarbonImmutable::now()->subMonths(18))],
        ];

        $this->out['product.category'] = array_map(fn (array $c) => [
            ...$c,
            'complete_name' => is_array($c['parent_id']) ? $c['parent_id'][1].' / '.$c['name'] : $c['name'],
            'write_date' => $this->ts(CarbonImmutable::now()->subMonths(8)),
        ], $categories);

        // SKU prefix encodes the brand. Odoo has no brand field, so the platform derives
        // brands locally from these prefixes via product_brand_mappings.
        $brands = [
            'VTL' => ['Vitalis', [14, 15]],
            'NRD' => ['NordMed', [10, 13]],
            'CRS' => ['Crescent', [11]],
            'MDR' => ['Medora', [12, 15]],
            'ZNT' => ['Zenith', [13, 10]],
            'ORN' => ['Orion', [11, 16]],
        ];

        $nouns = ['Glucose Strip', 'Antigen Kit', 'Pulse Oximeter', 'Vitamin D3', 'Omega-3', 'Zinc Complex', 'Surgical Mask', 'Nitrile Glove', 'Thermometer', 'Nebuliser', 'BP Monitor', 'Collagen Sachet', 'Iron Tonic', 'Saline Spray', 'Wound Dressing', 'Multivitamin', 'Probiotic', 'Electrolyte Mix', 'Hand Sanitiser', 'Gauze Roll'];
        $variants = ['50ct', '100ct', 'Adult', 'Paediatric', 'Large', 'Medium', '30 Sachets', '60 Caps', '500ml', '250ml'];

        $templates = [];
        $products = [];
        $tmplId = 500;
        $prodId = 5000;
        $index = 0;

        foreach ($brands as $prefix => [$brandName, $cats]) {
            for ($i = 0; $i < 15; $i++) {
                $cat = $this->pick($cats);
                $name = $brandName.' '.$this->pick($nouns).' '.$this->pick($variants);
                $sku = $prefix.'-'.str_pad((string) (100 + $index), 4, '0', STR_PAD_LEFT);
                $isService = $cat === 16;
                // A service is sold by the hour, nutrition powders by weight, everything else
                // by the piece. Three unit categories across the catalogue, so a ranking that
                // mixes them has something real to refuse.
                $unitOfMeasure = match (true) {
                    $isService => [21, 'Hours'],
                    $cat === 12 || $cat === 15 => [11, 'Kilograms'],
                    default => [1, 'Units'],
                };
                $listPrice = BigDecimal::of((string) ($this->int(150, 42000) / 100));
                // ~11% of products have no cost recorded, so "estimated gross profit" and
                // the "no cost basis" unavailable path both get exercised.
                $hasCost = $this->int(0, 100) >= 11;
                $cost = $hasCost
                    ? $listPrice->multipliedBy((string) ($this->int(42, 78) / 100))->toScale(4, RoundingMode::HalfUp)
                    : BigDecimal::zero();

                $templates[] = [
                    'id' => $tmplId,
                    'name' => $name,
                    'default_code' => $sku,
                    'barcode' => '628'.str_pad((string) (1000000 + $index * 7919 % 9999999), 10, '0', STR_PAD_LEFT),
                    'categ_id' => [$cat, 'Category '.$cat],
                    'company_id' => false,
                    'type' => $isService ? 'service' : 'consu',
                    'list_price' => $this->money($listPrice),
                    'standard_price' => $this->money($cost, 4),
                    'active' => $this->int(0, 100) >= 3,
                    'write_date' => $this->ts(CarbonImmutable::now()->subDays($this->int(0, 200))),
                ];

                $products[] = [
                    'id' => $prodId,
                    'name' => $name,
                    'product_tmpl_id' => [$tmplId, $name],
                    'default_code' => $sku,
                    'barcode' => $templates[count($templates) - 1]['barcode'],
                    'categ_id' => [$cat, 'Category '.$cat],
                    'company_id' => false,
                    'type' => $isService ? 'service' : 'consu',
                    'is_storable' => ! $isService,
                    'uom_id' => $unitOfMeasure,
                    'list_price' => $this->money($listPrice),
                    'lst_price' => $this->money($listPrice),
                    'standard_price' => $this->money($cost, 4),
                    'currency_id' => [1, 'KWD'],
                    'active' => $templates[count($templates) - 1]['active'],
                    'write_date' => $templates[count($templates) - 1]['write_date'],
                ];

                $this->ids['product.'.$index] = $prodId;
                $this->ids['product_name.'.$prodId] = $name;
                $this->ids['product_price.'.$prodId] = (string) $listPrice;
                $this->ids['product_cost.'.$prodId] = $hasCost ? (string) $cost : null;
                $this->ids['product_uom.'.$prodId] = $unitOfMeasure;
                $tmplId++;
                $prodId++;
                $index++;
            }
        }

        $this->ids['product_count'] = $index;
        $this->out['product.template'] = $templates;
        $this->out['product.product'] = $products;
    }

    private function warehousesAndLocations(): void
    {
        $warehouses = [];
        $locations = [];
        $whId = 1;
        $locId = 100;

        // Non-physical locations, shared. Summing these with internal stock would
        // double count; the platform must exclude them.
        foreach ([
            ['name' => 'Partner Locations/Vendors', 'usage' => 'supplier'],
            ['name' => 'Partner Locations/Customers', 'usage' => 'customer'],
            ['name' => 'Virtual Locations/Inventory adjustment', 'usage' => 'inventory'],
            ['name' => 'Virtual Locations/Production', 'usage' => 'production'],
            ['name' => 'Inter-company transit', 'usage' => 'transit'],
        ] as $virtual) {
            $locations[] = [
                'id' => $locId,
                'name' => $virtual['name'],
                'complete_name' => $virtual['name'],
                'usage' => $virtual['usage'],
                'location_id' => false,
                'warehouse_id' => false,
                'company_id' => false,
                'active' => true,
                'write_date' => $this->ts(CarbonImmutable::now()->subMonths(10)),
            ];
            $this->ids['loc.'.$virtual['usage']] = $locId;
            $locId++;
        }

        foreach ([1 => ['Main Warehouse' => 'WH1', 'Cold Store' => 'WH2'], 2 => ['Jebel Ali DC' => 'DXB', 'Sharjah Hub' => 'SHJ']] as $companyId => $houses) {
            foreach ($houses as $name => $code) {
                // A 'view' parent with internal leaf children beneath it: exactly the shape
                // that double counts if a report sums parents and children together.
                $viewId = $locId++;
                $locations[] = [
                    'id' => $viewId,
                    'name' => $code,
                    'complete_name' => $code,
                    'usage' => 'view',
                    'location_id' => false,
                    'warehouse_id' => false,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'active' => true,
                    'write_date' => $this->ts(CarbonImmutable::now()->subMonths(10)),
                ];

                $leafIds = [];

                foreach (['Stock', 'Quality Control', 'Returns'] as $leafName) {
                    $leafId = $locId++;
                    $locations[] = [
                        'id' => $leafId,
                        'name' => $leafName,
                        'complete_name' => "{$code}/{$leafName}",
                        'usage' => 'internal',
                        'location_id' => [$viewId, $code],
                        'warehouse_id' => [$whId, $name],
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'active' => true,
                        'write_date' => $this->ts(CarbonImmutable::now()->subMonths(10)),
                    ];
                    $leafIds[] = $leafId;
                }

                $warehouses[] = [
                    'id' => $whId,
                    'name' => $name,
                    'code' => $code,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'view_location_id' => [$viewId, $code],
                    'lot_stock_id' => [$leafIds[0], 'Stock'],
                    'active' => true,
                    'write_date' => $this->ts(CarbonImmutable::now()->subMonths(10)),
                ];

                $this->ids["wh.{$companyId}.".$code] = $whId;
                $this->ids["wh_leaves.{$whId}"] = $leafIds;
                $whId++;
            }
        }

        $this->out['stock.warehouse'] = $warehouses;
        $this->out['stock.location'] = $locations;
    }

    // ── Transactions ─────────────────────────────────────────────────────────────

    /**
     * Generates sales orders and, for most of them, a posted customer invoice with its
     * ledger lines, then payments and reconciliations.
     *
     * Every account.move produced here balances: the sum of `balance` across its lines is
     * exactly zero, in company currency. That is what makes the P&L, receivables and bank
     * figures derived from this dataset genuinely verifiable.
     */
    private function transactions(): void
    {
        $orders = [];
        $orderLines = [];
        $moves = [];
        $moveLines = [];
        $payments = [];
        $reconciles = [];
        $purchaseOrders = [];
        $purchaseLines = [];

        $orderId = 20000;
        $lineId = 60000;
        $moveId = 30000;
        $mlId = 80000;
        $paymentId = 40000;
        $reconcileId = 70000;
        $poId = 25000;
        $polId = 65000;

        $start = CarbonImmutable::now()->subMonths($this->months)->startOfMonth();
        $end = CarbonImmutable::now();
        $productCount = $this->ids['product_count'];

        foreach ([1, 2] as $companyId) {
            $base = $this->companyCurrency($companyId);
            $recvAcc = $this->ids["account.{$companyId}.1100"];
            $payAcc = $this->ids["account.{$companyId}.2100"];
            $bankAcc = $this->ids["account.{$companyId}.1010"];
            $cashAcc = $this->ids["account.{$companyId}.1020"];
            $salesAcc = $this->ids["account.{$companyId}.4000"];
            $taxAcc = $this->ids["account.{$companyId}.2200"];
            $cogsAcc = $this->ids["account.{$companyId}.5000"];
            $saleJournal = $this->ids["journal.{$companyId}.sale"];
            $bankJournal = $this->ids["journal.{$companyId}.bank"];
            $cashJournal = $this->ids["journal.{$companyId}.cash"];
            $miscJournal = $this->ids["journal.{$companyId}.general"];
            $billJournal = $this->ids["journal.{$companyId}.purchase"];
            $inventoryAcc = $this->ids["account.{$companyId}.1200"];

            // Customer pool: this company's own customers plus the shared contacts.
            $customers = [];
            for ($i = 0; $i < 46; $i++) {
                $customers[] = $this->ids["customer.{$companyId}.{$i}"];
            }
            for ($i = 0; $i < 8; $i++) {
                $customers[] = $this->ids['shared_partner.'.$i];
            }

            $suppliers = [];
            for ($i = 0; $i < 12; $i++) {
                $suppliers[] = $this->ids["supplier.{$companyId}.{$i}"];
            }

            $orderCount = $companyId === 1 ? 760 : 540;

            for ($n = 0; $n < $orderCount; $n++) {
                $dayOffset = $this->int(0, (int) $start->diffInDays($end));
                $date = $start->addDays($dayOffset)->setTime($this->int(8, 19), $this->int(0, 59));
                $partnerId = $this->pick($customers);

                // Currency: mostly the company base, with a realistic share of foreign sales.
                $currency = $this->int(0, 100) < 72
                    ? $base
                    : $this->pick($companyId === 1 ? ['AED', 'USD', 'SAR'] : ['USD', 'SAR', 'OMR']);
                $dp = $this->decimals($currency);

                // A sale in a currency other than the company's own stands in for an
                // export here: zero-rated for the UAE company, and untaxed for the
                // Kuwaiti one, which has no sales tax to apply in the first place.
                $tax = $this->salesTax($companyId, $currency !== $base);

                // 6% quotations, 5% cancelled — both must be excluded from KPIs.
                $roll = $this->int(0, 100);
                $state = $roll < 6 ? $this->pick(['draft', 'sent']) : ($roll < 11 ? 'cancel' : 'sale');

                $lineCount = $this->int(1, 6);
                $untaxed = BigDecimal::zero();
                $taxTotal = BigDecimal::zero();
                $theseLines = [];

                for ($l = 0; $l < $lineCount; $l++) {
                    $pIndex = $this->int(0, $productCount - 1);
                    $productId = $this->ids['product.'.$pIndex];
                    $qty = $this->int(1, 40);
                    $listPrice = BigDecimal::of($this->ids['product_price.'.$productId]);
                    // Price in the order's currency: convert roughly from the KWD list price.
                    $fx = match ($currency) {
                        'KWD' => '1', 'AED' => '11.95', 'USD' => '3.254', 'SAR' => '12.20', 'OMR' => '1.252', default => '1',
                    };
                    $lineUom = $this->lineUnit($productId);
                    $uomScale = $this->unitScale($lineUom[0]);
                    $unit = $listPrice->multipliedBy($fx)->multipliedBy($uomScale)->multipliedBy((string) ($this->int(92, 108) / 100))->toScale($dp, RoundingMode::HalfUp);
                    $discount = $this->int(0, 100) < 22 ? $this->int(2, 15) : 0;

                    $gross = $unit->multipliedBy((string) $qty);
                    $subtotal = $gross->multipliedBy((string) ((100 - $discount) / 100))->toScale($dp, RoundingMode::HalfUp);
                    $lineTax = $subtotal->multipliedBy($tax['rate'])->toScale($dp, RoundingMode::HalfUp);

                    $untaxed = $untaxed->plus($subtotal);
                    $taxTotal = $taxTotal->plus($lineTax);

                    $cost = $this->ids['product_cost.'.$productId];

                    $theseLines[] = [
                        'id' => $lineId++,
                        'order_id' => [$orderId, 'SO'],
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'product_id' => [$productId, $this->productLabel($productId)],
                        'name' => $this->productLabel($productId),
                        'product_uom_qty' => (string) $qty,
                        'product_uom_id' => $lineUom,
                        'qty_delivered' => $state === 'sale' ? (string) ($this->int(0, 100) < 85 ? $qty : $this->int(0, $qty)) : '0',
                        'qty_invoiced' => '0',
                        'price_unit' => (string) $unit,
                        'discount' => (string) $discount,
                        'price_subtotal' => (string) $subtotal,
                        'price_total' => (string) $subtotal->plus($lineTax),
                        'price_tax' => (string) $lineTax,
                        'currency_id' => [$this->currencyId($currency), $currency],
                        'sequence' => 10 + $l * 10,
                        'display_type' => false,
                        // Odoo says it of every line, and the demonstration bills no down payment.
                        'is_downpayment' => false,
                        // [] is "no tax applied", which for the Kuwaiti company is the
                        // truth rather than a gap. A zero-rated export still names its tax.
                        'tax_id' => $tax['tax'] === null ? [] : [$tax['tax']],
                        // sale_margin's captured cost. Null where the product has no cost,
                        // which drives the "estimated / unavailable gross profit" paths.
                        'purchase_price' => $cost !== null ? $this->money(BigDecimal::of($cost)->multipliedBy($fx)->multipliedBy($uomScale), 4) : false,
                        'write_date' => $this->ts($date->addHours($this->int(0, 48))),
                        '_product_index' => $pIndex,
                        '_qty' => $qty,
                        '_cost' => $cost,
                        '_fx' => $fx,
                    ];
                }

                $total = $untaxed->plus($taxTotal);
                $invoiceStatus = $state === 'sale' ? ($this->int(0, 100) < 78 ? 'invoiced' : 'to invoice') : 'no';

                $orders[] = [
                    'id' => $orderId,
                    'name' => sprintf('S%02d%05d', $companyId, $n + 1),
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                    'date_order' => $this->ts($date),
                    'commitment_date' => $this->int(0, 100) < 40 ? $this->ts($date->addDays($this->int(2, 14))) : false,
                    'state' => $state,
                    'invoice_status' => $invoiceStatus,
                    'delivery_status' => $state === 'sale' ? $this->pick(['full', 'partial', 'pending']) : false,
                    'currency_id' => [$this->currencyId($currency), $currency],
                    'amount_untaxed' => (string) $untaxed,
                    'amount_tax' => (string) $taxTotal,
                    'amount_total' => (string) $total,
                    'user_id' => [900 + ($n % 5), 'Salesperson '.(1 + $n % 5)],
                    'team_id' => [800 + ($n % 2), 'Team '.(1 + $n % 2)],
                    'client_order_ref' => $this->int(0, 100) < 25 ? 'PO-'.$this->int(10000, 99999) : false,
                    'note' => false,
                    'create_date' => $this->ts($date),
                    'write_date' => $this->ts($date->addHours($this->int(0, 72))),
                ];

                foreach ($theseLines as $tl) {
                    $clean = $tl;
                    $clean['order_id'] = [$orderId, $orders[count($orders) - 1]['name']];
                    unset($clean['_product_index'], $clean['_qty'], $clean['_cost'], $clean['_fx']);
                    $orderLines[] = $clean;
                }

                // ── Invoice the order ────────────────────────────────────────────
                if ($state === 'sale' && $invoiceStatus === 'invoiced') {
                    $invDate = $date->addDays($this->int(0, 10));

                    if ($invDate->greaterThan($end)) {
                        $invDate = $end;
                    }

                    // 4% left in draft: stored, visible, but excluded from every figure.
                    $moveState = $this->int(0, 100) < 4 ? 'draft' : 'posted';
                    $rate = BigDecimal::of(match ($currency) {
                        $base => '1',
                        'KWD' => $companyId === 2 ? '11.95' : '1',
                        'AED' => $companyId === 1 ? '0.08368' : '1',
                        'USD' => $companyId === 1 ? '0.30731' : '3.6725',
                        'SAR' => $companyId === 1 ? '0.08197' : '0.9796',
                        'OMR' => $companyId === 1 ? '0.79872' : '9.5420',
                        default => '1',
                    });

                    $companyUntaxed = $untaxed->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                    $companyTax = $taxTotal->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                    $companyTotal = $companyUntaxed->plus($companyTax);

                    $dueDate = $invDate->addDays($this->pick([0, 15, 30, 45, 60]));
                    /*
                     * The sequence starts far above any book of a real business, so that an invented invoice can
                     * never be given a number that somebody's own books already use. The year is the invoice's own,
                     * because a date and a name that disagree are their own kind of untruth; it is the number that
                     * is moved out of reach. A picture of a demo register is published with these names in it.
                     */
                    $invoiceName = sprintf('INV/%s/%05d', $invDate->format('Y'), self::FIRST_NUMBER + $moveId - 30000);

                    $moves[] = [
                        'id' => $moveId,
                        'name' => $invoiceName,
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'move_type' => 'out_invoice',
                        'state' => $moveState,
                        'payment_state' => 'not_paid',
                        'partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                        'commercial_partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                        'invoice_date' => $invDate->toDateString(),
                        'date' => $invDate->toDateString(),
                        'invoice_date_due' => $dueDate->toDateString(),
                        'currency_id' => [$this->currencyId($currency), $currency],
                        'amount_untaxed' => (string) $untaxed,
                        'amount_tax' => (string) $taxTotal,
                        'amount_total' => (string) $total,
                        'amount_residual' => (string) $total,
                        'amount_untaxed_signed' => (string) $companyUntaxed,
                        'amount_total_signed' => (string) $companyTotal,
                        'amount_residual_signed' => (string) $companyTotal,
                        'journal_id' => [$saleJournal, 'Customer Invoices'],
                        // Why this document was taxed the way it was. False where the
                        // company has no fiscal positions at all, which is itself the answer.
                        'fiscal_position_id' => $tax['position'] === false
                            ? false
                            : [$tax['position'], $tax['position'] === 421 ? 'Export — outside the UAE' : 'Domestic (UAE)'],
                        'invoice_origin' => $orders[count($orders) - 1]['name'],
                        'ref' => false,
                        'reversed_entry_id' => false,
                        'invoice_user_id' => $orders[count($orders) - 1]['user_id'],
                        'create_date' => $this->ts($invDate),
                        'write_date' => $this->ts($invDate->addHours($this->int(0, 24))),
                    ];

                    $invoiceMoveId = $moveId;
                    $moveId++;

                    // Ledger: Dr Receivable (total) / Cr Revenue (untaxed) + Cr Tax.
                    //
                    // The revenue credits are built FIRST and the receivable debit is set to
                    // their exact sum plus tax. Deriving the receivable independently from
                    // the document total would leave a sub-unit rounding residue, and a real
                    // Odoo move always balances to zero exactly.
                    $receivableLineId = $mlId++;
                    $creditTotal = BigDecimal::zero();
                    $revenueLines = [];

                    foreach ($theseLines as $tl) {
                        $lineUntaxedSrc = BigDecimal::of($tl['price_subtotal']);
                        $lineCompany = $lineUntaxedSrc->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                        $creditTotal = $creditTotal->plus($lineCompany);

                        $revenueLines[] = $this->ledgerLine(
                            $mlId++, $invoiceMoveId, $invoiceName, 'out_invoice', $moveState, $companyId,
                            $salesAcc, 'income', 'income', $saleJournal, 'sale', $partnerId,
                            $invDate, null, $tl['name'],
                            BigDecimal::zero(), $lineCompany, $lineUntaxedSrc->negated(), $currency, $base,
                            $tl['product_id'][0] ?? false,
                            [
                                'quantity' => $tl['product_uom_qty'],
                                'product_uom_id' => $tl['product_uom_id'],
                                'price_unit' => $tl['price_unit'],
                                'discount' => $tl['discount'],
                                'price_subtotal' => $tl['price_subtotal'],
                                'price_total' => $tl['price_total'],
                                'tax_ids' => $tax['tax'] === null ? [] : [$tax['tax']],
                            ],
                        );
                    }

                    $creditTotal = $creditTotal->plus($companyTax);

                    $moveLines[] = $this->ledgerLine(
                        $receivableLineId, $invoiceMoveId, $invoiceName, 'out_invoice', $moveState, $companyId,
                        $recvAcc, 'asset_receivable', 'asset', $saleJournal, 'sale', $partnerId,
                        $invDate, $dueDate, 'Trade receivable',
                        $creditTotal, BigDecimal::zero(), $total, $currency, $base, false,
                    );

                    foreach ($revenueLines as $rl) {
                        $moveLines[] = $rl;
                    }

                    // Odoo posts a tax line for the tax it charged, and none at all where
                    // nothing was charged — a zero-rated export leaves the tax named on the
                    // product line and no tax line behind it. Writing a zero line here would
                    // make an export look like a 0.000 collection rather than no collection.
                    if (! $companyTax->isZero()) {
                        $moveLines[] = $this->ledgerLine(
                            $mlId++, $invoiceMoveId, $invoiceName, 'out_invoice', $moveState, $companyId,
                            $taxAcc, 'liability_current', 'liability', $saleJournal, 'sale', $partnerId,
                            $invDate, null, 'VAT 5%',
                            BigDecimal::zero(), $companyTax, $taxTotal->negated(), $currency, $base, false,
                            [
                                'tax_line_id' => [$tax['tax'], 'VAT 5%'],
                                'tax_group_id' => [$tax['group'], 'VAT'],
                                // Odoo signs the base the same way it signs the balance of
                                // the line that carries it, so a sale's base is a credit.
                                'tax_base_amount' => (string) $companyUntaxed->negated(),
                            ],
                        );
                    }

                    // Keep the document header consistent with the ledger it produced.
                    $companyTotal = $creditTotal;
                    $companyUntaxed = $creditTotal->minus($companyTax);
                    $moves[count($moves) - 1]['amount_untaxed_signed'] = (string) $companyUntaxed;
                    $moves[count($moves) - 1]['amount_total_signed'] = (string) $companyTotal;
                    $moves[count($moves) - 1]['amount_residual_signed'] = (string) $companyTotal;

                    // Anglo-saxon COGS entry, only where every line has a recorded cost.
                    $cogsTotal = BigDecimal::zero();
                    $allCosted = true;

                    foreach ($theseLines as $tl) {
                        if ($tl['_cost'] === null) {
                            $allCosted = false;
                            break;
                        }

                        $cogsTotal = $cogsTotal->plus(
                            BigDecimal::of($tl['_cost'])
                                ->multipliedBy((string) $tl['_qty'])
                                ->multipliedBy($companyId === 1 ? '1' : '11.95')
                        );
                    }

                    if ($allCosted && $moveState === 'posted' && $cogsTotal->isPositive()) {
                        $cogsTotal = $cogsTotal->toScale(6, RoundingMode::HalfUp);
                        $cogsMoveName = 'COGS/'.$invoiceName;

                        $moves[] = [
                            'id' => $moveId,
                            'name' => $cogsMoveName,
                            'company_id' => [$companyId, "Company {$companyId}"],
                            'move_type' => 'entry',
                            'state' => 'posted',
                            'payment_state' => false,
                            'partner_id' => false,
                            'commercial_partner_id' => false,
                            'invoice_date' => false,
                            'date' => $invDate->toDateString(),
                            'invoice_date_due' => false,
                            'currency_id' => [$this->currencyId($base), $base],
                            'amount_untaxed' => '0',
                            'amount_tax' => '0',
                            'amount_total' => (string) $cogsTotal,
                            'amount_residual' => '0',
                            'amount_untaxed_signed' => '0',
                            'amount_total_signed' => (string) $cogsTotal,
                            'amount_residual_signed' => '0',
                            'journal_id' => [$miscJournal, 'Miscellaneous Operations'],
                            'invoice_origin' => $invoiceName,
                            'ref' => 'Cost of goods sold',
                            'reversed_entry_id' => false,
                            'invoice_user_id' => false,
                            'create_date' => $this->ts($invDate),
                            'write_date' => $this->ts($invDate),
                        ];

                        // Dr COGS / Cr Inventory.
                        $moveLines[] = $this->ledgerLine(
                            $mlId++, $moveId, $cogsMoveName, 'entry', 'posted', $companyId,
                            $cogsAcc, 'expense_direct_cost', 'expense', $miscJournal, 'general', false,
                            $invDate, null, 'Cost of goods sold',
                            $cogsTotal, BigDecimal::zero(), null, $base, $base, false,
                        );
                        $moveLines[] = $this->ledgerLine(
                            $mlId++, $moveId, $cogsMoveName, 'entry', 'posted', $companyId,
                            $this->ids["account.{$companyId}.1200"], 'asset_current', 'asset', $miscJournal, 'general', false,
                            $invDate, null, 'Inventory relief',
                            BigDecimal::zero(), $cogsTotal, null, $base, $base, false,
                        );

                        $moveId++;
                    }

                    // ── Settlement ───────────────────────────────────────────────
                    if ($moveState === 'posted') {
                        $settlementRoll = $this->int(0, 100);
                        // 62% paid in full, 18% partially paid, 20% still outstanding.
                        $payFraction = match (true) {
                            $settlementRoll < 62 => '1',
                            $settlementRoll < 80 => (string) ($this->int(20, 80) / 100),
                            default => '0',
                        };

                        if ($payFraction !== '0') {
                            $payDate = $invDate->addDays($this->int(1, 75));

                            if ($payDate->lessThanOrEqualTo($end)) {
                                $paidSrc = $total->multipliedBy($payFraction)->toScale($dp, RoundingMode::HalfUp);
                                $paidCompany = $paidSrc->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                                $useCash = $this->int(0, 100) < 18;
                                $journalId = $useCash ? $cashJournal : $bankJournal;
                                $liquidityAcc = $useCash ? $cashAcc : $bankAcc;
                                $paymentName = sprintf('CUST.IN/%s/%05d', $payDate->format('Y'), $paymentId - 40000 + 1);
                                $paymentMoveId = $moveId++;

                                $payments[] = [
                                    'id' => $paymentId,
                                    'name' => $paymentName,
                                    'company_id' => [$companyId, "Company {$companyId}"],
                                    'payment_type' => 'inbound',
                                    'partner_type' => 'customer',
                                    'partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                                    'date' => $payDate->toDateString(),
                                    'amount' => (string) $paidSrc,
                                    'currency_id' => [$this->currencyId($currency), $currency],
                                    'state' => 'paid',
                                    'journal_id' => [$journalId, $useCash ? 'Cash' : 'Bank'],
                                    'move_id' => [$paymentMoveId, $paymentName],
                                    'paired_internal_transfer_payment_id' => false,
                                    'is_reconciled' => true,
                                    'memo' => $invoiceName,
                                    'ref' => $invoiceName,
                                    'write_date' => $this->ts($payDate),
                                ];

                                $moves[] = [
                                    'id' => $paymentMoveId,
                                    'name' => $paymentName,
                                    'company_id' => [$companyId, "Company {$companyId}"],
                                    'move_type' => 'entry',
                                    'state' => 'posted',
                                    'payment_state' => false,
                                    'partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                                    'commercial_partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                                    'invoice_date' => false,
                                    'date' => $payDate->toDateString(),
                                    'invoice_date_due' => false,
                                    'currency_id' => [$this->currencyId($currency), $currency],
                                    'amount_untaxed' => '0',
                                    'amount_tax' => '0',
                                    'amount_total' => (string) $paidSrc,
                                    'amount_residual' => '0',
                                    'amount_untaxed_signed' => '0',
                                    'amount_total_signed' => (string) $paidCompany,
                                    'amount_residual_signed' => '0',
                                    'journal_id' => [$journalId, $useCash ? 'Cash' : 'Bank'],
                                    'invoice_origin' => false,
                                    'ref' => $invoiceName,
                                    'reversed_entry_id' => false,
                                    'invoice_user_id' => false,
                                    'create_date' => $this->ts($payDate),
                                    'write_date' => $this->ts($payDate),
                                ];

                                // Dr Bank/Cash / Cr Receivable.
                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $paymentMoveId, $paymentName, 'entry', 'posted', $companyId,
                                    $liquidityAcc, 'asset_cash', 'asset', $journalId, $useCash ? 'cash' : 'bank', $partnerId,
                                    $payDate, null, 'Customer payment received',
                                    $paidCompany, BigDecimal::zero(), $paidSrc, $currency, $base, false,
                                );

                                $paymentReceivableLineId = $mlId;
                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $paymentMoveId, $paymentName, 'entry', 'posted', $companyId,
                                    $recvAcc, 'asset_receivable', 'asset', $journalId, $useCash ? 'cash' : 'bank', $partnerId,
                                    $payDate, null, 'Settlement of '.$invoiceName,
                                    BigDecimal::zero(), $paidCompany, $paidSrc->negated(), $currency, $base, false,
                                );

                                // The partial reconcile links invoice receivable to payment
                                // receivable; max_date is what makes historical ageing correct.
                                $reconciles[] = [
                                    'id' => $reconcileId++,
                                    'debit_move_id' => [$receivableLineId, 'Invoice receivable'],
                                    'credit_move_id' => [$paymentReceivableLineId, 'Payment receivable'],
                                    'amount' => (string) $paidCompany,
                                    'debit_amount_currency' => (string) $paidSrc,
                                    'credit_amount_currency' => (string) $paidSrc,
                                    'credit_currency_id' => [$this->currencyId($currency), $currency],
                                    'company_id' => [$companyId, "Company {$companyId}"],
                                    'max_date' => $payDate->toDateString(),
                                    'full_reconcile_id' => $payFraction === '1' ? [$reconcileId, 'FR'] : false,
                                    'write_date' => $this->ts($payDate),
                                ];

                                $idx = count($moves) - 2;
                                $moves[$idx]['payment_state'] = $payFraction === '1' ? 'paid' : 'partial';

                                // Update the invoice move's residual to match.
                                foreach ($moves as $mi => $mv) {
                                    if ($mv['id'] === $invoiceMoveId) {
                                        $residualSrc = $total->minus($paidSrc);
                                        $moves[$mi]['amount_residual'] = (string) $residualSrc;
                                        $moves[$mi]['amount_residual_signed'] = (string) $companyTotal->minus($paidCompany);
                                        $moves[$mi]['payment_state'] = $payFraction === '1' ? 'paid' : 'partial';
                                        break;
                                    }
                                }

                                $paymentId++;
                            }
                        }

                        // ── Credit notes ─────────────────────────────────────────
                        // 5% of invoices get one. Only about half involve returned goods —
                        // the rest are price corrections, which is why credit notes and
                        // physical returns are counted as separate metrics.
                        if ($this->int(0, 100) < 5) {
                            $cnDate = $invDate->addDays($this->int(3, 40));

                            if ($cnDate->lessThanOrEqualTo($end)) {
                                $cnFraction = (string) ($this->int(15, 100) / 100);
                                $cnUntaxed = $untaxed->multipliedBy($cnFraction)->toScale($dp, RoundingMode::HalfUp);
                                $cnTax = $cnUntaxed->multipliedBy($tax['rate'])->toScale($dp, RoundingMode::HalfUp);
                                $cnTotal = $cnUntaxed->plus($cnTax);
                                $cnUntaxedCo = $cnUntaxed->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                                $cnTaxCo = $cnTax->multipliedBy($rate)->toScale(6, RoundingMode::HalfUp);
                                $cnTotalCo = $cnUntaxedCo->plus($cnTaxCo);
                                $cnName = sprintf('RINV/%s/%05d', $cnDate->format('Y'), self::FIRST_NUMBER + $moveId - 30000);
                                $cnMoveId = $moveId++;

                                $moves[] = [
                                    'id' => $cnMoveId,
                                    'name' => $cnName,
                                    'company_id' => [$companyId, "Company {$companyId}"],
                                    'move_type' => 'out_refund',
                                    'state' => 'posted',
                                    'payment_state' => 'not_paid',
                                    'partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                                    'commercial_partner_id' => [$partnerId, $this->partnerLabel($partnerId)],
                                    'invoice_date' => $cnDate->toDateString(),
                                    'date' => $cnDate->toDateString(),
                                    'invoice_date_due' => $cnDate->toDateString(),
                                    'currency_id' => [$this->currencyId($currency), $currency],
                                    'amount_untaxed' => (string) $cnUntaxed,
                                    'amount_tax' => (string) $cnTax,
                                    'amount_total' => (string) $cnTotal,
                                    'amount_residual' => (string) $cnTotal,
                                    // Odoo reports credit notes with a NEGATIVE signed amount,
                                    // which is what makes net revenue subtract them.
                                    'amount_untaxed_signed' => (string) $cnUntaxedCo->negated(),
                                    'amount_total_signed' => (string) $cnTotalCo->negated(),
                                    'amount_residual_signed' => (string) $cnTotalCo->negated(),
                                    'journal_id' => [$saleJournal, 'Customer Invoices'],
                                    'fiscal_position_id' => $tax['position'] === false
                                        ? false
                                        : [$tax['position'], $tax['position'] === 421 ? 'Export — outside the UAE' : 'Domestic (UAE)'],
                                    'invoice_origin' => $invoiceName,
                                    'ref' => 'Credit note for '.$invoiceName,
                                    'reversed_entry_id' => [$invoiceMoveId, $invoiceName],
                                    'invoice_user_id' => false,
                                    'create_date' => $this->ts($cnDate),
                                    'write_date' => $this->ts($cnDate),
                                ];

                                // Mirror image of the invoice entry.
                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $cnMoveId, $cnName, 'out_refund', 'posted', $companyId,
                                    $recvAcc, 'asset_receivable', 'asset', $saleJournal, 'sale', $partnerId,
                                    $cnDate, $cnDate, 'Credit note receivable',
                                    BigDecimal::zero(), $cnUntaxedCo->plus($cnTaxCo), $cnTotal->negated(), $currency, $base, false,
                                );
                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $cnMoveId, $cnName, 'out_refund', 'posted', $companyId,
                                    $salesAcc, 'income', 'income', $saleJournal, 'sale', $partnerId,
                                    $cnDate, null, 'Sales return',
                                    $cnUntaxedCo, BigDecimal::zero(), $cnUntaxed, $currency, $base, false,
                                    ['tax_ids' => $tax['tax'] === null ? [] : [$tax['tax']]],
                                );
                                if (! $cnTaxCo->isZero()) {
                                    $moveLines[] = $this->ledgerLine(
                                        $mlId++, $cnMoveId, $cnName, 'out_refund', 'posted', $companyId,
                                        $taxAcc, 'liability_current', 'liability', $saleJournal, 'sale', $partnerId,
                                        $cnDate, null, 'VAT 5%',
                                        $cnTaxCo, BigDecimal::zero(), $cnTax, $currency, $base, false,
                                        [
                                            'tax_line_id' => [$tax['tax'], 'VAT 5%'],
                                            'tax_group_id' => [$tax['group'], 'VAT'],
                                            'tax_base_amount' => (string) $cnUntaxedCo,
                                        ],
                                    );
                                }

                                $this->ids['credit_notes'][] = [
                                    'company_id' => $companyId,
                                    'date' => $cnDate->toDateString(),
                                    'partner_id' => $partnerId,
                                    'with_return' => $this->int(0, 100) < 52,
                                    'line' => $theseLines[0] ?? null,
                                ];
                            }
                        }
                    }
                }

                $orderId++;
            }

            // ── Operating expenses: one batch of entries per month ────────────────
            for ($m = 0; $m <= $this->months; $m++) {
                $monthDate = $start->addMonths($m)->endOfMonth();

                if ($monthDate->greaterThan($end)) {
                    break;
                }

                foreach ([
                    ['6100', 'Salaries & Wages', 14000, 42000],
                    ['6200', 'Rent & Utilities', 3500, 9000],
                    ['6300', 'Marketing', 800, 6500],
                    ['6400', 'Logistics & Freight', 1200, 7800],
                ] as [$code, $label, $min, $max]) {
                    $scale = $companyId === 1 ? 1 : 12; // AED amounts are ~12x KWD
                    $amount = BigDecimal::of((string) $this->int($min, $max))
                        ->multipliedBy((string) $scale)
                        ->toScale(6, RoundingMode::HalfUp);
                    $expenseMoveId = $moveId++;
                    $expenseName = sprintf('MISC/%s/%s', $monthDate->format('Y-m'), $code);

                    $moves[] = [
                        'id' => $expenseMoveId,
                        'name' => $expenseName,
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'move_type' => 'entry',
                        'state' => 'posted',
                        'payment_state' => false,
                        'partner_id' => false,
                        'commercial_partner_id' => false,
                        'invoice_date' => false,
                        'date' => $monthDate->toDateString(),
                        'invoice_date_due' => false,
                        'currency_id' => [$this->currencyId($base), $base],
                        'amount_untaxed' => '0',
                        'amount_tax' => '0',
                        'amount_total' => (string) $amount,
                        'amount_residual' => '0',
                        'amount_untaxed_signed' => '0',
                        'amount_total_signed' => (string) $amount,
                        'amount_residual_signed' => '0',
                        'journal_id' => [$miscJournal, 'Miscellaneous Operations'],
                        'invoice_origin' => false,
                        'ref' => $label,
                        'reversed_entry_id' => false,
                        'invoice_user_id' => false,
                        'create_date' => $this->ts($monthDate),
                        'write_date' => $this->ts($monthDate),
                    ];

                    // Dr Expense / Cr Bank.
                    $moveLines[] = $this->ledgerLine(
                        $mlId++, $expenseMoveId, $expenseName, 'entry', 'posted', $companyId,
                        $this->ids["account.{$companyId}.{$code}"], 'expense', 'expense', $miscJournal, 'general', false,
                        $monthDate, null, $label,
                        $amount, BigDecimal::zero(), null, $base, $base, false,
                    );
                    $moveLines[] = $this->ledgerLine(
                        $mlId++, $expenseMoveId, $expenseName, 'entry', 'posted', $companyId,
                        $bankAcc, 'asset_cash', 'asset', $bankJournal, 'bank', false,
                        $monthDate, null, $label.' settlement',
                        BigDecimal::zero(), $amount, null, $base, $base, false,
                    );
                }

                // One internal bank-to-cash transfer per month. It must NOT appear as
                // income, expense or a collection — it is the classic double-count trap.
                $transferAmount = BigDecimal::of((string) ($this->int(500, 4000) * ($companyId === 1 ? 1 : 12)))
                    ->toScale(6, RoundingMode::HalfUp);
                $transferMoveId = $moveId++;
                $transferName = sprintf('TRF/%s/%02d', $monthDate->format('Y-m'), $companyId);

                $moves[] = [
                    'id' => $transferMoveId,
                    'name' => $transferName,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'move_type' => 'entry',
                    'state' => 'posted',
                    'payment_state' => false,
                    'partner_id' => false,
                    'commercial_partner_id' => false,
                    'invoice_date' => false,
                    'date' => $monthDate->toDateString(),
                    'invoice_date_due' => false,
                    'currency_id' => [$this->currencyId($base), $base],
                    'amount_untaxed' => '0',
                    'amount_tax' => '0',
                    'amount_total' => (string) $transferAmount,
                    'amount_residual' => '0',
                    'amount_untaxed_signed' => '0',
                    'amount_total_signed' => (string) $transferAmount,
                    'amount_residual_signed' => '0',
                    'journal_id' => [$bankJournal, 'Bank'],
                    'invoice_origin' => false,
                    'ref' => 'Internal transfer bank to cash',
                    'reversed_entry_id' => false,
                    'invoice_user_id' => false,
                    'create_date' => $this->ts($monthDate),
                    'write_date' => $this->ts($monthDate),
                ];

                $moveLines[] = $this->ledgerLine(
                    $mlId++, $transferMoveId, $transferName, 'entry', 'posted', $companyId,
                    $cashAcc, 'asset_cash', 'asset', $cashJournal, 'cash', false,
                    $monthDate, null, 'Internal transfer in',
                    $transferAmount, BigDecimal::zero(), null, $base, $base, false,
                );
                $moveLines[] = $this->ledgerLine(
                    $mlId++, $transferMoveId, $transferName, 'entry', 'posted', $companyId,
                    $bankAcc, 'asset_cash', 'asset', $bankJournal, 'bank', false,
                    $monthDate, null, 'Internal transfer out',
                    BigDecimal::zero(), $transferAmount, null, $base, $base, false,
                );

                $payments[] = [
                    'id' => $paymentId++,
                    'name' => $transferName,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'payment_type' => 'outbound',
                    'partner_type' => false,
                    'partner_id' => false,
                    'date' => $monthDate->toDateString(),
                    'amount' => (string) $transferAmount,
                    'currency_id' => [$this->currencyId($base), $base],
                    'state' => 'paid',
                    'journal_id' => [$bankJournal, 'Bank'],
                    'move_id' => [$transferMoveId, $transferName],
                    'paired_internal_transfer_payment_id' => [$paymentId - 1, $transferName],
                    'is_reconciled' => true,
                    'memo' => 'Internal transfer',
                    'ref' => false,
                    'write_date' => $this->ts($monthDate),
                ];
            }

            // ── Purchases and supplier bills ──────────────────────────────────────
            $poCount = $companyId === 1 ? 180 : 130;

            for ($n = 0; $n < $poCount; $n++) {
                $date = $start->addDays($this->int(0, (int) $start->diffInDays($end)))->setTime($this->int(8, 17), 0);
                $supplierId = $this->pick($suppliers);
                $currency = $this->int(0, 100) < 55 ? $base : $this->pick(['USD', 'EUR', 'AED']);
                $dp = $this->decimals($currency);
                $state = $this->int(0, 100) < 10 ? $this->pick(['draft', 'sent', 'cancel']) : 'purchase';

                $untaxed = BigDecimal::zero();
                $taxTotal = BigDecimal::zero();
                $poLines = [];
                $lines = $this->int(1, 5);

                // Input tax follows the same rule as output tax: the UAE company recovers
                // 5% on what it buys, and the Kuwaiti company has no tax to recover.
                $purchaseTax = $companyId === 2
                    ? ['tax' => 412, 'group' => 400, 'rate' => '0.05']
                    : ['tax' => null, 'group' => null, 'rate' => '0'];

                // Whether this order has been billed is settled before the lines are
                // drawn, so that the quantities on the lines and the status on the
                // header tell the same story — Odoo derives both from the same figures.
                $billed = $state === 'purchase' && $this->int(0, 100) < 55;
                $qtyOrdered = 0;
                $qtyReceived = 0;

                for ($l = 0; $l < $lines; $l++) {
                    $pIndex = $this->int(0, $productCount - 1);
                    $productId = $this->ids['product.'.$pIndex];
                    $qty = $this->int(10, 400);
                    $cost = $this->ids['product_cost.'.$productId] ?? '1.5';
                    $poUom = $this->lineUnit($productId);
                    $unit = BigDecimal::of($cost ?? '1.5')
                        ->multipliedBy(match ($currency) {
                            'KWD' => '1', 'AED' => '11.95', 'USD' => '3.254', 'EUR' => '2.995', default => '1'
                        })
                        ->multipliedBy($this->unitScale($poUom[0]))
                        ->multipliedBy((string) ($this->int(88, 112) / 100))
                        ->toScale($dp, RoundingMode::HalfUp);
                    $subtotal = $unit->multipliedBy((string) $qty)->toScale($dp, RoundingMode::HalfUp);
                    $tax = $subtotal->multipliedBy($purchaseTax['rate'])->toScale($dp, RoundingMode::HalfUp);
                    $untaxed = $untaxed->plus($subtotal);
                    $taxTotal = $taxTotal->plus($tax);

                    $received = $state === 'purchase'
                        ? ($this->int(0, 100) < 80 ? $qty : $this->int(0, $qty))
                        : 0;
                    $qtyOrdered += $qty;
                    $qtyReceived += $received;

                    $poLines[] = [
                        'id' => $polId++,
                        'order_id' => [$poId, 'PO'],
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'product_id' => [$productId, $this->productLabel($productId)],
                        'name' => $this->productLabel($productId),
                        'product_qty' => (string) $qty,
                        'product_uom_id' => $poUom,
                        'qty_received' => (string) $received,
                        'qty_invoiced' => $billed ? (string) $qty : '0',
                        'price_unit' => (string) $unit,
                        'discount' => '0',
                        'price_subtotal' => (string) $subtotal,
                        'price_total' => (string) $subtotal->plus($tax),
                        'price_tax' => (string) $tax,
                        'currency_id' => [$this->currencyId($currency), $currency],
                        'taxes_id' => $purchaseTax['tax'] === null ? [] : [$purchaseTax['tax']],
                        'date_planned' => $this->ts($date->addDays($this->int(5, 45))),
                        'write_date' => $this->ts($date),
                    ];
                }

                $purchaseOrders[] = [
                    'id' => $poId,
                    'name' => sprintf('P%02d%05d', $companyId, $n + 1),
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'partner_id' => [$supplierId, $this->partnerLabel($supplierId)],
                    'date_order' => $this->ts($date),
                    'date_approve' => $state === 'purchase' ? $this->ts($date->addDays(1)) : false,
                    'date_planned' => $this->ts($date->addDays($this->int(5, 45))),
                    'state' => $state,
                    'invoice_status' => $state === 'purchase' ? ($billed ? 'invoiced' : 'to invoice') : 'no',
                    'receipt_status' => match (true) {
                        $state !== 'purchase' => false,
                        $qtyReceived <= 0 => 'pending',
                        $qtyReceived >= $qtyOrdered => 'full',
                        default => 'partial',
                    },
                    'currency_id' => [$this->currencyId($currency), $currency],
                    'amount_untaxed' => (string) $untaxed,
                    'amount_tax' => (string) $taxTotal,
                    'amount_total' => (string) $untaxed->plus($taxTotal),
                    'user_id' => [950, 'Procurement'],
                    'partner_ref' => $this->int(0, 100) < 40 ? 'SO-'.$this->int(1000, 9999) : false,
                    'create_date' => $this->ts($date),
                    'write_date' => $this->ts($date->addHours($this->int(0, 48))),
                ];

                foreach ($poLines as $pl) {
                    $pl['order_id'] = [$poId, $purchaseOrders[count($purchaseOrders) - 1]['name']];
                    $purchaseLines[] = $pl;
                }

                // ── Vendor bill, for a purchase order that has been invoiced ──────
                //
                // Posted as Dr Inventory / Dr Input tax / Cr Trade Payables, which
                // deliberately touches neither revenue, COGS nor operating expenses: the
                // goods become stock, and the cost reaches the income statement later
                // through the COGS entry raised when they are sold. Without these bills
                // the payables figures would be permanently zero and their code path
                // would never be exercised against real data.
                if ($state === 'purchase' && $purchaseOrders[count($purchaseOrders) - 1]['invoice_status'] === 'invoiced') {
                    $billDate = $date->addDays($this->int(2, 20));

                    if ($billDate->lessThanOrEqualTo($end)) {
                        $billMoveId = $moveId++;
                        $billName = sprintf('BILL/%s/%04d', $billDate->format('Y-m'), $n + 1);
                        $billState = $this->int(0, 100) < 5 ? 'draft' : 'posted';
                        $dueDate = $billDate->addDays($this->pick([15, 30, 45, 60, 90]));
                        $billTotal = $untaxed->plus($taxTotal);

                        // Company-currency equivalents, using the same rates the customer
                        // invoices above use, so the whole dataset is internally consistent
                        // and every entry balances to the cent.
                        $billRate = BigDecimal::of(match ($currency) {
                            $base => '1',
                            'KWD' => $companyId === 2 ? '11.95' : '1',
                            'AED' => $companyId === 1 ? '0.08368' : '1',
                            'USD' => $companyId === 1 ? '0.30731' : '3.6725',
                            'EUR' => $companyId === 1 ? '0.33389' : '3.9900',
                            default => '1',
                        });

                        $toCompany = static fn (BigDecimal $v): BigDecimal => $v
                            ->multipliedBy($billRate)
                            ->toScale(6, RoundingMode::HalfUp);

                        $untaxedCompany = $toCompany($untaxed);
                        $taxCompany = $toCompany($taxTotal);
                        $totalCompany = $untaxedCompany->plus($taxCompany);

                        $moves[] = [
                            'id' => $billMoveId,
                            'name' => $billName,
                            'company_id' => [$companyId, "Company {$companyId}"],
                            'move_type' => 'in_invoice',
                            'state' => $billState,
                            'payment_state' => 'not_paid',
                            'partner_id' => [$supplierId, $this->partnerLabel($supplierId)],
                            'commercial_partner_id' => [$supplierId, $this->partnerLabel($supplierId)],
                            'invoice_date' => $billDate->toDateString(),
                            'date' => $billDate->toDateString(),
                            'invoice_date_due' => $dueDate->toDateString(),
                            'currency_id' => [$this->currencyId($currency), $currency],
                            'amount_untaxed' => (string) $untaxed,
                            'amount_tax' => (string) $taxTotal,
                            'amount_total' => (string) $billTotal,
                            'amount_residual' => (string) $billTotal,
                            // Odoo signs vendor bills negative on the *_signed fields.
                            'amount_untaxed_signed' => (string) $untaxedCompany->negated(),
                            'amount_total_signed' => (string) $totalCompany->negated(),
                            'amount_residual_signed' => (string) $totalCompany->negated(),
                            'journal_id' => [$billJournal, 'Vendor Bills'],
                            'invoice_origin' => $purchaseOrders[count($purchaseOrders) - 1]['name'],
                            'ref' => 'SUP-'.$this->int(10000, 99999),
                            'reversed_entry_id' => false,
                            'invoice_user_id' => [950, 'Procurement'],
                            'create_date' => $this->ts($billDate),
                            'write_date' => $this->ts($billDate),
                        ];

                        $moveLines[] = $this->ledgerLine(
                            $mlId++, $billMoveId, $billName, 'in_invoice', $billState, $companyId,
                            $inventoryAcc, 'asset_current', 'asset', $billJournal, 'purchase', $supplierId,
                            $billDate, null, 'Goods received',
                            $untaxedCompany, BigDecimal::zero(), $untaxed, $currency, $base, false,
                            ['tax_ids' => $purchaseTax['tax'] === null ? [] : [$purchaseTax['tax']]],
                        );

                        if ($taxCompany->isPositive()) {
                            $moveLines[] = $this->ledgerLine(
                                $mlId++, $billMoveId, $billName, 'in_invoice', $billState, $companyId,
                                $taxAcc, 'liability_current', 'liability', $billJournal, 'purchase', $supplierId,
                                $billDate, null, 'VAT 5% (Purchases)',
                                $taxCompany, BigDecimal::zero(), $taxTotal, $currency, $base, false,
                                [
                                    'tax_line_id' => [$purchaseTax['tax'], 'VAT 5% (Purchases)'],
                                    'tax_group_id' => [$purchaseTax['group'], 'VAT'],
                                    'tax_base_amount' => (string) $untaxedCompany,
                                ],
                            );
                        }

                        $payableLineId = $mlId++;
                        $moveLines[] = $this->ledgerLine(
                            $payableLineId, $billMoveId, $billName, 'in_invoice', $billState, $companyId,
                            $payAcc, 'liability_payable', 'liability', $billJournal, 'purchase', $supplierId,
                            $billDate, $dueDate, 'Payable to supplier',
                            BigDecimal::zero(), $totalCompany, $billTotal->negated(), $currency, $base, false,
                        );

                        // Settle a share of the bills, some in full and some in part, so the
                        // payables ageing has a genuine spread rather than one bucket.
                        $settlement = $this->int(0, 100);

                        if ($billState === 'posted' && $settlement < 70) {
                            $portion = $settlement < 48
                                ? $totalCompany
                                : $totalCompany->multipliedBy('0.5')->toScale(6, RoundingMode::HalfUp);
                            $payDate = $billDate->addDays($this->int(5, 120));

                            if ($payDate->lessThanOrEqualTo($end)) {
                                $payMoveId = $moveId++;
                                $payName = sprintf('BNK/%s/P%04d', $payDate->format('Y-m'), $n + 1);

                                $moves[] = [
                                    'id' => $payMoveId,
                                    'name' => $payName,
                                    'company_id' => [$companyId, "Company {$companyId}"],
                                    'move_type' => 'entry',
                                    'state' => 'posted',
                                    'payment_state' => false,
                                    'partner_id' => [$supplierId, $this->partnerLabel($supplierId)],
                                    'commercial_partner_id' => [$supplierId, $this->partnerLabel($supplierId)],
                                    'invoice_date' => false,
                                    'date' => $payDate->toDateString(),
                                    'invoice_date_due' => false,
                                    'currency_id' => [$this->currencyId($base), $base],
                                    'amount_untaxed' => '0',
                                    'amount_tax' => '0',
                                    'amount_total' => (string) $portion,
                                    'amount_residual' => '0',
                                    'amount_untaxed_signed' => '0',
                                    'amount_total_signed' => (string) $portion,
                                    'amount_residual_signed' => '0',
                                    'journal_id' => [$bankJournal, 'Bank'],
                                    'invoice_origin' => false,
                                    'ref' => 'Payment '.$billName,
                                    'reversed_entry_id' => false,
                                    'invoice_user_id' => false,
                                    'create_date' => $this->ts($payDate),
                                    'write_date' => $this->ts($payDate),
                                ];

                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $payMoveId, $payName, 'entry', 'posted', $companyId,
                                    $payAcc, 'liability_payable', 'liability', $bankJournal, 'bank', $supplierId,
                                    $payDate, null, 'Supplier payment',
                                    $portion, BigDecimal::zero(), null, $base, $base, false,
                                );
                                $moveLines[] = $this->ledgerLine(
                                    $mlId++, $payMoveId, $payName, 'entry', 'posted', $companyId,
                                    $bankAcc, 'asset_cash', 'asset', $bankJournal, 'bank', $supplierId,
                                    $payDate, null, 'Supplier payment',
                                    BigDecimal::zero(), $portion, null, $base, $base, false,
                                );
                            }
                        }
                    }
                }

                $poId++;
            }
        }

        $this->out['sale.order'] = $orders;
        $this->out['sale.order.line'] = $orderLines;
        $this->out['account.move'] = $moves;
        $this->out['account.move.line'] = $moveLines;
        $this->out['account.payment'] = $payments;
        $this->out['account.partial.reconcile'] = $reconciles;
        $this->out['purchase.order'] = $purchaseOrders;
        $this->out['purchase.order.line'] = $purchaseLines;
    }

    /**
     * One account.move.line in Odoo's shape.
     *
     * debit/credit/balance are COMPANY currency; amount_currency is the foreign amount when
     * the document is in another currency. Exactly one of debit/credit is non-zero.
     */
    /**
     * The unit a document line is written in.
     *
     * Odoo allows the line's unit to differ from the product's default, but only inside the
     * product's own unit category: a box of 24 pieces is a legal unit for a piece product and
     * illegal for one sold by weight. One line in eight of a piece product is written in a
     * bigger unit, which is what makes the conversion path real in the demo data rather than a
     * branch nothing reaches.
     *
     * @return array{0:int, 1:string}
     */
    private function lineUnit(int $productId): array
    {
        $unit = $this->ids['product_uom.'.$productId] ?? [1, 'Units'];

        if ($unit[0] !== 1 || $this->int(0, 100) >= 12) {
            return $unit;
        }

        return $this->int(0, 100) < 60 ? [2, 'Dozens'] : [3, 'Box of 24'];
    }

    /**
     * How many reference units one of this unit holds — `uom.uom.factor_inv`.
     *
     * A price in Odoo is per unit of the line's own unit, so a line written in dozens carries a
     * price twelve times the per-piece one. Scaling it here keeps the dataset arithmetically
     * honest: the quantity is a count of dozens, the money is the money, and a reader converting
     * the quantity to pieces gets a figure that still divides into the revenue sensibly.
     */
    private function unitScale(int $uomId): string
    {
        return match ($uomId) {
            2 => '12',
            3 => '24',
            default => '1',
        };
    }

    private function ledgerLine(
        int $id,
        int $moveId,
        string $moveName,
        string $moveType,
        string $moveState,
        int $companyId,
        int $accountId,
        string $accountType,
        string $internalGroup, // documentation only: the mapper derives this from the account, as real Odoo requires
        int $journalId,
        string $journalType,
        int|false $partnerId,
        CarbonImmutable $date,
        ?CarbonImmutable $maturity,
        string $label,
        BigDecimal $debit,
        BigDecimal $credit,
        BigDecimal|string|null $amountCurrency,
        string $currency,
        string $baseCurrency,
        int|false $productId,
        /**
         * Whatever this particular line carries beyond the ledger columns: the sale figures
         * of a product line (quantity, unit price, discount, subtotal) and the taxes that
         * applied to it, or, on a tax line, the tax it was posted for and the base it was
         * charged on. A receivable or payable line of the same move carries neither, which is
         * exactly how the mappers tell the three apart. Keys are merged over the defaults
         * below.
         *
         * @var array<string, string>
         */
        array $sale = [],
    ): array {
        $balance = $debit->minus($credit)->toScale(6, RoundingMode::HalfUp);
        $foreign = $currency !== $baseCurrency;

        /*
         * Odoo 19's own word for what this line is, which this dataset was not saying.
         *
         * Every line here carried `display_type => false`, which is what an Odoo before 17 sends
         * and which the mirror stores as null — and null means *the instance said nothing*, not
         * *an ordinary line*. So a quantity read off this dataset was refused as unclassified:
         * the whole demo dataset looked like a mirror written before the field was requested,
         * which is precisely the state the owner's real account was in.
         *
         * Decided from what the line already is rather than passed in by every caller: a line
         * with sale figures is a product line, the one naming a tax is the tax line, and the
         * receivable or payable leg is the payment term. `$sale` is merged over this, so a
         * caller that needs to say otherwise still can.
         */
        $displayType = match (true) {
            array_key_exists('quantity', $sale) => 'product',
            ($sale['tax_line_id'] ?? false) !== false => 'tax',
            in_array($accountType, ['asset_receivable', 'liability_payable'], true) => 'payment_term',
            default => false,
        };

        return [
            'id' => $id,
            'move_id' => [$moveId, $moveName],
            'move_name' => $moveName,
            'move_type' => $moveType,
            'parent_state' => $moveState,
            'company_id' => [$companyId, "Company {$companyId}"],
            'account_id' => [$accountId, $label],
            'account_type' => $accountType,
            'journal_id' => [$journalId, $journalType],
            'partner_id' => $partnerId === false ? false : [$partnerId, $this->partnerLabel($partnerId)],
            'product_id' => $productId === false ? false : [$productId, $this->productLabel($productId)],
            'date' => $date->toDateString(),
            'date_maturity' => $maturity?->toDateString() ?? false,
            'name' => $label,
            'debit' => (string) $debit->toScale(6, RoundingMode::HalfUp),
            'credit' => (string) $credit->toScale(6, RoundingMode::HalfUp),
            'balance' => (string) $balance,
            'amount_currency' => $foreign && $amountCurrency !== null ? (string) $amountCurrency : (string) $balance,
            'currency_id' => [$this->currencyId($foreign ? $currency : $baseCurrency), $foreign ? $currency : $baseCurrency],
            'company_currency_id' => [$this->currencyId($baseCurrency), $baseCurrency],
            'amount_residual' => '0',
            'amount_residual_currency' => '0',
            'full_reconcile_id' => false,
            'matching_number' => false,
            'reconciled' => false,
            'display_type' => $displayType,
            'is_downpayment' => false,
            'quantity' => '0',
            'price_unit' => '0',
            'discount' => '0',
            'price_subtotal' => '0',
            'price_total' => '0',
            // The tax half of a line. A product line names the taxes that applied to it; a
            // tax line is identified by `tax_line_id` and carries the base Odoo taxed. The
            // defaults say "no taxes, not a tax line", which is what every other line is.
            'tax_ids' => [],
            'tax_line_id' => false,
            'tax_group_id' => false,
            'tax_base_amount' => '0',
            ...$sale,
            'write_date' => $this->ts($date),
        ];
    }

    private function inventory(): void
    {
        $quants = [];
        $lots = [];
        $pickings = [];
        $moves = [];
        $quantId = 90000;
        $lotId = 95000;
        $pickId = 97000;
        $moveId = 98000;
        $productCount = $this->ids['product_count'];
        $now = CarbonImmutable::now();

        foreach ([1, 2] as $companyId) {
            $warehouseCodes = $companyId === 1 ? ['WH1', 'WH2'] : ['DXB', 'SHJ'];

            foreach ($warehouseCodes as $code) {
                $whId = $this->ids["wh.{$companyId}.{$code}"];
                $leaves = $this->ids["wh_leaves.{$whId}"];

                for ($i = 0; $i < 60; $i++) {
                    $pIndex = $this->int(0, $productCount - 1);
                    $productId = $this->ids['product.'.$pIndex];
                    $locationId = $this->pick($leaves);
                    $qty = $this->int(0, 1800);
                    $reserved = $qty > 0 ? $this->int(0, (int) min($qty, 120)) : 0;

                    // ~22% of quants carry a lot with an expiry, some already near expiry.
                    $lotRef = false;

                    if ($this->int(0, 100) < 22) {
                        $expiry = $now->addDays($this->int(-30, 400));
                        $lots[] = [
                            'id' => $lotId,
                            'name' => 'LOT-'.$this->int(100000, 999999),
                            'product_id' => [$productId, $this->productLabel($productId)],
                            'company_id' => [$companyId, "Company {$companyId}"],
                            'expiration_date' => $this->ts($expiry),
                            'removal_date' => $this->ts($expiry->subDays(15)),
                            'product_qty' => (string) $qty,
                            'write_date' => $this->ts($now->subDays($this->int(0, 90))),
                        ];
                        $lotRef = [$lotId, 'LOT'];
                        $lotId++;
                    }

                    $cost = $this->ids['product_cost.'.$productId];

                    $quants[] = [
                        'id' => $quantId++,
                        'product_id' => [$productId, $this->productLabel($productId)],
                        'location_id' => [$locationId, 'Stock'],
                        'warehouse_id' => [$whId, $code],
                        'company_id' => [$companyId, "Company {$companyId}"],
                        'lot_id' => $lotRef,
                        'quantity' => (string) $qty,
                        'reserved_quantity' => (string) $reserved,
                        'available_quantity' => (string) ($qty - $reserved),
                        'inventory_date' => $this->ts($now->subDays($this->int(0, 30))),
                        'value' => $cost !== null
                            ? $this->money(BigDecimal::of($cost)->multipliedBy((string) $qty)->multipliedBy($companyId === 1 ? '1' : '11.95'), 6)
                            : false,
                        'currency_id' => [$this->currencyId($this->companyCurrency($companyId)), $this->companyCurrency($companyId)],
                        'write_date' => $this->ts($now->subDays($this->int(0, 10))),
                    ];
                }

                // A deliberate trap: stock sitting in the customer location. It must NOT be
                // counted as the company's physical inventory.
                $quants[] = [
                    'id' => $quantId++,
                    'product_id' => [$this->ids['product.0'], 'Product'],
                    'location_id' => [$this->ids['loc.customer'], 'Partner Locations/Customers'],
                    'warehouse_id' => false,
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'lot_id' => false,
                    'quantity' => '9999',
                    'reserved_quantity' => '0',
                    'available_quantity' => '9999',
                    'inventory_date' => $this->ts($now),
                    'value' => false,
                    'currency_id' => false,
                    'write_date' => $this->ts($now),
                ];
            }

            // Deliveries and receipts, including returns.
            for ($i = 0; $i < 220; $i++) {
                $date = $now->subDays($this->int(0, 420));
                $type = $this->pick(['outgoing', 'outgoing', 'incoming', 'internal']);
                $state = $this->pick(['done', 'done', 'done', 'assigned', 'confirmed', 'cancel']);
                $isReturn = $type === 'incoming' && $this->int(0, 100) < 18;

                $pickings[] = [
                    'id' => $pickId,
                    'name' => sprintf('%s%02d/%05d', strtoupper(substr($type, 0, 3)), $companyId, $i + 1),
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'partner_id' => (static function (array $ids, int $companyId, int $pick): array {
                        $pid = $ids["customer.{$companyId}.{$pick}"];

                        return [$pid, $ids["partner_name.{$pid}"] ?? 'Partner'];
                    })($this->ids, $companyId, $this->int(0, 45)),
                    'picking_type_code' => $type,
                    'state' => $state,
                    'scheduled_date' => $this->ts($date),
                    'date_done' => $state === 'done' ? $this->ts($date->addHours($this->int(1, 48))) : false,
                    'origin' => $isReturn ? 'Return of S'.sprintf('%02d%05d', $companyId, $this->int(1, 500)) : false,
                    'sale_id' => false,
                    'purchase_id' => false,
                    'write_date' => $this->ts($date),
                ];

                $pIndex = $this->int(0, $productCount - 1);
                $moves[] = [
                    'id' => $moveId++,
                    'reference' => $pickings[count($pickings) - 1]['name'],
                    'product_id' => [$this->ids['product.'.$pIndex], 'Product'],
                    'company_id' => [$companyId, "Company {$companyId}"],
                    'state' => $state,
                    'date' => $this->ts($date),
                    'quantity' => (string) $this->int(1, 120),
                    'product_uom_qty' => (string) $this->int(1, 120),
                    // A quant and its moves are always in the product's own unit, which is how
                    // Odoo stores stock; no alternative unit here.
                    'product_uom' => $this->ids['product_uom.'.$this->ids['product.'.$pIndex]] ?? [1, 'Units'],
                    'location_id' => [$isReturn ? $this->ids['loc.customer'] : $this->pick($this->ids['wh_leaves.'.$this->ids["wh.{$companyId}.{$warehouseCodes[0]}"]]), 'From'],
                    'location_dest_id' => [$isReturn ? $this->pick($this->ids['wh_leaves.'.$this->ids["wh.{$companyId}.{$warehouseCodes[0]}"]]) : $this->ids['loc.customer'], 'To'],
                    'picking_id' => [$pickId, 'Picking'],
                    'origin' => $pickings[count($pickings) - 1]['origin'],
                    'partner_id' => $pickings[count($pickings) - 1]['partner_id'],
                    'origin_returned_move_id' => $isReturn ? [$moveId - 1, 'Original'] : false,
                    'write_date' => $this->ts($date),
                ];

                $pickId++;
            }
        }

        $this->out['stock.quant'] = $quants;
        $this->out['stock.lot'] = $lots;
        $this->out['stock.picking'] = $pickings;
        $this->out['stock.move'] = $moves;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    /**
     * What the bank recorded on each operating account: a line for every posting to it, on the day it
     * was posted, and a statement for every month that has ended.
     *
     * It agrees with the ledger but for four things, put there to be found: a fee the bank took and
     * nobody booked, two movements nobody matched, one matched in part, and one month for which nobody
     * entered a statement. The cash boxes have no statements, as is usual.
     *
     * Nothing here takes a number from the generator, or every figure drawn after it would change.
     */
    private function bankStatements(): void
    {
        $this->out['account.bank.statement'] = [];
        $this->out['account.bank.statement.line'] = [];
        $today = CarbonImmutable::now();
        $monthsAgo = static fn (int $back): string => $today->startOfMonth()->subMonths($back)->format('Y-m');

        foreach ([1, 2] as $companyId) {
            $postings = array_values(array_filter(
                $this->out['account.move.line'],
                fn (array $line): bool => $line['parent_state'] === 'posted' && $line['account_id'][0] === $this->ids["account.{$companyId}.1010"],
            ));
            usort($postings, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

            $balance = BigDecimal::zero();

            foreach (self::byMonth($postings) as $month => $ofTheMonth) {
                $moved = array_reduce($ofTheMonth, static fn (BigDecimal $sum, array $line): BigDecimal => $sum->plus($line['balance']), BigDecimal::zero());

                if ($companyId === 2 && $month === $monthsAgo(5)) {
                    // Nobody entered this month, and the bank went on counting.
                    $balance = $balance->plus($moved);

                    continue;
                }

                $statement = null;

                if ($month < $monthsAgo(0)) {
                    $computed = $balance->plus($moved);
                    $stated = $companyId === 1 && $month === $monthsAgo(4) ? $computed->minus('12.500') : $computed;
                    $statement = $this->bankStatement($companyId, $ofTheMonth, $balance, $stated, $computed);
                    $balance = $stated;
                }

                $lately = $companyId === 1 && $month === $monthsAgo(1);

                foreach ($ofTheMonth as $place => $line) {
                    $this->bankStatementLine($companyId, $line, $statement, match (true) {
                        $lately && $place < 2 => '1',
                        $lately && $place === 2 => '0.4',
                        default => '0',
                    });
                }
            }
        }
    }

    /** @param  non-empty-list<array<string, mixed>>  $lines  the ledger's, of one month and in order */
    private function bankStatement(int $companyId, array $lines, BigDecimal $opening, BigDecimal $stated, BigDecimal $computed): int
    {
        $id = 45000 + count($this->out['account.bank.statement']);
        $base = $this->companyCurrency($companyId);

        $this->out['account.bank.statement'][] = [
            'id' => $id,
            'journal_id' => [$this->ids["journal.{$companyId}.bank"], 'Bank'],
            'company_id' => [$companyId, "Company {$companyId}"],
            'date' => end($lines)['date'],
            'first_line_index' => self::bankOrder($lines[0]['date'], 46000 + count($this->out['account.bank.statement.line'])),
            'currency_id' => [$this->currencyId($base), $base],
            'balance_start' => (string) $opening,
            'balance_end_real' => (string) $stated,
            'balance_end' => (string) $computed,
            'write_date' => end($lines)['write_date'],
        ];

        return $id;
    }

    /**
     * @param  array<string, mixed>  $posting  the ledger line on the bank account
     * @param  string  $open  how much of it nobody has matched, from nought to one
     */
    private function bankStatementLine(int $companyId, array $posting, ?int $statement, string $open): void
    {
        $id = 46000 + count($this->out['account.bank.statement.line']);
        $base = $this->companyCurrency($companyId);

        $this->out['account.bank.statement.line'][] = [
            'id' => $id,
            'journal_id' => [$this->ids["journal.{$companyId}.bank"], 'Bank'],
            'company_id' => [$companyId, "Company {$companyId}"],
            'statement_id' => $statement === null ? false : [$statement, 'Statement'],
            'move_id' => $posting['move_id'],
            'date' => $posting['date'],
            'internal_index' => self::bankOrder($posting['date'], $id),
            'amount' => $posting['balance'],
            'currency_id' => [$this->currencyId($base), $base],
            'foreign_currency_id' => false,
            'amount_currency' => '0',
            'is_reconciled' => $open === '0',
            // What is open has the other sign, as it does in Odoo.
            'amount_residual' => (string) BigDecimal::of($posting['balance'])->multipliedBy($open)->negated()->toScale(6, RoundingMode::HalfUp),
            'write_date' => $posting['write_date'],
        ];
    }

    /** The key Odoo orders statement lines by: the day, the place within it, and the id. */
    private static function bankOrder(string $date, int $id): string
    {
        return str_replace('-', '', $date).'2147483646'.str_pad((string) $id, 10, '0', STR_PAD_LEFT);
    }

    /**
     * @param  list<array<string, mixed>>  $lines  in order
     * @return array<string, non-empty-list<array<string, mixed>>>
     */
    private static function byMonth(array $lines): array
    {
        $months = [];

        foreach ($lines as $line) {
            $months[substr($line['date'], 0, 7)][] = $line;
        }

        return $months;
    }

    /**
     * That a document has a file, for some of them: four supplier bills in five, every second credit
     * note and entry, and one customer invoice in three. Decided by the document's own number.
     */
    private function attachedFiles(): void
    {
        $files = [];
        $file = static function (string $model, int $record, string|false $field, string $when) use (&$files): void {
            $files[] = [
                'id' => 48000 + count($files),
                'res_model' => $model,
                'res_id' => $record,
                'res_field' => $field,
                'create_date' => $when,
                'write_date' => $when,
            ];
        };

        foreach ($this->out['account.move'] as $move) {
            $has = match ($move['move_type']) {
                'in_invoice' => $move['id'] % 5 !== 0,
                'out_invoice' => $move['id'] % 3 === 0,
                default => $move['id'] % 2 === 0,
            };

            if ($has) {
                $file('account.move', $move['id'], false, $move['write_date']);
            }

            // The print Odoo makes of an invoice it sent. It is no evidence for it, and is not copied.
            if ($move['move_type'] === 'out_invoice' && $move['id'] % 7 === 0) {
                $file('account.move', $move['id'], 'invoice_pdf_report_file', $move['write_date']);
            }
        }

        $this->out['ir.attachment'] = $files;
    }

    /** The display name Odoo would return in a many2one tuple for a partner. */
    private function partnerLabel(int $partnerId): string
    {
        return (string) ($this->ids["partner_name.{$partnerId}"] ?? 'Partner');
    }

    /**
     * What Odoo would put in the second half of a product's name_get pair, and on the line
     * description. A document whose every line reads "Demo order line" tells a reviewer
     * nothing about whether the screen can show a product at all.
     */
    private function productLabel(int $productId): string
    {
        return (string) ($this->ids["product_name.{$productId}"] ?? 'Product');
    }

    private function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }

    /** @param list<mixed> $items */
    private function pick(array $items): mixed
    {
        return $items[$this->int(0, count($items) - 1)];
    }

    private function ts(CarbonImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    private function money(string|BigDecimal $v, int $scale = 2): string
    {
        return (string) BigDecimal::of((string) $v)->toScale($scale, RoundingMode::HalfUp);
    }

    private function companyCurrency(int $companyId): string
    {
        return $companyId === 1 ? 'KWD' : 'AED';
    }

    private function currencyId(string $code): int
    {
        return match ($code) {
            'KWD' => 1, 'AED' => 2, 'USD' => 3, 'SAR' => 4, 'OMR' => 5, 'EUR' => 6,
            default => 1,
        };
    }

    private function decimals(string $code): int
    {
        return in_array($code, ['KWD', 'OMR', 'BHD'], true) ? 3 : 2;
    }
}
