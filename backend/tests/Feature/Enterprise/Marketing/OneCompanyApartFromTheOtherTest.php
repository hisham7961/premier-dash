<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use App\Domain\Access\Permissions as P;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** What stays apart in the pages of marketing: companies, currencies and months; and that much of it is still quick. */
final class OneCompanyApartFromTheOtherTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    private const array VIEWS = ['overview', 'campaigns', 'budget', 'claims', 'creatives', 'funnel', 'customers', 'seasons', 'experiments'];

    /** Seconds a page may take that nobody asked for before, and what reading 300,000 orders plainly takes where nothing else runs. */
    private const float BUDGET = 2.0;

    private const float PLAINLY = 0.4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS, P::ENTERPRISE_IMPROVE]);
        $this->everythingIsReadSince('2025-02-10');
    }

    #[Test]
    public function marketing_of_one_company_never_shows_another(): void
    {
        $theirs = $this->theirs;

        foreach ([[$this->ours, 'Of the one', '10'], [$theirs, 'Of the other', '77777']] as [$company, $name, $spend]) {
            $at = $this->sources($company);
            $this->campaign($at['ads'], 'c-1', $name, '2026-05-01');
            $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-02', ['spend' => $spend, 'ad_key' => 'ad-1', 'creative_key' => 'cr-1', 'orders' => 1, 'value' => $spend]);
            $this->sold($at['store'], '2026-05-01', '2026-05-02', 1, $spend);
            $this->actingAs($this->owner)->postJson("/api/v1/enterprise/companies/{$company->id}/experiments", [
                'title' => $name, 'question' => $name.' asks?', 'expected' => 'More', 'changed' => 'A word', 'control' => 'none', 'measure' => 'bought', 'language' => 'en',
            ])->assertCreated();
        }

        foreach (self::VIEWS as $view) {
            $told = (string) json_encode($this->page($view));
            $this->assertStringNotContainsString('Of the other', $told, $view);
            $this->assertStringNotContainsString('77777', $told, $view);
        }

        $this->assertStringContainsString('Of the one', (string) json_encode($this->page('campaigns')));
        $asked = '/api/v1/enterprise/companies/'.$theirs->id;
        $this->actingAs($this->insider)->getJson($asked.'/experiments')->assertNotFound();
        $this->actingAs($this->insider)->getJson($asked.'/creative-themes')->assertNotFound();
        $of = DB::table('enterprise_experiments')->where('legal_entity_id', $theirs->id)->value('id');
        $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/experiments/{$of}")->assertNotFound();
    }

    #[Test]
    public function three_currencies_stand_each_for_itself(): void
    {
        $at = $this->sources($this->ours);
        $at['adsThree'] = $this->giveSource($this->accountOf($this->ours, 'invented_search'), $this->ours, 'ad_account', 'act-3');

        foreach ([['ads', 'KWD', '10'], ['adsTwo', 'SAR', '200'], ['adsThree', 'USD', '30']] as [$name, $currency, $spend]) {
            DB::table('connect_sources')->where('id', $at[$name]->id)->update(['currency' => $currency]);
            $this->advertised($at[$name]->refresh(), 'c-1', '2026-05-01', '2026-05-01', ['spend' => $spend]);
        }

        $told = $this->page('overview')['blocks'];
        $rows = array_column($told['accounts']['rows'], 'cells');

        $this->assertEqualsCanonicalizing(['10.000 KWD', '200.00 SAR', '30.00 USD'], array_map(static fn (array $row): string => $row['ad_spend']['value'].' '.$row['ad_spend']['currency'], $rows));
        $this->assertSame('none: missing_exchange_rate', self::tiles($told['spent'])['ad_spend'], 'nothing is added across currencies without a rate');
    }

    /** Half past nine in the evening of the last of May in London is June in Kuwait. */
    #[Test]
    public function a_month_ends_by_the_clock_of_the_business(): void
    {
        $at = $this->sources($this->ours);
        $order = static fn (string $key, string $moment): array => ['key' => $key, 'number' => $key, 'seen_at' => $moment, 'placed_at' => $moment, 'state' => 'completed', 'payment_state' => 'paid', 'currency' => 'KWD', 'goods' => '10', 'total' => '10'];
        $this->takeIn($at['store'], 'orders', [$order('may', '2026-05-31T20:30:00Z'), $order('june', '2026-05-31T21:30:00Z')]);
        $this->advertised($at['ads'], 'c-1', '2026-05-31', '2026-06-01');
        $sold = fn (string $from, string $to): ?string => self::tiles($this->page('funnel', ['start' => $from, 'end' => $to])['blocks']['orders'])['store_order_count'];

        $this->assertSame(['1', '1'], [$sold('2026-05-01', '2026-05-31'), $sold('2026-06-01', '2026-06-01')]);
    }

    #[Test]
    public function three_hundred_thousand_orders_and_a_year_of_advertising_are_answered_in_time(): void
    {
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'One', '2025-06-01');
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-01', ['orders' => 2, 'value' => '30', 'ad_key' => 'ad-1', 'creative_key' => 'cr-1']);
        $this->sold($at['store'], '2026-05-01', '2026-05-01', 1, '10');
        $many = static function (string $table, string $key, string $day, int $rows, array $own): void {
            $made = ['id', 'key', 'on_day', ...array_keys($own)];
            $same = implode(', ', array_diff(Schema::getColumnListing($table), $made));
            $other = $own === [] ? '' : ', '.implode(', ', array_keys($own));
            $values = $own === [] ? '' : ', '.implode(', ', $own);
            DB::statement("insert into {$table} (key, on_day, {$same}{$other}) select {$key}, {$day}, {$same}{$values} from {$table}, generate_series(1, {$rows}) n");
        };
        DB::statement('set local session_replication_role = replica');
        // They stand in the order they came in, as those of a shop do.
        $many('fabric_orders', "'m' || n", "date '2026-06-01' - 400 + (n - 1) / 750", 300000, ['customer' => "'e' || md5((n % 60000)::text) || md5((n % 60000)::text)", 'number' => "'m' || n"]);
        $many('fabric_ad_days', "'m' || n", "date '2026-06-01' - 400 + (n - 1) / 150", 60000, ['campaign_key' => "'c-' || n % 60"]);
        DB::statement('set local session_replication_role = origin');
        DB::statement('analyze fabric_orders');
        DB::statement('analyze fabric_ad_days');
        $slow = [];

        foreach (self::VIEWS as $view) {
            [$took, $most] = [INF, self::BUDGET];

            // What else the machine does just then is not the page's: the best of three, and on a machine so busy that reading all orders plainly takes longer than that, so much longer.
            for ($again = 0; $again < 3 && $took > $most; $again++) {
                $begun = hrtime(true);
                DB::selectOne('select sum(total), count(distinct customer) from fabric_orders');
                $most = self::BUDGET * max(1, (hrtime(true) - $begun) / 1e9 / self::PLAINLY);
                $this->app->forgetScopedInstances();
                Cache::flush();
                $begun = hrtime(true);
                $this->page($view, [], $this->owner);
                $took = min($took, (hrtime(true) - $begun) / 1e9);
            }

            if ($took > $most) {
                $slow[$view] = round($took, 1);
            }
        }

        $this->assertSame([], $slow);
    }
}
