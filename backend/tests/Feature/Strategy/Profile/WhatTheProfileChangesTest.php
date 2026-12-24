<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Profile;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\Question;
use App\Domain\Strategy\Discovery\ResearchPlanner;
use App\Domain\Strategy\Markets\MarketsAtWork;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Planning\StrategicHealth;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Feature\Strategy\Board\ADecisionLivesTest;
use Tests\Feature\Strategy\Board\TheBoardKeepsToTheProfileTest;
use Tests\Feature\Strategy\Center\CenterViewTest;
use Tests\Feature\Strategy\Chances\WhatIsFoundTest;
use Tests\Feature\Strategy\Chances\YesToAPaperTest;
use Tests\Feature\Strategy\Look\ResearchRunsTest;
use Tests\Feature\Strategy\Look\WordsThatLeaveTest;
use Tests\Feature\Strategy\Markets\GoingInTest;
use Tests\Feature\Strategy\Planning\AnalysesTest;
use Tests\Feature\Strategy\Planning\PlansAreWrittenAndApprovedTest;
use Tests\Feature\Strategy\Planning\PlansLiveOnTest;
use Tests\Feature\Strategy\Planning\WhatPlansTellTest;
use Tests\Feature\Strategy\Presence\OurNameElsewhereTest;
use Tests\Support\LooksAround;
use Tests\TestCase;

/**
 * What the company says of itself decides what the center finds, compares, advises and holds back.
 *
 * Each engine is asked twice about one company, with everything outside the profile left as it was: once by the
 * profile it had, and once after a person changed one part of it. What must come out is worked out by hand and
 * stands beside the change. All of it is invented.
 */
