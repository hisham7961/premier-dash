<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** A question that is tried with nothing changed comes to what was: every lever stands on the basis its model reckons with. */
final class ATrialWithNothingChangedTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SellsAndCosts;
    use ThingsOfTheWorld {
        ThingsOfTheWorld::look as findThings;
    }

    private const DAYS = ['start' => '2026-05-04', 'end' => '2026-05-31', 'currency' => 'KWD'];

    private const BEGINS = '2026-06-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShops();
        $this->everythingIsReadSince('2026-01-01');
    }

    /** Ten at 100 that cost 40. Two came back and were paid back, a third waits for its money: 800 are kept, and 320 went for eight pieces. */
    #[Test]
    public function an_article_sold_as_before_leaves_what_it_left_where_some_came_back(): void
    {
        for ($n = 1; $n <= 10; $n++) {
            $this->sold((string) $n, '100', [], [['cost' => '40', 'total' => '100', ...($n <= 3 ? ['returned_quantity' => 1] : [])]]);
        }

        $back = static fn (int $n): array => ['key' => "r{$n}", 'order_key' => (string) $n, 'kind' => 'return', 'stage' => 'refunded', 'currency' => 'KWD', 'amount' => '100', 'is_restocked' => true, 'made_at' => '2026-05-12T09:00:00Z', 'closed_at' => '2026-05-12T09:00:00Z',
            'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'sku' => 'SKU-1', 'quantity' => 1, 'amount' => '100', 'condition' => 'sellable']]]];
        $this->takeIn($this->of['store'], 'returns', [$back(1), $back(2), ['stage' => 'received', 'is_restocked' => false, 'closed_at' => null] + $back(3)]);

        self::assertSame(['100', '20', '40'], $this->levers('commerce', 'price', 'returns', 'piece_cost'));
        $its = $this->tried('commerce');
        $was = $this->tiles($this->opens('commerce.selling', self::DAYS, $this->owner));
        self::assertSame(['800.000', '480.000'], [$its['net'], $its['left']]);
        self::assertSame([$its['net'], $its['left']], [ltrim((string) $was['store_sales_kept'], '~'), ltrim((string) $was['left'], '~')]);
    }

    /** Ten of 115 with 15 of tax in it are 1,000. The goods cost 60 of a hundred, and advertising 250. */
    #[Test]
    public function a_budget_that_stays_sells_and_leaves_as_before_where_the_prices_bear_a_tax(): void
    {
        $this->tenWithTax();

        self::assertSame(['4'], $this->levers('group', 'return'));
        self::assertSame(['150.000', '1000.000'], array_values(array_intersect_key($this->tried('marketing_budget'), ['after_ads' => 1, 'sales' => 1])));
        self::assertSame('150.000', ltrim((string) self::short($this->block($this->opens('marketing.overview', self::DAYS, $this->owner), 'left')['to']['value']), '~'));
        self::assertSame('1000.000', $this->tried('group')['sales']);
    }

    private function tenWithTax(): void
    {
        for ($n = 1; $n <= 10; $n++) {
            $this->sold((string) $n, '115', ['tax' => '15'], [['cost' => '60', 'total' => '115', 'tax' => '15']]);
        }

        $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on']]);
        $this->takeIn($this->of['ads'], 'ad_days', [['key' => 'd1', 'on_day' => '2026-05-10', 'campaign_key' => 'c1', 'spend' => '250', 'currency' => 'KWD', 'is_final' => true]]);
    }

    /** @return array<string, string> what each question of the model comes to in the middle, without the sign of a guess */
    private function tried(string $model): array
    {
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $data = $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/enterprise/views/what-if/models/{$model}/run?companies={$this->ours->id}", [...self::DAYS, 'starts_on' => self::BEGINS])->assertOk()->json('data');

        return array_map(static fn (array $one): string => ltrim((string) self::short($one['values']['middle']), '~'), array_column(array_column($data['blocks'], null, 'key')['cases']['questions'], null, 'key'));
    }

    /** @return list<?string> */
    private function levers(string $model, string ...$keys): array
    {
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $told = $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/enterprise/views/what-if/models/{$model}?".http_build_query(['companies' => $this->ours->id, ...self::DAYS]))->assertOk()->json('data');
        $now = $model === 'group' ? $told['parts'][0]['values'] : array_column($told['levers'], 'now', 'key');

        return array_map(static fn (string $one): ?string => $now[$one]['value'] ?? null, $keys);
    }
}
