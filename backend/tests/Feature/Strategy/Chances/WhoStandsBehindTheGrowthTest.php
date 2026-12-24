<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Chances\ChanceBook;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyOpportunitySign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

/**
 * Whose growth it is, and what a question says of it now.
 *
 * The shop sells four steady products and a fifth that grows. The last ninety days end on the 6th of July.
 */
final class WhoStandsBehindTheGrowthTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    private int $written = 0;

    public function test_growth_that_many_brought_is_told_as_theirs_also_where_somebody_else_stopped_buying(): void
    {
        $buys = $this->aSteadyShop();
        // One bought for 1000 and stopped. Eleven brought 1400: one of them 400 of it, which is 28.6%, the others 100 each.
        $buys('Client 12', '2026-03-10', '1000');
        array_map(static fn (int $day) => $buys('Client 1', '2026-06-0'.$day, '100'), range(1, 4));
        array_map(static fn (int $who) => $buys('Client '.$who, '2026-06-15', '100'), range(2, 11));

        $one = $this->looked();
        self::assertSame([StrategyOpportunitySign::FAINT, '33'], [$one['signs'][0]['strength']['value'], $this->demand($one)]);
        self::assertStringNotContainsString('one customer', $one['signs'][0]['title']);
        self::assertStringNotContainsString('عميل واحد', $one['signs'][0]['title_ar']);
        self::assertStringContainsString('Customers who bought more of it: 11. The largest of them brought 28.6% of what was added, and without that customer it would not have grown.', $one['signs'][0]['body']);
    }

    public function test_a_small_order_of_a_second_customer_makes_growth_nobody_elses_and_opens_nothing_that_was_turned_down(): void
    {
        $buys = $this->aSteadyShop();
        array_map(static fn (int $month) => $buys('Client 1', "2026-0{$month}-10", '200'), range(1, 6));
        array_map(static fn (int $day) => $buys('Client 1', '2026-06-0'.$day, '110'), range(1, 9));
        $one = $this->looked();
        self::assertSame([StrategyOpportunitySign::THIN, '17'], [$one['signs'][0]['strength']['value'], $this->demand($one)]);
        $this->act($one, 'POST', '/moves', ['to' => 'rejected', 'because' => 'It is one customer only.']);

        // 990 of the 1020 that were added are still theirs.
        $this->travelTo('2026-07-07 08:00:00');
        $buys('Client 2', '2026-07-06', '30');
        $one = $this->looked();
        self::assertSame(['rejected', 1], [$one['stage']['value'], $one['round']]);
        self::assertStringContainsString('97.1% of what was added came out of one customer', $one['signs'][0]['title']);
        self::assertStringContainsString('97.1%', $one['signs'][0]['title_ar']);

        // 430 of the 1420 are somebody else's: it is told as that of two, and is not much larger than it was.
        $this->travelTo('2026-07-08 08:00:00');
        $buys('Client 2', '2026-07-07', '400');
        $one = $this->looked();
        self::assertSame([StrategyOpportunitySign::FAINT, 'rejected', 1], [$one['signs'][0]['strength']['value'], $one['stage']['value'], $one['round']]);
    }

    public function test_what_a_question_says_now_counts_and_not_the_strongest_it_ever_said(): void
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $sees = fn (string $finder, string $strength): array => $this->unattended($this->ours, function () use ($finder, $strength): array {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $said = ['en' => $finder.' '.$strength, 'ar' => $finder.' '.$strength];
            [, $one] = app(ChanceBook::class)->record($who, new Sign($finder, 'product', 'company', 'grow', 'product:1', $said, $said, $said, size: '1000', strength: $strength), app(EntityClock::class)->today($this->ours));
            app(ChanceScore::class)->assess($one->refresh(), $who, app(EntityClock::class)->today($this->ours));

            return [$one->refresh()->inputs['demand']['value'], $one->signs()->whateverItNeeds()->count()];
        });

        self::assertSame(['67', 1], $sees('growing_product', StrategyOpportunitySign::FAIR));
        self::assertSame(['17', 2], $sees('growing_product', StrategyOpportunitySign::THIN));
        // Another question speaks for itself, and the strongest of what is said now counts.
        self::assertSame(['33', 3], $sees('growing_category', StrategyOpportunitySign::FAINT));
        self::assertSame(['67', 3], $sees('growing_product', StrategyOpportunitySign::FAIR), 'It went back to what it said before, and that is kept once.');
    }

    /** @return \Closure(string, string, string): void what buys of the product that grows: who, on which day, for how much */
    private function aSteadyShop(): \Closure
    {
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $its = $this->mirror('ours');
        $this->shop = $its;
        $products = array_map(static fn (int $n): int => $its->product('Product '.$n), range(1, 5));
        $who = [];
        $buys = function (string $name, string $on, string $sum, int $product = 0) use ($its, $products, &$who): void {
            $who[$name] ??= $its->partner($name);
            $its->order('B/'.++$this->written, $on, [['product' => $products[$product], 'subtotal' => $sum.'.000']], ['partner' => $who[$name]]);
        };

        foreach (range(1, 6) as $month) {
            foreach (range(1, 4) as $product) {
                $buys('Steady', "2026-0{$month}-10", '1000', $product);
            }
        }

        return $buys;
    }

    private object $shop;

    /** @return array<string, mixed> */
    private function looked(): array
    {
        $this->linesKnowTheirProducts();
        $this->shop->readEverything();
        $this->findChances();
        $rows = array_values(array_filter($this->callAs($this->insider, 'GET', $this->chancesAt('?stage=all'))->assertOk()->json('data'), static fn (array $row): bool => str_contains($row['title'], 'Product 1')));

        return $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$rows[0]['id']))->assertOk()->json('data');
    }

    private function demand(array $one): ?string
    {
        return array_column($one['score']['parts'], 'value', 'key')['demand'];
    }
}
