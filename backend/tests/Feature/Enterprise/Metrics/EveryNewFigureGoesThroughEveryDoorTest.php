<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\Definitions\AnalyticsQueryTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Figures\CompanyFigures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/**
 * A figure of a connected source has no door of its own. It is asked for at each door the older figures have, and says the
 * same there.
 */
final class EveryNewFigureGoesThroughEveryDoorTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    private const MAY = [['start' => '2026-05-01', 'end' => '2026-05-31', 'range' => 'custom'], '2026-05-01', '2026-05-31'];

    /** @var array<string, array{value: ?string, state: string, reason: ?string}> what the engine itself says */
    private array $expected = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise(array_values(array_diff(P::all(), [P::ENTERPRISE_VIEW, P::STRATEGY_VIEW, P::REPORTS_VIEW_COMBINED])));
        $this->everythingIsReadSince('2026-01-01');
        $this->somethingOfEach();

        foreach (array_chunk($this->ids(), 12) as $some) {
            foreach ($this->told($some, $this->ours)->totals as $id => $figure) {
                $this->expected[$id] = self::short($figure);
            }
        }

        $this->app->forgetScopedInstances();
        $this->actingAs($this->insider);
    }

    /** That a door says the same proves nothing where all of them say nothing. */
    #[Test]
    public function there_is_something_to_say_of_every_one(): void
    {
        $this->assertSame([], array_keys(array_filter($this->expected, static fn (array $one): bool => $one['value'] === null)));
        $this->assertGreaterThan(90, count($this->expected));
    }

    #[Test]
    public function the_explorer(): void
    {
        $found = $named = [];

        foreach (array_chunk($this->ids(), 12) as $some) {
            $answer = $this->postJson('/api/v1/analytics/query', ['metrics' => $some, 'companies' => [$this->books['ours']->id], 'currency' => 'KWD'] + self::MAY[0])->assertOk();
            $found += $answer->json('meta.totals') ?? $answer->json('data.totals');
        }

        foreach ($this->getJson('/api/v1/analytics/metrics')->assertOk()->json('data') as $one) {
            $named[] = $one['id'];
        }

        $this->assertSaysTheSame($found);
        $this->assertSame([], array_values(array_diff($this->ids(), $named)));
    }

    #[Test]
    public function the_dashboards(): void
    {
        $widgets = [];

        foreach ($this->ids() as $id) {
            $widgets[] = ['id' => $id, 'kind' => WidgetKind::KPI, 'metrics' => [$id]];
        }

        foreach (array_chunk($widgets, 20) as $some) {
            $id = $this->postJson('/api/v1/dashboards', ['name' => 'Invented '.$some[0]['id'], 'widgets' => $some])->assertCreated()->json('data.id');

            foreach ($this->postJson("/api/v1/dashboards/{$id}/render", ['companies' => [$this->books['ours']->id], 'currency' => 'KWD'] + self::MAY[0])->assertOk()->json('data.widgets') as $one) {
                $found[$one['id']] = $one['totals'][$one['id']] ?? $one;
            }
        }

        $this->assertSaysTheSame($found ?? []);
    }

    #[Test]
    public function the_reports_a_person_puts_together(): void
    {
        foreach (array_chunk($this->ids(), 12) as $some) {
            $id = $this->postJson('/api/v1/legal/custom-reports', ['name' => 'Invented '.$some[0], 'figures' => $some, 'grouping' => ['business'], 'format' => 'csv'] + self::MAY[0])->assertCreated()->json('data.id');
            $answer = $this->getJson("/api/v1/legal/custom-reports/{$id}/run?companies[]={$this->books['ours']->id}&currency=KWD")->assertOk();
            $this->assertCount(1, $answer->json('data.rows'));

            foreach (array_column($answer->json('data.columns'), 'key') as $at => $column) {
                $found[$column] = (string) $answer->json("data.rows.0.{$at}");
            }
        }

        // A row holds what is written in the file: the digits, and beside them that they are an estimate.
        $this->assertEquals(array_map(static fn (array $one): string => $one['value'].($one['state'] === 'estimated' ? ' (estimate)' : ''), $this->expected), array_intersect_key($found ?? [], $this->expected));
    }

    /** Goals, plans, guardians and papers ask here, a person's and those of work nobody waits for. */
    #[Test]
    public function the_goals_the_alerts_and_the_papers_of_a_company(): void
    {
        $days = DateRange::of('2026-05-01', '2026-05-31', 'custom');
        $read = function () use ($days): array {
            foreach ($this->ids() as $id) {
                $found[$id] = self::short(app(CompanyFigures::class)->metric($this->ours, $id, $days)->metric);
            }

            return $found ?? [];
        };

        $this->assertEquals($this->expected, app(LegalEntityContext::class)->runOverThese($this->insider, [(int) $this->ours->id], $read));
        auth()->forgetGuards();
        $this->app->forgetScopedInstances();
        $this->assertEquals($this->expected, app(LegalEntityContext::class)->runOnly((int) $this->ours->id, $read));
    }

    /** What stands as it was last told has no years to look back on, as with the stock of the books. */
    #[Test]
    public function the_months_of_a_goal_and_the_outlook(): void
    {
        $over = array_values(array_filter($this->ids(), static fn (string $id): bool => ! FactSource::isSnapshot(MetricRegistry::get($id)->source)));
        $line = app(LegalEntityContext::class)->runOverThese($this->insider, [(int) $this->ours->id], fn (): array => app(CompanyFigures::class)->series($this->ours, 'store_sales', 'month', DateRange::of('2026-04-01', '2026-05-31', 'custom')));
        $this->assertSame(['0.000', $this->expected['store_sales']['value']], [self::short($line[0]->metric)['value'], self::short($line[1]->metric)['value']]);
        $wrong = [];

        foreach ($over as $number => $id) {
            // There are more figures by now than one person may ask for in a minute, and that is not what is tried here.
            $number % 50 === 0 && Cache::flush();
            $answer = $this->postJson('/api/v1/analytics/forecast', ['metric' => $id, 'grain' => 'month', 'companies' => [$this->books['ours']->id], 'currency' => 'KWD', 'range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-05-31']);
            $answer->status() === 200 && is_array($answer->json('data.history')) || $wrong[$id] = $answer->status().' '.$answer->json('message');
        }

        $this->assertSame([], $wrong);
    }

    /** What can be added up over a month can be planned for one, and is held against what the sources tell. */
    #[Test]
    public function the_budgets(): void
    {
        $may = array_values(array_intersect($this->ids(), BudgetMeasure::readableBy($this->insider)));
        $this->assertContains('ad_spend', $may);
        $this->assertNotContains('stock_with_others_value', $may);

        foreach ($may as $id) {
            $this->postJson('/api/v1/budgets', ['company_id' => $this->books['ours']->id, 'measure' => $id, 'scope' => BudgetScope::COMPANY, 'member_key' => (string) $this->books['ours']->id, 'period_type' => 'month', 'period_start' => '2026-05-01', 'amount' => '100', 'currency_code' => 'KWD'])->assertCreated();
        }

        foreach ($this->getJson('/api/v1/budgets?range=custom&start=2026-05-01&end=2026-05-31&per_page=100&companies[]='.$this->books['ours']->id)->assertOk()->json('data') as $one) {
            $found[$one['subject']['measure']] = $one['periods'][0]['actual'];
        }

        $this->assertEqualsCanonicalizing($may, array_keys($found ?? []));
        $this->assertEquals(array_intersect_key(array_map(static fn (array $one): string => (string) $one['value'], $this->expected), $found), array_map(static fn (array $one): string => (string) $one['value'], $found));
    }

    /** What a shop paid for its goods asks for more than one right, and a budget for it is no way around the second. */
    #[Test]
    public function a_budget_is_no_way_around_a_right(): void
    {
        $seller = $this->userWith(array_values(array_diff(P::all(), [P::FINANCE_VIEW_PROFIT])), [$this->books['ours']->id]);
        $this->assertTrue(BudgetMeasure::isReadableBy($seller, 'store_sales'));
        $this->assertFalse(BudgetMeasure::isReadableBy($seller, 'store_cost_of_goods'));
    }

    #[Test]
    public function the_tools_of_the_assistant(): void
    {
        $context = new ToolContext($this->insider, app(CompanyContext::class)->resolve($this->insider, [$this->books['ours']->id]), 'en');
        $this->assertSame([], array_values(array_diff($this->ids(), array_column(app(MetricCatalogueTool::class)->run([], $context)->data['metrics'], 'id'))));

        foreach (array_chunk($this->ids(), 4) as $some) {
            $told = json_encode(app(AnalyticsQueryTool::class)->run(['metrics' => $some, 'start' => '2026-05-01', 'end' => '2026-05-31', 'range' => 'custom'], $context)->data, JSON_THROW_ON_ERROR);

            foreach ($some as $id) {
                $this->assertStringContainsString('"'.$id.'"', $told);
                $this->expected[$id]['value'] === null || $this->assertStringContainsString((string) $this->expected[$id]['value'], $told, $id);
            }
        }
    }

    /** Two or more of every kind, so that no figure of them is nothing. */
    private function somethingOfEach(): void
    {
        $at = $this->sources($this->ours);
        $noon = '2026-05-10T09:00:00Z';
        $kwd = ['currency' => 'KWD'];
        $line = ['order_lines' => [['key' => 'l', 'sku' => self::SAME_ARTICLE, 'name' => 'Invented balm', 'quantity' => '2', 'total' => '40', 'tax' => '2', 'cost' => '9']]];
        $order = static fn (string $key, array $as = []): array => $as + $kwd + ['key' => $key, 'number' => $key, 'placed_at' => $noon, 'state' => 'completed', 'payment_state' => 'paid', 'goods' => '45', 'reduction' => '5', 'shipping' => '1.5', 'tax' => '2', 'total' => '41.5', 'customer' => 'e'.hash('sha256', $key), 'is_first_order' => true, 'children' => $line];
        $this->takeIn($at['store'], 'orders', [$order('1'), $order('2'), $order('3', ['payment_state' => 'unpaid']), $order('4', ['state' => 'cancelled'])]);
        $this->takeIn($at['store'], 'returns', [$kwd + ['key' => 'r', 'order_key' => '1', 'kind' => 'return', 'stage' => 'refunded', 'amount' => '20', 'made_at' => $noon]]);

        $charge = static fn (string $key, array $as = []): array => $as + $kwd + ['key' => $key, 'state' => 'captured', 'amount' => '41.5', 'captured' => '41.5', 'fee' => '1', 'net' => '40.5', 'made_at' => $noon, 'payout_key' => 'po'];
        $this->takeIn($at['gateway'], 'charges', [$charge('c1', ['order_number' => '1']), $charge('c2', ['order_number' => '2', 'payout_key' => null]), $charge('c3', ['state' => 'failed', 'captured' => null, 'payout_key' => null])]);
        $this->takeIn($at['gateway'], 'refunds', [$kwd + ['key' => 'b', 'charge_key' => 'c1', 'amount' => '20', 'state' => 'done', 'made_at' => $noon]]);
        $this->takeIn($at['gateway'], 'disputes', [$kwd + ['key' => 'd', 'charge_key' => 'c1', 'amount' => '10', 'state' => 'lost', 'fee' => '1', 'recovered' => '2', 'opened_at' => $noon]]);
        $payout = static fn (string $key, string $state, array $as = []): array => $as + $kwd + ['key' => $key, 'state' => $state, 'made_on' => '2026-05-14', 'amount' => '40.5', 'gross' => '41.5', 'fees' => '1'];
        $this->takeIn($at['gateway'], 'payouts', [$payout('po', 'paid', ['children' => ['payout_items' => [$kwd + ['key' => 'i', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'c1', 'amount' => '41.5']]]]), $payout('p2', 'on_the_way', $ofAnother = ['children' => ['payout_items' => [$kwd + ['key' => 'i', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'of-april', 'amount' => '41.5']]]]), $payout('p3', 'held', $ofAnother)]);
        $move = static fn (string $key, string $amount, string $kind): array => $kwd + ['key' => $key, 'state' => 'booked', 'booked_on' => '2026-05-15', 'amount' => $amount, 'kind' => $kind];
        $this->takeIn($at['bank'], 'movements', [$move('m1', '40.5', 'payout'), $move('m2', '-3', 'fee')]);

        $this->takeIn($at['ads'], 'ad_days', [$kwd + ['key' => 'a', 'on_day' => '2026-05-10', 'campaign_key' => 'c', 'spend' => '10', 'shown' => 1000, 'clicks' => 50, 'reached' => 800, 'children' => ['ad_claims' => [$kwd + ['key' => 'x', 'action' => 'purchase', 'window' => '7d', 'number' => '2', 'value' => '83']]]]]);
        $parcel = static fn (string $key, string $state, array $as = []): array => $as + $kwd + ['key' => $key, 'direction' => 'out', 'state' => $state, 'made_at' => $noon, 'picked_at' => $noon, 'tries' => 1, 'price' => '1.5', 'cod_currency' => 'KWD', 'cod_amount' => '12'];
        $home = ['delivered_at' => '2026-05-12T09:00:00Z', 'cod_collected_at' => '2026-05-12T09:00:00Z'];
        $this->takeIn($at['carrier'], 'parcels', [$parcel('p1', 'delivered', $home + ['order_number' => '1', 'cod_payout_key' => 'h']), $parcel('p2', 'delivered', $home + ['order_number' => '2']), $parcel('p3', 'returned'), $parcel('p4', 'lost'), $parcel('p5', 'delivered', ['order_number' => '1', 'direction' => 'back', 'cod_amount' => null])]);
        $this->takeIn($at['carrier'], 'stock', [$kwd + ['key' => 's', 'on_day' => '2026-06-14', 'place_key' => 'w', 'sku' => self::SAME_ARTICLE, 'on_hand' => '9', 'free' => '7', 'damaged' => '1', 'unit_value' => '4.5']]);

        $this->tied($this->ours, '2026-05-01', '2026-06-14');

        $this->takeIn($at['project'], 'service_checks', [['key' => 'q', 'on_day' => '2026-05-02', 'service_key' => 'api', 'watched_seconds' => 1000, 'up_seconds' => 990, 'calls' => 500, 'errors' => 5]]);
        $this->takeIn($at['project'], 'cost_lines', [$kwd + ['key' => 'k', 'on_day' => '2026-05-02', 'service' => 'host', 'category' => 'compute', 'amount' => '9', 'kind' => 'usage']]);
        $this->takeIn($at['project'], 'usage_days', [['key' => 'u', 'on_day' => '2026-05-02', 'measure' => 'calls', 'value' => '5']]);
        $plan = static fn (string $key, string $state, array $as = []): array => $as + $kwd + ['key' => $key, 'state' => $state, 'started_at' => '2025-06-15T00:00:00Z', 'price' => '10', 'every' => 'month', 'every_count' => 1];
        $this->takeIn($at['project'], 'subscriptions', [$plan('1', 'active'), $plan('2', 'trial'), $plan('3', 'overdue'), $plan('4', 'ending')]);
    }

    /** @param  array<string, array<string, mixed>>  $found */
    private function assertSaysTheSame(array $found): void
    {
        $this->assertEquals($this->expected, array_map(static fn (array $one): array => ['value' => $one['value'] ?? null, 'state' => $one['state'] ?? '', 'reason' => $one['reason'] ?? null], array_intersect_key($found, $this->expected)));
    }

    /** @return array{value: ?string, state: string, reason: ?string} */
    private static function short(Metric $figure): array
    {
        $told = json_decode(json_encode($figure, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return ['value' => $told['value'] ?? null, 'state' => $told['state'], 'reason' => $told['reason'] ?? null];
    }

    /** @return list<string> */
    private function ids(): array
    {
        return array_values(array_map(static fn (MetricDefinition $one): string => $one->id, array_filter(MetricRegistry::all(), static fn (MetricDefinition $one): bool => FactSource::isTold($one->source))));
    }
}
