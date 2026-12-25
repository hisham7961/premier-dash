<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Research\Statistics\WorldBank;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Markets\MarketsTold;
use App\Domain\Strategy\Markets\ReadsOfficialNumbers;
use App\Domain\Strategy\Markets\ThinksOfMarketsDaily;
use App\Jobs\Strategy\LookAtMarkets;
use App\Models\ResearchAdapter;
use App\Models\StrategyMarketFact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** What the common places of the center say of markets, and what the server does about them by itself. */
final class WhatMarketsTellTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES]);
    }

    #[Test]
    public function the_tower_the_brief_the_search_and_the_portfolio_tell_what_waits_and_only_of_this_company(): void
    {
        $region = $this->place('BH', 'Gulf region', level: 'economic_bloc');
        $this->place('BH', 'Bahrain', $region);
        $this->place('OM', 'Oman', $region);
        $who = $this->weAre($this->ours);
        $days = DateRange::of('2027-06-09', '2027-06-15');
        $told = app(MarketsTold::class);
        $in = fn (\Closure $work) => $this->unattended($this->ours, $work);
        $this->assertSame('unknown', $in(fn () => $told->cards(new TowerAsk($who, $this->insider, $days)))[0]->state);
        $this->assertNull($in(fn () => $told->part(new BriefAsk($who, $days))));

        $turn = app(ThinksOfMarketsDaily::class);
        $this->assertNull($turn->dueSlot($this->ours, CarbonImmutable::parse('2027-06-15 04:59')));
        $this->assertSame('2027-06-15', $turn->dueSlot($this->ours, CarbonImmutable::parse('2027-06-15 05:00')));
        $done = $in(fn () => $turn->take(new Turn($this->ours, '2027-06-15', CarbonImmutable::now()->addMinutes(5))));
        $this->assertSame([TurnTold::DONE, ['drawn' => 1, 'suggested' => 1, 'gaps' => 0]], [$done->state, $done->counts]);

        $card = $in(fn () => $told->cards(new TowerAsk($who, $this->insider, $days)))[0];
        $this->assertSame(['watch', 1, '1 wait for a look, 1 are followed.'], [$card->state, $card->count, $card->said->in('en')]);
        $this->assertSame('New market worth a look: Oman', $in(fn () => $told->part(new BriefAsk($who, $days)))->facts[0]->said->in('en'));
        $this->assertSame(['markets.suggested'], array_column(array_map(static fn ($one): array => ['kind' => $one->kind], $this->readingAs($this->insider, fn () => $told->waiting($this->ours, $this->insider, new PutOff))), 'kind'));
        $found = $this->say('GET', 'search?q=oman')->assertOk()->json('data');
        $this->assertStringContainsString('/strategy/markets/', json_encode($found, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $this->assertSame(['1', '0', '0'], array_map(static fn ($one): ?string => $one->value, $in(fn () => $told->row($this->ours, $this->insider))->facts));
        $this->assertSame(0, $this->say('GET', 'markets', company: $this->twoBooks)->json('meta.total'));
    }

    #[Test]
    public function customers_from_a_country_the_profile_does_not_name_speak_for_it_and_only_whoever_may_read_sales_is_told(): void
    {
        $books = $this->mirror('ours');
        $buyer = $books->partner('Invented Buyer', ['country_code' => 'OM', 'country_name' => 'Oman']);
        $books->order('S/1', '2027-05-10', [['product' => $books->product('Rose cream'), 'ordered' => '10', 'moved' => '4', 'invoiced' => '4', 'subtotal' => '40']], ['partner_odoo_id' => $buyer, 'commercial_partner_odoo_id' => $buyer]);
        DB::table('sales_order_items')->update(['name' => 'Rose cream']);
        $books->readEverything();
        $who = $this->weAre($this->ours);
        $this->unattended($this->ours, fn () => app(ThinksOfMarketsDaily::class)->take(new Turn($this->ours, '2027-06-15', CarbonImmutable::now()->addMinutes(5))));

        $this->assertSame([], array_values(array_filter($this->say('GET', 'markets')->json('data'), static fn (array $one): bool => $one['country'] === 'OM')));
        $this->say('GET', 'market-gaps')->assertJsonPath('meta.total', 0);
        $this->insider = $this->owner;
        $this->say('GET', 'market-gaps')->assertJsonPath('data.0.kind.value', 'not_delivered')->assertJsonPath('data.0.subject', 'Rose cream')->assertJsonPath('data.0.offer.key', 'offer:cream');
        $oman = collect($this->say('GET', 'markets')->json('data'))->firstWhere('country', 'OM');
        $this->assertSame('Customers from there bought in the last 365 days, and the profile does not name it.', $oman['because'][0]['text']);
    }

    #[Test]
    public function a_gap_of_what_was_ordered_and_not_delivered_ends_when_the_books_show_it_delivered_and_comes_back_with_its_cause(): void
    {
        $books = $this->mirror('ours');
        $buyer = $books->partner('Invented Buyer', ['country_code' => 'KW', 'country_name' => 'Kuwait']);
        $orders = static fn (string $name) => $books->order($name, '2027-05-10', [['product' => $books->product('Rose cream'), 'ordered' => '10', 'moved' => '4', 'subtotal' => '40']], ['partner_odoo_id' => $buyer, 'commercial_partner_odoo_id' => $buyer]);
        $named = static fn (): int => DB::table('sales_order_items')->update(['name' => 'Rose cream']);
        $orders('S/1');
        $named();
        $books->readEverything();
        $this->weAre($this->ours);
        $this->insider = $this->owner;
        $thinks = function (string $day): array {
            $this->travelTo($day.' 08:00:00');
            $this->unattended($this->ours, fn () => app(ThinksOfMarketsDaily::class)->take(new Turn($this->ours, $day, CarbonImmutable::now()->addMinutes(5))));

            return array_map(static fn (array $one): array => [$one['kind']['value'], $one['subject'], $one['state']['value']], $this->say('GET', 'market-gaps')->json('data'));
        };
        $this->assertSame([['not_delivered', 'Rose cream', 'suggested']], $thinks('2027-06-15'));

        // Books that say nothing of what is left over are no sign that it went out.
        $kept = DB::table('sales_order_items')->get()->map(static fn (object $row): array => (array) $row)->all();
        DB::table('sales_order_items')->delete();
        DB::table('sync_checkpoints')->delete();
        $this->assertSame([['not_delivered', 'Rose cream', 'suggested']], $thinks('2027-06-15'));
        DB::table('sales_order_items')->insert($kept);

        // The rest went out, and the books were read since.
        DB::table('sales_order_items')->update(['qty_delivered' => '10']);
        $books->readEverything();
        $this->assertSame([['not_delivered', 'Rose cream', 'gone']], $thinks('2027-06-16'));
        $this->assertSame(['What it was found in no longer shows it.'], array_column($this->say('GET', 'market-gaps')->json('data.0.against'), 'text'));

        // Another order waits, and the gap with it. What a person decided on stays when it is delivered.
        $orders('S/2');
        $named();
        $books->readEverything();
        $this->assertSame([['not_delivered', 'Rose cream', 'suggested']], $thinks('2027-06-17'));
        $gap = $this->say('GET', 'market-gaps')->json('data.0.id');
        $this->say('POST', "market-gaps/{$gap}/decision", ['decision' => 'confirmed', 'because' => 'Packing is too slow'])->assertOk();
        DB::table('sales_order_items')->update(['qty_delivered' => '10']);
        $books->readEverything();
        $this->assertSame([['not_delivered', 'Rose cream', 'confirmed']], $thinks('2027-06-18'));
    }

    #[Test]
    public function official_numbers_are_asked_only_when_somebody_turned_them_on_and_a_corrected_one_takes_the_place_of_the_earlier(): void
    {
        config(['premier.research.seconds_between' => 0]);
        Sleep::fake(syncWithCarbon: true);
        $who = $this->weAre($this->ours, ['KW' => 'planned']);
        $market = $this->named('OM');
        Http::preventStrayRequests();
        $this->say('POST', "markets/{$market}/reading")->assertUnprocessable()->assertJsonPath('problems', ['official_is_off']);
        $turn = app(ReadsOfficialNumbers::class);
        $this->assertNull($this->unattended($this->ours, fn () => $turn->dueSlot($this->ours, CarbonImmutable::now())));

        ResearchAdapter::query()->updateOrCreate(['key' => ResearchAdapter::STATISTICS], ['is_on' => true]);
        $this->assertSame('2027-06', $this->unattended($this->ours, fn () => $turn->dueSlot($this->ours, CarbonImmutable::now())));
        Queue::fake();
        $this->say('POST', "markets/{$market}/reading")->assertStatus(202);
        Queue::assertPushedOn('research', LookAtMarkets::class);

        $value = '4000000';
        Http::fake([
            WorldBank::HOST.'/robots.txt' => Http::response('', 404),
            WorldBank::HOST.'/v2/country/OM/indicator/SP.POP.TOTL*' => function () use (&$value) {
                return Http::response('[{"page":1,"pages":1,"per_page":100,"total":1,"lastupdated":"2027-05-02"},[{"indicator":{"id":"SP.POP.TOTL","value":"Invented series"},"country":{"id":"OM","value":"Oman"},"date":"2026","value":'.$value.'}]]', 200, ['Content-Type' => 'application/json']);
            },
            WorldBank::HOST.'/*' => Http::response('[{"page":0,"pages":0,"per_page":100,"total":0,"lastupdated":"2027-05-02"},null]', 200, ['Content-Type' => 'application/json']),
        ]);
        $read = fn () => app()->call([new LookAtMarkets((int) $this->ours->id, $market, (int) $this->insider->id), 'handle']);
        $read();
        $told = $this->say('GET', "markets/{$market}")->assertJsonPath('data.official.state.value', 'read')->json('data.numbers.0');
        $this->assertSame(['population', '4000000', true, 'World Bank', '2026-12-31', '2027-05-02'], [$told['measure']['value'], $told['facts'][0]['value'], $told['facts'][0]['is_official'], $told['facts'][0]['source_name'], $told['facts'][0]['about_to'], $told['facts'][0]['published_on']]);

        $value = '4100000';
        $this->travel(40)->days();
        $read();
        $this->say('GET', "markets/{$market}")->assertJsonPath('data.numbers.0.facts.0.value', '4100000')->assertJsonPath('data.numbers.0.sources_disagree', false);
        $this->assertSame(2, StrategyMarketFact::withoutGlobalScopes()->count());
        $this->assertSame('Population of Oman, as World Bank publishes it.', $this->say('GET', "markets/{$market}/facts/".StrategyMarketFact::withoutGlobalScopes()->max('id').'/evidence')->json('data.rows.0.said.text'));
    }
}