final class WhatTheProfileChangesTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    private const FEED = 'www.youtube.com/feeds/videos.xml?channel_id=UCinvented0000000000000';

    private const FILMS = 'https://www.youtube.com/channel/UCinvented0000000000000';

    /** What each question needs that is no part of the profile. It is laid down once and stays as it is. */
    private const STANDS_OUTSIDE = [
        'peers' => 'peers', 'kindOfRival' => 'shelf', 'comparison' => 'shelf', 'followed' => 'shelf', 'ourPage' => 'places', 'campaign' => 'places', 'markets' => 'regions', 'standing' => 'demand', 'gaps' => 'demand', 'fit' => 'chance', 'meeting' => 'sister',
    ];

    /** Whoever reads what the profile says, and the question above, or the test elsewhere, that tries it with another one. */
    private const READS = [
        'Board/DecisionWriting' => TheBoardKeepsToTheProfileTest::class.'::the_advice_follows_the_budget_of_the_company',
        'Board/PacketMaker' => TheBoardKeepsToTheProfileTest::class.'::the_advice_follows_the_budget_of_the_company',
        'Board/WhatChanged' => ADecisionLivesTest::class.'::what_changes_after_the_request_or_the_yes_takes_both_away',
        'Center/WhatToNarrowBy' => CenterViewTest::class.'::a_page_can_be_narrowed_to_what_the_approved_profile_names_and_this_reader_may_see',
        'Chances/ChanceDesk' => 'fit', 'Chances/ChanceScore' => 'fit', 'Chances/WhyUs' => 'fit',
        'Chances/Finders/WhereWePlanToBe' => WhatIsFoundTest::class.'::test_what_the_profile_leaves_out_is_not_brought_up',
        'Chances/StagesOfAnOpportunity' => YesToAPaperTest::class.'::test_work_begins_only_while_the_law_the_evidence_and_the_profile_still_allow_it',
        'Discovery/Exclusions' => ResearchRunsTest::class.'::what_is_left_out_is_neither_read_nor_kept',
        'Discovery/FindsDesk' => 'peers', 'Discovery/Relevance' => 'peers', 'Discovery/ResearchPlanner' => 'words',
        'Discovery/QuerySanitiser' => WordsThatLeaveTest::class.'::what_is_not_public_stops_the_question_and_says_why',
        'Group/WhereItStands' => 'meeting',
        'Markets/EntryDesk' => GoingInTest::class.'::a_paper_is_worked_out_by_the_engine_says_what_holds_it_back_and_is_ready_only_when_all_is_settled',
        'Markets/MarketBook' => 'markets', 'Markets/MarketIdeas' => 'markets', 'Markets/OfferAtHand' => 'gaps', 'Markets/OfferFit' => 'standing',
        'Parties/PartyBook' => 'followed', 'Parties/WhatIsOurs' => 'party',
        'Planning/AnalysisDesk' => AnalysesTest::class.'::a_map_is_drawn_between_two_named_things_and_says_who_is_not_on_it',
        'Planning/AnalysisDrawn' => AnalysesTest::class.'::law_and_tax_are_read_from_the_compliance_center_and_kept_nowhere_here',
        'Planning/NamedInProfile' => WhatPlansTellTest::class.'::a_difference_names_people_themes_and_products_and_not_the_keys_they_are_kept_by',
        'Planning/PlanFromQuestion' => PlansLiveOnTest::class.'::twice_the_sales_in_a_year_becomes_a_draft_step_by_step',
        'Planning/PlanReviewing' => PlansLiveOnTest::class.'::a_changed_profile_or_law_has_the_plans_looked_at_and_the_work_asks_whether_the_center_is_on',
        'Planning/PlanStanding' => PlansAreWrittenAndApprovedTest::class.'::a_plan_is_held_against_the_budget_the_company_named_for_as_long_as_it_names_it',
        'Planning/PlanWriting' => PlansAreWrittenAndApprovedTest::class.'::what_does_not_fit_together_is_refused_and_leaves_nothing_behind',
        'Planning/StrategicHealth' => 'health',
        'Presence/Advice/Adviser' => 'campaign', 'Presence/OurSide' => 'ourPage', 'Presence/PresencePlaces' => 'ourPage', 'Presence/Sites/SiteJudge' => 'ourPage',
        'Presence/Reputation/MentionReader' => OurNameElsewhereTest::class.'::a_page_named_by_hand_is_kept_where_it_names_us_and_says_how_strong_its_signs_are',
        'Rivals/OurMarkets' => 'kindOfRival', 'Rivals/OurOffers' => 'comparison', 'Rivals/PeerFit' => 'kindOfRival',
    ];

    /** @var array<string, int> */
    private array $laid = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([
            P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::FINANCE_VIEW, P::LEGAL_VIEW,
        ]);
    }

    /** @return array<string, array{0: string, 1: array<string, list<array{0: string, 1: array<string, mixed>}>>, 2: array<string, list<array{0: string, 1: array<string, mixed>}>>, 3: mixed, 4: mixed}> which engine, what the profile says, what a person wrote in its place, and what comes out of each */
    public static function engines(): array
    {
        $cosmetics = [Section::ACTIVITIES => [['activity:1', ['name' => 'Cosmetics']]], Section::OFFERS => [['offer:1', ['name' => 'Lipstick', 'kind' => 'product']], ['offer:2', ['name' => 'Face cream', 'kind' => 'product']]]];
        $hosting = [Section::ACTIVITIES => [['activity:1', ['name' => 'Web hosting']]], Section::OFFERS => [['offer:1', ['name' => 'Cloud server', 'kind' => 'plan']], ['offer:2', ['name' => 'Domain names', 'kind' => 'plan']]]];
        $called = ['BH' => 'Bahrain', 'DE' => 'Germany', 'FR' => 'France', 'KW' => 'Kuwait', 'OM' => 'Oman'];
        $in = static fn (string $country, string $state = 'present'): array => [Section::MARKETS => [['market:1', ['country' => $country, 'state' => $state, 'name' => $called[$country]]]]];
        $sells = static fn (array ...$offers): array => [Section::OFFERS => array_map(static fn (array $one, int $at): array => ['offer:'.($at + 1), ['kind' => 'product', ...$one]], $offers, array_keys($offers))];
        $for = static fn (string $amount, string $country = 'OM', array $more = []): array => ['published' => [['price' => $amount, 'currency' => 'KWD', 'country' => $country, 'on' => '2027-06-10', ...$more]]];
        $shampoo = ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213'];
        $soap = ['name' => 'Lily soap 100 g', 'gtin' => '4006381333931'];
        $wants = static fn (string $what, string $key = 'goal:1'): array => [Section::GOALS => [[$key, ['name' => $what]]]];
        $may = static fn (string $amount): array => [Section::LIMITS => [['limit:budget', ['kind' => 'budget', 'amount' => $amount, 'currency' => 'KWD']]]];
        $without = static fn (string $kind, string $name): array => [Section::EXCLUSIONS => [['exclusion:1', ['kind' => $kind, 'name' => $name]]]];

        return [
            'the words of a search are those of the trade and the place' => ['words', $cosmetics + $in('KW'), $hosting + $in('BH'), ['Cosmetics supplier Kuwait'], ['Web hosting supplier Bahrain']],
            'who is found to fit does what the company does' => ['peers', $cosmetics, $hosting, ['beauty.example.test'], ['hosting.example.test']],
            // Both sell the same article in Oman. Seen from France it is the same article in another market.
            'the kind of a competitor follows the markets' => ['kindOfRival', $sells($shampoo) + $in('OM'), $sells($shampoo) + $in('FR'), 'direct', 'aspirational'],
            'the kind of a competitor follows the goods' => ['kindOfRival', $sells($shampoo) + $in('OM'), $sells(['name' => 'Garden chair']) + $in('OM'), 'direct', 'indirect'],
            // Theirs are 2.000 and 1.000: a fifth below ours at 2.500, and a third below ours at 1.500.
            'a comparison is made with the article that is sold' => ['comparison', $sells([...$shampoo, ...$for('2.500')]) + $in('OM'), $sells([...$soap, ...$for('1.500')]) + $in('OM'), ['Rose shampoo 250 ml' => '-20.0'], ['Lily soap 100 g' => '-33.3']],
            // The page asks 2.500.
            'our own page is held against the price that was said' => ['ourPage', $sells([...$shampoo, ...$for('2.500', 'KW')]) + $in('KW'), $sells([...$shampoo, ...$for('3.000', 'KW')]) + $in('KW'), false, true],
            'a campaign is advised for the goal the company has' => ['campaign', $wants('More shops'), $wants('Fewer returns'), ['More shops'], ['Fewer returns']],
            // Oman lies beside Bahrain and Germany beside France.
            'a market is suggested beside the ones it sells in' => ['markets', $in('BH'), $in('FR'), ['OM'], ['DE']],
            'a market the company leaves out is suggested no longer' => ['markets', $in('BH'), $in('BH') + $without('market', 'Oman'), ['OM'], []],
            // Seen there are 4, 5 and 9.
            'where our price stands in a new market follows the price' => ['standing', $sells(['name' => 'Rose cream', ...$for('6')]), $sells(['name' => 'Rose cream', ...$for('10')]), 'within', 'above'],
            'what is asked for is a gap in the range or in the reach' => ['gaps', $sells(['name' => 'Rose cream']) + $in('BH'), $sells(['name' => 'Beard oil']) + $in('BH'),
                ['Beard oil' => 'asked_for', 'Rose cream' => 'not_sold_there'], ['Beard oil' => 'not_sold_there', 'Rose cream' => 'asked_for']],
            // One reason counts 50 and each further one 25: the market, and the goal that names it.
            'an opportunity fits by the reasons the profile gives' => ['fit', $in('KW', 'planned') + $wants('Be in Kuwait by spring'), $in('KW', 'planned') + $wants('Fewer returns'), ['75', []], ['50', []]],
            'an opportunity the company leaves out is held back' => ['fit', $in('KW', 'planned'), $in('KW', 'planned') + $without('market', 'Kuwait'), ['50', []], ['50', ['left_out']]],
            // It costs 9000 at the most.
            'an opportunity is held against the budget' => ['fit', $in('KW', 'planned') + $may('20000'), $in('KW', 'planned') + $may('5000'), ['50', []], ['50', ['over_budget']]],
            'a party is a stranger until the profile says it is left out' => ['party', $cosmetics, $cosmetics + $without('party', 'Shore Trading'), true, false],
            'a party with the address of ours is nobody outside' => ['party', $cosmetics, $cosmetics + [Section::ASSETS => [['asset:1', ['kind' => 'website', 'address' => 'https://shore.example.test/', 'name' => 'Our shop']]]], true, false],
            // The rival was named, and so confirmed, before the profile said this of it.
            'a competitor the company leaves out is followed no longer' => ['followed', $sells($shampoo), $sells($shampoo) + $without('party', 'Quay Goods'), ['confirmed', ['Rose shampoo 250 ml']], ['excluded', []]],
            'a site the company leaves out is followed no longer' => ['followed', $sells($shampoo), $sells($shampoo) + $without('domain', 'quay.example.test'), ['confirmed', ['Rose shampoo 250 ml']], ['excluded', []]],
            'a site that turns out to be ours is no competitor' => ['followed', $sells($shampoo), $sells($shampoo) + [Section::ASSETS => [['asset:1', ['kind' => 'website', 'address' => 'https://quay.example.test/', 'name' => 'Quay']]]], ['confirmed', ['Rose shampoo 250 ml']], ['excluded', []]],
            // The other company is in Kuwait.
            'two companies meet where both of them are' => ['meeting', $in('KW'), $in('OM'), ['same_market'], []],
            'health stands beside businesses of one kind only' => ['health', [Section::IDENTITY => [['identity:model', ['codes' => ['sells_goods']]]]], [Section::IDENTITY => [['identity:model', ['codes' => ['subscription', 'sells_goods']]]]], 'sells_goods', 'sells_goods+subscription'],
        ];
    }

    /**
     * @param  array<string, list<array{0: string, 1: array<string, mixed>}>>  $before
     * @param  array<string, list<array{0: string, 1: array<string, mixed>}>>  $after
     */
    #[Test]
    #[DataProvider('engines')]
    public function another_profile_leads_to_another_answer(string $engine, array $before, array $after, mixed $first, mixed $second): void
    {
        foreach (['by the profile it had' => [$before, $first], 'after a person changed it' => [$after, $second], 'and changed back' => [$before, $first]] as $when => [$says, $comes]) {
            $this->travel(1)->minutes();
            $this->writes($this->ours, $says);

            if ($this->laid === [] && isset(self::STANDS_OUTSIDE[$engine])) {
                $this->laid = $this->{'lay'.ucfirst(self::STANDS_OUTSIDE[$engine])}();
            }

            $this->assertSame($comes, $this->{'askFor'.ucfirst($engine)}(), $when);
        }
    }

    /** Another version is approved, and every part of the center is told of it as it is in life. @param  array<string, list<array{0: string, 1: array<string, mixed>}>>  $says */
    #[Test]
    public function whoever_reads_the_profile_is_tried_with_another_one(): void
    {
        $reads = [];

        foreach (Finder::create()->files()->name('*.php')->in(app_path('Domain/Strategy'))->notPath('#^Profile/#') as $file) {
            // `limits` of a question of a guardian are its own.
            if (preg_match('/(?:\\$who|\\$known|\\$written|\\$knowledge|\\$profile|\\$seen)->(?:activities|brands|offers|markets|countries|segments|channels|positioning|goals|limits|exclusions|assets|aliases|operations|section)\\(/', $file->getContents()) === 1) {
                $reads[] = substr($file->getRelativePathname(), 0, -4);
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::READS), $reads, 'Another reader of the profile: name the question it is tried with.');
        $asked = array_column(self::engines(), 0);

        foreach (self::READS as $reader => $by) {
            [$class, $method] = [...explode('::', $by), null];
            $this->assertTrue($method === null ? in_array($by, $asked, true) : method_exists($class, $method), "{$reader}: {$by}");
        }
    }

    private function writes(LegalEntity $company, array $says): void
    {
        $who = $this->profile($company, self::statements($says));
        $this->unattended($company, fn () => app(Changes::class)->tell($company, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', $who->versionId, array_keys($who->sections()))));
    }

    /** @return list<string> which of the two questions are asked */
    private function askForWords(): array
    {
        $plan = $this->unattended($this->ours, fn () => app(ResearchPlanner::class)->plan($this->known($this->ours), new Aim('supplier', languages: ['en'])));

        return array_values(array_intersect(['Cosmetics supplier Kuwait', 'Web hosting supplier Bahrain'], array_map(static fn (Question $one): string => $one->words(), $plan->questions)));
    }

    /** Two sites of one name, found by one search. @return array<string, int> */
    private function layPeers(): array
    {
        $this->web([
            'beauty.example.test/' => self::shopPage('Bloom Cosmetics', '<p>Cosmetics for every day. Lipstick, face cream and more cosmetics. Lipstick in twelve colours, face cream for dry skin.</p>', ['Lipstick' => '5.000', 'Face cream' => '6.500']),
            'hosting.example.test/' => ['body' => '<html lang="en"><head><title>Bloom Web Hosting</title></head><body><h1>Web hosting</h1><p>A cloud server from two dinars per month. Domain names and web hosting. Every cloud server has a free trial. Domain names for a year.</p></body></html>'],
        ]);
        $this->searchFinds(['' => ['https://beauty.example.test/', 'https://hosting.example.test/']]);

        return ['run' => (int) $this->look($this->ours, new Aim('competitor', words: ['Bloom'], languages: ['en']))->id];
    }

    /** @return list<string> */
    private function askForPeers(): array
    {
        return array_keys(array_filter($this->finds($this->ours), static fn (StrategyFind $one): bool => $one->strength !== StrategyFind::SET_ASIDE));
    }

    /** Somebody in Oman who sells a shampoo at 2.000 and a soap at 1.000. @return array<string, int> */
    private function layShelf(): array
    {
        $rival = $this->say('POST', 'rivals', ['name' => 'Quay Goods', 'address' => 'https://quay.example.test/', 'markets' => ['OM']])->assertCreated()->json('data.id');

        foreach ([['Rose shampoo 250 ml', '6291041500213', '2.000'], ['Lily soap 100 g', '4006381333931', '1.000']] as [$name, $number, $amount]) {
            $item = $this->say('POST', "rivals/{$rival}/items", ['seen_on' => '2027-06-12', 'kind' => 'product', 'name' => $name, 'identifiers' => ['gtin' => $number]])->assertCreated()->json('data.id');
            $this->say('POST', "rivals/{$rival}/items/{$item}/prices", ['seen_on' => '2027-06-12', 'kind' => 'list', 'amount' => $amount, 'currency' => 'KWD', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra'])->assertSuccessful();
        }

        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think($this->known($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));

        return ['rival' => $rival];
    }

    private function askForKindOfRival(): ?string
    {
        return collect($this->say('GET', 'rivals')->assertOk()->json('data'))->firstWhere('id', $this->laid['rival'])['kind']['value'];
    }

    /** @return array<string, string> which of theirs stands beside ours, and by how much in a hundred it is above ours */
    private function askForComparison(): array
    {
        return collect($this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows'))->flatMap(static fn (array $row): array => array_filter($row['cells'], static fn (array $cell): bool => isset($cell['pair'])))
            ->mapWithKeys(static fn (array $cell): array => [$cell['item']['name'] => $cell['pair']['percent']])->all();
    }

    /** @return array{0: string, 1: list<string>} how they stand in the book, and what of theirs is laid beside ours */
    private function askForFollowed(): array
    {
        $listed = array_column($this->say('GET', 'rivals')->assertOk()->json('data'), 'id');
        $state = $this->say('GET', 'rivals/'.$this->laid['rival'])->assertOk()->json('data.state');
        $this->assertSame($state['value'] === 'confirmed', in_array($this->laid['rival'], $listed, true));
        $this->assertSame($state['value'] === 'excluded' ? 'Left out by the company profile' : 'Confirmed', $state['label']['text']);
        $beside = collect($this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows'))->flatMap(static fn (array $row): array => array_filter(array_column($row['cells'], 'item')));

        return [$state['value'], $beside->pluck('name')->unique()->values()->all()];
    }

    /** Our shop, where the shampoo is 2.500, and our films, read once. @return array<string, int> */
    private function layPlaces(): array
    {
        $this->web([
            'rosalie.example.test/' => ['body' => '<html lang="en"><head><title>Rosalie</title></head><body><h1>Rosalie</h1><p>Rosalie makes shampoo.</p><a href="/products/rose">Rose shampoo</a></body></html>'],
            'rosalie.example.test/products/rose' => self::shopPage('Rose shampoo 250 ml', '<p>A shampoo for every day. <button>Add to cart</button></p>', ['Rose shampoo 250 ml' => '2.500']),
            self::FEED => ['body' => '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns="http://www.w3.org/2005/Atom"><title>Our films</title><entry><id>yt:video:aa1</id><yt:videoId>aa1</yt:videoId><title>A day with us</title><link rel="alternate" href="https://www.youtube.com/watch?v=aa1"/><published>2027-06-01T09:00:00+00:00</published><updated>2027-06-01T09:00:00+00:00</updated></entry></feed>'],
        ]);

        return $this->unattended($this->ours, function (): array {
            $read = app(PresenceAtWork::class)->read($this->known($this->ours), now()->addMinutes(5)->toDateTimeImmutable());
            app(PresenceAtWork::class)->think($this->known($this->ours));

            return ['parts' => count($read)];
        });
    }

    /** Whether the page is said to ask another price than ours. */
    private function askForOurPage(): bool
    {
        return in_array('price_differs', $this->say('GET', 'presence/findings')->assertOk()->json('data.*.kind'), true);
    }

    /** @return list<string> the goals a campaign is advised for */
    private function askForCampaign(): array
    {
        return collect($this->say('GET', 'presence/advice?area=content')->assertOk()->json('data'))->where('kind', 'campaign_for_a_goal')
            ->map(static fn (array $one): string => collect(['More shops', 'Fewer returns'])->sole(static fn (string $goal): bool => str_contains($one['said']['text'], $goal)))->values()->all();
    }

    /** Two regions of two countries each. @return array<string, int> */
    private function layRegions(): array
    {
        $laid = [];

        foreach (['Gulf region' => ['BH' => 'Bahrain', 'OM' => 'Oman'], 'Middle Europe' => ['FR' => 'France', 'DE' => 'Germany']] as $region => $countries) {
            $above = $this->place('X'.$region[0], $region, 'economic_bloc');

            foreach ($countries as $country => $name) {
                $laid[$country] = (int) $this->place($country, $name, 'country', $above)->id;
            }
        }

        $this->unattended($this->ours, fn () => app(MarketsAtWork::class)->think($this->known($this->ours)));

        return $laid;
    }

    /** @return list<string> */
    private function askForMarkets(): array
    {
        return $this->say('GET', 'markets?state=suggested')->assertOk()->json('data.*.country');
    }

    /** Three prices for a cream in Oman, and two things people ask for there. @return array<string, int> */
    private function layDemand(): array
    {
        $market = $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'OM'])->assertCreated()->json('data.id');

        foreach (['4', '5', '9'] as $price) {
            $this->say('POST', "markets/{$market}/facts", ['measure' => 'price_level', 'offer_key' => 'offer:1', 'value' => $price, 'currency' => 'KWD', 'basis' => 'observed', 'seen_on' => '2027-06-10', 'source_name' => 'Shop '.$price])->assertCreated();
        }

        foreach (['Rose cream', 'Beard oil'] as $what) {
            $this->say('POST', "markets/{$market}/facts", ['topic' => 'demand', 'names' => [$what], 'text' => 'Seen', 'basis' => 'observed', 'seen_on' => '2027-06-10', 'source_name' => 'Fair'])->assertCreated();
        }

        $this->unattended($this->ours, fn () => app(MarketsAtWork::class)->think($this->known($this->ours)));

        return ['market' => $market];
    }

    private function askForStanding(): ?string
    {
        return $this->say('GET', "markets/{$this->laid['market']}/offers")->assertOk()->json('data.0.ours.stands.value');
    }

    /** @return array<string, string> */
    private function askForGaps(): array
    {
        return collect($this->say('GET', 'market-gaps?state=suggested')->assertOk()->json('data'))->mapWithKeys(static fn (array $one): array => [$one['subject'] => $one['kind']['value']])->sortKeys()->all();
    }

    /** Somebody wrote down a shop in Kuwait and what it costs. @return array<string, int> */
    private function layChance(): array
    {
        $one = $this->say('POST', 'opportunities', [
            'type' => 'market', 'scope' => 'market', 'title' => 'A shop there', 'title_ar' => 'متجر هناك', 'country' => 'KW', 'because' => 'Customers ask for it every week.', 'owner_id' => $this->insider->id,
        ])->assertCreated()->json('data');
        $this->say('PUT', "opportunities/{$one['id']}/says/cost", ['revision' => $one['revision'], 'state' => 'known', 'basis' => 'assumed', 'low' => '8000', 'high' => '9000', 'currency' => 'KWD'])->assertOk();

        return ['chance' => $one['id']];
    }

    /** @return array{0: string|null, 1: list<string>} how well it fits in a hundred, and what stands in its way */
    private function askForFit(): array
    {
        $told = $this->say('GET', "opportunities/{$this->laid['chance']}")->assertOk()->json('data');
        $fit = collect($told['score']['parts'])->firstWhere('key', 'fit')['value'];

        return [$fit === null ? null : (string) (int) $fit, array_map(static fn (array $one): string => (string) substr(strrchr($one['key'], '.'), 1), $told['score']['blockers'])];
    }

    /** Whether somebody found outside is somebody outside. Nothing is kept of the question. */
    private function askForParty(): bool
    {
        return $this->unattended($this->ours, fn (): bool => app(PartyBook::class)->whyLeftOut($this->known($this->ours), self::shore()) === null);
    }

    private static function shore(): PartyDraft
    {
        return new PartyDraft('Shore Trading', 'look', [PartyRole::SUPPLIER => [Said::of('strategy_core.because.one_source')]], Confidence::of('low', Said::of('strategy_core.because.one_source')), address: 'https://shore.example.test/');
    }

    /** Another company of the group, which sells in Kuwait. @return array<string, int> */
    private function laySister(): array
    {
        $this->writes($this->ownBooks, [Section::ACTIVITIES => [['activity:1', ['name' => 'Printing']]], Section::MARKETS => [['market:1', ['country' => 'KW', 'state' => 'present', 'name' => 'Kuwait']]]]);

        return ['company' => (int) $this->ownBooks->id];
    }

    /** @return list<string> */
    private function askForMeeting(): array
    {
        return $this->actingAs($this->insider)->getJson('/api/v1/strategy/group/ground?entities[]='.$this->ours->id.'&entities[]='.$this->ownBooks->id)->assertOk()->json('data.findings.*.kind');
    }

    private function askForHealth(): ?string
    {
        return $this->unattended($this->ours, fn (): ?string => StrategicHealth::businessModel($this->known($this->ours)));
    }

    /**
     * What everybody in the table has beside what is tried: a site and a channel of its own.
     *
     * @param  array<string, list<array{0: string, 1: array<string, mixed>}>>  $said
     * @return array<string, list<Statement>>
     */
    private static function statements(array $said): array
    {
        $said += [
            Section::ACTIVITIES => [['activity:1', ['name' => 'Personal care']]],
            Section::ASSETS => [
                ['assets.shop', ['id' => 1, 'kind' => 'website', 'address' => 'https://rosalie.example.test/', 'name' => 'Our shop', 'country' => 'KW', 'language' => 'en']],
                ['assets.films', ['id' => 2, 'kind' => 'youtube', 'address' => self::FILMS, 'name' => 'Our films']],
            ],
        ];

        return array_map(static fn (array $statements): array => array_map(static fn (array $one): Statement => new Statement($one[0], $one[1], Standing::OWNER_STATED, market: $one[1]['country'] ?? null, isPublic: true), $statements), $said);
    }

    private function place(string $country, string $name, string $level = 'country', ?Jurisdiction $above = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $level === 'country' ? $country : strtoupper(substr(md5($name), 0, 8)), 'name' => $name, 'level' => $level, 'country_code' => $country, 'parent_id' => $above?->id, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where, array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where, $with);
    }
}
