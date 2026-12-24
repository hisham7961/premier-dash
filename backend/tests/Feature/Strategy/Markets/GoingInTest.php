<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyMarketEntryVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame(['low' => '4', 'middle' => '5', 'high' => '9', 'currency' => 'KWD', 'seen' => 3, 'not_added' => 0, 'oldest_on' => '2027-06-10'], $told['prices']);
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
        $this->say('POST', "market-entries/{$told['id']}/decision", ['decision' => 'ready'])->assertUnprocessable()->assertJsonPath('problems', ['no_worse_case', 'ask_open']);

        $second = ['plan' => [...self::plan(), 'cases' => ['worst' => ['changes' => ['revenue' => '-50'], 'why' => 'Half of the sales']]], 'asks' => self::settled(), 'written_on_version' => 1];
        $told = $this->say('POST', "market-entries/{$told['id']}/versions", $second)->assertCreated()->assertJsonPath('data.version', 2)->json('data');
        // Half the sales: four times 100 less 1000.
        $this->assertSame('-600.000', $told['newest']['figures']['cases']['worst']['figures']['net_cash']['value']);
        $this->assertContains('worse_case_loses_money', array_column($told['holds_back'], 'what'));
        $this->say('POST', "market-entries/{$told['id']}/versions", $second)->assertConflict()->assertJsonPath('problems', ['somebody_wrote_a_newer_one']);

        $this->say('POST', "market-entries/{$told['id']}/decision", ['decision' => 'ready'])->assertOk()->assertJsonPath('data.state.value', 'ready')->assertJsonPath('data.decided_by', $this->insider->name);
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
        $this->say('POST', "market-entries/{$entry}/decision", ['decision' => 'ready'])->assertUnprocessable()->assertJsonPath('problems', ['law_blocks_it']);
        $this->assertSame('An invented licence is missing', $this->say('GET', 'market-comparison')->json('data.markets.0.score.blockers.0.text'));

        foreach ([LegalStanding::NOT_RESEARCHED => 'law_not_known', LegalStanding::NOT_PERMITTED => 'law_not_shown'] as $state => $problem) {
            $this->lawSays(new LegalStanding($state));
            $this->say('POST', "market-entries/{$entry}/decision", ['decision' => 'ready'])->assertJsonPath('problems', [$problem]);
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

    private function lawSays(LegalStanding $says): void
    {
        if ($this->law === null) {
            $this->law = new class implements ReadsTheLaw
            {
                public LegalStanding $says;

                public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
                {
                    return $this->says;
                }

                public function between(LegalEntity $one, LegalEntity $other): LegalStanding
                {
                    return $this->says;
                }
            };
            $this->app->instance(ReadsTheLaw::class, $this->law);
        }

        $this->law->says = $says;
    }
}
