<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** A site of the company is read like a stranger would read it and held against what the company says of itself. */
final class ReadingOurSitesTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES]);
        $this->travelTo('2027-06-14 06:00:00');
    }

    #[Test]
    public function a_shop_is_gone_through_and_nobody_ever_asks_for_a_cart_a_checkout_or_an_account(): void
    {
        $this->web($this->shop());
        $this->present($this->ours);
        $told = $this->lookAround();

        $this->assertSame([1, 8, 0], [$told['sites'], $told['pages'], $told['found']], json_encode([$told, $this->say('GET', 'findings')->json('data.*.said.text')]));
        $asked = implode("\n", $this->asked());
        $this->assertStringContainsString('/products/rose', $asked);
        $this->assertDoesNotMatchRegularExpression('#/(cart|checkout|account)#', $asked);

        $site = $this->placeOf('site');
        $this->say('GET')->assertOk()->assertJsonPath('data.sites.0.pages_read', 8)->assertJsonPath('data.sites.0.is_walk_whole', true)->assertJsonPath('data.sites.0.answered.percent', '100')->assertJsonPath('data.open_findings.critical', 0);
        $this->say('GET', "sites/{$site->id}")->assertOk()->assertJsonPath('data.availability.visits', 1)->assertJsonPath('data.speed.said.text', __('strategy_presence.speed.in_a_laboratory', locale: 'en'))
            ->assertJsonPath('data.beside_peers.said.text', __('strategy_presence.peers.none_confirmed', locale: 'en'));
        $pages = $this->say('GET', "sites/{$site->id}/pages?kind=product")->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(['2.500', 'KWD'], [$pages[0]['products'][0]['price']['amount'], $pages[0]['products'][0]['price']['currency']]);
    }

    #[Test]
    public function what_a_page_says_is_held_against_the_catalogue_and_the_profile(): void
    {
        $this->web($this->shop([
            'rosalie.example.test/products/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900', words: 'It cures eczema within a week. <button>Add to cart</button>')],
            'rosalie.example.test/products/lily' => ['status' => 404],
        ]));
        $this->present($this->ours);
        $this->lookAround();

        $found = collect($this->say('GET', 'findings')->assertOk()->json('data'))->keyBy('kind');
        $this->assertEqualsCanonicalizing(['price_differs', 'page_is_gone', 'claim_for_the_law', 'says_nothing_of_what_sets_it_apart', 'article_not_seen'], $found->keys()->all(), json_encode($found->pluck('said.text')));
        $price = $found['price_differs'];
        $this->assertSame(['high', 'fact', 'high'], [$price['severity'], $price['nature']['value'], $price['confidence']['level']]);
        $this->assertStringContainsString('2.900', $price['said']['text']);
        $this->assertStringContainsString('2.500', $price['said']['text_ar']);
        // A sentence about health is asked about and not judged.
        $this->assertSame(['question', true], [$found['claim_for_the_law']['nature']['value'], $found['claim_for_the_law']['asks_the_law']]);
        $this->say('GET', 'evidence?of=finding&id='.$price['id'])->assertOk()->assertJsonPath('data.rows.0.address', 'https://rosalie.example.test/products/rose');
        $this->say('GET', 'advice')->assertOk()->assertJsonPath('data.0.priority', 1);
        $this->assertContains('say_one_price', $this->say('GET', 'advice?area=site')->json('data.*.kind'));

        // Put right, it is gone after the next reading, and nobody has to say so.
        $this->travelTo('2027-06-22 06:00:00');
        $this->web($this->shop());
        $this->lookAround();
        $this->assertSame([], $this->say('GET', 'findings')->assertOk()->json('data.*.said.text'));
        $this->say('GET', 'findings?state=cleared&kind=price_differs')->assertOk()->assertJsonPath('data.0.cleared_on', '2027-06-22');
        $this->assertNotContains('say_one_price', $this->say('GET', 'advice?area=site')->json('data.*.kind'));
        $this->say('GET', 'advice?state=past')->assertOk()->assertJsonPath('data.0.state.value', 'past');
    }

    #[Test]
    public function a_site_that_does_not_answer_is_counted_over_our_own_visits_and_becomes_urgent_the_second_time(): void
    {
        $this->web($this->shop());
        $this->present($this->ours);
        $this->lookAround();
        $knock = fn (): array => $this->unattended($this->ours, fn (): array => app(PresenceAtWork::class)->knock(app(CompanyKnowledge::class)->of($this->ours), now()->format('Y-m-d\TH'), now()->addMinute()->toDateTimeImmutable()));

        $this->travelTo('2027-06-14 12:00:00');
        $this->web(['rosalie.example.test/' => ['status' => 503]]);
        $this->assertSame(['asked' => 1, 'silent' => 1, 'is_over' => false], $knock());
        $this->say('GET', 'findings')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.kind', 'site_does_not_answer')->assertJsonPath('data.0.severity', 'high');

        $this->travelTo('2027-06-14 18:00:00');
        $knock();
        $site = $this->say('GET', 'sites/'.$this->placeOf('site')->id)->assertOk()->assertJsonPath('data.availability.visits', 3)->assertJsonPath('data.availability.answered', 1)->assertJsonPath('data.availability.percent', '33');
        $this->assertNotNull($site->json('data.availability.last_failures.0.reason.text_ar'));
        $this->say('GET', 'findings')->assertOk()->assertJsonPath('data.0.severity', 'critical');

        $this->travelTo('2027-06-15 00:00:00');
        $this->web($this->shop());
        $knock();
        $this->say('GET', 'findings')->assertOk()->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_site_stands_beside_confirmed_competitors_with_what_was_read_of_theirs(): void
    {
        $this->web([...$this->shop(), 'quay.example.test/' => ['body' => '<html><body><h1>Quay</h1><a href="/products/lamp">Lamp</a></body></html>'],
            'quay.example.test/products/lamp' => ['body' => '<html><body><h1>Lamp</h1><p>A lamp for the table.</p></body></html>']]);
        $this->unattended($this->ours, function (): void {
            foreach (['Quay Goods' => [StrategyParty::CONFIRMED, 'https://quay.example.test/'], 'Dune Goods' => [StrategyParty::SUGGESTED, 'https://dune.example.test/']] as $name => [$state, $address]) {
                $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => $name, 'address' => $address, 'domain' => parse_url($address, PHP_URL_HOST), 'state' => $state, 'found_by' => 'person', 'confidence' => ['level' => 'low', 'because' => []],
                    ...$state === StrategyParty::CONFIRMED ? ['decided_by' => $this->owner->id, 'decided_at' => now()] : []]);
                StrategyPartyRole::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'why' => []]);
            }
        });
        $this->present($this->ours);
        $this->lookAround();

        $beside = $this->say('GET', 'sites/'.$this->placeOf('site')->id)->assertOk()->json('data.beside_peers');
        $this->assertSame(['Quay Goods'], array_column($beside['peers'], 'name'));
        $described = collect($beside['measures'])->keyBy('key')['described'];
        $this->assertSame(['100', 1, 'better'], [$described['ours']['value'], $described['among'], $described['stands']]);
        $this->assertStringNotContainsString('dune.example.test', implode("\n", $this->asked()));
        // What is wrong on their site is theirs, and nothing we would tell them or anybody.
        $this->say('GET', 'findings?state=all')->assertOk()->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function where_every_competitor_has_what_we_have_we_stand_alike(): void
    {
        $page = static fn (string $name): array => ['body' => "<html><head><title>{$name}</title><meta name=\"description\" content=\"Lamps and chairs for the house.\"></head><body><h1>{$name}</h1></body></html>"];
        $this->web([...$this->shop(), 'quay.example.test/' => $page('Quay'), 'dune.example.test/' => $page('Dune')]);
        $this->unattended($this->ours, function (): void {
            foreach (['Quay Goods' => 'https://quay.example.test/', 'Dune Goods' => 'https://dune.example.test/'] as $name => $address) {
                $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => $name, 'address' => $address, 'domain' => parse_url($address, PHP_URL_HOST), 'state' => StrategyParty::CONFIRMED, 'found_by' => 'person', 'confidence' => 'high',
                    'decided_by' => $this->owner->id, 'decided_at' => now()]);
                StrategyPartyRole::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'why' => []]);
            }
        });
        $this->present($this->ours);
        $this->lookAround();

        $described = collect($this->say('GET', 'sites/'.$this->placeOf('site')->id)->assertOk()->json('data.beside_peers.measures'))->keyBy('key')['described'];
        $this->assertSame(['100', 2, 100, 'alike'], [$described['ours']['value'], $described['among'], $described['middle'], $described['stands']]);
    }

    #[Test]
    public function how_a_page_is_made_and_until_when_the_site_proves_who_it_is_are_told_with_how_many_pages(): void
    {
        $this->certificateDays = 5;
        $this->travelBack();
        $bare = '<!doctype html><html><head><title>Lily soap 100 g</title></head><body><p>A soap for every day.</p><img src="/a.png"><img src="/b.png" alt="A bar of soap"><form><input name="size"></form></body></html>';
        $this->web($this->shop(['rosalie.example.test/products/lily' => ['body' => $bare], 'rosalie.example.test/products/rose' => ['body' => str_replace('Rose shampoo 250 ml</title>', 'Lily soap 100 g</title>', $this->article('Rose shampoo 250 ml', '6291041500213', '2.500'))]]));
        $this->present($this->ours);
        $this->lookAround();

        $found = collect($this->say('GET', 'findings')->assertOk()->json('data'))->keyBy('kind');
        $this->assertSame('high', $found['certificate_ends']['severity']);
        $this->assertStringContainsString(now()->addDays(5)->isoFormat('D MMMM YYYY'), $found['certificate_ends']['said']['text']);
        $this->assertStringContainsString('1 of 2 article pages', $found['no_product_data']['said']['text']);
        $this->assertStringContainsString('1 of 2 pictures', $found['images_without_words']['said']['text']);
        $this->assertStringContainsString('1 of 1 fields', $found['fields_without_label']['said']['text']);
        $this->assertArrayHasKey('pages_share_a_title', $found->all());
        // One page of eight is not what somebody has to hear of first.
        $this->assertArrayNotHasKey('pages_without_description', $found->all());
        $page = collect($this->say('GET', 'sites/'.$this->placeOf('site')->id.'/pages')->json('data'))->firstWhere('address', 'https://rosalie.example.test/products/lily');
        $this->assertSame([null, false, 2, 1], [$page['build']['description'], $page['build']['fits_small_screens'], $page['build']['images'], $page['build']['images_without_words']]);
    }

    #[Test]
    public function a_profile_without_an_address_begins_nothing_and_says_so(): void
    {
        $this->web([]);
        $this->present($this->ours, [Section::ASSETS => []]);
        $this->lookAround();
        $this->assertSame([], $this->asked());
        $this->say('GET')->assertOk()->assertJsonPath('data.readiness.state', 'missing')->assertJsonPath('data.sites', [])->assertJsonPath('data.score', null);
    }
}
