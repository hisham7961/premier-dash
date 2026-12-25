<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Watching\LookInTheCenter;
use App\Domain\Strategy\Watching\Watchlists;
use App\Domain\Strategy\Watching\WatchVisits;
use App\Jobs\Strategy\CarryOnResearch;
use App\Jobs\Strategy\LookAgain;
use App\Models\StrategyFind;
use App\Models\StrategyResearchRun;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\Support\StrategyRecords\Look;
use Tests\TestCase;

/** What is asked, found and followed, over its addresses: who may, what comes back, and what is refused. */
final class LookAddressesTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    private const LIST = [
        'name' => 'Rivals', 'about' => 'company', 'priority' => 'normal', 'tells_from' => 'major', 'threshold' => '5', 'countries' => [], 'languages' => ['en'], 'left_out' => [], 'follows_suggestions' => false,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->web(['shop.example.test/' => self::shopPage('Lamia Beauty', '<p>Cosmetics for every day in Kuwait. Lipstick and face cream, more cosmetics, lipstick.</p>', ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://shop.example.test/']]);
        $this->profile($this->ours, self::aShop());
    }

    #[Test]
    public function research_is_planned_asked_for_and_read_with_the_words_it_used(): void
    {
        Queue::fake([CarryOnResearch::class]);
        $this->actingAs($this->owner);
        $this->getJson($this->at('research'))->assertOk()->assertJsonPath('data.readiness.state', 'ready')->assertJsonPath('data.public_words.0.key', 'brand:1')->assertJsonPath('data.limits.most.searches', 20);
        $plan = $this->postJson($this->at('research/plan'), ['kind' => 'supplier', 'languages' => ['en']])->assertOk()->json('data');
        $this->assertSame([true, 'profile'], [$plan['may_begin'], $plan['searches'][0]['origin'][0]['from']['code']]);

        $this->postJson($this->at('research/runs'), ['kind' => 'supplier', 'words' => ['lipstick for 45,000 KWD']])->assertStatus(422)
            ->assertJsonPath('problems.0', 'words_hold_a_figure')->assertJsonPath('stopped.0.text', 'lipstick for 45,000 KWD');
        $this->postJson($this->at('research/runs'), ['kind' => 'spy'])->assertStatus(422)->assertJsonValidationErrors('kind');

        $run = $this->postJson($this->at('research/runs'), ['kind' => 'supplier', 'languages' => ['en']])->assertCreated()->assertJsonPath('data.state.code', 'waiting')->json('data.id');
        $this->postJson($this->at('research/runs'), ['kind' => 'supplier', 'languages' => ['en']])->assertOk()->assertJsonPath('meta.is_new', false)->assertJsonPath('data.id', $run);
        Queue::assertPushed(CarryOnResearch::class, 1);
        $this->getJson($this->at('research/runs/'.$run))->assertOk()->assertJsonPath('data.steps_in_order.0.search.words', 'Cosmetics retail supplier Kuwait');
        $this->getJson($this->at('research/searches?run_id='.$run))->assertOk()->assertJsonPath('data.0.run_id', $run);
        $this->postJson($this->at("research/runs/{$run}/stop"))->assertOk()->assertJsonPath('data.reason.code', 'stopped_by_a_person');
        $this->postJson($this->at("research/runs/{$run}/stop"))->assertStatus(409);
        $this->assertDatabaseHas('audit_logs', ['action' => 'strategy.research.stopped']);
    }

    #[Test]
    public function a_worker_carries_out_what_was_asked_and_nothing_where_the_center_is_off(): void
    {
        $this->actingAs($this->owner);
        $this->postJson($this->at('research/runs'), ['kind' => 'competitor', 'words' => ['cosmetics']])->assertCreated();
        $run = $this->unattended($this->ours, fn () => StrategyResearchRun::query()->firstOrFail());
        $this->assertSame([StrategyResearchRun::FINISHED, (int) $this->owner->id], [$run->state, (int) $run->asked_by]);

        $list = $this->postJson($this->at('watchlists'), self::LIST)->assertCreated()->json('data.id');
        $item = $this->postJson($this->at("watchlists/{$list}/items"), ['kind' => 'site', 'name' => 'Lamia', 'address' => 'https://shop.example.test/'])->assertCreated()->json('data.id');
        $this->postJson($this->at("watched/{$item}/look"))->assertStatus(202);
        $this->getJson($this->at('watched/'.$item))->assertOk()->assertJsonPath('data.visits', 1)->assertJsonPath('data.stands.code', 'fresh')->assertJsonFragment(['about' => 'Lipstick', 'value' => '5'])->assertJsonFragment(['decimals' => 3]);

        $this->turnFor($this->ours, false);
        LookAgain::dispatchSync((int) $this->ours->id, $item, (int) $this->owner->id);
        $this->assertSame(1, $this->unattended($this->ours, fn () => StrategyWatchItem::query()->find($item)->visits));
    }

    #[Test]
    public function a_find_is_opened_with_its_reasons_and_decided_about(): void
    {
        $this->look($this->ours, new Aim('competitor', words: ['cosmetics']));
        $this->actingAs($this->owner);
        $id = $this->getJson($this->at('finds?strength=strong&decision=suggested&kind=competitor'))->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $one = $this->getJson($this->at('finds/'.$id))->assertOk()->json('data');
        $this->assertSame(['Lamia Beauty', 'strong', 'suggested'], [$one['name'], $one['strength']['code'], $one['decision']['code']]);
        $this->assertNotSame([], $one['evidence']['rows']);
        $this->assertSame('https://shop.example.test/', $one['evidence']['rows'][0]['address']);
        $this->assertNotNull($one['score']['parts'][0]['title']);
        $this->assertContains('Lipstick is given as “in stock”.', array_column(array_filter(array_column($one['evidence']['rows'], 'said')), 'text'), 'What a page says to programs is told to a reader in words.');
        $this->assertContains('in stock', array_column(array_filter(array_column(array_merge(...array_column($one['claims'], 'values')), 'said')), 'en'));

        $this->postJson($this->at("finds/{$id}/corrections"), ['evidence_id' => $one['evidence']['rows'][0]['id'], 'right' => '4.500', 'because' => 'Seen in the shop'])->assertOk();
        $this->postJson($this->at("finds/{$id}/corrections"), ['evidence_id' => 999999, 'because' => 'No such thing'])->assertStatus(422)->assertJsonPath('problems.0', 'evidence_not_of_this');
        $this->postJson($this->at("finds/{$id}/reject"), [])->assertStatus(422)->assertJsonValidationErrors('because');
        $this->postJson($this->at("finds/{$id}/confirm"), [])->assertOk()->assertJsonPath('data.decision.code', 'confirmed');
        $this->postJson($this->at("finds/{$id}/confirm"), [])->assertStatus(409);
        $this->postJson($this->at("finds/{$id}/watch"), [])->assertOk()->assertJsonPath('data.state.code', 'watched');
    }

    #[Test]
    public function a_list_is_made_filled_changed_and_put_to_rest(): void
    {
        Queue::fake([LookAgain::class]);
        $this->actingAs($this->owner);
        $list = $this->postJson($this->at('watchlists'), self::LIST)->assertCreated()->json('data');
        $this->putJson($this->at('watchlists/'.$list['id']), [...self::LIST, 'name' => 'Rivals in Kuwait', 'version' => $list['version']])->assertOk()->assertJsonPath('data.version', $list['version'] + 1);
        $this->putJson($this->at('watchlists/'.$list['id']), [...self::LIST, 'version' => $list['version']])->assertStatus(409)->assertJsonPath('problems.0', 'changed_since');

        $items = $this->at("watchlists/{$list['id']}/items");
        $this->postJson($items, ['kind' => 'price', 'name' => 'Lipstick'])->assertStatus(422)->assertJsonPath('problems.0', 'name_the_address');
        $this->postJson($items, ['kind' => 'law', 'name' => 'Rules'])->assertStatus(422)->assertJsonPath('problems.0', 'name_the_country');
        $this->postJson($items, ['kind' => 'word', 'name' => 'Winter serum'])->assertStatus(422)->assertJsonPath('problems.0', 'words_hold_a_private_name');
        $item = $this->postJson($items, ['kind' => 'price', 'name' => 'Lipstick', 'address' => 'https://shop.example.test/'])->assertCreated()->assertJsonPath('data.stands.code', 'not_seen_yet')->json('data.id');
        $this->postJson($items, ['kind' => 'price', 'name' => 'Lipstick', 'address' => 'https://shop.example.test/'])->assertOk()->assertJsonPath('data.id', $item);

        $this->putJson($this->at('watched/'.$item), ['name' => 'Their lipstick', 'priority' => 'high', 'asked_hours' => 12])->assertOk()->assertJsonPath('data.every_hours', 12);
        $this->putJson($this->at('watched/'.$item), ['name' => 'Their lipstick', 'address' => 'https://other.example.test/'])->assertStatus(422);
        $this->postJson($this->at("watched/{$item}/look"))->assertStatus(202);
        Queue::assertPushed(LookAgain::class, 1);
        $this->postJson($this->at("watched/{$item}/state"), ['state' => 'paused'])->assertStatus(422)->assertJsonValidationErrors('because');
        $this->postJson($this->at("watched/{$item}/state"), ['state' => 'snoozed', 'until' => now()->subDay()->toDateString()])->assertStatus(422)->assertJsonPath('problems.0', 'a_day_to_come');
        $this->postJson($this->at("watched/{$item}/state"), ['state' => 'paused', 'because' => 'They are moving'])->assertOk()->assertJsonPath('data.stands.code', 'paused');
        $this->postJson($this->at("watched/{$item}/look"))->assertStatus(409);
        $this->getJson($this->at('coverage'))->assertOk()->assertJsonCount(1, 'data.items');
        $this->postJson($this->at("watchlists/{$list['id']}/state"), ['state' => 'stopped'])->assertOk()->assertJsonPath('data.state.code', 'stopped');
        $this->postJson($items, ['kind' => 'word', 'name' => 'cosmetics'])->assertStatus(409);
        $this->getJson($this->at('watchlists'))->assertOk()->assertJsonPath('data.0.name', 'Rivals in Kuwait')->assertJsonFragment(['id' => $this->owner->id, 'name' => $this->owner->name]);
    }

    #[Test]
    public function every_page_is_given_what_its_forms_choose_from_and_the_name_of_what_a_list_is_about(): void
    {
        $this->look($this->ours, new Aim('competitor', words: ['cosmetics']));
        $this->actingAs($this->owner);
        $found = $this->getJson($this->at('finds'))->assertOk()->json('meta');
        $this->assertSame([12, 4, 4], [count($found['kinds']), count($found['decisions']), count($found['closeness'])]);
        $this->getJson($this->at('research/runs'))->assertOk()->assertJsonCount(12, 'meta.kinds')->assertJsonCount(6, 'meta.states');

        $brand = $this->getJson($this->at('choices'))->assertOk()->json('data.brand.0');
        $list = $this->postJson($this->at('watchlists'), [...self::LIST, 'about' => 'brand', 'about_key' => $brand['value']])->assertCreated()->assertJsonPath('data.about_name', $brand['name'])->json('data.id');
        $this->getJson($this->at('watchlists/'.$list))->assertOk()->assertJsonPath('data.about_name', $brand['name'])->assertJsonCount(13, 'meta.kinds')->assertJsonFragment(['id' => $this->owner->id, 'name' => $this->owner->name]);
        $item = $this->postJson($this->at("watchlists/{$list}/items"), ['kind' => 'site', 'name' => 'Lamia', 'address' => 'https://shop.example.test/lamia'])->assertCreated()->json('data.id');
        $this->getJson($this->at('watched/'.$item))->assertOk()->assertJsonPath('data.list.name', 'Rivals')->assertJsonCount(3, 'meta.priorities');

        // What the center suggested stands on a list without a name of its own, and is called something all the same.
        $its = array_values(array_filter($this->getJson($this->at('coverage'))->assertOk()->json('data.items'), static fn (array $one): bool => $one['origin']['code'] === 'suggestion'));
        $this->assertNotSame([], $its);
        $this->assertSame('Suggested by the center', $its[0]['list']['name']);
        $this->getJson($this->at('watched/'.$its[0]['id']))->assertOk()->assertJsonPath('data.list.name_ar', $its[0]['list']['name_ar'])->assertJsonPath('data.list.name', 'Suggested by the center');
    }

    #[Test]
    public function what_changed_is_read_with_what_it_rests_on(): void
    {
        $this->unattended($this->ours, fn () => (new Look)->makeFor($this->ours, $this->owner));
        $this->actingAs($this->owner);
        $this->travelTo('2027-06-02 09:00:00');
        $id = $this->getJson($this->at('watch-changes?days=7&weight=minor'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.item', 'Lamps')->json('data.0.id');
        $this->getJson($this->at('watch-changes/'.$id))->assertOk()->assertJsonPath('data.evidence.rows', []);
        $item = $this->unattended($this->ours, fn () => StrategyWatchItem::query()->value('id'));
        $this->getJson($this->at('watched/'.$item))->assertOk()->assertJsonCount(1, 'data.history')->assertJsonPath('data.now', null);
    }

    #[Test]
    public function something_is_left_out_with_a_reason_and_let_in_again(): void
    {
        $this->actingAs($this->owner);
        $this->postJson($this->at('exclusions'), ['kind' => 'domain', 'name' => 'no address', 'because' => 'Not ours'])->assertStatus(422)->assertJsonPath('problems.0', 'not_a_site');
        $id = $this->postJson($this->at('exclusions'), ['kind' => 'domain', 'name' => 'https://www.shop.example.test/x', 'because' => 'A sister of ours'])->assertCreated()->json('data.id');
        $this->getJson($this->at('exclusions'))->assertOk()->assertJsonPath('data.in_force.0.id', $id);
        $this->postJson($this->at("exclusions/{$id}/lift"))->assertOk();
        $this->getJson($this->at('exclusions'))->assertOk()->assertJsonCount(0, 'data.in_force')->assertJsonCount(1, 'data.lifted');
    }

    #[Test]
    public function opening_the_center_shows_what_was_found_and_neither_the_words_nor_a_button(): void
    {
        $this->unattended($this->ours, fn () => (new Look)->makeFor($this->ours, $this->owner));
        $its = $this->unattended($this->ours, fn (): array => ['run' => StrategyResearchRun::query()->value('id'), 'find' => StrategyFind::query()->value('id'), 'list' => StrategyWatchlist::query()->value('id'), 'item' => StrategyWatchItem::query()->value('id')]);
        $this->actingAs($this->insider);

        foreach (['finds', "finds/{$its['find']}", 'watchlists', "watchlists/{$its['list']}", "watched/{$its['item']}", 'watch-changes', 'coverage', 'exclusions'] as $open) {
            $this->getJson($this->at($open))->assertOk();
        }

        foreach (['research', 'research/runs', "research/runs/{$its['run']}", 'research/searches'] as $closed) {
            $this->getJson($this->at($closed))->assertForbidden();
        }

        foreach (['research/plan', 'research/runs', "research/runs/{$its['run']}/stop", 'watchlists', "watched/{$its['item']}/state", "finds/{$its['find']}/confirm", "finds/{$its['find']}/watch", 'finds/match-again', 'exclusions'] as $closed) {
            $this->postJson($this->at($closed), [])->assertForbidden();
        }
    }

    #[Test]
    public function the_words_of_a_followed_search_are_read_by_whoever_may_see_the_sources_and_the_others_are_told_why_not(): void
    {
        $item = $this->unattended($this->ours, function (): StrategyWatchItem {
            $who = $this->known($this->ours);
            $list = app(Watchlists::class)->make($who, ['name' => 'Rivals'], $this->owner);
            [$item] = app(Watchlists::class)->follow($list, $who, ['kind' => 'word', 'name' => 'What they say', 'words' => 'lipstick trends'], $this->owner);
            app(WatchVisits::class)->visit($item->refresh()->load('watchlist'), $who);

            return $item->refresh();
        });
        $everywhere = ['watchlists/'.$item->strategy_watchlist_id, 'watched/'.$item->id, 'coverage'];
        $found = fn (User $who): int => count($this->readingAs($who, fn () => app(LookInTheCenter::class)->find($this->ours, $who, 'lipstick trends', 5)));

        $this->actingAs($this->insider);

        foreach ($everywhere as $page) {
            $said = $this->getJson($this->at($page))->assertOk()->assertSee('What they say');
            $this->assertStringNotContainsString('lipstick trends', (string) $said->getContent(), $page);
            $this->assertStringContainsString('words_need_the_sources', (string) $said->getContent(), $page);
        }

        $this->getJson($this->at($everywhere[1]))->assertJsonPath('data.searches', null);
        $this->assertSame(0, $found($this->insider));

        $this->actingAs($this->owner);
        $this->assertStringContainsString('lipstick trends', (string) $this->getJson($this->at($everywhere[1]))->assertOk()->getContent());
        $this->assertSame(1, $found($this->owner));
    }

    #[Test]
    public function what_a_list_read_this_month_begins_with_the_month_where_the_company_is(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-06-30 20:30:00', 'UTC'));
        $list = $this->unattended($this->ours, function (): StrategyWatchlist {
            $who = $this->known($this->ours);
            $list = app(Watchlists::class)->make($who, ['name' => 'Rivals'], $this->owner);
            [$item] = app(Watchlists::class)->follow($list, $who, ['kind' => 'site', 'name' => 'Their shop', 'address' => 'https://shop.example.test/'], $this->owner);
            app(WatchVisits::class)->visit($item->refresh()->load('watchlist'), $who);

            return $list;
        });
        $this->actingAs($this->owner);
        $read = fn (): array => array_column($this->getJson($this->at('watchlists'))->assertOk()->json('data'), null, 'id')[$list->id];
        $june = $read();
        $this->travelTo(CarbonImmutable::parse('2027-06-30 21:30:00', 'UTC'));
        $july = $read();

        $this->assertSame([1, 0], [$june['pages_this_month'], $july['pages_this_month']]);
    }

    #[Test]
    public function a_record_of_another_company_is_not_there(): void
    {
        $this->unattended($this->twoBooks, fn () => (new Look)->makeFor($this->twoBooks, $this->owner));
        $its = $this->unattended($this->twoBooks, fn (): array => ['run' => StrategyResearchRun::query()->value('id'), 'find' => StrategyFind::query()->value('id'), 'list' => StrategyWatchlist::query()->value('id'), 'item' => StrategyWatchItem::query()->value('id')]);
        $this->actingAs($this->owner);

        foreach (["research/runs/{$its['run']}", "finds/{$its['find']}", "watchlists/{$its['list']}", "watched/{$its['item']}"] as $address) {
            $this->getJson($this->at($address))->assertNotFound();
        }

        foreach (["research/runs/{$its['run']}/stop", "finds/{$its['find']}/confirm", "watchlists/{$its['list']}/state", "watched/{$its['item']}/look"] as $address) {
            $this->postJson($this->at($address), ['state' => 'stopped'])->assertNotFound();
        }

        $this->getJson($this->at('finds'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->at('watchlists'))->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function the_tower_the_waiting_work_the_search_and_the_brief_say_what_is_true(): void
    {
        $said = app(LookInTheCenter::class);
        $days = DateRange::preset('last_30_days');
        $cards = fn (): array => array_column(array_map(static fn (TowerCard $one): array => [$one->key, $one->state, $one->count], $this->readingAs($this->owner, fn () => $said->cards(new TowerAsk($this->known($this->ours), $this->owner, $days)))), null, 0);
        $this->assertSame(TowerCard::UNKNOWN, $cards()['look.changes'][1], 'Nothing followed is no calm.');

        $this->look($this->ours, new Aim('competitor', words: ['cosmetics']));
        $this->assertSame(['look.candidates', TowerCard::WATCH, 1], $cards()['look.candidates']);
        $waiting = $this->readingAs($this->owner, fn () => $said->waiting($this->ours, $this->owner, new PutOff));
        $this->assertSame([['look.candidate', true]], array_map(static fn ($one): array => [$one->kind, $one->isTheirs], $waiting));
        $this->assertFalse($this->readingAs($this->insider, fn () => $said->waiting($this->ours, $this->insider, new PutOff))[0]->isTheirs);
        $this->assertSame(['find', 'watched'], array_slice(array_values(array_unique(array_map(static fn ($one): string => $one->kind, $this->readingAs($this->owner, fn () => $said->find($this->ours, $this->owner, 'lamia', 5))))), 0, 2));
        $part = $this->unattended($this->ours, fn () => $said->part(new BriefAsk($this->known($this->ours), $days)));
        $this->assertSame(['strategy_look.brief.found'], array_map(static fn ($one): string => $one->said->key, $part->facts));
        $this->assertNull($this->unattended($this->twoBooks, fn () => $said->part(new BriefAsk($this->known($this->twoBooks), $days))), 'Where nothing is followed nobody says that nothing changed.');
    }

    private function at(string $what): string
    {
        return "/api/v1/strategy/companies/{$this->ours->id}/{$what}";
    }
}
