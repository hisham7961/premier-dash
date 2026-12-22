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
