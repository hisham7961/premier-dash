<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Money\CurrencyConverter;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A plan with lines in another currency is worked out at the rates of the day it names, or not at all. */
class ProjectCurrenciesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->seedCompanies()[2];
        $this->rate('2026-10-25', '0.25');
        $this->rate('2026-11-25', '0.20');
    }

    #[Test]
    public function an_amount_is_converted_at_the_rate_of_the_stated_day(): void
    {
        // 100 EUR at a quarter of a euro to the dirham is 400; a month later, at a fifth, 500.
        $this->assertSame('400.00', $this->work('2026-10-25')->base()->outlay->decimal());
        $figures = $this->work('2026-11-25');
        $this->assertSame('500.00', $figures->base()->outlay->decimal());
        $this->assertSame('1000.00', $figures->base()->revenue->decimal());
        $this->assertSame([['EUR', 'AED', '2026-11-25', 0]], array_map(
            static fn (array $rate) => [$rate['from'], $rate['to'], $rate['on'], $rate['age_days']], $figures->rates,
        ));
    }

    #[Test]
    public function without_a_rate_of_the_day_the_figure_is_missing_and_what_is_in_the_plans_own_currency_stands(): void
    {
        $base = $this->work('2026-01-05')->base();

        $this->assertSame(Unavailable::MISSING_EXCHANGE_RATE, $base->outlay->reason);
        $this->assertSame(Unavailable::MISSING_EXCHANGE_RATE, $base->netCash->reason);
        $this->assertStringContainsString('2026-01-05', $base->outlay->explained()['en']);
        $this->assertSame('1000.00', $base->revenue->decimal());
    }

    #[Test]
    public function where_nobody_named_the_day_no_day_is_chosen(): void
    {
        $base = $this->work(null)->base();

        $this->assertSame(Unavailable::MISSING_EXCHANGE_RATE, $base->outlay->reason);
        $this->assertSame('no_rate_day', $base->outlay->meta['why']);
    }

    private function work(?string $ratesOn): ProjectFigures
    {
        return (new ProjectEngine(CurrencyConverter::make()))->work(ProjectPlan::of([
            'currency' => 'AED', 'starts_on' => '2027-01', 'months' => 2, 'rates_on' => $ratesOn,
            'lines' => [
                ['key' => 'press', 'kind' => 'outlay', 'basis' => 'quoted', 'currency' => 'EUR', 'amounts' => [0 => '100']],
                ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'currency' => 'AED', 'from' => 1, 'to' => 2, 'amount' => '500'],
            ],
        ]), $this->company->id);
    }

    private function rate(string $on, string $rate): void
    {
        DB::table('currency_rates')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'company_id' => $this->company->id,
            'currency_code' => 'EUR', 'base_currency_code' => 'AED', 'rate_date' => $on, 'rate' => $rate,
            'inverse_rate' => $rate === '0.25' ? '4' : '5', 'source' => 'test', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
