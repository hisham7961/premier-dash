<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Access\Permissions;
use App\Domain\Research\Allowance;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\Search\SearchWhy;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\Address;
use App\Domain\Research\WebSearch;
use App\Domain\Research\Why;
use App\Models\AiBudget;
use App\Models\AuditLog;
use App\Models\ResearchAdapter;
use App\Models\ResearchHost;
use App\Models\ResearchList;
use App\Models\ResearchPage;
use App\Models\ResearchVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\TestCase;

/** Finding pages by words: what is free comes first, what costs is asked once and only where somebody allowed it. */
final class SearchingTheWebTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;

    private const FEED = '<?xml version="1.0"?><rss version="2.0"><channel><title>Trade news</title>
        <item><title>New rules for desk lamps in shops</title><link>https://news.example.test/lamps</link><pubDate>Mon, 07 Sep 2026 08:00:00 GMT</pubDate></item>
        <item><title>معايير جديدة للمصابيح المكتبية</title><link>https://news.example.test/ar/lamps</link></item>
        <item><title>Harbour opens again</title><link>https://news.example.test/harbour</link></item></channel></rss>';

    #[Test]
    public function a_public_list_is_looked_through_for_the_words_and_nothing_is_paid(): void
    {
        $this->web(['news.example.test/feed' => ['headers' => ['Content-Type' => 'application/rss+xml'], 'body' => self::FEED]]);
        $this->list(ResearchList::FEED, 'https://news.example.test/feed');

        $answer = $this->search('desk lamps');

        self::assertSame(['https://news.example.test/lamps'], $this->addresses($answer));
        self::assertSame(['https://news.example.test/ar/lamps'], $this->addresses($this->search('مصابيح مكتبيّة')));
        self::assertSame([SearchAnswer::ANSWERED, 'lists', null], [$answer->state, $answer->adapter, $answer->cost]);
        // The web as a whole was not asked, and that is said beside the hits.
        self::assertSame(SearchWhy::ONLY_KNOWN_PLACES, $answer->reason);
        self::assertCount(1, array_filter($this->asked(), static fn (string $one): bool => str_ends_with($one, '/feed')), 'the second search looks through the kept copy');
    }

    #[Test]
    public function nothing_found_in_known_places_is_not_told_as_nothing_there(): void
    {
        $this->web(['news.example.test/feed' => ['headers' => ['Content-Type' => 'application/rss+xml'], 'body' => self::FEED]]);
        self::assertSame([SearchAnswer::NO_PROVIDER, SearchWhy::TURNED_OFF], [($none = $this->search('umbrella'))->state, $none->reason]);

        $this->list(ResearchList::FEED, 'https://news.example.test/feed');
        $answer = $this->search('umbrella');
        self::assertSame([SearchAnswer::ANSWERED, [], SearchWhy::ONLY_KNOWN_PLACES], [$answer->state, $answer->hits, $answer->reason]);

        $this->web(['news.example.test/feed' => ['status' => 500]]);
        ResearchPage::query()->update(['read_at' => now()->subDays(3), 'visited_at' => now()->subDays(3)]);
        self::assertNotSame(SearchAnswer::ANSWERED, $this->search('umbrella')->state, 'a list that fails has not been searched');
    }

    #[Test]
    public function the_words_of_a_search_are_kept_nowhere(): void
    {
        $this->web([
            'open.example.test/find?q=brass%20lamp&l=en' => ['headers' => ['Content-Type' => 'application/rss+xml'], 'body' => self::FEED],
            'own.example.test/' => ['body' => '<title>Ours</title><p>Hello and welcome to a small page about many things.</p><a href="/brass-lamp">Brass lamp</a>'],
        ]);
        $this->list(ResearchList::OPEN_SEARCH, 'https://open.example.test/find?q={words}&l={language}');

        $answer = $this->search('brass lamp', within: ['https://own.example.test/']);

        self::assertContains('https://news.example.test/lamps', $this->addresses($answer));
        self::assertContains('https://own.example.test/brass-lamp', $this->addresses($answer));
        self::assertSame(1, ResearchVisit::query()->where('what', ResearchVisit::SEARCH)->whereNull('research_page_id')->count());

        foreach (['research_pages', 'research_visits', 'research_hosts', 'research_lists', 'research_adapters', 'audit_logs'] as $table) {
            $all = json_encode(DB::table($table)->get(), JSON_UNESCAPED_SLASHES);
            self::assertStringNotContainsString('brass', strtolower((string) $all), $table);
        }
    }

    #[Test]
    public function what_another_company_reads_is_no_place_to_search(): void
    {
        $this->web([
            'rival.example.test/' => ['body' => '<title>Rival lamps</title><p>All about desk lamps.</p><a href="/desk-lamps">Desk lamps</a>'],
            'news.example.test/feed' => ['headers' => ['Content-Type' => 'application/rss+xml'], 'body' => self::FEED],
        ]);
        $this->readPage('https://rival.example.test/');
        $this->list(ResearchList::FEED, 'https://news.example.test/feed');

        self::assertSame(['https://news.example.test/lamps'], $this->addresses($this->search('desk lamps')));
    }

    #[Test]
    public function a_service_is_asked_only_with_a_key_a_price_and_money_for_it(): void
    {
        $asked = $this->aServiceAnswers();
        $owner = $this->manager();
        $desk = app(AdapterDesk::class);

        $why = fn (array $said): ?string => $this->after(fn () => $desk->change(ResearchAdapter::SERVICE, $said, $owner), fn () => app(SearchService::class)->whyNot());
        self::assertSame(SearchWhy::NO_KEY, $why(['is_on' => true, 'service' => SearchService::BRAVE]));
        self::assertSame(SearchWhy::NO_PRICE, $why(['secret' => 'BSA-invented-key']));
        self::assertNull($why(['price' => '0.005']));

        // Five thousand millionths of a dollar for one search, and one millionth less is not enough.
        $poor = $this->search('desk lamp', money: 4_999);
        self::assertSame([SearchAnswer::OVER_BUDGET, 'money'], [$poor->state, $poor->reason]);
        self::assertSame(0, $asked());

        $answer = $this->search('desk lamp', money: 5_000);
        self::assertSame([SearchAnswer::ANSWERED, ResearchAdapter::SERVICE, '0.005000', 'USD', null], [$answer->state, $answer->adapter, $answer->cost, $answer->currency, $answer->reason]);
        self::assertSame(1, $asked());
        self::assertSame(['https://lamps.example.test/a'], $this->addresses($answer), 'an address that is none and an excluded one are no hits');
        self::assertSame('Lamps & more', $answer->hits[0]->title);

        Http::assertSent(static fn ($sent): bool => str_starts_with($sent->url(), 'https://api.search.brave.com/') && $sent->hasHeader('X-Subscription-Token', 'BSA-invented-key')
            && $sent['q'] === 'desk lamp' && ! isset($sent['country']) && ! str_contains($sent->url(), 'invented-key'));
    }

    #[Test]
    public function the_key_is_kept_encrypted_and_is_told_to_nobody(): void
    {
        $owner = $this->manager();
        $one = app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['service' => SearchService::TAVILY, 'secret' => 'tvly-invented-key', 'price' => '0.008', 'is_on' => true], $owner);

        self::assertStringNotContainsString('invented', (string) DB::table('research_adapters')->where('id', $one->id)->value('secret'));
        self::assertArrayNotHasKey('secret', $one->toArray());
        self::assertStringNotContainsString('invented', (string) AuditLog::query()->get()->toJson());
        self::assertSame(1, AuditLog::query()->where('action', 'research.key_kept')->count());

        // The key of one service is no key of another.
        self::assertNull(app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['service' => SearchService::BRAVE], $owner)->secret);
        self::assertSame(1, AuditLog::query()->where('action', 'research.key_forgotten')->count());
    }

    #[Test]
    public function a_day_has_only_as_many_searches_as_were_allowed(): void
    {
        $asked = $this->aServiceAnswers();
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'k', 'price' => '0.005', 'searches_a_day' => 2], $this->manager());

        $states = array_map(fn (): string => $this->search('desk lamp', money: 5_000)->state, range(1, 3));
        self::assertSame([[SearchAnswer::ANSWERED, SearchAnswer::ANSWERED, SearchAnswer::OVER_BUDGET], 2], [$states, $asked()]);

        $this->travel(1)->days();
        self::assertSame(SearchAnswer::ANSWERED, $this->search('desk lamp', money: 5_000)->state);
    }

    #[Test]
    public function when_the_service_fails_the_model_is_not_paid_in_its_place(): void
    {
        $this->web([]);
        $owner = $this->manager();
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::TAVILY, 'secret' => 'k', 'price' => '0.008'], $owner);
        app(AdapterDesk::class)->change(ResearchAdapter::MODEL, ['is_on' => true], $owner);
        Http::fake(['api.tavily.com/*' => Http::response(['detail' => 'no'], 401)]);

        $answer = $this->search('desk lamp', money: 1_000_000);

        self::assertSame([SearchAnswer::FAILED, SearchWhy::KEY_REFUSED], [$answer->state, $answer->reason]);
        self::assertSame(['lists', 'named', 'service'], array_column($answer->asked, 'adapter'));
        self::assertSame(SearchWhy::KEY_REFUSED, ResearchAdapter::query()->where('key', ResearchAdapter::SERVICE)->sole()->last_error);
    }

    #[Test]
    public function the_model_is_off_without_a_provider_and_without_a_budget(): void
    {
        self::assertSame(0, AiBudget::query()->count());
        app(AdapterDesk::class)->change(ResearchAdapter::MODEL, ['is_on' => true], $this->manager());

        $answer = $this->search('desk lamp', money: 1_000_000);

        self::assertSame([SearchAnswer::NO_PROVIDER, SearchWhy::NO_MODEL], [$answer->state, $answer->reason]);
    }

    #[Test]
    #[DataProvider('wordsThatStay')]
    public function words_that_are_not_for_the_public_do_not_leave(string $words): void
    {
        $this->web([]);
        $this->list(ResearchList::OPEN_SEARCH, 'https://open.example.test/find?q={words}');

        self::assertSame(SearchWhy::NOT_THESE_WORDS, $this->search($words)->reason);
        self::assertSame([], $this->asked());
    }

    /** @return iterable<string, array{string}> */
    public static function wordsThatStay(): iterable
    {
        yield 'an address of a person' => ['lamp buyer@example.test'];
        yield 'a telephone number' => ['call +971 50 123 4567'];
        yield 'the same in Arabic digits' => ['اتصل ٠٥٠١٢٣٤٥٦٧'];
        yield 'an amount' => ['revenue 1,250,000'];
        yield 'an address inside' => ['see //server/share'];
        yield 'nothing' => [' '];
        yield 'a letter' => [str_repeat('lamp ', 50)];
    }

    #[Test]
    public function nothing_is_searched_while_research_is_paused_or_no_search_is_left(): void
    {
        $this->web([]);
        self::assertSame([SearchAnswer::OVER_BUDGET, Allowance::SEARCHES], [($none = app(WebSearch::class)->find(new SearchRequest('lamp', 'en'), BoundedAllowance::forPages(5)))->state, $none->reason]);

        app(KillSwitch::class)->pause(User::factory()->create());
        self::assertSame(SearchAnswer::PAUSED, $this->search('lamp')->state);
    }

    #[Test]
    public function a_search_without_money_leaves_the_pages_that_are_free(): void
    {
        $allowance = new BoundedAllowance([Allowance::PAGES => 2, Allowance::SEARCHES => 1]);

        self::assertSame([true, false, 'money', true, false, 'pages', false], [
            $allowance->take(Allowance::PAGES, 1), $allowance->take(Allowance::MONEY, 1), $allowance->why(),
            $allowance->take(Allowance::PAGES, 1), $allowance->take(Allowance::PAGES, 1), $allowance->why(), $allowance->take(Allowance::SEARCHES, 1),
        ]);
    }

    #[Test]
    public function a_pause_during_the_free_ways_leaves_the_paid_one_unasked(): void
    {
        $asked = $this->aServiceAnswers();
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'k', 'price' => '0.005'], $owner = $this->manager());
        $this->list(ResearchList::OPEN_SEARCH, 'https://open.example.test/find?q={words}');
        ResearchVisit::creating(static fn () => app(KillSwitch::class)->pause($owner));
        $allowance = $this->allows(5_000);

        $answer = $this->search('desk lamp', with: $allowance);

        self::assertSame([SearchAnswer::PAUSED, Why::ALL_PAUSED, 0, 0], [$answer->state, $answer->reason, $asked(), $allowance->taken(Allowance::MONEY)]);
    }

    #[Test]
    public function nobody_pays_once_whoever_turned_it_on_no_longer_decides_on_it(): void
    {
        $asked = $this->aServiceAnswers();
        $desk = app(AdapterDesk::class);
        $desk->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'k', 'price' => '0.005'], $first = $this->manager());
        self::assertSame(SearchAnswer::ANSWERED, $this->search('desk lamp', money: 5_000)->state);

        $first->permissionOverrides()->detach();
        self::assertSame([SearchWhy::NO_PAYER, 1], [$this->search('desk lamp', money: 5_000)->reason, $asked()]);

        // Somebody else who decides on it takes it over by saying yes to it once more.
        $desk->change(ResearchAdapter::SERVICE, ['is_on' => true], $second = $this->manager());
        self::assertSame([SearchAnswer::ANSWERED, $second->id], [$this->search('desk lamp', money: 5_000)->state, $desk->payerOf(ResearchAdapter::SERVICE)?->id]);
    }

    /** @return iterable<string, array{string, string, string, string}> kind of the list, type and body of what is there, and how the list is told */
    public static function whatIsNoList(): iterable
    {
        $sorry = '<html><head><title>Sorry</title></head><body><h1>Search is not available at the moment</h1><p>Please try again later, or write to us where you need something at once.</p></body></html>';
        yield 'a search with a word of regret' => [ResearchList::OPEN_SEARCH, 'text/html', $sorry, Why::NOT_WHAT_IT_SAYS];
        yield 'a search written by a script' => [ResearchList::OPEN_SEARCH, 'text/html', '<html><body><div id="root"></div><script src="/a.js"></script></body></html>', Why::A_SCRIPT];
        yield 'a search with an error for programs' => [ResearchList::OPEN_SEARCH, 'application/json', '{"error":"backend down"}', Why::NOT_WHAT_IT_SAYS];
        yield 'a feed with a word of regret' => [ResearchList::FEED, 'text/html', $sorry, Why::NOT_WHAT_IT_SAYS];
        yield 'a site map with a word of regret' => [ResearchList::SITE_MAP, 'text/html', $sorry, Why::NOT_WHAT_IT_SAYS];
    }

    #[Test]
    #[DataProvider('whatIsNoList')]
    public function a_place_that_did_not_give_its_list_has_not_answered(string $kind, string $type, string $body, string $why): void
    {
        $path = $kind === ResearchList::OPEN_SEARCH ? '/find?q=lamp' : '/list';
        $this->web(['open.example.test'.$path => ['headers' => ['Content-Type' => $type], 'body' => $body]]);
        $this->list($kind, 'https://open.example.test'.str_replace('lamp', '{words}', $path));

        $lists = $this->search('lamp')->asked[0];
        $list = ResearchList::query()->sole();

        self::assertSame([ResearchAdapter::LISTS, SearchAnswer::FAILED, $why], [$lists['adapter'], $lists['state'], $lists['reason']]);
        self::assertSame([$why, null], [$list->reason, $list->read_at]);
    }

    #[Test]
    public function a_service_says_what_of_the_question_it_was_not_told(): void
    {
        $this->web([]);
        $desk = app(AdapterDesk::class);
        Http::fake(['api.search.brave.com/*' => Http::response(['type' => 'search', 'query' => []]), 'api.tavily.com/*' => Http::response(['results' => []])]);
        $said = function (string $service, ?string $country) use ($desk): array {
            $desk->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => $service, 'secret' => 'k', 'price' => '0.005'], $this->manager());
            $asked = array_values(array_filter($this->search('lamp', money: 5_000, country: $country)->asked, static fn (array $one): bool => $one['adapter'] === ResearchAdapter::SERVICE))[0];

            return [$asked['state'], $asked['reason']];
        };

        self::assertSame([SearchAnswer::ANSWERED, SearchWhy::WITHOUT_COUNTRY], $said(SearchService::BRAVE, 'AE'));
        self::assertSame([SearchAnswer::ANSWERED, null], $said(SearchService::BRAVE, 'SA'));
        self::assertSame([SearchAnswer::ANSWERED, null], $said(SearchService::BRAVE, null));
        self::assertSame([SearchAnswer::ANSWERED, SearchWhy::WITHOUT_LANGUAGE_AND_COUNTRY], $said(SearchService::TAVILY, 'AE'));
    }

    #[Test]
    public function an_answer_of_a_service_that_is_none_to_a_search_is_a_failure(): void
    {
        $this->web([]);
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::TAVILY, 'secret' => 'k', 'price' => '0.005'], $this->manager());
        Http::fake(['api.tavily.com/*' => Http::response(['detail' => 'try again later'])]);

        self::assertSame([SearchAnswer::FAILED, SearchWhy::SERVICE_FAILED], [($answer = $this->search('lamp', money: 5_000))->state, $answer->reason]);
    }

    #[Test]
    public function no_money_is_taken_for_a_kind_of_page_a_service_does_not_look_for(): void
    {
        $asked = $this->aServiceAnswers();
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'k', 'price' => '0.005'], $owner = $this->manager());
        $allowance = $this->allows(5_000);

        $answer = $this->search('lamp', with: $allowance, kind: SearchRequest::SHOPS);
        self::assertSame([SearchAnswer::NO_PROVIDER, SearchWhy::NO_LIST_FOR_THIS, 0, 0], [$answer->state, $answer->reason, $allowance->taken(Allowance::MONEY), $asked()]);

        // The next way that costs is asked in its place, and says for itself what it lacks.
        app(AdapterDesk::class)->change(ResearchAdapter::MODEL, ['is_on' => true], $owner);
        self::assertSame([ResearchAdapter::MODEL, SearchWhy::NO_MODEL], [($answer = $this->search('lamp', money: 5_000, kind: SearchRequest::SHOPS))->adapter, $answer->reason]);
    }

    private function manager(): User
    {
        return $this->userWith([Permissions::STRATEGY_VIEW, Permissions::STRATEGY_MANAGE_RESEARCH]);
    }

    private function allows(int $money): BoundedAllowance
    {
        return new BoundedAllowance([Allowance::PAGES => 20, Allowance::BYTES => 20_000_000, Allowance::SECONDS => 200, Allowance::SEARCHES => 1, Allowance::MONEY => $money]);
    }

    /** @param  list<string>  $within */
    private function search(string $words, int $money = 0, array $within = [], ?BoundedAllowance $with = null, string $kind = SearchRequest::PAGES, ?string $country = 'AE'): SearchAnswer
    {
        return app(WebSearch::class)->find(
            new SearchRequest($words, 'en', $country, $kind, within: $within), $with ?? $this->allows($money),
        );
    }

    /** @return list<string> */
    private function addresses(SearchAnswer $answer): array
    {
        return array_map(static fn (SearchHit $one): string => $one->address, $answer->hits);
    }

    private function list(string $kind, string $address): void
    {
        ResearchList::query()->create(['kind' => $kind, 'name' => 'A list', 'address' => $address, 'address_digest' => hash('sha256', $address)]);
    }

    private function after(callable $do, callable $ask): ?string
    {
        $do();

        return $ask();
    }

    /** @return callable(): int how often it was asked */
    private function aServiceAnswers(): callable
    {
        $this->web([]);
        app(HostRules::class)->exclude(ResearchHost::query()->create(['host' => 'closed.example.test']), 'its_terms', User::factory()->create());
        self::assertNotNull(Address::of('https://closed.example.test/'));
        $times = 0;
        Http::fake(['api.search.brave.com/*' => static function () use (&$times) {
            $times++;

            return Http::response(['web' => ['results' => [
                ['url' => 'https://lamps.example.test/a?utm_source=x', 'title' => '<strong>Lamps</strong> &amp; more', 'description' => 'Brass'],
                ['url' => 'http://10.0.0.8/', 'title' => 'Inside'], ['url' => 'https://closed.example.test/x', 'title' => 'Closed'], ['title' => 'No address'],
            ]]]);
        }]);

        return static function () use (&$times): int {
            return $times;
        };
    }
}
