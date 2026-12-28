<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Covered;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\ConnectAccount;
use App\Models\StrategyFinding;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** One cause is one matter, whoever sees it: it grows, it is over, it comes back, and each reader gets what is theirs. */
final class OneMatterSeenByManyTest extends TestCase
{
    use MoneyOnItsWay;
    use RefreshDatabase;
    use WatchedByGuardians;

    private const FOUR = ['marketing', 'commerce', 'treasury', 'supply'];

    public function test_the_same_fall_seen_by_four_guardians_is_one_incident_and_each_reader_gets_what_is_theirs(): void
    {
        $this->watchFrom();
        $this->sellsWithLess('2026-05-18');
        $treasurer = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]));
        $buyer = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY], [$this->books['ours']->id]));
        $this->only(self::FOUR);
        $this->look();

        $all = $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'margin_erodes')->get());
        self::assertCount(1, $all);
        $one = $all->first();
        $guardians = array_keys($one->parts);
        sort($guardians);
        self::assertSame(['commerce', 'marketing', 'supply', 'treasury'], $guardians);
        self::assertStringStartsWith('Of a sale ', $one->titled['en'], 'Whoever sells tells the whole of it.');
        self::assertSame(4, $this->unattended($this->ours, static fn (): int => StrategyFinding::query()->where('incident_id', $one->id)->count()));
        self::assertSame(1, DB::table('notifications')->where('user_id', $this->insider->id)->count(), 'One matter is one notice.');

        // Whoever holds every figure reads the parts of the others beside it, and what closes it.
        $told = $this->read($this->insider, '/incidents/'.$one->id);
        self::assertCount(3, $told['also_seen_by']);
        self::assertSame(0, $told['parts_withheld']);
        self::assertStringContainsString('none of the guardians', $told['closes']['text']);
        self::assertSame(['season'], array_column($told['diagnosis']['clues'], 'key'));

        // Who holds the figures of the fees reads what fees took and the fall, and not what advertising and goods took.
        $told = $this->read($treasurer, '/incidents/'.$one->id);
        self::assertSame(['treasury'], array_column($told['also_seen_by'], 'guardian'));
        self::assertSame(2, $told['parts_withheld']);

        // Without the figures of the sale nothing of it is told but that there is something.
        $this->callAs($buyer, 'GET', $this->guardAt('/incidents/'.$one->id))->assertNotFound();
        $now = $this->read($buyer, '');
        self::assertSame([], $now['in_part']);
        self::assertSame(2, $now['withheld'], 'And the dearer fee, which is reckoned from orders as well.');
        self::assertStringNotContainsString('Of a sale', (string) json_encode($now));
    }

    public function test_it_grows_and_shrinks_by_the_parts_is_over_with_the_last_and_comes_back_with_its_history(): void
    {
        $this->watchFrom();
        $this->sellsWithLess('2026-05-18');
        $this->only(['commerce', 'marketing']);
        $this->look();
        $one = $this->incident('margin_erodes');
        self::assertCount(2, $one->parts);

        // Advertising goes back to what it was: its guardian is out of it, and the matter is not over.
        $this->travelTo(CarbonImmutable::parse('2026-07-13 07:00', 'Asia/Kuwait'));
        $this->sellsWithLess('2026-05-18', '2026-07-12', from: '2026-06-15', spend: '1');
        $this->sellsWithLess('2026-06-15', '2026-07-12', from: '2026-06-15', spend: '1', cost: '7.000');
        $this->look();
        $one = $this->incident('margin_erodes');
        self::assertSame(['commerce'], array_keys($one->parts));
        self::assertContains($one->state, StrategyIncident::LIVE);
        self::assertContains('part_over', $this->steps($one));

        // It costs again what it did: over by itself. And dear again: the same matter, opened again, with what it was before.
        $this->travelTo(CarbonImmutable::parse('2026-08-10 07:00', 'Asia/Kuwait'));
        $this->sellsWithLess('2026-07-13', '2026-08-09', from: '2026-07-13', spend: '1', cost: '6.900');
        $this->look();
        self::assertSame(StrategyIncident::SETTLED, $this->incident('margin_erodes')->state);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 07:00', 'Asia/Kuwait'));
        $this->sellsWithLess('2026-08-10', '2026-09-06', from: '2026-08-10', spend: '1', cost: '9.500');
        $this->look();
        $again = $this->incident('margin_erodes');
        self::assertSame([$one->id, 1, 'open'], [$again->id, $again->reopened_times, $again->state]);
        self::assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyIncident::query()->where('cause', 'margin_erodes')->count()));
        self::assertContains('reopened', $this->steps($again));
    }

    public function test_what_somebody_said_is_not_worth_it_is_not_back_tomorrow_and_teaches_this_company_alone(): void
    {
        $this->watchFrom();
        $this->sellsWithLess('2026-05-18');
        $this->only(['commerce']);
        $this->look();
        $one = $this->incident('margin_erodes');
        $this->callAs($this->insider, 'POST', $this->guardAt("/incidents/{$one->id}/close"), ['verdict' => 'not_worth_it', 'note' => 'We sell the old stock off.'])->assertOk()->assertJsonPath('data.verdict', 'not_worth_it');
        $notices = DB::table('notifications')->count();

        foreach ([1, 2, 9] as $days) {
            $this->travelTo(CarbonImmutable::parse('2026-06-15 07:00', 'Asia/Kuwait')->addDays($days));
            // The days go on as they were.
            $this->sellsWithLess('2026-05-18', now('Asia/Kuwait')->subDay()->toDateString(), from: '2026-06-15');
            $this->look();
            self::assertSame(StrategyIncident::CLOSED, $this->incident('margin_erodes')->state, "after {$days} days");
        }

        self::assertSame($notices, DB::table('notifications')->count());
        $learned = $this->read($this->owner, '/guardians/commerce')['learned'];
        self::assertSame([1, 1, 0], [$learned['judged'], $learned['not_worth_it'], $learned['false_alarms']]);
        $this->turnOn('commerce', $this->theirs);
        self::assertSame(0, $this->callAs($this->owner, 'GET', $this->guardAt('/guardians/commerce', $this->theirs))->assertOk()->json('data.learned.judged'));
    }

    public function test_a_source_that_stopped_is_told_once_and_nothing_that_rests_on_it_is_said(): void
    {
        $this->watchFrom();
        Http::fake();
        $this->everyDay('2026-04-20', '2026-06-10', fn (string $day) => $this->sells($day, 2));
        $this->takeIn($this->of['project'], 'service_checks', [['key' => 'k-1', 'on_day' => '2026-06-10', 'service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 80_000, 'up_seconds' => 80_000]]);
        $this->takeIn($this->of['project'], 'incidents', [['key' => 'down', 'service_key' => 'api', 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-06-10T01:00:00Z', 'seen_at' => '2026-06-10T03:50:00Z']]);
        // The right to read ended four days ago, at the stores and at the services.
        foreach (['store', 'project'] as $name) {
            ConnectAccount::query()->withoutLegalEntityScope()->whereKey($this->of[$name]->connect_account_id)->update(['state' => ConnectAccount::NEEDS_AUTHORITY]);
        }
        $halted = static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, Covered::HALTED, CarbonImmutable::parse('2025-01-01'), CarbonImmutable::parse('2026-06-10 23:59:59', 'Asia/Kuwait'), wholeAt: CarbonImmutable::parse('2026-06-10 23:59:59', 'Asia/Kuwait'));
        $this->reads(['store' => $halted, 'storeTwo' => $halted, 'project' => $halted]);
        $this->only(['sources', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence', 'enterprise']);
        $this->look();

        // One account is one matter, and no store that sells nothing and no service that is down is made of a silence.
        self::assertSame(['source_stands_still', 'source_stands_still'], $this->open());
        self::assertSame('held', $this->checks('commerce')['store_sales_fell']);
        self::assertSame('held', $this->checks('commerce')['less_is_left_of_a_sale']);
        self::assertContains($this->checks('technology')['service_is_down'], ['unavailable', 'held']);
        self::assertSame('held', $this->checks('technology')['paid_and_idle']);
        $told = $this->read($this->insider, '/guardians/commerce')['latest'];
        self::assertStringContainsString('orders', collect($told['checks'])->firstWhere('question', 'store_sales_fell')['why']['text']);

        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertCount(2, $this->open(), 'The next day it is the same matter.');
        Http::assertNothingSent();
    }

    public function test_cash_that_stays_at_the_door_and_a_lot_that_expires_are_told_each_to_whoever_may_read_it(): void
    {
        $this->watchFrom();
        $parcel = static fn (string $key, string $amount, string $day, array $as = []): array => ['key' => $key, 'direction' => 'out', 'order_number' => 'N-'.$key, 'state' => 'delivered', 'made_at' => $day.'T06:00:00Z', 'delivered_at' => $day.'T08:00:00Z', 'cod_collected_at' => $day.'T08:00:00Z', 'seen_at' => '2026-06-14T08:00:00Z', 'cod_amount' => $amount, 'cod_currency' => 'KWD', 'currency' => 'KWD', ...$as];

        // This carrier hands over after two days. What it took on 20 May it still has.
        foreach (range(1, 12) as $at) {
            [$day, $later] = [CarbonImmutable::parse('2026-04-25')->addDays($at)->toDateString(), CarbonImmutable::parse('2026-04-27')->addDays($at)->toDateString()];
            $this->takeIn($this->of['carrier'], 'parcels', [$parcel('d'.$at, (string) (10 + $at), $day, ['cod_payout_key' => 'cod-'.$at])]);
            $this->paidOut($this->of['carrier'], 'cod-'.$at, (string) (10 + $at), $later, [['cod', 'd'.$at, (string) (10 + $at), '1']], ['reference' => 'COD-'.$at, 'gross' => (string) (10 + $at), 'fees' => '0', 'expected_on' => $later]);
            $this->moved($this->of['bank'], 'm-'.$at, (string) (10 + $at), $later, 'COD-'.$at);
        }

        $this->takeIn($this->of['carrier'], 'parcels', [$parcel('p1', '40', '2026-05-20'), $parcel('p2', '25', '2026-05-20')]);
        $this->reconciled($this->ours, '2026-04-20', '2026-06-14');
        $this->everyDay('2026-04-15', '2026-06-13', fn (string $day) => $this->sells($day, 1, line: ['product_key' => 'SKU-1']));
        $this->takeIn($this->of['table'], 'stock', [['key' => '2026-06-14/OLD', 'on_day' => '2026-06-14', 'place_key' => 'main', 'place_name' => 'Invented store', 'place_kind' => 'own', 'sku' => 'SKU-1', 'product_key' => 'SKU-1', 'lot' => 'OLD', 'expires_on' => '2026-06-25', 'on_hand' => 397, 'free' => 397, 'unit_value' => '2.000', 'currency' => 'KWD']]);
        LookForWhatIsOne::dispatchSync((int) $this->ours->id);
        $this->only(['treasury', 'supply']);
        $this->look();
        self::assertEqualsCanonicalizing(['cod_overdue', 'lot_expires'], $this->open(), json_encode($this->checks('supply')));
        self::assertStringContainsString('65.000', json_encode($this->incident('cod_overdue')->only(['titled', 'told'])));

        $may = fn (string ...$rights): User => $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, ...$rights], [$this->books['ours']->id]));
        [$treasurer, $keeper] = [$may(P::ENTERPRISE_VIEW_TREASURY), $may(P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW)];
        [$cash, $lot] = [$this->guardAt('/incidents/'.$this->incident('cod_overdue')->id), $this->guardAt('/incidents/'.$this->incident('lot_expires')->id)];
        $this->callAs($keeper, 'GET', $lot)->assertOk();
        $this->callAs($keeper, 'GET', $cash)->assertNotFound();
        $this->callAs($treasurer, 'GET', $cash)->assertOk();
        $this->callAs($treasurer, 'GET', $lot)->assertNotFound();
    }

    /**
     * Two orders a day at one price. Since a day each costs more, the payment company keeps more and more is spent.
     */
    private function sellsWithLess(string $since, string $until = '2026-06-14', string $from = '2026-04-20', string $spend = '3', string $cost = '5.500'): void
    {
        $this->everyDay($from, $until, function (string $day) use ($since, $spend, $cost): void {
            $isDear = $day >= $since;
            $this->sells($day, 2, cost: $isDear ? $cost : '4.000');
            $this->keeps($day, 2, $isDear ? '1.800' : '0.200');
            $this->spends($day, $day, $isDear ? $spend : '1');
        });
        $this->tied($this->ours, $from, $until);
    }

    /** @return list<string> */
    private function steps(StrategyIncident $one): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyIncidentStep::query()->where('incident_id', $one->id)->orderBy('id')->pluck('step')->all());
    }

    /** @return array<string, mixed> */
    private function read(User $by, string $path): array
    {
        return $this->callAs($by, 'GET', $this->guardAt($path))->assertOk()->json('data');
    }
}
