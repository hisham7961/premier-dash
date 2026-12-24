<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Markets\MarketsAtWork;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** Which markets there are, what is written down of them, and how they stand beside each other. */
final class MarketsAreKnownTest extends TestCase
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
    public function markets_of_the_profile_are_followed_and_a_neighbour_in_the_region_is_only_suggested_with_its_reason(): void
    {
        $region = $this->place('XG', 'Gulf region', level: 'economic_bloc');
        $this->place('BH', 'Bahrain', $region);
        $this->place('OM', 'Oman', $region);
        $this->place('QA', 'Qatar', $region);
        $who = $this->weAre($this->ours, ['BH' => 'present', 'KW' => 'planned'], more: [Section::EXCLUSIONS => [self::says('exclusion:qa', ['kind' => 'market', 'name' => 'Qatar'])]]);

        $told = $this->unattended($this->ours, static fn (): array => app(MarketsAtWork::class)->think($who));
        $this->assertSame(['drawn' => 2, 'suggested' => 1, 'gaps' => 0], $told);

        $all = collect($this->say('GET', 'markets')->assertOk()->json('data'))->keyBy('country');
        $this->assertSame(['followed', 'present'], [$all['BH']['state']['value'], $all['BH']['relation']['value']]);
        $this->assertSame(['followed', 'planned', false], [$all['KW']['state']['value'], $all['KW']['relation']['value'], $all['KW']['place']['is_on_register']]);
        $this->assertSame(['suggested', 'new'], [$all['OM']['state']['value'], $all['OM']['relation']['value']]);
        $this->assertSame('It belongs to Gulf region like Bahrain, where the company is or wants to be.', $all['OM']['because'][0]['text']);
        $this->assertFalse($all->has('QA'), 'a market the profile leaves out was suggested');

        // Set aside by a person, it is not suggested again; and what the company sells in is not set aside here.
        $this->say('POST', "markets/{$all['OM']['id']}/decision", ['decision' => 'set_aside'])->assertUnprocessable();
        $this->say('POST', "markets/{$all['OM']['id']}/decision", ['decision' => 'set_aside', 'because' => 'Too far for us now'])->assertOk()->assertJsonPath('data.state.value', 'set_aside');
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => array_sum(app(MarketsAtWork::class)->think($who))));
        $this->say('GET', "markets/{$all['OM']['id']}")->assertJsonPath('data.state.value', 'set_aside');
        $this->say('POST', "markets/{$all['BH']['id']}/decision", ['decision' => 'set_aside', 'because' => 'No longer'])->assertUnprocessable()->assertJsonPath('problems', ['is_in_the_profile']);
        $this->say('GET', 'markets?region='.$region->code.'&relation=present')->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function a_market_is_a_place_or_a_part_of_one_and_says_what_it_is(): void
    {
        $this->weAre($this->ours);
        $country = $this->place('OM', 'Oman');
        $town = $this->place('OM', 'Port zone', $country, 'free_zone');

        $oman = $this->named('OM', ['buyers' => 'both', 'models' => ['subscriptions']]);
        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'OM'])->assertUnprocessable()->assertJsonPath('problems', ['market_is_there']);
        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'ZZ'])->assertJsonPath('problems', ['country_unknown']);
        $this->say('POST', 'markets', ['kind' => 'segment', 'country' => 'OM', 'name' => 'Salons'])->assertJsonPath('problems', ['say_what_is_in_it']);
        $this->say('POST', 'markets', ['kind' => 'segment', 'country' => 'OM', 'name' => 'Salons', 'about' => 'Salons with staff, no home use', 'parent_id' => $oman])->assertCreated()->assertJsonPath('data.parent.name', 'Oman');
        $this->say('POST', 'markets', ['kind' => 'area', 'jurisdiction_id' => $country->id])->assertJsonPath('problems', ['place_not_on_the_register']);
        $this->say('POST', 'markets', ['kind' => 'area', 'jurisdiction_id' => $town->id])->assertCreated()->assertJsonPath('data.name', 'Port zone')->assertJsonPath('data.country', 'OM');
        $this->say('GET', 'markets/places?country=OM')->assertOk()->assertJsonPath('data.parts.0.id', $town->id)->assertJsonPath('data.countries.0.code', 'OM');
        $this->say('GET', 'markets/places')->assertJsonPath('data.parts.0.country', 'OM');

        $this->say('GET', 'markets?buyers=businesses&model=subscriptions')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $oman);
        $this->say('GET', 'markets?segment=salon')->assertJsonPath('meta.total', 1);
        $this->say('PATCH', "markets/{$oman}", ['buyers' => 'consumers'])->assertOk()->assertJsonPath('data.buyers.value', 'consumers');
        $this->say('GET', 'markets?buyers=businesses')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_fact_says_what_it_counts_and_is_replaced_and_never_changed(): void
    {
        $this->weAre($this->ours);
        $market = $this->named('OM');
        $this->known($market, ['measure' => 'market_size', 'value' => '1000', 'currency' => 'KWD'])->assertUnprocessable()->assertJsonPath('problems', ['size_needs_a_definition', 'size_needs_a_year']);
        $this->known($market, ['measure' => 'competitors_seen', 'value' => '0'])->assertJsonPath('problems', ['count_needs_how_much_was_looked_at']);
        $this->known($market, ['topic' => 'demand', 'basis' => 'verified', 'text' => 'Sold there'])->assertJsonPath('problems', ['needs_a_paper']);
        $this->known($market, ['topic' => 'prices', 'value' => '5'])->assertJsonPath('problems', ['number_needs_a_unit']);

        $first = $this->known($market, ['measure' => 'market_size', 'value' => '1000.50', 'currency' => 'KWD', 'definition' => 'Care products in shops', 'about_from' => '2026-01-01', 'about_to' => '2026-12-31'])
            ->assertCreated()->assertJsonPath('data.value', '1000.5')->json('data.id');
        $second = $this->known($market, ['measure' => 'market_size', 'value' => '900', 'currency' => 'KWD', 'definition' => 'Care products in shops', 'about_from' => '2026-01-01', 'about_to' => '2026-12-31', 'instead_of' => $first])->assertCreated()->json('data.id');
        $this->known($market, ['topic' => 'demand', 'text' => 'More', 'instead_of' => $first])->assertUnprocessable()->assertJsonPath('problems', ['replaced_already']);

        $this->say('GET', "markets/{$market}/facts")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $second);
        $this->say('GET', "markets/{$market}/facts?earlier=1")->assertJsonPath('meta.total', 2)->assertJsonPath('data.1.replaced_by', $second);
        $this->say('GET', "markets/{$market}/facts/{$second}/evidence")->assertOk()->assertJsonPath('data.rows.0.kind', 'statement');
        $this->say('GET', "markets/{$market}")->assertJsonPath('data.numbers.0.facts.0.value', '900');

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->unattended($this->ours, static fn (): bool => StrategyMarketFact::query()->findOrFail($first)->forceFill(['value' => '5'])->save()));
    }

    #[Test]
    public function markets_stand_beside_each_other_by_what_is_known_of_both_and_nothing_is_filled_in(): void
    {
        $this->weAre($this->ours);
        [$kuwait, $oman, $qatar] = [$this->named('KW'), $this->named('OM'), $this->named('QA')];
        $year = ['about_from' => '2026-01-01', 'about_to' => '2026-12-31'];

        foreach ([[$kuwait, '100', '8', '10'], [$oman, '300', '4', '5']] as [$market, $size, $growth, $rivals]) {
            $this->known($market, ['measure' => 'market_size', 'value' => $size, 'currency' => 'KWD', 'definition' => 'Care products in shops', ...$year])->assertCreated();
            $this->known($market, ['measure' => 'market_growth', 'value' => $growth, ...$year])->assertCreated();
            $this->known($market, ['measure' => 'competitors_seen', 'value' => $rivals, 'definition' => 'First three pages of one search', ...$year])->assertCreated();
        }

        $this->known($qatar, ['measure' => 'market_size', 'value' => '900', 'currency' => 'KWD', 'definition' => 'Every shop of any kind', ...$year])->assertCreated();
        $this->known($kuwait, ['topic' => 'demand', 'names' => ['rose cream 50 ml'], 'text' => 'Asked for at a fair'])->assertCreated();

        $told = $this->say('GET', 'market-comparison')->assertOk()->json('data');
        $of = collect($told['markets'])->keyBy('market.country');
        $parts = static fn (string $country): array => array_column($of[$country]['score']['parts'], null, 'key');

        // Kuwait: size 0 x 20, growth 100 x 10, competition 0 x 10, one of two offers 50 x 15: 1750 / 55.
        $this->assertSame(['31.82', '55.00'], [$of['KW']['score']['value'], $of['KW']['score']['coverage']]);
        // Oman: 100 x 20, 0 x 10, 100 x 10: 3000 / 40.
        $this->assertSame(['75.00', '40.00'], [$of['OM']['score']['value'], $of['OM']['score']['coverage']]);
        $this->assertNull($of['QA']['score']['value']);
        $this->assertSame('It counts something else, or is of another time than in the other markets.', $parts('QA')['size']['missing']['text']);
        $this->assertSame([$oman, $kuwait], $told['order']);
        $this->assertContains('The law of the place allows it. The compliance center does not know it in full yet.', array_column($of['OM']['has_to_hold'], 'text'));
        $this->say('GET', 'market-comparison?relation=present')->assertJsonPath('data.markets', []);

        // Two sources that disagree about one year are not weighed at all.
        $this->known($oman, ['measure' => 'market_growth', 'value' => '9', 'source_name' => 'Another reading', ...$year])->assertCreated();
        $again = collect($this->say('GET', 'market-comparison')->json('data.markets'))->keyBy('market.country');
        $this->assertTrue(collect($again['OM']['raw'])->firstWhere('measure.value', 'market_growth')['sources_disagree']);
        $this->assertNull(collect($again['OM']['score']['parts'])->firstWhere('key', 'growth')['value']);
    }

    #[Test]
    public function a_series_goes_on_by_source_and_a_growth_may_fall_below_nought(): void
    {
        $this->weAre($this->ours);
        $market = $this->named('OM');

        foreach (['2023' => '2', '2024' => '0', '2025' => '-2', '2026' => '-4'] as $year => $value) {
            $this->known($market, ['measure' => 'market_growth', 'value' => $value, 'definition' => 'Yearly', 'source_name' => 'Fair office', 'about_to' => $year.'-12-31'])->assertCreated();
        }

        $this->known($market, ['topic' => 'demand', 'text' => 'Asked for'])->assertCreated();
        $this->assertSame([5, 1], [$this->say('GET', "markets/{$market}/facts")->json('meta.total'), $this->say('GET', "markets/{$market}/facts?in_words=1")->json('meta.total')]);
        $told = $this->say('GET', "markets/{$market}/series?measure=market_growth")->assertOk()->assertJsonPath('data.unit', 'percent')->json('data.lines');
        $this->assertCount(1, $told);
        $this->assertSame(['2', '0', '-2', '-4'], array_column($told[0]['outlook']['history'], 'value'));
        $this->say('GET', "markets/{$market}/series?measure=nonsense")->assertUnprocessable();
    }

    #[Test]
    public function the_lists_a_form_is_filled_from_name_everything_and_hold_only_what_is_of_this_company(): void
    {
        $this->weAre($this->ours, more: [Section::EXCLUSIONS => []]);
        $oman = $this->named('OM');
        $away = $this->named('QA');
        $this->say('POST', "markets/{$away}/decision", ['decision' => 'set_aside', 'because' => 'Too far for now'])->assertOk();
        $told = $this->say('GET', 'markets/choices')->assertOk()->json('data');

        foreach (array_filter($told, static fn (mixed $list): bool => is_array($list) && isset($list[0]['label'])) as $name => $list) {
            foreach ($list as $one) {
                $this->assertStringNotContainsString('strategy_markets.', $one['label']['text'].$one['label']['text_ar'], $name);
            }
        }

        $size = collect($told['measures'])->firstWhere('value', 'market_size');
        $this->assertSame(['size', 'money'], [$size['topic'], $size['unit']]);
        $this->assertSame([['offer:cream', 'offer:soap'], ['Personal care']], [array_column($told['offers'], 'key'), $told['activities']]);
        $this->assertContains($oman, array_column($told['markets'], 'id'));
        $this->assertNotContains($away, array_column($told['markets'], 'id'));
        $this->assertNotContains('sold_out_elsewhere', $told['gap_kinds_by_hand']);
        $this->assertSame([], $this->say('GET', 'markets/choices', company: $this->twoBooks)->json('data.offers'));
    }

    #[Test]
    public function whoever_judges_finds_the_papers_of_this_company_and_no_statement_and_nobody_else_is_shown_any(): void
    {
        $this->weAre($this->ours);
        $paper = $this->paper($this->ours, 'Licence of the maker, page 2');
        $this->paper($this->ours, 'Price list');
        $this->paper($this->twoBooks, 'Licence of somebody else');
        $market = $this->named('OM');
        $this->known($market, ['topic' => 'demand', 'text' => 'Licence is asked for'])->assertCreated();

        $this->assertSame([$paper], $this->say('GET', 'market-papers', ['words' => 'licence'])->assertOk()->json('data.*.id'));
        $this->assertSame(2, $this->say('GET', 'market-papers')->json('meta.total'));

        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->say('GET', 'market-papers')->assertForbidden();
        $this->say('GET', 'markets/choices')->assertOk();
    }

    #[Test]
    public function what_one_company_knows_of_a_market_is_not_there_for_another_and_each_thing_takes_its_permission(): void
    {
        $this->weAre($this->ours);
        $market = $this->named('OM');
        $fact = $this->known($market, ['topic' => 'demand', 'text' => 'Asked for'])->json('data.id');

        foreach (["markets/{$market}", "markets/{$market}/facts", "markets/{$market}/facts/{$fact}/evidence", "markets/{$market}/offers", "markets/{$market}/series?measure=nonsense"] as $where) {
            $this->say('GET', $where, company: $this->twoBooks)->assertNotFound();
        }

        $this->say('POST', "markets/{$market}/facts", [], $this->twoBooks)->assertUnprocessable();
        $this->assertSame(0, $this->say('GET', 'markets', company: $this->twoBooks)->json('meta.total'));

        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->say('GET', "markets/{$market}")->assertOk();
        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'KW'])->assertForbidden();
        $this->known($market, ['topic' => 'demand', 'text' => 'More'])->assertForbidden();
        $this->say('POST', 'market-entries', [])->assertForbidden();
        $this->say('POST', 'market-gaps', [])->assertForbidden();
        $this->say('POST', 'partners', [])->assertForbidden();
        $this->say('POST', "markets/{$market}/reading")->assertForbidden();
        $this->assertSame(1, StrategyMarket::withoutGlobalScopes()->count());
    }
}
