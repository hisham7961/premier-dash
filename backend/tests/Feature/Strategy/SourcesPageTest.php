<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Way\BrowserService;
use App\Jobs\Strategy\LookAtTheBrowser;
use App\Models\AuditLog;
use App\Models\ResearchAdapter;
use App\Models\ResearchHost;
use App\Models\ResearchList;
use App\Models\ResearchPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** The page about sources: who sees which part, what is told of each way to the web, and what can be changed. */
final class SourcesPageTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use StrategyWorld;

    private const SOURCES = '/api/v1/strategy/center/sources';

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_VIEW_SOURCES]);
        $this->manager = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_RESEARCH], [$this->books['ours']->id]);
    }

    #[Test]
    public function which_sites_were_read_is_seen_only_by_whoever_manages_research(): void
    {
        $this->web(['rival.example.test/' => ['body' => '<title>Rival</title><p>A few words on a page of a rival, so that there is something to read here.</p>']]);
        $this->readPage('https://rival.example.test/');
        $host = ResearchHost::query()->sole();
        $page = ResearchPage::query()->sole();

        // The insider is told how much is read and not where: another company may be behind it.
        $seen = $this->callAs($this->insider, 'GET', self::SOURCES)->assertOk()->assertJsonPath('data.counts.pages', 1)->assertJsonPath('data.may_manage', false);
        self::assertStringNotContainsString('rival', (string) $seen->getContent());

        foreach (['/sites', "/sites/{$host->id}", "/pages/{$page->id}"] as $address) {
            $this->callAs($this->insider, 'GET', self::SOURCES.$address)->assertForbidden();
        }

        $this->callAs($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), 'GET', self::SOURCES)->assertForbidden();
        $this->callAs($this->manager, 'GET', self::SOURCES.'/sites?search=RIVAL')->assertOk()->assertJsonPath('data.0.host', 'rival.example.test');
        $this->callAs($this->manager, 'GET', self::SOURCES."/pages/{$page->id}")->assertOk()->assertJsonPath('data.host', 'rival.example.test')->assertJsonPath('data.versions.0.number', 1);
    }

    #[Test]
    public function each_way_to_the_web_says_how_it_stands_and_why(): void
    {
        $told = collect($this->callAs($this->insider, 'GET', self::SOURCES)->assertOk()->json('data.adapters'))->keyBy('key');

        self::assertSame(['plain', 'browser', 'lists', 'named', 'service', 'model', 'statistics'], $told->keys()->all());
        self::assertSame(['ready', 'not_ready', 'not_ready', 'ready', 'off', 'off', 'off'], $told->pluck('state')->all());
        self::assertSame('browser_is_not_set_up', $told['browser']['reason']['code']);
        self::assertSame('no_lists_entered', $told['lists']['reason']['code']);
        self::assertSame([false, null, 'USD', 0], [$told['service']['has_key'], $told['service']['price'], $told['service']['currency'], $told['service']['asked_today']]);

        foreach ($told as $one) {
            self::assertNotSame('', $one['reason']['ar'] ?? 'x');
            self::assertStringNotContainsString('strategy_fetch.', json_encode($one, JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function a_key_goes_in_with_a_password_and_never_comes_out(): void
    {
        $said = ['is_on' => true, 'service' => 'brave', 'secret' => 'BSA-invented-key', 'price' => '0.005', 'searches_a_day' => 50];
        $this->callAs($this->insider, 'PUT', self::SOURCES.'/adapters/service', $said)->assertForbidden();
        $this->callAs($this->manager, 'PUT', self::SOURCES.'/adapters/service', $said, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');

        $answer = $this->callAs($this->manager, 'PUT', self::SOURCES.'/adapters/service', $said)->assertOk();
        $service = collect($answer->json('data.adapters'))->firstWhere('key', 'service');
        self::assertSame(['ready', true, '0.005', 50, 'Brave Search', $this->manager->name], [$service['state'], $service['has_key'], $service['price'], $service['searches_a_day'], $service['provider'], $service['answers_for_it']]);
        self::assertStringNotContainsString('invented-key', (string) $answer->getContent());
        self::assertSame('BSA-invented-key', ResearchAdapter::query()->where('key', 'service')->sole()->secret);

        // A model has no key here, and no way has one that is not its own to set.
        $this->callAs($this->manager, 'PUT', self::SOURCES.'/adapters/model', ['secret' => 'something-else'])->assertUnprocessable();
        $this->callAs($this->manager, 'PUT', self::SOURCES.'/adapters/service', ['price' => '-1'])->assertUnprocessable();
        $this->callAs($this->manager, 'PUT', self::SOURCES.'/adapters/unknown', ['is_on' => true])->assertNotFound();
    }

    #[Test]
    public function reading_stops_at_once_and_goes_on_again(): void
    {
        $this->web(['shop.example.test/' => ['body' => '<p>A page with some words on it, enough to be read as one.</p>']]);
        $this->callAs($this->insider, 'PUT', self::SOURCES.'/pause', ['paused' => true])->assertForbidden();
        $this->callAs($this->manager, 'PUT', self::SOURCES.'/pause', ['paused' => true], freshPassword: false)->assertOk()->assertJsonPath('data.is_paused', true)->assertJsonPath('data.adapters.0.is_held', true);
        self::assertSame('paused', $this->readPage('https://shop.example.test/')->state);
        self::assertSame([], $this->asked());

        $this->callAs($this->manager, 'PUT', self::SOURCES.'/pause', ['paused' => false])->assertOk();
        self::assertSame('read', $this->readPage('https://shop.example.test/')->state);
        self::assertSame(['research.paused', 'research.resumed'], AuditLog::query()->where('action', 'like', 'research.%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function a_site_is_closed_before_anybody_read_it_and_opened_again(): void
    {
        $this->web(['shop.closed.example.test/' => ['body' => '<p>Never to be seen.</p>']]);
        $id = $this->callAs($this->manager, 'POST', self::SOURCES.'/sites', ['host' => 'https://Closed.example.test/about', 'standing' => 'excluded', 'because' => 'it_asked_us', 'with_subdomains' => true])
            ->assertOk()->assertJsonPath('data.host', 'closed.example.test')->assertJsonPath('data.because.code', 'it_asked_us')->json('data.id');
        self::assertSame('host_is_excluded', $this->readPage('https://shop.closed.example.test/')->reason);

        $this->callAs($this->manager, 'PUT', self::SOURCES."/sites/{$id}/standing", ['standing' => 'paused'])->assertUnprocessable();
        $this->callAs($this->manager, 'PUT', self::SOURCES."/sites/{$id}/standing", ['standing' => 'open'])->assertOk()->assertJsonPath('data.because', null);
        $this->callAs($this->manager, 'PATCH', self::SOURCES."/sites/{$id}", ['kind' => 'news', 'closed_paths' => ['/private'], 'excerpt_length' => 120])->assertOk()->assertJsonPath('data.limits.0.code', 'reported_by_others')->assertJsonPath('data.closed_paths', ['/private']);
        $this->callAs($this->manager, 'POST', self::SOURCES.'/sites', ['host' => '10.0.0.8', 'standing' => 'excluded', 'because' => 'harmful'])->assertUnprocessable()->assertJsonPath('problems.0', 'not_a_name');
        $this->callAs($this->manager, 'GET', self::SOURCES.'/sites/999999')->assertNotFound();
    }

    #[Test]
    public function a_list_is_added_only_where_it_can_be_read(): void
    {
        $list = ['kind' => 'open_search', 'name' => 'Trade news', 'address' => 'https://open.example.test/find?q={words}', 'language' => 'en', 'country' => 'ae', 'finds' => 'news'];
        $id = $this->callAs($this->manager, 'POST', self::SOURCES.'/lists', $list)->assertCreated()->assertJsonPath('data.country', 'AE')->json('data.id');

        foreach ([
            'list_is_there_already' => $list, 'list_address_not_usable' => [...$list, 'address' => 'https://192.168.1.4/find?q={words}'],
            'list_has_no_place_for_the_words' => [...$list, 'address' => 'https://open.example.test/find'],
        ] as $problem => $said) {
            $this->callAs($this->manager, 'POST', self::SOURCES.'/lists', $said)->assertUnprocessable()->assertJsonPath('problems.0', $problem);
        }

        $this->callAs($this->insider, 'POST', self::SOURCES.'/lists', $list)->assertForbidden();
        $this->callAs($this->manager, 'PUT', self::SOURCES."/lists/{$id}", ['is_on' => false])->assertOk()->assertJsonPath('data.is_on', false);
        $this->callAs($this->manager, 'DELETE', self::SOURCES."/lists/{$id}")->assertNoContent();
        self::assertSame(0, ResearchList::query()->count());
        self::assertSame(3, AuditLog::query()->where('action', 'like', 'research.list_%')->where('user_id', $this->manager->id)->count());
    }

    #[Test]
    public function the_browser_is_asked_by_the_worker_and_one_without_its_cell_is_told(): void
    {
        Queue::fake();
        $this->callAs($this->manager, 'POST', self::SOURCES.'/browser/look')->assertAccepted()->assertJsonPath('data.is_asked', false);
        config(['premier.research.renderer_url' => 'http://renderer:3100']);
        $this->callAs($this->manager, 'POST', self::SOURCES.'/browser/look')->assertAccepted()->assertJsonPath('data.is_asked', true);
        Queue::assertPushedOn('research', LookAtTheBrowser::class);
        Queue::assertCount(1);

        Http::fake(['renderer:3100/health' => Http::sequence([['ready' => true, 'sandbox' => false], ['ready' => true, 'sandbox' => true]])]);

        foreach (['browser_without_its_cell', null] as $why) {
            $this->travel(5)->seconds();
            app()->call([new LookAtTheBrowser, 'handle'], ['browser' => app(BrowserService::class)]);
            self::assertSame($why, collect($this->callAs($this->insider, 'GET', self::SOURCES)->json('data.adapters'))->firstWhere('key', 'browser')['reason']['code'] ?? null);
        }
    }
}
