<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Parties;

use App\Domain\Access\Permissions as P;
use App\Domain\Money\Money;
use App\Domain\Strategy\Chances\StagesOfAnOpportunity;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Parties\JoinedParties;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Rivals\ItemDraft;
use App\Domain\Strategy\Rivals\ItemMatches;
use App\Domain\Strategy\Rivals\PriceDraft;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalNews;
use App\Domain\Strategy\Rivals\RivalReading;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Domain\Strategy\Rivals\RivalsTold;
use App\Jobs\Strategy\FollowJoinedParty;
use App\Jobs\Strategy\LookAtRivals;
use App\Models\LegalEntity;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyMention;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPaperVersion;
use App\Models\StrategyParty;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** MASTER_V5 §6 and §8 to §11: who was taken for two and is one, is one in every record. Every name, price and day is invented. */
final class TwoPartiesThatBecameOneTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;

    private const ROSE = ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-20 08:00:00');
        // Their engines work again when they are told to, and not between two lines of a test.
        Queue::fake([FollowJoinedParty::class, LookAtRivals::class]);
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'category' => 'Shampoo', 'gtin' => '6291041500213'], 'offer.soap' => ['name' => 'Olive soap 100 g', 'category' => 'Soap']]);
    }

    /** @return array<string, array{bool}> */
    public static function bothWays(): array
    {
        return ['the first stays' => [false], 'the second stays' => [true]];
    }

    #[Test]
    #[DataProvider('bothWays')]
    public function one_article_of_both_has_one_history_of_prices_worked_out_by_hand(bool $isTurned): void
    {
        [$quay, $twin, $ofQuay, $ofTwin] = $this->twoShops();
        [$stays, $goes, $kept, $went] = $isTurned ? [$twin, $quay, $ofTwin, $ofQuay] : [$quay, $twin, $ofQuay, $ofTwin];
        $before = $this->everything();

        $this->join($goes, $stays);

        $item = $this->say('GET', "rivals/{$stays}/items/{$kept}")->assertOk()->json('data');
        // Quay: 2.000 on the 1st, 1.800 on the 5th. Twin: 2.100 on the 3rd, 1.800 on the 5th, 1.900 on the 7th. The 5th is one price.
        $this->assertSame(
            [['2027-06-01', '2.000'], ['2027-06-03', '2.100'], ['2027-06-05', '1.800'], ['2027-06-07', '1.900']],
            array_map(static fn (array $one): array => [$one['seen_on'], $one['amount']['amount']], $item['history']),
        );
        $this->assertSame(['1.900', '2027-06-01', '2027-06-07'], [$item['prices']['list']['amount']['amount'], $item['first_seen_on'], $item['last_seen_on']]);
        $this->say('GET', "rivals/{$stays}/items")->assertJsonPath('meta.total', 1);
        // An address that names the article that went leads to the one there is.
        $this->say('GET', "rivals/{$goes}/items/{$went}")->assertOk()->assertJsonPath('data.id', $kept);
        $this->nothingWasLostOrTold($before);
    }

    #[Test]
    public function nothing_that_names_a_party_stands_on_the_one_that_went_and_asked_twice_nothing_moves_again(): void
    {
        [$quay, $twin] = $this->twoShops();
        $this->more($twin);
        $this->join($twin, $quay);

        $this->assertSame([], $this->standingOn($twin));
        $before = $this->everything(withContent: true);
        $this->assertSame(0, $this->follow($twin));
        $this->follow($twin);
        $this->assertSame($before, $this->everything(withContent: true));
    }

    #[Test]
    #[DataProvider('bothWays')]
    public function a_chain_ends_at_the_last_of_them_whichever_job_comes_first(bool $isTurned): void
    {
        [$quay, $twin, $ofQuay, $ofTwin] = $this->twoShops();
        $third = $this->named('Quay Goods Muscat');
        $this->asks($third, $ofThird = $this->shows($third, '2027-06-09', self::ROSE), '2027-06-09', '1.700');
        $before = $this->everything();

        // Both are joined before anything has followed.
        $this->merge($twin, $quay);
        $this->merge($quay, $third);

        foreach ($isTurned ? [$quay, $twin] : [$twin, $quay] as $went) {
            $this->follow($went);
        }

        $this->assertSame([], [...$this->standingOn($quay), ...$this->standingOn($twin)]);

        foreach ([$ofQuay, $ofTwin] as $went) {
            $this->say('GET', "rivals/{$twin}/items/{$went}")->assertOk()->assertJsonPath('data.id', $ofThird)->assertJsonCount(5, 'data.history');
        }

        $this->nothingWasLostOrTold($before);
    }

    #[Test]
    public function a_part_that_breaks_leaves_everything_as_it_was_and_the_next_join_takes_it_along(): void
    {
        [$quay, $twin] = $this->twoShops();
        $this->more($twin);
        $this->merge($twin, $quay);
        $before = $this->everything(withContent: true);
        $breaks = new class implements KeepsRowsOfAParty
        {
            public static bool $isBroken = true;

            public static function answersFor(): array
            {
                return [];
            }

            public function goesOver(Knowledge $who, int $went, int $stayed): int
            {
                return self::$isBroken ? throw new LogicException('Something broke.') : 0;
            }
        };
        $this->app->instance($breaks::class, $breaks);
        $this->app->tag([$breaks::class], KeepsRowsOfAParty::class);

        try {
            $this->follow($twin);
            $this->fail('It broke and said nothing.');
        } catch (LogicException) {
            $this->assertSame($before, $this->everything(withContent: true));
        }

        $breaks::$isBroken = false;
        $other = $this->named('Shore Care');
        $this->join($this->named('Shore Care Shop'), $other);
        $this->assertSame([], $this->standingOn($twin));
    }

    #[Test]
    public function a_company_with_the_same_competitors_under_the_same_name_is_left_alone(): void
    {
        [$quay, $twin] = $this->twoShops();
        $this->weSell($this->twoBooks, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213']]);
        [$otherQuay, $otherTwin] = $this->twoShops($this->twoBooks);
        $rows = fn (): array => array_map(fn (int $party): array => $this->standingOn($party, asRows: true), [$otherQuay, $otherTwin]);
        $before = $rows();

        $this->join($twin, $quay);

        $this->assertNotSame([[], []], $before);
        $this->assertSame($before, $rows());
        $this->say('GET', "rivals/{$otherTwin}", company: $this->twoBooks)->assertOk()->assertJsonPath('data.name', 'Quay Goods Online');
        // The number of a party of one company says nothing in another.
        $this->say('GET', "rivals/{$twin}", company: $this->twoBooks)->assertNotFound();
    }

    #[Test]
    public function what_a_person_said_of_the_one_that_stays_holds_and_what_was_said_of_the_other_stays_readable(): void
    {
        [$quay, $twin, $ofQuay, $ofTwin] = $this->twoShops();
        $this->say('PATCH', "rivals/{$quay}", ['kind' => 'direct', 'because' => 'Same shelf'])->assertOk();
        $this->travel(1)->minutes();
        $this->say('PATCH', "rivals/{$twin}", ['kind' => 'indirect', 'because' => 'Only online', 'tax' => 'included', 'scope' => 'Shampoo'])->assertOk();

        $this->join($twin, $quay);

        $this->say('GET', "rivals/{$quay}")->assertOk()->assertJsonPath('data.kind.value', 'direct')->assertJsonPath('data.kind.said_because', 'Same shelf')
            // Nobody had said on what terms the first one shows its prices, so the other tells it.
            ->assertJsonPath('data.tax', 'included')->assertJsonPath('data.scope', 'Shampoo')
            ->assertJsonPath('data.kind.also_said.0.value', 'indirect')->assertJsonPath('data.kind.also_said.0.because', 'Only online')
            ->assertJsonPath('data.kind.also_said.0.by', $this->insider->name)->assertJsonPath('data.kind.also_said.0.at', '2027-06-20T08:01:00+00:00');

        [$shore, $wave] = [$this->named('Shore Care'), $this->named('Shore Care Shop')];
        $this->say('PATCH', "rivals/{$wave}", ['kind' => 'aspirational', 'because' => 'Larger than us'])->assertOk();
        $this->join($wave, $shore);
        $this->say('GET', "rivals/{$shore}")->assertJsonPath('data.kind.value', 'aspirational')->assertJsonPath('data.kind.is_said_by_a_person', true);
    }

    #[Test]
    public function a_match_a_person_settled_stays_with_them_and_two_that_contradict_each_other_are_asked_again(): void
    {
        [$quay, $twin, $ofQuay, $ofTwin] = $this->twoShops();
        $this->decides('offer.shampoo', $ofQuay, 'exact');
        $this->decides('offer.shampoo', $ofTwin, 'refused');
        $this->decides('offer.soap', $ofTwin, 'refused');
        $this->join($twin, $quay);

        $matches = fn (): array => collect($this->say('GET', 'rival-matches')->assertOk()->json('data'))->keyBy('offer_key')->all();
        $shampoo = $matches()['offer.shampoo'];
        $this->assertSame([true, 'suggested', [['refused', 'Another formula']]], [$shampoo['is_disputed'], $shampoo['state']['value'], array_map(static fn (array $one): array => [$one['value'], $one['because']], $shampoo['also_said'])]);
        // Only one person had spoken of the soap, and it stays with them.
        $this->assertSame([false, 'refused', $this->insider->name], [$matches()['offer.soap']['is_disputed'], $matches()['offer.soap']['state']['value'], $matches()['offer.soap']['decided_by']]);

        // The program thinks again and settles nothing.
        $this->unattended($this->ours, fn () => app(ItemMatches::class)->look(app(CompanyKnowledge::class)->of($this->ours), [StrategyRivalItem::query()->findOrFail($ofQuay)]));
        $this->assertTrue($matches()['offer.shampoo']['is_disputed']);
        $waits = $this->readingAs($this->insider, fn (): array => app(RivalsTold::class)->waiting($this->ours, $this->insider));
        $this->assertContains('strategy_rivals.waits.match_disputed', array_map(static fn ($one): string => $one->title->key, $waits));

        $this->decides('offer.shampoo', $ofTwin, 'exact');
        $this->assertSame([false, 'confirmed', []], [$matches()['offer.shampoo']['is_disputed'], $matches()['offer.shampoo']['state']['value'], $matches()['offer.shampoo']['against']]);
    }

    #[Test]
    public function an_article_that_stands_on_two_sites_of_one_shop_keeps_a_price_for_each_and_the_next_reading_tells_nothing(): void
    {
        $quay = $this->named('Quay Goods', ['address' => 'https://quay.example.test/']);
        $twin = $this->named('Quay Goods Online', ['address' => 'https://quay-online.example.test/']);
        [$ofQuay, $here] = $this->reads($quay, '2027-06-18', 'https://quay.example.test/', '2.000');
        [$ofTwin, $there] = $this->reads($twin, '2027-06-18', 'https://quay-online.example.test/', '1.500');
        $before = $this->everything();

        $this->join($twin, $quay);
        $this->assertNotSame($ofQuay, $ofTwin);
        $this->say('GET', "rivals/{$quay}/items")->assertJsonPath('meta.total', 2);

        // Each site is read again and shows what it showed: nothing is gone, nothing is new, and no price fell to that of the other.
        $this->assertSame([$ofQuay, $here], $this->reads($quay, '2027-06-19', 'https://quay.example.test/', '2.000'));
        $this->assertSame([$ofTwin, $there], $this->reads($quay, '2027-06-19', 'https://quay-online.example.test/', '1.500'));
        $this->assertSame($before['strategy_rival_changes'], $this->everything()['strategy_rival_changes']);
    }

    #[Test]
    public function a_page_both_had_is_one_page_and_what_stood_on_it_is_one_article(): void
    {
        [$quay, $twin] = [$this->named('Quay Goods'), $this->named('Quay Goods Online')];
        $shop = 'https://shop.example.test/roses';
        [$ofQuay, $page] = $this->reads($quay, '2027-06-15', $shop, '2.000');
        [$ofTwin, $other] = $this->reads($twin, '2027-06-17', $shop, '1.900');

        $this->join($twin, $quay);

        $this->say('GET', "rivals/{$quay}")->assertJsonCount(1, 'data.pages')->assertJsonPath('data.pages.0.id', $page)->assertJsonPath('data.items', 1)
            ->assertJsonPath('data.pages.0.read_at', '2027-06-17T06:00:00+00:00');
        $this->say('GET', "rivals/{$quay}/items/{$ofTwin}")->assertJsonPath('data.id', $ofQuay)->assertJsonCount(2, 'data.history');
        $this->say('DELETE', "rivals/{$twin}/pages/{$other}")->assertNoContent();
        $this->assertFalse($this->unattended($this->ours, static fn (): bool => StrategyRivalPage::query()->findOrFail($page)->is_followed));
        // A price goes along with an article that went, and is changed by nothing else.
        $this->expectException(QueryException::class);
        $this->unattended($this->ours, static fn (): int => StrategyRivalPrice::query()->update(['amount' => '1.000']));
    }

    #[Test]
    public function what_was_concluded_says_that_it_is_of_before_until_it_is_worked_again(): void
    {
        [$quay, $twin] = $this->twoShops();
        $think = fn (int ...$parties) => $this->unattended($this->ours, function () use ($parties): void {
            foreach ($parties as $party) {
                app(RivalsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5), StrategyParty::query()->findOrFail($party));
            }
        });
        $think($quay, $twin);
        $this->unattended($this->ours, fn () => StrategyRivalOutlook::query()->create([
            'legal_entity_id' => $this->ours->id, 'strategy_party_id' => $twin, 'kind' => 'hypothesis', 'subject' => 'price', 'said' => ['key' => 'strategy_rivals.their_claim', 'with' => []],
            'confidence' => ['level' => 'low', 'because' => [['key' => 'strategy_rivals.ahead.no_intention', 'with' => []]]], 'worked_on' => '2027-06-20', 'digest' => hash('sha256', 'one'),
        ]));
        $this->say('GET', "rivals/{$quay}")->assertJsonPath('data.fit.out_of_date', null);

        $this->join($twin, $quay);

        $this->say('GET', "rivals/{$quay}")->assertJsonPath('data.fit.out_of_date.key', 'strategy_rivals.out_of_date');
        $this->say('GET', "rival-outlooks?rival={$twin}")->assertJsonPath('data.0.party.id', $quay)->assertJsonPath('data.0.out_of_date.key', 'strategy_rivals.out_of_date');
        Queue::assertPushed(LookAtRivals::class);
        $think($quay);
        $this->say('GET', "rivals/{$quay}")->assertJsonPath('data.fit.out_of_date', null);
        $this->assertSame([null], array_values(array_unique(array_column($this->say('GET', "rival-outlooks?rival={$quay}")->assertOk()->json('data'), 'out_of_date'))));
        // What nobody would say of both today is kept as what was said once.
        $this->say('GET', "rival-outlooks?rival={$quay}&state=replaced")->assertJsonFragment(['key' => 'strategy_rivals.their_claim']);
    }

    #[Test]
    public function an_address_of_the_one_that_went_opens_for_whoever_may_read_the_one_that_stayed_and_for_nobody_else(): void
    {
        [$quay, $twin] = $this->twoShops();
        $this->unattended($this->ours, static fn (): bool => StrategyParty::query()->findOrFail($quay)->update(['needs' => [P::FINANCE_VIEW_PROFIT]]));
        $this->say('GET', "rivals/{$twin}")->assertOk();
        $this->say('GET', "rivals/{$quay}")->assertNotFound();
        $change = $this->say('GET', 'rival-changes')->assertOk()->json('meta.total');

        $this->join($twin, $quay);

        foreach (["rivals/{$twin}", "rivals/{$quay}", "rivals/{$twin}/items", 'rivals/999999'] as $where) {
            $this->say('GET', $where)->assertNotFound();
        }

        // What was seen of either is of somebody they may not read, and nothing says that there were two.
        $this->assertGreaterThan(0, $change);
        $this->say('GET', 'rival-changes')->assertJsonPath('meta.total', 0);
        $this->say('GET', "rival-changes?rival={$twin}")->assertJsonPath('meta.total', 0);
        $this->say('GET', 'rivals?state=merged')->assertJsonPath('meta.total', 0);

        $as = fn (string $where) => $this->actingAs($this->owner)->getJson('/api/v1/strategy/companies/'.$this->ours->id.'/'.$where);
        $as("rivals/{$twin}")->assertOk()->assertJsonPath('data.id', $quay);
        $as("rival-changes?rival={$twin}")->assertJsonPath('data.0.party.id', $quay);
        $as("rival-comparisons?rivals[]={$twin}")->assertOk();
        // A point of an analysis is never written again, and is about whom there is by now.
        $this->assertSame($quay, $this->unattended($this->ours, static fn (): ?int => (new StrategyAnalysisItem)->forceFill(['says' => ['party_id' => $twin]])->partyId()));
        // What each row asked for is asked still, and the more that the party asks for is asked beside it.
        $this->assertSame([[P::FINANCE_VIEW_PROFIT]], $this->unattended($this->ours, static fn (): array => StrategyRivalItem::query()->distinct()->get()->pluck('needs')->unique()->values()->all()));
    }

    #[Test]
    public function an_opportunity_and_what_the_presence_keeps_follow_and_a_paper_of_before_has_no_yes(): void
    {
        [$quay, $twin] = $this->twoShops();
        [$place, $mention, $chance] = $this->more($twin);

        $this->join($twin, $quay);

        [$chance, $places] = $this->unattended($this->ours, static fn (): array => [StrategyOpportunity::query()->findOrFail($chance), [StrategyPresencePlace::query()->findOrFail($place)->strategy_party_id, StrategyMention::query()->findOrFail($mention)->strategy_party_id]]);
        $this->assertSame([[$quay, $quay], $quay], [array_map(intval(...), $places), (int) $chance->party_id]);
        $paper = new StrategyPaperVersion;
        $paper->forceFill(['created_at' => '2027-06-19 10:00:00']);
        $this->assertTrue(StagesOfAnOpportunity::isOfBefore($chance, $paper));
        $paper->forceFill(['created_at' => '2027-06-21 10:00:00']);
        $this->assertFalse(StagesOfAnOpportunity::isOfBefore($chance, $paper));
    }

    #[Test]
    public function it_is_told_once_and_only_when_everything_has_followed(): void
    {
        [$quay, $twin] = $this->twoShops();
        $heard = new class implements HearsOfAChange
        {
            /** @var list<array{string, int|null, list<string>, int}> */
            public array $told = [];

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->told[] = [$change->kind, $change->recordId, $change->about, StrategyRivalItem::query()->where('strategy_party_id', $change->recordId)->count()];
            }
        };
        $this->app->instance($heard::class, $heard);
        $this->app->tag([$heard::class], HearsOfAChange::class);

        $this->merge($twin, $quay);
        $this->assertSame([], $heard->told);
        $this->follow($twin);
        $this->follow($twin);
        $this->assertSame([[Change::PARTY, $twin, ['party:'.$quay], 0]], $heard->told);
    }

    /** @return array{int, int, int, int} two shops that sell one article, written down by hand, with prices of June 2027 */
    private function twoShops(?LegalEntity $company = null): array
    {
        [$quay, $twin] = [$this->named('Quay Goods', company: $company), $this->named('Quay Goods Online', company: $company)];
        [$ofQuay, $ofTwin] = [$this->shows($quay, '2027-06-01', self::ROSE, $company), $this->shows($twin, '2027-06-03', self::ROSE, $company)];

        foreach ([[$quay, $ofQuay, '2027-06-01', '2.000'], [$quay, $ofQuay, '2027-06-05', '1.800'], [$twin, $ofTwin, '2027-06-03', '2.100'], [$twin, $ofTwin, '2027-06-05', '1.800'], [$twin, $ofTwin, '2027-06-07', '1.900']] as $price) {
            $this->asks(...[...$price, [], $company]);
        }

        return [$quay, $twin, $ofQuay, $ofTwin];
    }

    /** What the other pieces keep of a party. @return array{int, int, int} a place, a mention, an opportunity */
    private function more(int $party): array
    {
        return $this->unattended($this->ours, function () use ($party): array {
            $its = ['legal_entity_id' => $this->ours->id];
            $at = static fn (string $address): array => ['address' => $address, 'address_digest' => hash('sha256', $address), 'host' => (string) parse_url($address, PHP_URL_HOST)];

            return [
                (int) StrategyPresencePlace::query()->create($its + $at('https://quay-online.example.test/') + ['strategy_party_id' => $party, 'kind' => 'site', 'name' => 'Quay Goods Online'])->id,
                (int) StrategyMention::query()->create($its + $at('https://press.example.test/roses') + ['strategy_party_id' => $party, 'kind' => 'article', 'nature' => 'fact', 'strength' => 'weak', 'first_seen_on' => '2027-06-10', 'last_seen_on' => '2027-06-10', 'found_by' => 'search'])->id,
                (int) StrategyOpportunity::query()->create($its + [
                    'key' => hash('sha256', 'an idea'), 'type' => 'supplier', 'scope' => 'supplier', 'titled' => ['en' => 'Buy from them', 'ar' => 'الشراء منهم'], 'party_id' => $party,
                    'found_on' => '2027-06-10', 'last_seen_on' => '2027-06-10', 'confidence' => ['level' => 'unknown', 'because' => []],
                ])->id,
            ];
        });
    }

    /** One page read on one day, as the reader takes it down. @return array{int, int} the article and the page */
    private function reads(int $party, string $day, string $address, string $price): array
    {
        return $this->unattended($this->ours, function () use ($party, $day, $address, $price): array {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $its = StrategyParty::query()->findOrFail($party);
            $page = app(RivalBook::class)->follow($who, $its, $address, 'catalogue', StrategyRivalPage::SITE);
            $page->update(['tried_at' => $day.' 06:00:00', 'read_at' => $day.' 06:00:00', 'state' => 'read']);
            $recorder = app(RivalReading::class)->recorder($who, $its, $day, true, $page);
            $item = $recorder->item(new ItemDraft('product', 'Rose shampoo 250 ml', identifiers: ['gtin' => '6291041500213']));
            $recorder->price($item, new PriceDraft('list', Money::of($price, 'KWD')));
            $recorder->finish();

            return [(int) $item->id, (int) $page->id];
        });
    }

    private function decides(string $offer, int $item, string $verdict): void
    {
        $this->say('PUT', 'rival-matches', ['offer' => $offer, 'item' => $item, 'verdict' => $verdict, 'because' => 'Another formula'])->assertOk();
    }

    private function merge(int $goes, int $stays): void
    {
        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge(StrategyParty::query()->findOrFail($stays), StrategyParty::query()->findOrFail($goes), $this->owner, 'One firm'));
        Queue::assertPushed(FollowJoinedParty::class, static fn (FollowJoinedParty $job): bool => $job->went === $goes);
    }

    private function follow(int $went): int
    {
        return $this->unattended($this->ours, fn (): int => app(JoinedParties::class)->follow(app(CompanyKnowledge::class)->of($this->ours), $went));
    }

    private function join(int $goes, int $stays): void
    {
        $this->merge($goes, $stays);
        app()->call([new FollowJoinedParty((int) $this->ours->id, $goes), 'handle']);
    }

    /**
     * @return array<string, mixed> of every table of the center, how many rows it has or all that stands in them
     */
    private function everything(bool $withContent = false): array
    {
        $tables = array_filter(Schema::getTableListing(schemaQualified: false), static fn (string $one): bool => str_starts_with($one, 'strategy_') || $one === 'notifications' || $one === 'inbox_notifications');
        sort($tables);

        return array_combine($tables, array_map(static fn (string $one): mixed => $withContent ? DB::table($one)->orderByRaw("({$one}::text)")->get()->toJson() : DB::table($one)->count(), $tables));
    }

    /** @param  array<string, int>  $before */
    private function nothingWasLostOrTold(array $before): void
    {
        $after = $this->everything();
        // What a price both had rested on stands behind the one there is as well.
        $this->assertGreaterThanOrEqual($before['strategy_evidence_links'], $after['strategy_evidence_links']);
        unset($before['strategy_evidence_links'], $after['strategy_evidence_links']);
        $this->assertSame($before, $after);
        // What was not told before is told as what it is, under the one there is, and no new thing is among it.
        $this->unattended($this->ours, fn (): int => app(RivalNews::class)->tell(app(CompanyKnowledge::class)->of($this->ours)));
        $this->assertSame($before['strategy_rival_changes'], DB::table('strategy_rival_changes')->count());
    }

    /** @return list<mixed> the columns under which something of the center still stands on a party, those left out that went into another row */
    private function standingOn(int $party, bool $asRows = false): array
    {
        $left = [];

        foreach (app()->tagged(KeepsRowsOfAParty::class) as $part) {
            foreach ($part::answersFor() as $column) {
                [$table, $name] = explode('.', $column);
                $rows = DB::table($table)->where($name, $party)->when(Schema::hasColumn($table, 'joined_into_id'), static fn ($some) => $some->whereNull('joined_into_id'))->orderBy('id')->get();
                $rows->isEmpty() || $left[] = $asRows ? $rows->toJson() : $column;
            }
        }

        return $left;
    }
}
