<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Events\EventType;
use App\Models\ConnectSource;
use App\Providers\Enterprise\Life\RightToRenew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario E: the right to a shop ends on 20 May 2026, and the monitor of a service cannot be reached from then on. On 24
 * May somebody gives the shop a new right, and the monitor answers again. In dinars, worked out by hand:
 *
 *   sold until then                     100 + 50 = 150 in 2 orders, and this stays, told as old
 *   the shop meanwhile                  corrects the second to 40, and sells a third for 70
 *   once there is a new right           100 + 40 + 70 = 210 in 3 orders, however often it is read again
 *
 *   the service was watched             from 15 to 19 May: 5 x 24 = 120 hours, up in all of them
 *   of May by 24 May, 13:00 in Kuwait   23 x 24 + 13 = 565 hours, so 120 / 565 = 21.238938 in a hundred are known
 *   down                                nothing: nobody told anything, and that is no outage
 */
final class ETest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    /** Two that say when they last heard something, and two that say what is connected and how far it is to be trusted. */
    private const array PAGES = ['commerce.selling', 'technology.services', 'data.trust', 'integrations.connected'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-20 09:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_REPROCESS, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_VIEW_TRUST, P::SALES_VIEW]);
    }

    #[Test]
    public function a_right_that_ends_is_one_event_and_one_task_and_a_silence_is_no_outage(): void
    {
        $this->sells('1', '100', '2026-05-12');
        $this->sells('2', '50', '2026-05-19');
        $this->watched('2026-05-15', '2026-05-19');
        $shop = $this->connects($this->insider, $this->ours, 'invented_shop')['store-1'];
        $watch = $this->connects($this->insider, $this->ours, 'invented_watch')['house'];
        $this->anHourGoesBy();
        $well = $this->pages();
        self::assertSame(['150.000 KWD', '2'], $this->sold($well));
        self::assertSame(['healthy', 'healthy'], [$this->health($shop)['state']['code'], $this->health($watch)['state']['code']]);
        self::assertSame([[], []], [$this->events(), $this->tasks()]);

        $this->ended[self::rightTo($this->ours, 'invented_shop')] = 'token_revoked';
        $this->down['invented_watch'] = 503;
        $this->anHourGoesBy();
        $this->travelTo('2026-05-24 09:00:00');
        $this->sells('2', '40', '2026-05-19');
        $this->sells('3', '70', '2026-05-21');
        $this->anHourGoesBy();
        $this->artisan('premier:connect-rights')->assertSuccessful();

        // What was read stays, and nobody could take it for what holds today.
        $silent = $this->pages();
        self::assertSame(['~150.000 KWD', '~2'], $this->sold($silent));
        self::assertSame(['stale', 'stale'], [$silent['commerce.selling']['state'], $silent['data.trust']['state']]);
        self::assertSame(['stale' => ['orders', 'service_checks']], $this->howFar($silent));
        self::assertSame(['failing', 'state_needs_authority', 'renew_the_right'], $this->codes($shop));
        self::assertSame(['failing', 'their_fault', 'wait'], $this->codes($watch), 'and a provider that cannot be reached asks nobody for a right');
        self::assertSame([['name' => 'Invented invented_shop', 'why' => 'The right has ended', 'next' => 'Give the right to read again.']], self::rowsOf($silent['integrations.connected'], 'to_do'));

        // One event and one task for it, though it was asked again every hour. Nothing says that the service was down.
        self::assertSame([EventType::AUTHORITY_ENDED => 1, 'source.stale' => 2], $this->events());
        self::assertSame([[RightToRenew::KIND, 'open']], $this->tasks());
        $service = self::tilesOf($silent['technology.services'], 'at_a_glance');
        self::assertSame(['uptime' => '100.000000', 'watched' => '21.238938', 'down' => '0', 'open' => '0'], array_intersect_key($service, ['uptime' => 1, 'watched' => 1, 'down' => 1, 'open' => 1]));
        self::assertSame(['Partly watched'], array_column(self::rowsOf($silent['technology.services'], 'services'), 'service'));

        // Somebody gives a new right, and what came meanwhile is read without being asked for.
        $new = self::rightTo($this->ours, 'invented_shop', 'second');
        $this->held[$new] = $this->held[self::rightTo($this->ours, 'invented_shop')];
        $lock = $this->says($this->insider, $this->ours, 'GET', "accounts/{$shop->connect_account_id}")->json('data.lock_version');
        $this->says($this->insider, $this->ours, 'POST', "accounts/{$shop->connect_account_id}/right", ['secrets' => ['token' => $new], 'lock_version' => $lock])->assertOk();
        $this->down = [];
        $this->watched('2026-05-23', '2026-05-23');
        $this->anHourGoesBy(2);
        $again = $this->pages();
        self::assertSame(['210.000 KWD', '3'], $this->sold($again));
        self::assertSame([], $this->howFar($again));
        self::assertSame(['healthy', 'healthy'], [$this->health($shop)['state']['code'], $this->health($watch)['state']['code']]);
        self::assertSame([[RightToRenew::KIND, 'done']], $this->tasks());
        self::assertSame(['said' => ['Nothing needs you now.']], ['said' => array_map(static fn (array $one): string => $one['said']['text'], $again['integrations.connected']['blocks']['to_do']['sentences'])]);

        // Whoever may, has it asked for once more and gone over once more. It is as it was.
        foreach (['runs' => ['mode' => 'reconcile'], 'replay' => []] as $way => $how) {
            $this->says($this->insider, $this->ours, 'POST', "sources/{$shop->id}/streams/orders/{$way}", $how + ['from' => '2026-05-01', 'to' => '2026-05-24'])->assertSuccessful();
        }

        $this->anHourGoesBy();
        self::assertSame(['210.000 KWD', '3'], $this->sold($this->pages()));
        self::assertSame(1, $this->events()[EventType::AUTHORITY_ENDED]);
        self::assertSame(['GET'], array_values(array_unique(array_map(static fn (Request $one): string => $one->method(), $this->sent))));
    }

    /** @return array<string, array<string, mixed>> */
    private function pages(): array
    {
        return array_combine(self::PAGES, array_map(fn (string $one): array => $this->sees($this->insider, $one, ['companies' => (string) $this->ours->id, 'start' => '2026-05-01', 'end' => '2026-05-24', 'currency' => 'KWD']), self::PAGES));
    }

    /** @param  array<string, array<string, mixed>>  $pages  @return list<?string> */
    private function sold(array $pages): array
    {
        $told = self::tilesOf($pages['commerce.selling'], 'at_a_glance');

        return [$told['store_sales'], $told['store_order_count']];
    }

    /**
     * What the two pages about facts do not call complete.
     *
     * @param  array<string, array<string, mixed>>  $pages
     * @return array<string, list<string>>
     */
    private function howFar(array $pages): array
    {
        $said = [];

        foreach (['commerce.selling' => 'orders', 'technology.services' => 'service_checks'] as $page => $dataset) {
            $state = array_column($pages[$page]['coverage'], 'state', 'dataset')[$dataset];
            $state === 'complete' || $said[$state][] = $dataset;
        }

        return $said;
    }

    /** @return array<string, mixed> */
    private function health(ConnectSource $source): array
    {
        return $this->says($this->insider, $this->ours, 'GET', "accounts/{$source->connect_account_id}/health")->assertOk()->json('data');
    }

    /** @return list<?string> */
    private function codes(ConnectSource $source): array
    {
        $health = $this->health($source);

        return [$health['state']['code'], $health['why']['code'] ?? null, $health['next']['code'] ?? null];
    }

    /** @return array<string, int> what happened to the sources, by its kind */
    private function events(): array
    {
        return DB::table('fabric_events')->where('legal_entity_id', $this->ours->id)->where('type', 'like', 'source.%')->selectRaw('type, count(*) as n')->groupBy('type')->orderBy('type')->pluck('n', 'type')->all();
    }

    /** @return list<array{string, string}> */
    private function tasks(): array
    {
        return DB::table('tasks')->where('legal_entity_id', $this->ours->id)->orderBy('id')->get(['kind', 'state'])->map(static fn (object $one): array => [$one->kind, $one->state])->all();
    }

    private function sells(string $number, string $total, string $day): void
    {
        $this->at($this->ours, 'invented_shop', 'store-1', ['orders' => [['key' => $number, 'number' => $number, 'placed_at' => $day.'T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => false, 'changed_at' => now()->toIso8601ZuluString(),
            'order_lines' => [['key' => 'l1', 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Invented article', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]]]]]);
    }

    private function watched(string $from, string $until): void
    {
        $days = [];

        for ($day = $from; $day <= $until; $day = date('Y-m-d', strtotime($day.' +1 day'))) {
            $days[] = ['key' => 'api/'.$day, 'on_day' => $day, 'service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => 86_400, 'down_seconds' => 0, 'changed_at' => $day.'T21:00:00Z'];
        }

        $this->at($this->ours, 'invented_watch', 'house', ['service_checks' => $days]);
    }
}
