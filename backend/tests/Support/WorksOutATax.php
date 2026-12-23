<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\VatReturn;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Facades\DB;

/**
 * One entity with one set of books in dinars, in a country whose rules are invented here.
 *
 * Needs `SupersedesAnApprovedRule` and `BuildsASale` beside it.
 */
trait WorksOutATax
{
    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private Jurisdiction $place;

    private LegalEntity $entity;

    private Company $book;

    private int $connectionId;

    /** @var array<string, int> a product of each category, by its name */
    private array $goods = [];

    /** @var array<string, array{0: int, 1: int}> a tax declared to be of each kind */
    private array $declared = [];

    private function openTheBooks(string $country = 'AE'): void
    {
        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->connectionId = (int) $connection->id;
        $this->book = $company;
        $this->place = Jurisdiction::query()->firstOrCreate(['code' => $country], [
            'level' => 'country', 'country_code' => $country, 'name' => 'Fixture country', 'name_ar' => 'دولة اختبارية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Synthetic Taxed Entity', 'country_code' => $country,
            'jurisdiction_id' => $this->place->id, 'functional_currency' => (string) $company->currency_code,
        ]);
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $this->entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $connection->id,
            'link_state' => 'verified', 'verified_by' => $this->userWithEverything()->id, 'verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
    }

    /** A posted sale of something in a category, with the tax Odoo charged on it where it charged any. */
    private function sold(
        string $amount,
        string $on = '2026-02-10',
        string $currency = 'KWD',
        ?string $category = null,
        ?string $tax = null,
        string $type = 'out_invoice',
        ?int $customer = null,
    ): int {
        return $this->aSale(
            $this->connectionId, (int) $this->book->id, $type, $amount, $tax,
            sign: str_ends_with($type, 'refund') ? -1 : 1, date: $on, currency: $currency,
            on: ['product' => $this->of($category), 'customer' => $customer],
        );
    }

    /**
     * A posted supplier's document and the tax lines Odoo wrote on it, each under a tax the owner
     * declared to be of a kind, or under one nobody has sorted.
     *
     * @param  list<array{0: ?string, 1: string, 2?: int}>  $taxes  what the tax was declared as, its amount, and which part of it the line is
     */
    private function bought(string $amount, array $taxes, string $on = '2026-02-10', string $type = 'in_invoice'): int
    {
        $sign = str_ends_with($type, 'refund') ? -1 : 1;
        $odooId = $this->aSale($this->connectionId, (int) $this->book->id, $type, $amount, sign: $sign, date: $on);
        $invoiceId = (int) DB::table('invoices')->where('odoo_id', $odooId)->value('id');

        foreach ($taxes as $line) {
            [$declared, $tax, $part] = [...$line, null];
            [$taxId, $taxOdooId] = $this->taxDeclaredAs($declared);
            DB::table('invoice_taxes')->insert([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $this->anOdooId(), 'invoice_id' => $invoiceId,
                'move_odoo_id' => $odooId, 'company_id' => $this->book->id, 'tax_id' => $taxId, 'tax_odoo_id' => $taxOdooId,
                'tax_part_odoo_id' => $part, 'name' => 'Fixture tax', 'base_amount_company' => $amount, 'tax_amount_company' => $tax, 'tax_amount' => $tax,
                'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'move_type' => $type, 'move_state' => 'posted',
                'invoice_date' => $on, 'sign' => $sign, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $odooId;
    }

    /** @return array{0: int, 1: int} the tax that stands for a declaration, made once: its id and Odoo's */
    private function taxDeclaredAs(?string $category): array
    {
        return $this->declared[$category ?? ''] ??= (function () use ($category): array {
            $odooId = $this->anOdooId();
            $id = DB::table('taxes')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => $this->book->id,
                'name' => 'Fixture purchase tax '.($category ?? 'nobody sorted'), 'type_tax_use' => 'purchase', 'amount_type' => 'percent',
                'amount' => '5', 'classification' => 'rated', 'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($category !== null) {
                DB::table('tax_category_assignments')->insert([
                    'company_id' => $this->book->id, 'tax_id' => $id, 'category' => $category, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return [$id, $odooId];
        })();
    }

    /** The product that stands for a category, made once. */
    private function of(?string $category): int
    {
        return $this->goods[$category ?? ''] ??= $this->aProduct($this->connectionId, $category);
    }

    /**
     * An approved rate of value added tax, on everything or on one category of goods.
     *
     * @param  array<string, mixed>  $terms  the other fields of the outcome
     * @param  array<string, mixed>  $more  the named arguments of `approvedRule`
     */
    private function vatRate(string $rate, array $terms = [], string $key = 'vat.standard', ?string $category = null, array $more = []): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->place, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', ...$terms],
            ...['key' => $key, 'packCode' => 'FIX.vat', ...self::onlyFor($category), ...$more],
        );
    }

    /**
     * An approved relief from it.
     *
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $more
     */
    private function relief(array $outcome, string $key = 'vat.relief', ?string $category = null, array $more = []): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->place, RuleOutcome::EXEMPTION, ['scope' => 'Invented relief', ...$outcome],
            ...['key' => $key, 'packCode' => 'FIX.vat', ...self::onlyFor($category), ...$more],
        );
    }

    /** @return array<string, mixed> */
    private static function onlyFor(?string $category): array
    {
        return $category === null ? [] : [
            'expression' => ['compare' => ['input' => 'goods', 'op' => '=', 'value' => $category]],
            'inputs' => ['goods' => [
                'type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SALE, 'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ]],
        ];
    }

    /** How many units of a currency one unit of the base bought, as Odoo writes a rate. */
    private function exchange(string $currency, string $rate, string $on, string $base = 'KWD', ?int $companyId = null): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $this->anOdooId(), 'currency_code' => $currency,
            'company_id' => $companyId, 'base_currency_code' => $base, 'rate_date' => $on, 'rate' => $rate,
            'inverse_rate' => bcdiv('1', $rate, 12), 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function position(string $from = self::FROM, string $to = self::TO): array
    {
        return (new TaxPosition)->for($this->entity, $from, $to, new TaxDisclosure(recorded: true, modelled: true));
    }

    private function vatReturn(string $from = self::FROM, string $to = self::TO, bool $naming = false): TaxComputation
    {
        return app(VatReturn::class)->of($this->book, $this->entity, $from, $to, $naming);
    }
}
