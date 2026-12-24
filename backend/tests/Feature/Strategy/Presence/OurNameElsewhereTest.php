<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Presence\HearsOfPresence;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Jobs\Strategy\TakeInAPageAboutUs;
use App\Models\StrategyMention;
use App\Models\StrategyParty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** What others write beside our name: a fact, a possible issue or a question, and never a verdict on anybody. */
final class OurNameElsewhereTest extends TestCase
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
    public function a_page_named_by_hand_is_kept_where_it_names_us_and_says_how_strong_its_signs_are(): void
    {
        $this->web([
            'bazaar.example.test/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '0.900', ['brand' => ['@type' => 'Brand', 'name' => 'Rosalie']])],
            'paper.example.test/soap' => ['body' => $this->page('Soap of the week', words: 'We tried Rosalie for a month. Each bar lasted three weeks.')],
            'other.example.test/lamp' => ['body' => $this->page('Lamps', words: 'A lamp for the table.')],
        ]);
        $this->present($this->ours);

        foreach (['https://bazaar.example.test/rose', 'https://paper.example.test/soap', 'https://other.example.test/lamp'] as $address) {
            $this->say('POST', 'mentions', ['address' => $address])->assertStatus(202);
        }

        $all = collect($this->say('GET', 'mentions')->assertOk()->assertJsonPath('meta.total', 2)->json('data'))->keyBy('host');
        $shop = $all['bazaar.example.test'];
        $this->assertSame(['shop', 'possible_issue', 'price_far_below', 'moderate', '0.900', true], [$shop['kind']['value'], $shop['nature']['value'], $shop['issue']['value'], $shop['strength']['value'], $shop['price']['amount'], $shop['asks_the_law']]);
        $this->assertStringContainsString('0.900 KWD', $shop['signs'][0]['text']);
        $this->assertSame(['fact', null], [$all['paper.example.test']['nature']['value'], $all['paper.example.test']['issue']]);
        $this->say('GET', 'evidence?of=mention&id='.$shop['id'])->assertOk()->assertJsonPath('data.rows.0.address', 'https://bazaar.example.test/rose');
        // Nothing it says calls anybody a forger, whatever the signs are.
        $this->assertDoesNotMatchRegularExpression('/fake|fraud|counterfeit|steal|illegal|مزي|مقلد|احتيال|غير قانوني/iu', json_encode([$all, __('strategy_presence', locale: 'en'), __('strategy_presence', locale: 'ar')], JSON_UNESCAPED_UNICODE));
        $this->say('POST', 'mentions', ['address' => self::SHOP.'products/rose'])->assertStatus(422)->assertJsonPath('problems.0', 'is_our_own_page');
        $this->say('POST', 'mentions', ['address' => 'https://10.0.0.1/'])->assertStatus(422)->assertJsonValidationErrors('address');
    }

    #[Test]
    public function an_address_written_like_ours_is_a_possible_issue_with_its_signs(): void
    {
        $this->certificateNames = ['rosalie-shop.test'];
        $this->web(['rosalie-shop.test/' => ['body' => $this->page('Rosalie', words: 'Welcome to Rosalie.', head: '<meta property="og:site_name" content="Rosalie">')]]);
        $this->present($this->ours, [Section::ASSETS => [$this->states('assets.shop', ['kind' => 'website', 'address' => 'https://rosalie.test/', 'name' => 'Our shop'])]]);
        $read = $this->readPage('https://rosalie-shop.test/');
        $this->assertNotNull($read->version, (string) $read->reason);
        TakeInAPageAboutUs::dispatchSync((int) $this->ours->id, (int) $read->version->id);
        $told = $this->say('GET', 'mentions')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $this->assertSame(['looks_like_our_site', 'possible_issue', 'moderate'], [$told['issue']['value'], $told['nature']['value'], $told['strength']['value']]);
    }

    #[Test]
    public function what_a_person_made_of_it_stays_and_the_law_is_only_a_link(): void
    {
        $this->web(['bazaar.example.test/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '0.900')]]);
        $this->present($this->ours);
        $this->say('POST', 'mentions', ['address' => 'https://bazaar.example.test/rose'])->assertStatus(202);
        $id = $this->say('GET', 'mentions?issue=any')->assertOk()->json('data.0.id');

        $this->say('POST', "mentions/{$id}/decision", ['state' => 'set_aside'])->assertStatus(422)->assertJsonValidationErrors('because');
        $this->say('POST', "mentions/{$id}/decision", ['state' => 'looked_at', 'because' => 'A sale of old stock.'])->assertOk()->assertJsonPath('data.state.value', 'looked_at')->assertJsonPath('data.decided_by', $this->insider->name);
        $this->say('PUT', "mentions/{$id}/law-link", ['link' => 'https://elsewhere.example.test/'])->assertStatus(422);
        $this->say('PUT', "mentions/{$id}/law-link", ['link' => '/legal/risks'])->assertOk()->assertJsonPath('data.law_link', '/legal/risks');
        $this->say('POST', "mentions/{$id}/party", ['name' => 'Bazaar'])->assertOk()->assertJsonPath('data.party.state', StrategyParty::SUGGESTED);

        // Seen again with the same question, it does not come back to somebody who has answered it.
        $this->travelTo('2027-06-20 06:00:00');
        $this->say('POST', 'mentions', ['address' => 'https://bazaar.example.test/rose'])->assertStatus(202);
        $this->say('GET', "mentions/{$id}")->assertOk()->assertJsonPath('data.state.value', 'looked_at')->assertJsonPath('data.last_seen_on', '2027-06-20')->assertJsonPath('data.first_seen_on', '2027-06-14');
    }

    #[Test]
    public function only_names_that_were_marked_public_are_searched_for_and_a_page_somebody_read_is_heard_of(): void
    {
        $this->web(['paper.example.test/soap' => ['body' => $this->page('Soap of the week', words: 'We tried Rosalie for a month.')]]);
        $this->present($this->ours, [Section::BRANDS => [$this->states('brands.rosalie', ['name' => 'Rosalie', 'role' => 'own_label'])], Section::IDENTITY => []]);
        $look = fn (): array => $this->unattended($this->ours, fn (): array => app(PresenceAtWork::class)->lookForMentions(app(CompanyKnowledge::class)->of($this->ours), '2027-W24', now()->addMinute()->toDateTimeImmutable()));
        $this->assertSame(['strategy_presence.turn.no_public_name'], array_map(static fn ($one): string => $one->key, $look()['could_not']));

        $this->present($this->ours);
        $this->assertSame(['strategy_presence.turn.search_no_provider'], array_map(static fn ($one): string => $one->key, $look()['could_not']));

        $version = $this->readPage('https://paper.example.test/soap')->version;
        Queue::fake([TakeInAPageAboutUs::class]);
        app(HearsOfPresence::class)->changed($this->ours, new Change(Change::PUBLIC, CarbonImmutable::now(), 'research_page_versions', (int) $version?->id));
        Queue::assertPushed(TakeInAPageAboutUs::class, fn (TakeInAPageAboutUs $job): bool => $job->versionId === $version?->id && $job->legalEntityId === $this->ours->id);
        Queue::assertPushedTimes(TakeInAPageAboutUs::class, 1);
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyMention::query()->count()));
    }
}
