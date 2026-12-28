<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Models\BudgetVersion;
use App\Models\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\MirroredBooks;
use Tests\Support\PlansOfTheWorld;
use Tests\TestCase;

/** Of a currency of which thousands make one, an amount is worth in a plan what it is worth on every other page. */
final class APlanInAWeakCurrencyTest extends TestCase
{
    use PlansOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans(more: [P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::ENTERPRISE_VIEW_TREASURY]);
    }

    /** 50 of ours a month, and of the other company 10,000,000 at 4,265 or 1,000,000,000 at 291,000 to one. */
    #[Test]
    #[TestWith(['IQD', '4265', '120000000', '2394.666'])]
    #[TestWith(['LBP', '291000', '12000000000', '3486.426'])]
    public function the_plan_of_a_group_is_what_its_amounts_convert_to(string $in, string $rate, string $year, string $together): void
    {
        $this->isAt($in, $rate);
        $this->planned(['total' => '600']);
        $this->planned(['total' => $year, 'currency' => $in], $this->ownBooks);
        $told = $this->sees('treasury.plan', [$this->ours, $this->ownBooks], ['currency' => 'KWD']);

        $this->assertSame($together, self::bare($told['blocks']['group']['rows'][0]['cells']['planned']));
    }

    /** Spent are 10,000,000 at a rate that stood still since the plan was made: no part of the difference is its. */
    #[Test]
    public function a_rate_that_stood_still_makes_no_difference_and_is_read_in_few_digits(): void
    {
        $this->isAt('IQD', '4265');
        $this->advertised($this->of['ads'], 'c-1', '2026-05-10', '2026-05-10', ['spend' => '10000000', 'currency' => 'IQD']);
        $plan = $this->planned(['total' => '12000']);
        $told = $this->sees('treasury.plan');

        $this->assertArrayNotHasKey('rate', $told['blocks']['parts']['rows'][0]['cells']);
        $kept = BudgetVersion::query()->withoutGlobalScopes()->findOrFail($plan->id)->rates['IQD'];
        $this->assertStringStartsWith('0.00023446658', $kept);
        $this->assertSame('0.000234467', $this->actingAs($this->insider)->getJson($this->at((string) $plan->id))->assertOk()->json('data.rates.IQD'));
    }

    private function isAt(string $currency, string $rate): void
    {
        Currency::query()->firstOrCreate(['code' => $currency], ['name' => $currency, 'symbol' => $currency, 'decimal_places' => $currency === 'IQD' ? 3 : 2]);
        $books = new MirroredBooks($this->books['ours'], 70000);
        $books->rate($currency, '2026-04-30', $rate);
        $books->rate($currency, '2026-06-09', $rate);
    }
}
