<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Feasibility\MoneyOut;
use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Markets\MarketsTold;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\CurrencyRate;
use App\Models\LegalEntity;
use App\Models\StrategyMarketEntryVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** What the company sells tried at a market, and the paper on going in. Every figure is worked out by hand here. */
final class GoingInTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    private int $market;

    private ?ReadsTheLaw $law = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->lawSays(new LegalStanding(LegalStanding::CLEAR));
        $this->weAre($this->ours, offers: ['offer:cream' => ['name' => 'Rose cream', 'kind' => 'product', 'published' => [['price' => '6', 'currency' => 'KWD', 'country' => 'BH', 'on' => '2027-06-01']]]],
            more: [Section::CHANNELS => [self::says('channel:shops', ['name' => 'Beauty shops'])], Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => '500', 'currency' => 'KWD']), self::says('limit:capacity', ['kind' => 'capacity', 'text' => 'Two hundred jars a week'])]]);
        $this->market = $this->named('KW');
    }

    #[Test]
    public function an_offer_is_tried_at_the_prices_seen_there_and_the_engine_says_what_is_left(): void
    {
        $this->known($this->market, ['topic' => 'demand', 'names' => ['Rose cream'], 'text' => 'Asked for at a fair'])->assertCreated();
        $this->known($this->market, ['topic' => 'problems', 'names' => ['Rose cream 50 ml'], 'text' => 'Always sold out'])->assertCreated();
        $this->known($this->market, ['topic' => 'channels', 'names' => ['Beauty shops', 'Pharmacies']])->assertCreated();

        foreach (['4', '5', '9'] as $price) {
            $this->known($this->market, ['measure' => 'price_level', 'offer_key' => 'offer:cream', 'value' => $price, 'currency' => 'KWD', 'basis' => 'observed', 'source_name' => 'Shop '.$price])->assertCreated();
        }

        $told = $this->say('GET', "markets/{$this->market}/offers")->assertOk()->json('data.0');
        $this->say('GET', "markets/{$this->market}/offers")->assertJsonPath('meta.capacity.0.value.text', 'Two hundred jars a week')->assertJsonPath('meta.capacity_is_open', null);
        $this->assertSame(['low' => '4', 'middle' => '5', 'high' => '9', 'currency' => 'KWD', 'seen' => 3, 'assumed' => 0, 'not_added' => 0, 'oldest_on' => '2027-06-10'], $told['prices']);
        $this->assertSame(['6', 'within'], [$told['ours']['there'], $told['ours']['stands']['value']]);
        $this->assertSame([['Beauty shops'], ['Pharmacies'], 1, 1, []], [$told['channels']['both'], $told['channels']['not_ours'], count($told['asked_for']), count($told['problems']), $told['open']]);

        // 4 less 4.50 leaves -0.50, 5 leaves 0.50 or a tenth, 9 leaves 4.50 or a half.
        $tried = $this->say('POST', "markets/{$this->market}/margins", ['offer_key' => 'offer:cream', 'costs' => [
            ['name' => 'One jar', 'amount' => '3', 'currency' => 'KWD', 'basis' => 'quoted', 'source' => 'Offer of the maker'], ['name' => 'On the way', 'amount' => '1.5', 'currency' => 'KWD', 'basis' => 'assumed'],
        ]])->assertOk()->json('data');
        $this->assertSame([false, true, true], array_column($tried['tried'], 'covers_the_cost'));
        $this->assertSame(['-0.500', '0.500', '4.500'], array_map(static fn (array $one): string => $one['left']['value'], $tried['tried']));
        $this->assertSame(['10.00', '50.00'], array_map(static fn (array $one): string => bcadd($one['left_percent']['value'], '0', 2), array_slice($tried['tried'], 1)));
        $this->say('POST', "markets/{$this->market}/margins", ['offer_key' => 'offer:other', 'costs' => [['name' => 'x', 'amount' => '1', 'currency' => 'KWD', 'basis' => 'assumed']]])->assertUnprocessable()->assertJsonPath('problems', ['offer_not_found']);
        $this->say('POST', "markets/{$this->market}/margins", ['offer_key' => 'offer:cream', 'costs' => [['name' => 'x', 'amount' => '1', 'currency' => 'KWD', 'basis' => 'quoted']]])->assertUnprocessable();
    }

    #[Test]
    public function a_paper_is_worked_out_by_the_engine_says_what_holds_it_back_and_is_ready_only_when_all_is_settled(): void
    {
        $this->say('POST', 'market-entries/trial', ['plan' => self::plan()])->assertOk()->assertJsonPath('data.figures.cases.base.figures.net_cash.value', '600.000');
        $told = $this->say('POST', 'market-entries', ['market_id' => $this->market, 'name' => 'A first shop', 'plan' => self::plan(), 'offer_keys' => ['offer:cream'], 'stops' => ['No partner by autumn']])->assertCreated()->json('data');
        $base = $told['newest']['figures']['cases']['base']['figures'];

        // 1000 goes out in the first month, and each month brings 600 and costs 200: -600, -200, 200, 600.
        $this->assertSame(['600.000', '-600.000'], [$base['net_cash']['value'], $base['lowest_cash']['value']]);
        $holds = array_column($told['holds_back'], 'is_in_the_way', 'what');
        $this->assertStringContainsString('moves no sales of this one', $told['note_on_sales']['text']);
        $this->assertStringContainsString('approves nothing', $told['note_on_approval']['text']);
        $this->assertSame([true, true, false], [$holds['no_worse_case'], $holds['ask_open'], $holds['more_than_the_limit']]);
        $this->assertArrayNotHasKey('money_does_not_come_back', $holds);
        $this->assertSame('At its lowest point more money is out than the budget in the profile allows.', collect($told['holds_back'])->firstWhere('what', 'more_than_the_limit')['said']['text']);
        $this->say('POST', "market-entries/{$told['id']}/decision", ['decision' => 'ready', 'on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['no_worse_case', 'ask_open']);

        $second = ['plan' => [...self::plan(), 'cases' => ['worst' => ['changes' => ['revenue' => '-50'], 'why' => 'Half of the sales']]], 'asks' => self::settled(), 'written_on_version' => 1];
        $told = $this->say('POST', "market-entries/{$told['id']}/versions", $second)->assertCreated()->assertJsonPath('data.version', 2)->json('data');
        // Half the sales: four times 100 less 1000.
        $this->assertSame('-600.000', $told['newest']['figures']['cases']['worst']['figures']['net_cash']['value']);
        $this->assertContains('worse_case_loses_money', array_column($told['holds_back'], 'what'));
        $this->say('POST', "market-entries/{$told['id']}/versions", $second)->assertConflict()->assertJsonPath('problems', ['somebody_wrote_a_newer_one']);

        $this->say('POST', "market-entries/{$told['id']}/decision", ['decision' => 'ready', 'on_version' => 2])->assertOk()->assertJsonPath('data.state.value', 'ready')->assertJsonPath('data.decided_by', $this->insider->name);
        $this->say('POST', "market-entries/{$told['id']}/versions", [...$second, 'written_on_version' => 2])->assertCreated()->assertJsonPath('data.state.value', 'draft')->assertJsonPath('data.decided_by', null);
        $this->say('GET', "market-entries/{$told['id']}/versions/1")->assertOk()->assertJsonPath('data.stops.0', 'No partner by autumn');
        $this->say('GET', "market-entries/{$told['id']}/versions/9")->assertNotFound();
        $this->say('GET', "market-entries/{$told['id']}", company: $this->twoBooks)->assertNotFound();

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->unattended($this->ours, static fn (): bool => StrategyMarketEntryVersion::query()->firstOrFail()->forceFill(['note' => 'Changed'])->save()));
    }

    #[Test]
    public function the_law_is_read_each_time_and_a_paper_it_blocks_is_never_ready(): void
    {
        $paper = ['market_id' => $this->market, 'name' => 'A first shop', 'plan' => [...self::plan(), 'cases' => ['worst' => ['changes' => ['revenue' => '-50']]]], 'asks' => self::settled()];
        $entry = $this->say('POST', 'market-entries', $paper)->assertCreated()->assertJsonPath('data.law.state', 'clear')->json('data.id');

        $this->lawSays(new LegalStanding(LegalStanding::BLOCKED, [Said::of('strategy_markets.in_words', ['words' => 'An invented licence is missing'])]));
        $told = $this->say('GET', "market-entries/{$entry}")->assertOk()->json('data');
        $this->assertSame(['law_blocks_it', 'law_is_read_otherwise_now'], array_values(array_intersect(array_column($told['holds_back'], 'what'), ['law_blocks_it', 'law_is_read_otherwise_now'])));
        $this->say('POST', "market-entries/{$entry}/decision", ['decision' => 'ready', 'on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['law_blocks_it']);
        $this->assertSame('An invented licence is missing', $this->say('GET', 'market-comparison')->json('data.markets.0.score.blockers.0.text'));

        foreach ([LegalStanding::NOT_RESEARCHED => 'law_not_known', LegalStanding::NOT_PERMITTED => 'law_not_shown'] as $state => $problem) {
            $this->lawSays(new LegalStanding($state));
            $this->say('POST', "market-entries/{$entry}/decision", ['decision' => 'ready', 'on_version' => 1])->assertJsonPath('problems', [$problem]);
        }

        $this->assertStringNotContainsString('invented licence', json_encode($this->unattended($this->ours, static fn (): array => StrategyMarketEntryVersion::query()->firstOrFail()->getAttributes()), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_line_that_claims_more_than_an_assumption_names_its_source_and_a_plan_that_makes_no_sense_says_where(): void
    {
        $plan = self::plan();
        $plan['lines'][0]['basis'] = 'quoted';
        $this->say('POST', 'market-entries/trial', ['plan' => $plan])->assertUnprocessable()->assertJsonPath('problems', ['line_needs_a_source']);
        $this->say('POST', 'market-entries/trial', ['plan' => [...self::plan(), 'months' => 0]])->assertUnprocessable()->assertJsonStructure(['message', 'message_ar', 'errors' => ['plan.months']]);
        $this->say('POST', 'market-entries', ['market_id' => $this->market, 'name' => 'A first shop', 'plan' => self::plan(), 'offer_keys' => ['offer:none']])->assertUnprocessable()->assertJsonPath('problems', ['offer_not_found']);
        $this->say('POST', 'market-entries', ['market_id' => 999999, 'name' => 'A first shop', 'plan' => self::plan()])->assertNotFound();
    }

    #[Test]
    public function what_a_paper_asks_for_is_given_out_as_work_on_the_one_task_board(): void
    {
        $entry = $this->say('POST', 'market-entries', ['market_id' => $this->market, 'name' => 'A first shop', 'plan' => self::plan()])->json('data.id');
        $this->say('POST', "market-entries/{$entry}/tasks", ['ask' => 'customs', 'target_on' => '2027-07-01'])->assertCreated()->assertJsonPath('data.tasks.0.kind', EntryDesk::TASK)->assertJsonPath('data.tasks.0.target_on', '2027-07-01');
        $this->say('POST', "market-entries/{$entry}/tasks", ['ask' => 'nothing'])->assertUnprocessable();
    }

    #[Test]
    public function a_market_of_several_countries_is_held_back_by_each_of_them_by_name_and_one_that_names_none_by_that(): void
    {
        $this->weAre($this->ours, more: [Section::EXCLUSIONS => [self::says('exclusion:qa', ['kind' => 'market', 'country' => 'QA'], 'QA')]]);
        $this->lawSays(new LegalStanding(LegalStanding::CLEAR), ['SA' => new LegalStanding(LegalStanding::BLOCKED, [Said::of('strategy_markets.in_words', ['words' => 'An invented licence is missing'])]), 'AE' => new LegalStanding(LegalStanding::NOT_RESEARCHED)]);
        $shop = $this->say('POST', 'markets', ['kind' => 'online', 'name' => 'Gulf web shop', 'countries' => ['SA', 'AE', 'QA', 'KW']])->assertCreated()->assertJsonPath('data.law.state', 'blocked')->assertJsonPath('data.is_left_out_by_the_profile', false)->assertJsonPath('data.left_out.0.code', 'QA')->json('data');
        $this->assertContains('Saudi Arabia: An invented licence is missing', array_column($shop['law']['blockers'], 'text'));
        $this->assertContains('What blocks it in the compliance center is settled.', array_column($shop['has_to_hold'], 'text'));

        $paper = $this->ready($shop['id']);
        $inTheWay = array_values(array_filter($paper['holds_back'], static fn (array $one): bool => $one['is_in_the_way']));
        $this->assertSame([
            'What the law asks for in United Arab Emirates is not known in full.', 'Something in the compliance center blocks it in Saudi Arabia.', 'The profile of the company leaves Qatar out.',
        ], array_map(static fn (array $one): string => $one['said']['text'], $inTheWay));
        $this->say('POST', "market-entries/{$paper['id']}/decision", ['decision' => 'ready', 'on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['law_not_known', 'law_blocks_it', 'left_out_by_the_profile']);
        $this->assertSame('Saudi Arabia: An invented licence is missing', $this->say('GET', 'market-comparison?markets[]='.$shop['id'])->json('data.markets.0.score.blockers.0.text'));

        // A niche within a market lies where that market does, and one within none lies nowhere anybody could look up.
        $within = $this->say('POST', 'markets', ['kind' => 'niche', 'name' => 'Salons', 'about' => 'Salons online', 'parent_id' => $shop['id']])->assertCreated()->json('data');
        $this->assertSame('blocked', $within['law']['state']);
        $nowhere = $this->say('POST', 'markets', ['kind' => 'niche', 'name' => 'Vegans', 'about' => 'Whoever buys vegan care'])->assertCreated()->assertJsonPath('data.law.state', 'not_researched')->json('data.id');
        $this->say('POST', "market-entries/{$this->ready($nowhere)['id']}/decision", ['decision' => 'ready', 'on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['law_not_known']);
    }

    #[Test]
    public function what_is_clear_in_a_country_is_not_told_as_clear_in_a_part_of_it(): void
    {
        $zone = $this->place('AE', 'Jebel Ali Free Zone', $this->place('AE', 'United Arab Emirates'), 'free_zone');
        $area = $this->say('POST', 'markets', ['kind' => 'area', 'jurisdiction_id' => $zone->id])->assertCreated()->assertJsonPath('data.law.state', 'partly_known')->json('data');
        $this->assertSame('This is known for United Arab Emirates. Nobody has looked into Jebel Ali Free Zone by itself.', $area['law']['conditions'][0]['text']);
        $this->assertContains('The law of the place allows it. The compliance center does not know it in full yet.', array_column($area['has_to_hold'], 'text'));
        $paper = $this->ready($area['id']);
        $this->say('POST', "market-entries/{$paper['id']}/decision", ['decision' => 'ready', 'on_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['law_not_known']);

        // What forbids it in the country forbids it there.
        $this->lawSays(new LegalStanding(LegalStanding::BLOCKED));
        $this->say('GET', "markets/{$area['id']}")->assertJsonPath('data.law.state', 'blocked');
    }

    #[Test]
    public function a_paper_is_called_ready_on_the_version_its_reader_had_and_says_when_it_no_longer_is(): void
    {
        $paper = $this->ready($this->market);
        $big = self::plan();
        $big['lines'][0]['amounts'] = ['100000'];
        $this->say('POST', "market-entries/{$paper['id']}/versions", ['plan' => [...$big, 'cases' => ['worst' => ['changes' => ['revenue' => '-50']]]], 'asks' => self::settled(), 'written_on_version' => 1])->assertCreated();
        $this->say('POST', "market-entries/{$paper['id']}/decision", ['decision' => 'ready'])->assertUnprocessable()->assertJsonValidationErrors('on_version');
        $this->say('POST', "market-entries/{$paper['id']}/decision", ['decision' => 'ready', 'on_version' => 1])->assertConflict()->assertJsonPath('problems', ['somebody_wrote_a_newer_one']);
        $this->say('GET', "market-entries/{$paper['id']}")->assertJsonPath('data.state.value', 'draft');
        $this->say('POST', "market-entries/{$paper['id']}/decision", ['decision' => 'ready', 'on_version' => 2])->assertOk()->assertJsonPath('data.in_the_way', []);
        $ready = fn (): ?string => array_column(array_map(static fn ($one): array => [$one->key, $one->value], $this->readingAs($this->insider, fn () => app(MarketsTold::class)->row($this->ours, $this->insider))->facts), 1, 0)['markets.ready'];
        $this->assertSame('1', $ready());

        $this->lawSays(new LegalStanding(LegalStanding::BLOCKED));
        $this->say('GET', 'market-entries?state=ready')->assertJsonPath('data.0.in_the_way.0.what', 'law_blocks_it');
        $this->assertSame('0', $ready());

        // Nobody can go into a market that was set aside before it is followed again.
        $this->lawSays(new LegalStanding(LegalStanding::CLEAR));
        $this->say('POST', "markets/{$this->market}/decision", ['decision' => 'set_aside', 'because' => 'Not for us now'])->assertOk();
        $this->say('GET', 'market-entries?state=ready')->assertJsonPath('data.0.in_the_way.0.what', 'market_is_set_aside');
    }

    #[Test]
    public function currencies_are_turned_at_the_rate_of_the_books_of_the_company_and_an_amount_without_one_is_told(): void
    {
        $this->weAre($this->ours, more: [Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => '1', 'currency' => 'EUR'])]]);
        [$ours, $other] = [$this->books['ours'], $this->books['riyadh']];
        $rate = static fn (int $connection, ?int $company, string $rate) => CurrencyRate::query()->create(['odoo_connection_id' => $connection, 'currency_code' => 'USD', 'company_id' => $company, 'base_currency_code' => 'KWD', 'rate_date' => '2027-06-14', 'rate' => $rate, 'inverse_rate' => bcdiv('1', $rate, 12), 'source' => 'test']);
        $rate((int) $other->odoo_connection_id, null, '2.5');
        $this->known($this->market, ['measure' => 'entry_cost', 'value' => '3250', 'currency' => 'USD', 'definition' => 'A stand at a fair'])->assertCreated();
        $raw = fn (): array => $this->say('GET', 'market-comparison')->json('data.markets.0.raw.0');
        $plan = [...self::plan(), 'rates_on' => '2027-06-15', 'cases' => ['worst' => ['changes' => ['revenue' => '-50']]]];
        $plan['lines'][0] = [...$plan['lines'][0], 'currency' => 'USD', 'amounts' => ['3250']];
        $net = fn (): ?string => $this->say('POST', 'market-entries/trial', ['plan' => $plan])->assertOk()->json('data.figures.cases.base.figures.net_cash.value');

        // The rate of another account is on record, and is not ours.
        $this->assertSame([null, 'There is no exchange rate for USD.', null], [$raw()['in_one_currency'], $raw()['why_not']['text'], $net()]);
        $unknown = $this->ready($this->market, $plan);
        $holds = array_column($unknown['holds_back'], 'is_in_the_way', 'what');
        $this->assertSame([true, false], [$holds['figures_not_known'], $holds['limit_not_compared']]);
        $this->assertArrayNotHasKey('never_breaks_even', $holds);

        // Ours is 3.25 dollars for a dinar: 3250 are 1000, and the plan brings four times 400 less that.
        $rate((int) $ours->odoo_connection_id, (int) $ours->id, '3.25');
        Cache::flush();
        // What one request has read of the rates ends with it.
        $this->app->forgetScopedInstances();
        collect(Route::getRoutes()->getRoutes())->each->flushController();
        $this->assertSame('1000.000000', $raw()['in_one_currency']['amount']);
        $this->assertSame('600.000', $net());
        // The budget is in euros, for which our books have no rate: that is told, and does not stand as kept.
        $holds = array_column($this->ready($this->market, $plan)['holds_back'], 'is_in_the_way', 'what');
        $this->assertSame([false, false], [$holds['limit_not_compared'], array_key_exists('figures_not_known', $holds)]);
    }

    #[Test]
    public function a_limit_is_held_against_the_case_that_takes_the_most_money_and_not_against_the_expected_one_alone(): void
    {
        $holds = fn (array $plan): array => array_values(array_intersect(array_column($this->ready($this->market, $plan)['holds_back'], 'what'), ['more_than_the_limit', 'more_than_the_limit_in_one_case', 'limit_not_compared']));
        $limited = fn (string $budget) => $this->weAre($this->ours, more: [Section::LIMITS => [self::says('limit:budget', ['kind' => 'budget', 'amount' => $budget, 'currency' => 'KWD'])]]);
        // 1000 go out in the first month, and every month brings 400: 600 are out at most. With half of the sales a month
        // brings 100 and 900 are out; with goods at four times the price it takes 200 more, four times: 1800.
        $plan = static fn (array $changes): array => [...self::plan(), 'cases' => ['worst' => ['changes' => $changes, 'why' => 'Dearer goods']]];

        foreach ([['899', '-50', ['more_than_the_limit_in_one_case']], ['900', '-50', []]] as [$budget, $sales, $told]) {
            $limited($budget);
            $this->assertSame($told, $holds($plan(['revenue' => $sales])), $budget);
        }

        foreach ([['1799', ['more_than_the_limit_in_one_case']], ['1800', []], ['600', ['more_than_the_limit_in_one_case']], ['599', ['more_than_the_limit']]] as [$budget, $told]) {
            $limited($budget);
            $this->assertSame($told, $holds($plan(['variable_cost' => '300'])), $budget);
        }
    }

    #[Test]
    public function a_case_nobody_knows_leaves_the_limit_open_unless_another_passes_it_already(): void
    {
        $case = static fn (?string $lowest): array => ['figures' => ['lowest_cash' => ['value' => $lowest]]];
        $open = MoneyOut::in(['base' => $case('-1000.000'), 'worst' => $case(null), 'best' => null]);
        $this->assertSame([null, true, null, null], [$open->most(), $open->isMoreThan('999'), $open->isMoreThan('1000'), $open->isMoreThan(null)]);
        $never = MoneyOut::in(['base' => $case('0.000'), 'worst' => $case('12.000')]);
        $this->assertSame(['0.000', false], [$never->most(), $never->isMoreThan(null)]);
        $this->assertSame([null, null], [MoneyOut::in([])->most(), MoneyOut::in([])->isMoreThan('1')]);
    }

    /**
     * A paper with everything settled.
     *
     * @param  array<string, mixed>|null  $plan
     * @return array<string, mixed>
     */
    private function ready(int $market, ?array $plan = null): array
    {
        return $this->say('POST', 'market-entries', ['market_id' => $market, 'name' => 'Paper', 'plan' => $plan ?? [...self::plan(), 'cases' => ['worst' => ['changes' => ['revenue' => '-50']]]], 'asks' => self::settled()])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private static function plan(): array
    {
        $line = static fn (string $key, string $kind, string $for, array $amounts): array => ['key' => $key, 'name' => $key, 'kind' => $kind, 'what_for' => $for, 'currency' => 'KWD', 'basis' => 'assumed', 'amounts' => $amounts];

        return ['currency' => 'KWD', 'starts_on' => '2027-07-01', 'months' => 4, 'lines' => [
            $line('shop', 'outlay', 'premises', ['1000']), $line('sold', 'revenue', 'sales', ['600', '600', '600', '600']), $line('goods', 'variable_cost', 'goods', ['200', '200', '200', '200']),
        ]];
    }

    /** @return list<array<string, string>> */
    private static function settled(): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, 'state' => 'settled', 'note' => 'Looked into'], EntryDesk::ASKS);
    }

    /** @param  array<string, LegalStanding>  $in  where it says something else, by country */
    private function lawSays(LegalStanding $says, array $in = []): void
    {
        if ($this->law === null) {
            $this->law = new class implements ReadsTheLaw
            {
                public LegalStanding $says;

                /** @var array<string, LegalStanding> */
                public array $in = [];

                public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
                {
                    return $this->in[$country] ?? $this->says;
                }

                public function between(LegalEntity $one, LegalEntity $other): LegalStanding
                {
                    return $this->says;
                }
            };
            $this->app->instance(ReadsTheLaw::class, $this->law);
        }

        $this->law->says = $says;
        $this->law->in = $in;
    }
}
