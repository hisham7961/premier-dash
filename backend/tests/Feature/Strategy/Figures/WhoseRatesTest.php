<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Figures;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Money\Money;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Models\CurrencyRate;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** An amount is turned at the rates of the books of its own company. Two accounts keep two tables for one day. */
final class WhoseRatesTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();

        // A dollar costs a quarter of a dinar in one account and half a dinar in the other.
        foreach (['ours' => '4', 'riyadh' => '2'] as $book => $rate) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => (int) $this->books[$book]->odoo_connection_id, 'currency_code' => 'USD', 'base_currency_code' => 'KWD', 'company_id' => null,
                'rate_date' => '2027-06-01', 'rate' => $rate, 'inverse_rate' => (string) (1 / (int) $rate),
            ]);
        }
    }

    #[Test]
    public function the_rates_are_those_of_the_account_the_books_stand_in_and_of_two_accounts_none(): void
    {
        $this->assertSame((int) $this->books['ours']->id, WhoseRates::of((int) $this->ours->id));
        $this->assertNull(WhoseRates::of((int) $this->twoBooks->id));
        $this->assertNull(WhoseRates::of((int) LegalEntity::query()->max('id') + 1));
    }

    #[Test]
    public function a_plan_is_worked_out_at_its_own_rates_or_says_that_nobody_can_say_whose_they_are(): void
    {
        $plan = ProjectPlan::of([
            'currency' => 'KWD', 'starts_on' => '2027-07', 'months' => 1, 'rates_on' => '2027-06-10',
            'lines' => [['key' => 'press', 'name' => 'Press', 'kind' => 'outlay', 'basis' => 'quoted', 'currency' => 'USD', 'amounts' => ['100']]],
        ]);
        $outlay = static fn (?int $rates) => app(ProjectEngine::class)->work($plan, $rates)->base()->outlay;

        $this->assertSame('25.000', $outlay(WhoseRates::of((int) $this->ours->id))->decimal());

        $unknown = $outlay(WhoseRates::of((int) $this->twoBooks->id));
        $this->assertSame([Unavailable::MISSING_EXCHANGE_RATE, 'nobodys_rates'], [$unknown->reason, $unknown->meta['why']]);
        $this->assertStringContainsString('nobody can say whose exchange rates', $unknown->explained()['en']);
    }

    #[Test]
    public function a_price_in_dollars_is_worth_what_it_is_in_the_account_of_the_company_and_in_two_accounts_nothing_known(): void
    {
        $price = new StatedPrice(Money::of('100', 'USD'), '2027-06-10', null, null, null, 'unknown', 'unknown');
        $worth = static fn (LegalEntity $company): ?string => (new ComparablePrices)->onItsOwn($price, 'KWD', WhoseRates::of((int) $company->id))?->toResponseString();

        $this->assertSame(['25.000', null], [$worth($this->ours), $worth($this->twoBooks)]);
    }

    /** Whoever works out a plan in the center says whose rates it is worked out at. */
    #[Test]
    public function no_plan_of_the_center_is_worked_out_without_saying_whose_rates_turn_it(): void
    {
        $silent = [];
        $asked = 0;

        foreach (Finder::create()->files()->in(app_path('Domain/Strategy'))->name('*.php')->contains('ProjectEngine') as $file) {
            preg_match_all('/(?:engine|ProjectEngine::class\))->work\((?<given>.*)$/m', $file->getContents(), $calls);
            $asked += count($calls['given']);

            foreach ($calls['given'] as $given) {
                if (preg_match('/WhoseRates::of\(|whoseRates|companyOf\(|\'lines\' => \[$/', $given) !== 1) {
                    $silent[] = $file->getRelativePathname();
                }
            }
        }

        $this->assertGreaterThan(6, $asked);
        $this->assertSame([], $silent);
    }
}
