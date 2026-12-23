<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * An exchange rate in Odoo belongs to the company that entered it.
 *
 * One entity, a company that keeps its books in dinars and one that keeps them in dirhams, and no
 * rate that belongs to nobody. A figure that forgets whose documents it is adding up finds no rate at
 * all and reports as missing what both companies have entered; one that asks the wrong company
 * converts at a price that was never theirs.
 */
final class OwnExchangeRatesTest extends TestCase
{
    use RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    /** @var list<int> */
    private array $companies;

    private LegalEntity $entity;

    private MirroredBooks $dinars;

    private MirroredBooks $dirhams;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->companies = [(int) $first->id, (int) $second->id];

        $this->dinars = (new MirroredBooks($first))->readEverything();
        $this->dirhams = (new MirroredBooks($second, 50_000))->readEverything();

        // 320 dollars are 100 dinars to the first. To the second 100 dollars are 400 dirhams, and those
        // are 32 dinars, where the first company's own price of a dollar would make them 31.250.
        $this->dinars->rate('USD', '2026-02-01', '3.2');
        $this->dirhams->rate('USD', '2026-02-01', '0.25');
        $this->dirhams->rate('KWD', '2026-02-01', '0.08');

        $this->entity = $this->entityOf($first, $second);
    }

    #[Test]
    public function sales_in_another_currency_are_converted_at_the_rates_of_the_company_that_sold(): void
    {
        $this->sold();

        $sales = (new RateDecision)->over($this->companies, self::FROM, self::TO, [], 'KWD')['sales'];

        self::assertSame('122.000', $sales->money()?->toResponseString(), (string) $sales->detail);
    }

    #[Test]
    public function tax_on_record_is_converted_at_the_rates_of_the_company_that_charged_it(): void
    {
        $this->sold();

        $position = app(TaxPosition::class)->for($this->entity, self::FROM, self::TO, new TaxDisclosure(recorded: true, modelled: true))['figures'];

        // 5.000 less the 0.500 given back, and 20 dirhams that are 1.600 dinars.
        self::assertSame('6.100', $position['tax_collected']->money()?->toResponseString(), (string) $position['tax_collected']->detail);
        self::assertSame('122.000', $position['taxable_base']->money()?->toResponseString(), (string) $position['taxable_base']->detail);
    }

    #[Test]
    public function turnover_is_converted_at_the_rates_of_the_company_that_made_it(): void
    {
        $this->sold();

        foreach ([DerivedFigure::TURNOVER, DerivedFigure::TAXABLE_TURNOVER] as $figure) {
            $answer = app(DerivedFigures::class)->for($this->entity, $figure, 'quarter', CarbonImmutable::parse(self::TO));
            self::assertSame('122.000', $answer['metric']->money()?->toResponseString(), $figure.' '.$answer['metric']->detail);

            $series = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => app(DerivedFigures::class)->seriesFor($this->entity, $figure, CarbonImmutable::parse(self::FROM), CarbonImmutable::parse(self::TO)));
            self::assertNull($series['unavailable_reason'], $figure);
            self::assertSame(['2026-02' => '122.000000'], array_filter($series['buckets'], static fn (string $value): bool => ! BigDecimal::of($value)->isZero()), $figure);
        }
    }

    #[Test]
    public function what_was_payable_abroad_is_converted_at_the_rates_of_the_company_that_owes_it(): void
    {
        $this->dirhams->bill('BILL/1', '2026-02-10', ['untaxed' => '400.00', 'partner' => $this->dirhams->partner('Fixture supplier abroad', ['country_code' => 'GB'])]);

        $answer = app(OtherTaxPosition::class)->for($this->entity, self::FROM, self::TO, new TaxDisclosure(recorded: true, modelled: true));
        $base = $answer['taxes'][TaxType::WITHHOLDING]['base'];

        self::assertSame('32.000', $base->money()?->toResponseString(), (string) $base->detail);
    }

    /** A rate that is not there is still not made up, and the company beside it does not lend its own. */
    #[Test]
    public function a_rate_only_the_other_company_has_does_not_stand_in_for_one_that_is_missing(): void
    {
        $this->sold();
        DB::table('currency_rates')->where('company_id', $this->companies[1])->where('currency_code', 'USD')->delete();

        $sales = (new RateDecision)->over($this->companies, self::FROM, self::TO, [], 'KWD')['sales'];

        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $sales->reason);
    }

    /** Dollars at both companies: 320 and a credit note of 32 at the first, 100 at the second. */
    private function sold(): void
    {
        $this->dinars->invoice('INV/1', '2026-02-10', ['untaxed' => '320.00', 'tax' => '16.00', 'currency_code' => 'USD', 'rate' => '0.3125']);
        $this->dinars->creditNote('RINV/1', '2026-02-12', ['untaxed' => '32.00', 'tax' => '1.60', 'currency_code' => 'USD', 'rate' => '0.3125']);
        $this->dirhams->invoice('INV/1', '2026-02-10', ['untaxed' => '100.00', 'tax' => '5.00', 'currency_code' => 'USD', 'rate' => '4']);
    }

    private function entityOf(Company ...$companies): LegalEntity
    {
        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Fixture Trading', 'country_code' => 'KW', 'jurisdiction_id' => $jurisdiction->id, 'functional_currency' => 'KWD',
        ]);

        foreach ($companies as $company) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
            ]);
            NothingSoldBefore::of((int) $entity->id);
        }

        return $entity;
    }
}
