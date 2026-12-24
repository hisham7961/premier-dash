<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\ResearchObservation;
use App\Models\StrategyMention;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyPresenceFinding as Finding;
use App\Models\StrategySiteCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** What is told of our name and our pages: to whom, on what it rests, and for how long an answer of a person holds. */
final class WhatADecisionCoversTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    private const ROSE = 'rosalie.example.test/products/rose';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
    }

    #[Test]
    public function what_a_person_set_aside_is_asked_again_at_another_price_and_not_at_the_same(): void
    {
        $this->shopWith(price: '2.900');
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->findingOf('price_differs')['id'];
        $this->say('POST', "findings/$id/decision", ['decision' => 'set_aside', 'because' => 'The new price of 2.900 is right.'])->assertOk();

        $this->weekLater('2027-06-22');
        $this->say('GET', "findings/$id")->assertOk()->assertJsonPath('data.state.value', 'set_aside')->assertJsonPath('data.last_seen_on', '2027-06-22');

        $this->shopWith(price: '0.290');
        $this->weekLater('2027-06-30');
        $this->say('GET', "findings/$id")->assertOk()->assertJsonPath('data.state.value', 'open')->assertJsonPath('data.because', null)->assertJsonPath('data.first_seen_on', '2027-06-30');
        $this->assertDatabaseHas('audit_logs', ['action' => 'strategy.presence_finding.became_another']);
    }

    #[Test]
    public function the_answer_of_the_law_to_one_claim_is_no_answer_to_another(): void
    {
        $this->shopWith(words: 'No added colour. It treats dry hair.');
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->findingOf('claim_for_the_law')['id'];
        $this->say('PUT', "findings/$id/law-link", ['link' => '/legal/matters/7'])->assertOk();
        $this->say('POST', "findings/$id/decision", ['decision' => 'set_aside', 'because' => 'Allowed for dry hair.'])->assertOk();

        // The sentence beside it is another one, and the claim is the same.
        $this->shopWith(words: 'No colour at all. It treats dry hair.');
        $this->weekLater('2027-06-22');
        $this->say('GET', "findings/$id")->assertOk()->assertJsonPath('data.state.value', 'set_aside')->assertJsonPath('data.law_link', '/legal/matters/7');

        // A second claim of the same kind further down is a new question as well.
        $this->shopWith(words: 'No colour at all. It treats dry hair. It cures cancer.');
        $this->weekLater('2027-06-30');
        $one = $this->say('GET', "findings/$id")->assertOk()->json('data');
        $this->assertSame(['open', null, null], [$one['state']['value'], $one['because'], $one['law_link']]);
        $this->assertStringContainsString('cures cancer', $one['said']['text']);
    }

    #[Test]
    public function an_outage_that_was_set_aside_is_over_with_it_and_the_next_one_is_told(): void
    {
        $this->shopWith();
        $this->present($this->ours);
        $this->lookAround();
        $knock = fn (string $at) => $this->unattended($this->ours, function () use ($at): void {
            $this->travelTo($at);
            app(PresenceAtWork::class)->knock(app(CompanyKnowledge::class)->of($this->ours), substr($at, 5, 8), now()->addMinute()->toDateTimeImmutable());
        });
        $this->web(['rosalie.example.test/' => ['status' => 503]]);
        $knock('2027-06-14 12:00:00');
        $id = $this->findingOf('site_does_not_answer')['id'];
        $this->say('POST', "findings/$id/decision", ['decision' => 'set_aside', 'because' => 'We are moving the shop today.'])->assertOk();
        $knock('2027-06-14 18:00:00');
        $this->say('GET', "findings/$id")->assertOk()->assertJsonPath('data.state.value', 'set_aside');
        $this->shopWith();
        $knock('2027-06-15 00:00:00');
        $this->web(['rosalie.example.test/' => ['status' => 503]]);
        $knock('2027-06-18 00:00:00');
        $this->say('GET', "findings/$id")->assertOk()->assertJsonPath('data.state.value', 'open')->assertJsonPath('data.because', null);
    }

    #[Test]
    public function a_listing_that_was_dealt_with_is_looked_at_again_at_another_price(): void
    {
        $listed = fn (string $price) => $this->web([...$this->shop(), 'one.test/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', $price)]]);
        $listed('0.900');
        $this->present($this->ours);
        $id = $this->mention('https://one.test/rose')->id;
        $this->scout('2027-06-21');
        $this->say('GET', "mentions/$id")->assertOk()->assertJsonPath('data.issue.value', 'price_far_below');
        $this->say('POST', "mentions/$id/decision", ['state' => 'looked_at', 'because' => 'Old stock, two bottles.'])->assertOk();
        $this->say('PUT', "mentions/$id/law-link", ['link' => '/legal/matters/9'])->assertOk();
        $this->scout('2027-06-28');
        $this->say('GET', "mentions/$id")->assertOk()->assertJsonPath('data.state.value', 'looked_at')->assertJsonPath('data.last_seen_on', '2027-06-28');
        $listed('0.200');
        $this->scout('2027-07-05');
        $this->say('GET', "mentions/$id")->assertOk()->assertJsonPath('data.state.value', 'open')->assertJsonPath('data.because', null)->assertJsonPath('data.law_link', '/legal/matters/9');
    }

    #[Test]
    public function pages_that_are_gone_take_their_turn_and_the_others_are_looked_at_again(): void
    {
        $this->web([...$this->shop(), 'two.test/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '0.500')]]);
        $this->present($this->ours);

        foreach (range(1, 10) as $n) {
            $this->mention("https://one.test/$n", ['last_seen_on' => '2027-05-01', 'issue' => 'concern', 'nature' => 'possible_issue']);
        }

        $living = $this->mention('https://two.test/rose', ['price' => '2.500', 'price_currency' => 'KWD', 'last_seen_on' => '2027-06-01'])->id;
        $this->scout('2027-06-21');
        $this->scout('2027-06-28');
        $this->say('GET', "mentions/$living")->assertOk()->assertJsonPath('data.price.amount', '0.500')->assertJsonPath('data.issue.value', 'price_far_below')->assertJsonPath('data.last_seen_on', '2027-06-28');
    }

    #[Test]
    public function advice_that_was_done_and_is_seen_again_is_proposed_anew_under_nobodys_name(): void
    {
        $this->shopWith(price: '2.900');
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->say('GET', 'advice?area=site')->json('data.0.id');
        $this->say('POST', "advice/$id/state", ['state' => 'taken'])->assertOk();
        $done = $this->say('POST', "advice/$id/state", ['state' => 'done', 'because' => 'The price is right now.'])->assertOk();
        $this->assertNotNull($done->json('data.decided_by'));

        $this->weekLater('2027-07-20');
        $this->say('GET', "advice/$id")->assertOk()->assertJsonPath('data.state.value', 'proposed')->assertJsonPath('data.decided_by', null)->assertJsonPath('data.decided_at', null)->assertJsonPath('data.because', null);
    }

    #[Test]
    public function the_mark_for_the_law_stays_on_words_that_need_it_and_somebody_works_from(): void
    {
        $this->shopWith(price: '2.900');
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->say('GET', 'advice?area=site')->json('data.0.id');
        $this->say('PUT', "advice/$id/draft", ['text' => 'It cures eczema, clinically proven.', 'language' => 'en'])->assertOk()->assertJsonPath('data.asks_the_law', true);

        foreach (['2027-06-15', '2027-06-16'] as $day) {
            $this->weekLater($day);
            $this->say('GET', "advice/$id")->assertOk()->assertJsonPath('data.asks_the_law', true)->assertJsonPath('data.draft.text', 'It cures eczema, clinically proven.');
            $this->say('POST', "advice/$id/state", ['state' => 'taken']);
        }

        // Whoever takes the claim out of a draft nobody took up yet has nothing left to ask.
        $this->say('POST', "advice/$id/state", ['state' => 'dropped', 'because' => 'Not now.'])->assertOk();
        $this->say('PUT', "advice/$id/draft", ['text' => 'A soap for every day.', 'language' => 'en'])->assertOk();
        $this->weekLater('2027-06-17');
        $this->say('GET', "advice/$id")->assertOk()->assertJsonPath('data.asks_the_law', false);
    }

    #[Test]
    public function what_is_held_against_a_withheld_article_is_told_to_nobody_who_may_not_read_that_article(): void
    {
        $this->web($this->shop([
            self::ROSE => ['body' => $this->article('Secret launch 250 ml', '6291041500213', '2.900', ['offers' => ['@type' => 'Offer', 'price' => '2.900', 'priceCurrency' => 'KWD', 'priceValidUntil' => '2027-01-01', 'availability' => 'https://schema.org/OutOfStock']], words: 'Nice. <button>Add to cart</button>')],
            'one.test/rose' => ['body' => $this->article('Secret launch 250 ml', '6291041500213', '0.200')],
        ]));
        $offer = new Statement('offer:1', ['name' => 'Rose shampoo 250 ml', 'name_ar' => 'شامبو الورد', 'kind' => 'product', 'brand_id' => 1, 'gtin' => '6291041500213', 'features' => ['margin of sixty percent'],
            'published' => [['price' => '2.500', 'currency' => 'KWD', 'country' => 'KW', 'on' => '2027-05-01']]], Standing::OWNER_STATED, needs: [P::STRATEGY_VIEW_FINANCE]);
        $this->present($this->ours, [Section::OFFERS => [$offer]]);
        $listing = $this->mention('https://one.test/rose')->id;
        $this->lookAround();
        $this->scout('2027-06-21');

        $kept = $this->unattended($this->ours, static fn (): array => Finding::query()->whateverItNeeds()->whereNotNull('offer_key')->get()->mapWithKeys(static fn (Finding $one): array => [$one->kind => $one->needs])->all());
        $this->assertEqualsCanonicalizing(['price_differs', 'price_is_out_of_date', 'shown_as_sold_out', 'says_nothing_of_what_sets_it_apart'], array_keys($kept));
        $this->assertSame([[P::STRATEGY_VIEW_FINANCE]], array_values(array_unique(array_values($kept), SORT_REGULAR)));

        foreach (['findings', 'advice', 'mentions'] as $where) {
            $told = (string) $this->say('GET', $where)->assertOk()->getContent();
            $this->assertStringNotContainsString('margin of sixty', $told, $where);
            $this->assertStringNotContainsString('Rose shampoo', $told, $where);
            $this->assertStringNotContainsString('2.500', $told, $where);
        }

        $this->say('GET', "mentions/$listing")->assertNotFound();
    }

    #[Test]
    public function a_claim_is_quoted_in_its_own_words_and_never_in_those_of_a_customer(): void
    {
        $this->shopWith(words: 'No added colour. Review by Fatima Al-Invented, Salmiya: it cures my eczema and my son too.');
        $this->present($this->ours);
        $this->lookAround();
        $one = $this->findingOf('claim_for_the_law');
        $this->assertSame('strategy_presence.found.claim_for_the_law_unquoted', $one['said']['key']);
        $kept = $this->unattended($this->ours, static fn (): string => json_encode([StrategySiteCheck::query()->pluck('found')->all(), Finding::query()->pluck('said')->all()], JSON_THROW_ON_ERROR));

        foreach (['Fatima', 'Salmiya', 'eczema'] as $word) {
            $this->assertStringNotContainsString($word, $kept);
            $this->assertStringNotContainsString($word, (string) $this->say('GET', 'findings')->getContent());
        }

        $this->shopWith(words: 'No added colour. Sold by Rosalie for ten years, it treats dry hair, and smells of roses.');
        $this->weekLater('2027-06-22');
        $this->assertStringContainsString('"treats dry hair"', $this->findingOf('claim_for_the_law')['said']['text']);
    }

    #[Test]
    public function a_price_without_tax_is_a_possible_issue_and_no_sure_difference(): void
    {
        $offer = static fn (array $with): array => ['offers' => ['@type' => 'Offer', 'availability' => 'https://schema.org/InStock', ...$with]];
        $this->web([...$this->shop([
            self::ROSE => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '', $offer(['priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => '2.174', 'priceCurrency' => 'KWD', 'valueAddedTaxIncluded' => false]]))],
            'rosalie.example.test/products/lily' => ['body' => $this->article('Lily soap 100 g', '4006381333931', '', $offer(['price' => '1.100', 'priceCurrency' => 'KWD', 'valueAddedTaxIncluded' => true]))],
        ]), 'one.test/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '', $offer(['price' => '1.000', 'priceCurrency' => 'KWD', 'valueAddedTaxIncluded' => 'false']))]]);
        $this->present($this->ours);
        $listing = $this->mention('https://one.test/rose')->id;
        $this->lookAround();
        $told = collect($this->say('GET', 'findings')->json('data'))->where('kind', 'price_differs')->mapWithKeys(static fn (array $one): array => [$one['offer'] => [$one['nature']['value'], $one['confidence']['level']]])->all();
        ksort($told);
        $this->assertSame(['offer:1' => ['possible_issue', 'low'], 'offer:2' => ['fact', 'high']], $told);
        $this->assertSame([[Observation::WITHOUT_TAX]], ResearchObservation::query()->where('attribute', 'price')->where('number', '2.174')->get()->pluck('doubts')->unique()->values()->all());

        $this->scout('2027-06-21');
        $one = $this->say('GET', "mentions/$listing")->assertOk()->json('data');
        $this->assertSame(['price_far_below', 'weak'], [$one['issue']['value'], $one['strength']['value']]);
        $this->assertContains('strategy_presence.signs.without_tax', array_column($one['signs'], 'key'));
    }

    #[Test]
    public function a_competitor_counts_for_as_long_as_somebody_confirms_it(): void
    {
        $this->web([...$this->shop(), 'two.test/' => ['body' => $this->page('Two', ['/products/a' => 'A'])], 'two.test/products/a' => ['body' => $this->article('A', '1', '2')]]);
        $this->present($this->ours);
        $party = $this->unattended($this->ours, function (): StrategyParty {
            $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Two', 'address' => 'https://two.test/', 'domain' => 'two.test', 'state' => 'confirmed', 'found_by' => 'person', 'confidence' => ['level' => 'low', 'because' => []], 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'why' => []]);

            return $party;
        });
        $this->lookAround();
        $site = $this->placeOf('site')->id;
        $beside = $this->say('GET', "sites/$site")->assertOk()->json('data.beside_peers.peers');
        $this->assertSame(['Two'], array_column($beside, 'name'));
        $this->unattended($this->ours, fn () => app(PartyBook::class)->reject($party, $this->owner, 'It sells something else.'));

        $this->assertSame([], $this->say('GET', "sites/$site")->json('data.beside_peers.peers'));
        $this->assertSame('strategy_presence.score.unknown.no_peer', $this->say('GET', 'score')->json('data.basis.position.said.key'));
        $this->say('POST', 'places/'.$beside[0]['place_id'].'/look')->assertNotFound();
    }

    #[Test]
    public function ratings_are_those_of_lately_once_a_shop_and_without_a_listing_under_question(): void
    {
        $this->web($this->shop());
        $this->present($this->ours);
        $rated = ['rating' => '4', 'rating_of' => '5', 'rating_count' => 60, 'named' => ['brand:1', 'offer:1'], 'last_seen_on' => '2027-06-10'];
        $this->mention('https://one.test/en/rose', $rated);
        $this->mention('https://one.test/ar/rose', [...$rated, 'rating' => '3', 'rating_count' => 50, 'last_seen_on' => '2027-06-01']);
        $this->mention('https://two.test/rose', [...$rated, 'rating' => '5', 'rating_count' => 20]);
        $this->mention('https://three.test/rose', [...$rated, 'rating' => '1.5', 'rating_count' => 200, 'issue' => 'price_far_below', 'nature' => 'possible_issue', 'strength' => 'moderate']);
        $this->mention('https://four.test/rose', [...$rated, 'rating' => '1', 'rating_count' => 100, 'first_seen_on' => '2025-01-01', 'last_seen_on' => '2025-06-01']);
        $basis = $this->say('GET', 'score')->assertOk()->json('data');
        // By hand: (60 × 3/4 + 20 × 4/4) / 80 = 65 / 80.
        $this->assertSame([80, '81.25'], [$basis['basis']['feedback']['some'], array_column($basis['score']['parts'], 'value', 'key')['feedback']]);
    }

    #[Test]
    public function each_day_of_the_score_names_the_parts_that_were_known(): void
    {
        $this->shopWith();
        $this->present($this->ours);
        $this->lookAround();
        $this->assertSame(['content', 'sites', 'visibility'], $this->say('GET', 'score')->assertOk()->json('data.trend.points.0.known'));
    }

    private function shopWith(string $price = '2.500', string $words = 'No added colour.'): void
    {
        $this->web($this->shop([self::ROSE => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', $price, words: $words.' <button>Add to cart</button>')]]));
    }

    private function weekLater(string $day): void
    {
        $this->travelTo($day.' 06:00:00');
        $this->lookAround();
    }

    /** @return array<string, mixed> */
    private function findingOf(string $kind): array
    {
        return collect($this->say('GET', 'findings')->assertOk()->json('data'))->firstWhere('kind', $kind);
    }

    private function scout(string $day): void
    {
        $this->travelTo($day.' 06:00:00');
        $this->unattended($this->ours, fn (): array => app(PresenceAtWork::class)->lookForMentions(app(CompanyKnowledge::class)->of($this->ours), $day, now()->addMinutes(5)->toDateTimeImmutable()));
    }

    /** @param  array<string, mixed>  $with */
    private function mention(string $address, array $with = []): StrategyMention
    {
        return $this->unattended($this->ours, fn (): StrategyMention => StrategyMention::query()->create([
            'legal_entity_id' => $this->ours->id, 'address' => $address, 'address_digest' => hash('sha256', $address), 'host' => (string) parse_url($address, PHP_URL_HOST), 'kind' => 'shop', 'nature' => 'fact', 'strength' => 'strong',
            'signs' => [], 'named' => ['brand:1'], 'concerns' => [], 'first_seen_on' => '2027-01-14', 'last_seen_on' => '2027-05-14', 'found_by' => 'person', 'state' => 'open', ...$with,
        ]));
    }
}
