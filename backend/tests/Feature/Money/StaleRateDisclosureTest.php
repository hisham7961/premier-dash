<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Support\Metric;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\CurrencyRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * A converted figure says how old the rate behind it is — AUD/money-rates.
 *
 * `CurrencyConverter` carries a rate forward for up to `premier.fx_rate_tolerance_days` (31),
 * which is the right rule and is how Odoo resolves a rate too. It was documented at
 * `docs/KPI_DEFINITIONS.md:22` and in `config/premier.php`, and in no channel an owner reads:
 * the published figure for the rate's own day and the figure for the thirty-first day after it
 * were identical in value, state and payload. An owner reconciling the second against Odoo's
 * rate table found no rate on the date the explanation named and nothing to account for the
 * difference.
 *
 * The figure itself does not move, and these tests assert that before they assert anything
 * else: the fix is disclosure, not arithmetic.
 */
final class StaleRateDisclosureTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first;   // books in KWD

        // The ledger is company-scoped, so a reader has to be resolved before it answers at all.
        $user = $this->userWithEverything([$first->id]);
        $this->actingAs($user);
        app(CompanyContext::class)->resolve($user, [$first->id]);
    }

    #[Test]
    public function a_figure_converted_at_a_stale_rate_carries_the_rates_age(): void
    {
        $published = CarbonImmutable::parse('2026-06-01');

        // One rate, published once. The line is posted on the last day of the window.
        $this->rate('SAR', 'KWD', '8.0000', $published);
        $this->line('800', 'SAR', $published->addDays(31));

        $metric = $this->sum();

        self::assertSame('ok', $metric->state);
        self::assertSame('100.000', $metric->money()->toResponseString());
        self::assertSame(31, $metric->meta['oldest_rate_age_days']);
        self::assertSame(31, $metric->jsonSerialize()['meta']['oldest_rate_age_days']);
    }

    #[Test]
    public function the_same_figure_on_the_rates_own_day_says_nought(): void
    {
        $published = CarbonImmutable::parse('2026-06-01');

        $this->rate('SAR', 'KWD', '8.0000', $published);
        $this->line('800', 'SAR', $published);

        $metric = $this->sum();

        // Same value, same state — and now distinguishable from the figure above, which is the
        // whole point: 100.000 at a rate published today and 100.000 at a rate published four
        // weeks ago are different claims about the same number.
        self::assertSame('100.000', $metric->money()->toResponseString());
        self::assertSame(0, $metric->meta['oldest_rate_age_days']);
    }

    #[Test]
    public function the_oldest_rate_is_the_one_reported_when_several_were_used(): void
    {
        $this->rate('SAR', 'KWD', '8.0000', CarbonImmutable::parse('2026-06-20'));
        $this->rate('AED', 'KWD', '12.0000', CarbonImmutable::parse('2026-06-01'));

        $this->line('800', 'SAR', CarbonImmutable::parse('2026-06-20'));
        $this->line('1200', 'AED', CarbonImmutable::parse('2026-06-20'));

        // 100 + 100 = 200 dinars, out of one same-day rate and one nineteen days old. A figure
        // is only as fresh as the stalest rate inside it.
        $metric = $this->sum();

        self::assertSame('200.000', $metric->money()->toResponseString());
        self::assertSame(19, $metric->meta['oldest_rate_age_days']);
    }

    #[Test]
    public function a_figure_that_needed_no_rate_claims_no_rate_age(): void
    {
        $this->line('500', 'KWD', CarbonImmutable::parse('2026-06-20'));

        $metric = $this->sum();

        self::assertSame('500.000', $metric->money()->toResponseString());

        // Absent rather than nought. Nought would say "converted at today's rate" about a figure
        // that was never converted at all, which is the kind of assertion-on-no-evidence this
        // engine refuses everywhere else.
        self::assertArrayNotHasKey('oldest_rate_age_days', $metric->meta);
    }

    private function sum(): Metric
    {
        return app(MoneyAggregator::class)->sum(
            AccountingEntryLine::query()->where('company_id', $this->company->id),
            'debit',
            'currency_code',
            'date',
            'KWD',
        );
    }

    private function line(string $debit, string $currency, CarbonImmutable $date): void
    {
        static $sequence = 9100;
        $sequence++;

        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence,
            'company_id' => $this->company->id,
            'name' => 'JE-'.$sequence,
            'date' => $date->toDateString(),
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => $currency,
        ]);

        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $sequence * 100,
            'company_id' => $this->company->id,
            'move_odoo_id' => $sequence,
            'accounting_entry_id' => $entry->id,
            'move_name' => $entry->name,
            'move_type' => 'entry',
            'move_state' => 'posted',
            'account_code' => 'BANK',
            'account_type' => 'asset_cash',
            'internal_group' => 'asset',
            'journal_type' => 'bank',
            'date' => $date->toDateString(),
            'name' => 'line',
            'debit' => $debit,
            'credit' => '0',
            'balance' => Ledger::balance($debit, '0'),
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'amount_residual' => '0',
            'reconciled' => false,
        ]);
    }

    private function rate(string $currency, string $base, string $rate, CarbonImmutable $date): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'company_id' => null,
            'base_currency_code' => $base,
            'rate_date' => $date->toDateString(),
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }
}
