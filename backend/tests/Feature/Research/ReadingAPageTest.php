<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Research\Allowance;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\LettingGo;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\RendersPages;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Why;
use App\Models\AuditLog;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use App\Models\ResearchVisit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\TestCase;

/** What research may read and may not, in which order it asks, and what it keeps, against a server of its own. */
final class ReadingAPageTest extends TestCase
{
    use InventedWeb, RefreshDatabase;

    private const LAMP = '<html lang="en"><title>Lamp</title><main><h1>Lamp</h1><p>A lamp for the desk, made of brass and glass, with a cable of two metres.</p></main></html>';

    #[Test]
    public function a_public_page_is_read_after_its_robots_file_and_under_our_own_name(): void
    {
        config(['premier.research.contact' => 'https://reader.example.test/about']);
        $this->web(['shop.example.test/lamp' => ['php' => '$send("HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nConnection: close\r\n\r\n<main><p>".htmlspecialchars($request)."</p></main>");']]);

        $read = $this->readPage('https://shop.example.test/lamp');

        self::assertSame([PageRead::READ, null], [$read->state, $read->reason]);
        self::assertSame(['93.184.216.34:443 shop.example.test /robots.txt', '93.184.216.34:443 shop.example.test /lamp'], $this->asked());
        self::assertStringContainsString('User-Agent: PremierDashReader/1.0 (+https://reader.example.test/about)', (string) $read->version?->wording);
        self::assertStringNotContainsStringIgnoringCase('mozilla', (string) $read->version?->wording);
        self::assertStringNotContainsStringIgnoringCase('cookie', (string) $read->version?->wording);
    }

    #[Test]
    public function a_version_is_kept_only_where_the_page_says_something_else(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        $first = $this->readPage('https://shop.example.test/lamp');
        $same = $this->readPage('http://shop.example.test:80/lamp?utm_source=letter#top');

        $this->web(['shop.example.test/lamp' => ['body' => str_replace('brass', 'steel', self::LAMP)]]);
        $changed = $this->readPage('https://shop.example.test/lamp');

        self::assertSame([PageRead::READ, PageRead::UNCHANGED, PageRead::READ], [$first->state, $same->state, $changed->state]);
        self::assertSame($first->version?->id, $same->version?->id);
        self::assertSame([2, $first->version?->id], [$changed->version?->number, $changed->previous?->id]);
        self::assertStringContainsString('steel', (string) $changed->version->wording);
        self::assertSame(1, ResearchPage::query()->count(), 'one page under three spellings');
    }

    #[Test]
    public function what_was_read_is_not_changed_afterwards_and_only_its_wording_leaves_in_time(): void
    {
        config(['premier.research.keep_days' => 10]);
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        $first = $this->readPage('https://shop.example.test/lamp')->version;
        $this->web(['shop.example.test/lamp' => ['body' => str_replace('brass', 'steel', self::LAMP)]]);
        $second = $this->readPage('https://shop.example.test/lamp')->version;

        foreach (['title' => 'Another', 'wording' => 'Another'] as $column => $value) {
            try {
                DB::transaction(static fn () => ResearchPageVersion::query()->whereKey($first?->id)->update([$column => $value]));
                self::fail($column.' of a version was changed');
            } catch (QueryException $e) {
                self::assertStringContainsString('kept as it was read', $e->getMessage());
            }
        }

        $this->travel(8)->days();
        $this->readPage('https://shop.example.test/lamp');
        $this->travel(5)->days();

        // The older text was last seen thirteen days ago. The newer one was still there five days ago.
        self::assertSame(1, app(LettingGo::class)->run()['wordings']);
        self::assertNull($first?->refresh()->wording);
        self::assertSame(64, strlen($first->wording_digest));
        self::assertStringContainsString('steel', (string) $second?->refresh()->wording);
    }

    /** The site has a mark for the page and would answer that nothing changed. */
    #[Test]
    public function a_page_whose_words_were_let_go_has_its_words_and_its_addresses_again_once_it_is_read_again(): void
    {
        $page = str_replace('</main>', '<a href="/other-lamp">Another lamp</a></main>', self::LAMP);
        $this->web(['shop.example.test/lamp' => ['php' => '$is = str_contains($request, "If-None-Match"); $said = $is ? "" : '.var_export($page, true).';
            $send("HTTP/1.1 ".($is ? "304 Not Modified" : "200 OK")."\r\nConnection: close\r\nETag: \"one\"\r\nContent-Type: text/html; charset=utf-8\r\nContent-Length: ".strlen($said)."\r\n\r\n".$said);']]);
        $first = $this->readPage('https://shop.example.test/lamp')->version;
        self::assertNotSame([], (array) $first?->links);
        $this->travel(200)->days();
        self::assertSame(1, app(LettingGo::class)->run()['wordings']);
        self::assertSame([null, []], [$first?->refresh()->wording, (array) $first->links]);

        $again = $this->readPage('https://shop.example.test/lamp');

        // The text is the one that stood there, so nobody is told of a change.
        self::assertSame(PageRead::UNCHANGED, $again->state);
        self::assertSame($first->wording_digest, $again->version?->wording_digest);
        self::assertStringContainsString('brass', (string) $again->version->wording);
        self::assertNotSame([], (array) $again->version->links);
        self::assertNull($first->refresh()->wording);
        self::assertTrue($again->page?->changed_at?->isBefore(now()->subDays(100)));
    }

    #[Test]
    public function a_recent_copy_is_the_answer_without_asking_the_site_and_an_old_one_is_not(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        $this->readPage('https://shop.example.test/lamp');
        $asked = count($this->asked());
        $none = new BoundedAllowance([]);

        $kept = app(PageReader::class)->read(new PageRequest('https://shop.example.test/lamp', 'market', 3_600), $none);
        self::assertSame([PageRead::UNCHANGED, Why::KEPT_COPY, true], [$kept->state, $kept->reason, $kept->hasAPage()]);
        self::assertCount($asked, $this->asked());

        $this->travel(2)->hours();
        self::assertNull($this->readPage('https://shop.example.test/lamp', 3_600)->reason);
        self::assertCount($asked + 1, $this->asked());
    }

    #[Test]
    public function a_site_that_says_nothing_changed_is_believed_and_sends_nothing(): void
    {
        $this->web(['shop.example.test/lamp' => ['php' => 'str_contains($request, "If-None-Match: \"seven\"") ? $send("HTTP/1.1 304 Not Modified\r\nConnection: close\r\n\r\n")
            : $send("HTTP/1.1 200 OK\r\nETag: \"seven\"\r\nContent-Type: text/html\r\nConnection: close\r\n\r\n<main><p>'.str_repeat('Brass and glass. ', 10).'</p></main>");']]);

        $first = $this->readPage('https://shop.example.test/lamp');
        $again = $this->readPage('https://shop.example.test/lamp');

        self::assertSame([PageRead::UNCHANGED, $first->version?->id, 0], [$again->state, $again->version?->id, ResearchVisit::query()->latest('id')->first()?->bytes]);
    }

    /** @return array<string, array{string, string}> */
    public static function addressesThatAreNone(): array
    {
        return array_map(static fn (string $one): array => [$one, Why::NOT_AN_ADDRESS], [
            'this machine' => 'https://localhost/', 'a number of this machine' => 'https://127.0.0.1/', 'the short form of it' => 'https://127.1/', 'one number' => 'https://2130706433/',
            'in sixteens' => 'https://0x7f.0x0.0x0.0x1/', 'the metadata of a cloud' => 'http://169.254.169.254/latest/meta-data/', 'version six' => 'https://[::1]/',
            'a name inside' => 'https://database/', 'a private ending' => 'https://odoo.internal/', 'a file' => 'file:///etc/passwd', 'gopher' => 'gopher://shop.example.test/',
            'with a sign-in' => 'https://user:secret@shop.example.test/', 'two hosts in one' => 'https://shop.example.test\@evil.example.test/', 'another port' => 'https://shop.example.test:8443/',
            'a line break' => "https://shop.example.test/\r\nHost: evil",
        ]);
    }

    #[Test]
    #[DataProvider('addressesThatAreNone')]
    public function an_address_that_is_not_a_public_page_is_refused_before_anything_is_asked(string $address, string $why): void
    {
        $this->web([]);

        $read = $this->readPage($address);

        self::assertSame([PageRead::REFUSED, $why, []], [$read->state, $read->reason, $this->asked()]);
    }

    #[Test]
    public function our_own_application_and_the_doors_of_a_connected_odoo_are_never_read_and_its_shop_is(): void
    {
        config(['app.url' => 'https://dash.example.test']);
        DB::table('odoo_connections')->insert(['name' => 'Invented', 'base_url' => 'https://shop.example.test', 'database_name' => 'invented', 'provider' => 'http', 'created_at' => now(), 'updated_at' => now()]);
        $this->web(['shop.example.test/shop' => ['body' => self::LAMP]]);

        self::assertSame(Why::OWN_SYSTEM, $this->readPage('https://dash.example.test/up')->reason);
        self::assertSame(Why::OWN_SYSTEM, $this->readPage('https://shop.example.test/web/login')->reason);
        self::assertSame(Why::OWN_SYSTEM, $this->readPage('https://shop.example.test/%77eb')->reason);
        self::assertSame(Why::OWN_SYSTEM, $this->readPage('https://shop.example.test/ar/web/login')->reason);
        self::assertSame(Why::OWN_SYSTEM, $this->readPage('https://shop.example.test/en_US/my')->reason);
        self::assertSame(PageRead::READ, $this->readPage('https://shop.example.test/shop')->state);
    }

    #[Test]
    public function the_robots_file_decides_by_our_name_and_by_its_longest_line(): void
    {
        $this->web([
            'shop.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nDisallow: /\n\nUser-agent: OtherBot\nUser-agent: premierdashreader\nDisallow: /private\nAllow: /private/open\nDisallow: /*.pdf$\n"],
            'shop.example.test/lamp' => ['body' => self::LAMP],
            'shop.example.test/private/open/1' => ['body' => self::LAMP],
            'closed.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nDisallow: /"],
        ]);

        foreach (['/lamp' => null, '/private/open/1' => null, '/private' => Why::ROBOTS, '/pr%69vate/x' => Why::ROBOTS, '/a/list.pdf' => Why::ROBOTS] as $path => $why) {
            self::assertSame($why, $this->readPage('https://shop.example.test'.$path)->reason, $path);
        }

        self::assertSame([PageRead::REFUSED, Why::ROBOTS], [($read = $this->readPage('https://closed.example.test/'))->state, $read->reason]);
        self::assertCount(1, array_filter($this->asked(), static fn (string $one): bool => str_contains($one, 'closed')), 'only the robots file was asked for');
    }

    #[Test]
    public function a_robots_file_that_cannot_be_read_means_no_reading_and_a_missing_one_does_not(): void
    {
        $this->web([
            'broken.example.test/robots.txt' => ['status' => 500], 'broken.example.test/lamp' => ['body' => self::LAMP],
            'locked.example.test/robots.txt' => ['status' => 403], 'locked.example.test/lamp' => ['body' => self::LAMP],
            'none.example.test/lamp' => ['body' => self::LAMP],
        ]);

        foreach (['broken', 'locked'] as $host) {
            self::assertSame([PageRead::REFUSED, Why::ROBOTS_UNREADABLE], [($read = $this->readPage("https://{$host}.example.test/lamp"))->state, $read->reason]);
        }

        self::assertSame(PageRead::READ, $this->readPage('https://none.example.test/lamp')->state);
        self::assertSame([], array_values(preg_grep('~(?:broken|locked)\S* /lamp~', $this->asked()) ?: []));
    }

    #[Test]
    public function a_host_and_a_part_of_a_host_are_closed_by_a_person_and_a_kept_copy_with_them(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP], 'shop.example.test/shopping' => ['body' => self::LAMP]]);
        $owner = $this->userWith([], isOwner: true);
        $rules = app(HostRules::class);
        $this->readPage('https://shop.example.test/lamp');
        $rules->describe($rules->of('shop.example.test'), ['closed_paths' => ['/shop']], $owner);

        self::assertSame(Why::PATH_CLOSED, $this->readPage('https://shop.example.test/shop/1')->reason);
        self::assertSame(PageRead::READ, $this->readPage('https://shop.example.test/shopping')->state);

        $above = $rules->of('example.test');
        $rules->describe($above, ['with_subdomains' => true], $owner);
        $rules->exclude($above, 'it_asked_us', $owner);
        self::assertSame([PageRead::REFUSED, Why::EXCLUDED], [($read = $this->readPage('https://shop.example.test/lamp', 86_400))->state, $read->reason]);

        $rules->open($above, $owner);
        $rules->pause($rules->of('shop.example.test'), 'being_looked_at', $owner);
        self::assertSame([PageRead::PAUSED, Why::HOST_PAUSED], [($read = $this->readPage('https://shop.example.test/lamp', 86_400))->state, $read->reason]);
        self::assertSame(5, AuditLog::query()->where('action', 'research.host_changed')->where('user_id', $owner->id)->count());

        config(['premier.research.never_hosts' => ['example.test']]);
        self::assertSame(Why::EXCLUDED, $this->readPage('https://other.example.test/')->reason);
    }

    #[Test]
    public function one_switch_stops_everything_also_between_two_hops(): void
    {
        $owner = $this->userWith([], isOwner: true);
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        app(KillSwitch::class)->pause($owner);
        self::assertSame([PageRead::PAUSED, Why::ALL_PAUSED, []], [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->reason, $this->asked()]);

        app(KillSwitch::class)->resume($owner);
        self::assertSame(PageRead::READ, $this->readPage('https://shop.example.test/lamp')->state);
        self::assertSame(['research.paused', 'research.resumed'], AuditLog::query()->where('action', 'like', 'research.%')->orderBy('id')->pluck('action')->all());

        config(['premier.research.enabled' => false]);
        self::assertSame(Why::TURNED_OFF, $this->readPage('https://shop.example.test/lamp')->reason);
    }

    #[Test]
    public function a_host_is_asked_no_faster_than_the_slowest_of_the_three_rules(): void
    {
        $this->web([
            'slow.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nCrawl-delay: 7\n"],
            'slow.example.test/1' => ['body' => self::LAMP], 'slow.example.test/2' => ['body' => self::LAMP], 'slow.example.test/3' => ['body' => self::LAMP],
        ]);
        config(['premier.research.seconds_between' => 3]);
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);

        $this->readPage('https://slow.example.test/1');
        self::assertSame(PageRead::READ, $this->readPage('https://slow.example.test/2')->state);
        Sleep::assertSequence([Sleep::for(7)->seconds()]);

        // Longer than a piece of work waits for its turn.
        app(HostRules::class)->describe(app(HostRules::class)->of('slow.example.test'), ['seconds_between' => 60], $this->userWith([], isOwner: true));
        $this->travel(10)->seconds();
        $this->readPage('https://slow.example.test/3');
        self::assertSame([PageRead::PAUSED, Why::HOST_WAITS], [($read = $this->readPage('https://slow.example.test/1'))->state, $read->reason]);
        self::assertTrue($read->previous !== null, 'what was read before is still known');
    }

    #[Test]
    public function errors_in_a_row_let_a_host_rest_and_one_good_answer_ends_it(): void
    {
        $this->web(['shop.example.test/lamp' => ['status' => 500]]);
        config(['premier.research.retries' => 0, 'premier.research.breaker_failures' => 3]);
        $this->freezeTime();

        for ($n = 0; $n < 3; $n++) {
            self::assertSame([PageRead::FAILED, Why::SERVER_ERROR], [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->reason]);
            $this->travel(20)->minutes();
        }

        $asked = count($this->asked());
        self::assertSame([PageRead::PAUSED, Why::HOST_RESTS], [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->reason]);
        self::assertCount($asked, $this->asked());

        $this->travel(41)->minutes();
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        self::assertSame(PageRead::READ, $this->readPage('https://shop.example.test/lamp')->state);
        self::assertSame([0, null], [($host = ResearchHost::query()->sole())->failures, $host->rests_until]);
    }

    #[Test]
    public function a_site_that_asks_us_to_wait_is_left_alone_for_as_long_as_it_says(): void
    {
        $this->web(['shop.example.test/lamp' => ['status' => 429, 'headers' => ['Retry-After' => '7200']]]);
        $this->freezeTime();

        self::assertSame([PageRead::FAILED, Why::TOO_OFTEN], [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->reason]);
        self::assertSame(1, count(preg_grep('~/lamp~', $this->asked()) ?: []), 'it was not asked a second time');
        $this->travel(119)->minutes();
        self::assertSame(Why::HOST_WAITS, $this->readPage('https://shop.example.test/lamp')->reason);
    }

    /** @return iterable<string, array{array<string, mixed>, array{string, string}, bool, bool}> what is served, how it is told, whether the wait holds, whether it was a success */
    public static function answersToTheirPace(): iterable
    {
        $wait = ['Retry-After' => '7200'];
        $riddle = '<html><body>Too many requests. <div class="g-recaptcha"></div></body></html>';
        yield 'a riddle with a wait' => [['status' => 429, 'headers' => $wait, 'body' => $riddle], [PageRead::BLOCKED, Why::CAPTCHA], true, false];
        yield 'a guard with a wait' => [['status' => 503, 'headers' => $wait, 'body' => 'Just a moment...'], [PageRead::BLOCKED, Why::GUARDED], true, false];
        yield 'a wait alone' => [['status' => 429, 'headers' => $wait], [PageRead::FAILED, Why::TOO_OFTEN], true, false];
        yield 'a closed page' => [['status' => 403, 'headers' => $wait], [PageRead::BLOCKED, Why::FORBIDDEN], false, false];
        yield 'a riddle on a page that was given out' => [['body' => $riddle], [PageRead::BLOCKED, Why::CAPTCHA], false, false];
        yield 'no page there' => [['status' => 404], [PageRead::GONE, Why::NOT_FOUND], false, true];
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array{string, string}  $told
     */
    #[Test]
    #[DataProvider('answersToTheirPace')]
    public function a_site_that_turns_us_away_is_left_alone_and_is_no_success(array $page, array $told, bool $waits, bool $isASuccess): void
    {
        $this->web(['shop.example.test/lamp' => $page]);
        $this->freezeSecond();

        self::assertSame($told, [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->reason]);

        $host = ResearchHost::query()->sole();
        self::assertSame([$waits ? 1 : 0, $waits ? 7_200 : 0, $isASuccess], [$host->failures, (int) max(0, now()->diffInSeconds($host->next_at)), $host->last_success_at !== null]);
    }

    #[Test]
    public function who_stops_research_while_a_page_waits_for_its_turn_has_stopped_that_page(): void
    {
        $owner = $this->userWith([], isOwner: true);
        $shell = ['body' => '<title>Plans</title><div id="app"></div><script src="/app.js"></script>'];
        $rendered = 0;
        config(['premier.research.renderer_url' => 'http://renderer:3100']);
        Http::fake(['renderer:3100/*' => static function () use (&$rendered) {
            $rendered++;

            return Http::response(['no' => 'busy']);
        }]);
        $stops = [
            Why::ALL_PAUSED => [static fn () => app(KillSwitch::class)->pause($owner), static fn () => app(KillSwitch::class)->resume($owner)],
            Why::EXCLUDED => [static fn () => app(HostRules::class)->exclude(ResearchHost::query()->where('host', 'app.example.test')->sole(), 'its_terms', $owner), static fn () => app(HostRules::class)->open(ResearchHost::query()->where('host', 'app.example.test')->sole(), $owner)],
        ];

        Sleep::fake(syncWithCarbon: true);
        $this->freezeTime();
        $this->web(['app.example.test/plans' => $shell]);
        $this->readPage('https://app.example.test/robots-only');

        foreach ($stops as $why => [$stop, $goOn]) {
            // Once before the page itself, and once between the page and the browser.
            foreach ([0, 1] as $requests) {
                config(['premier.research.seconds_between' => 5]);
                ResearchHost::query()->update(['next_at' => $requests === 0 ? now()->addSeconds(5) : null]);
                Sleep::whenFakingSleep($stop);
                $before = count($this->asked());

                $read = $this->readPage('https://app.example.test/plans', renders: 1);

                self::assertSame([$why, $requests, 0], [$read->reason, count($this->asked()) - $before, $rendered], $why.' after '.$requests);
                Sleep::fake(syncWithCarbon: true);
                $goOn();
            }
        }
    }

    #[Test]
    public function a_connection_that_broke_is_tried_once_more(): void
    {
        $this->web(['shop.example.test/lamp' => ['php' => 'if ($asked > 0) { $send("HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nConnection: close\r\n\r\n'.addslashes(self::LAMP).'"); }']]);

        self::assertSame(PageRead::READ, $this->readPage('https://shop.example.test/lamp')->state);
    }

    #[Test]
    public function an_allowance_ends_the_reading_and_says_what_ran_out(): void
    {
        $this->web(['shop.example.test/1' => ['body' => self::LAMP], 'shop.example.test/2' => ['body' => self::LAMP]]);
        $allowance = new BoundedAllowance([Allowance::PAGES => 5, Allowance::BYTES => 100, Allowance::SECONDS => 60]);
        $reader = app(PageReader::class);

        // The first page is longer than all that was allowed. It is kept, and is the last.
        self::assertSame(PageRead::READ, $reader->read(new PageRequest('https://shop.example.test/1', 'market'), $allowance)->state);
        self::assertSame([PageRead::OVER_BUDGET, Allowance::BYTES], [($read = $reader->read(new PageRequest('https://shop.example.test/2', 'market'), $allowance))->state, $read->reason]);
        self::assertSame([], array_values(preg_grep('~ /2$~', $this->asked()) ?: []));
        self::assertNull(ResearchPage::query()->where('address', 'https://shop.example.test/2')->sole()->state, 'our allowance says nothing about the page');

        config(['premier.research.pages_a_day' => 1]);
        self::assertSame([PageRead::OVER_BUDGET, Why::HOST_DAY], [($read = $this->readPage('https://shop.example.test/2'))->state, $read->reason]);
        self::assertFalse((new BoundedAllowance([Allowance::PAGES => 1]))->take(Allowance::MONEY, 1), 'a unit nobody named has none');
    }

    #[Test]
    public function a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::LAMP]]);
        $before = $this->readPage('https://shop.example.test/lamp')->version;

        foreach ([410 => [PageRead::GONE, Why::TAKEN_DOWN], 404 => [PageRead::GONE, Why::NOT_FOUND], 401 => [PageRead::BLOCKED, Why::LOGIN], 402 => [PageRead::BLOCKED, Why::PAY_WALL], 403 => [PageRead::BLOCKED, Why::FORBIDDEN]] as $status => $told) {
            $this->web(['shop.example.test/lamp' => ['status' => $status]]);
            $read = $this->readPage('https://shop.example.test/lamp');
            self::assertSame([...$told, null, $before?->id], [$read->state, $read->reason, $read->version, $read->previous?->id]);
        }
    }

    #[Test]
    public function a_page_that_a_script_writes_needs_a_browser_and_is_read_where_one_is_bound(): void
    {
        $this->web(['app.example.test/plans' => ['body' => '<title>Plans</title><div id="app"></div><script src="/app.js"></script>']]);
        self::assertSame([PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT], [($read = $this->readPage('https://app.example.test/plans', renders: 1))->state, $read->reason]);

        $this->app->instance(RendersPages::class, new class implements RendersPages
        {
            public function render(Address $address): Arrival
            {
                return new Arrival($address, null, 200, '<title>Plans</title><div id="app"><main>'.str_repeat('Two plans are offered here. ', 10).'</main></div><script src="/app.js"></script>', ['content-type' => 'text/html']);
            }
        });

        self::assertSame(PageRead::NEEDS_A_BROWSER, $this->readPage('https://app.example.test/plans')->state, 'nobody asked for the browser');
        self::assertSame([PageRead::READ, 'rendered'], [($read = $this->readPage('https://app.example.test/plans', renders: 1))->state, $read->version?->access]);
    }

    #[Test]
    public function a_browser_that_ran_out_of_time_before_anything_was_shown_is_not_told_as_a_page_that_needs_one(): void
    {
        $this->web(['app.example.test/plans' => ['body' => '<title>Plans</title><div id="app"></div><script src="/app.js"></script>']]);

        foreach ([[true, [PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT]], [false, [PageRead::FAILED, Why::TIMED_OUT]]] as [$isWhole, $told]) {
            $this->app->instance(RendersPages::class, new class($isWhole) implements RendersPages
            {
                public function __construct(private readonly bool $isWhole) {}

                public function render(Address $address): Arrival
                {
                    return new Arrival($address, null, 200, '<title>Plans</title><div id="app"></div><script src="/app.js"></script>', ['content-type' => 'text/html; charset=utf-8'], isWhole: $this->isWhole);
                }
            });

            self::assertSame($told, [($read = $this->readPage('https://app.example.test/plans', renders: 1))->state, $read->reason]);
        }
    }

    #[Test]
    public function what_a_script_writes_is_read_anew_although_the_document_round_it_is_unchanged(): void
    {
        $shell = '<title>Lamp</title><div id="app"></div><script src="/app.js"></script>';
        $this->web(['shop.example.test/lamp' => ['php' => 'if (stripos($request, "If-None-Match") !== false) { $send("HTTP/1.1 304 Not Modified\r\nConnection: close\r\n\r\n"); } else { $b = '.var_export($shell, true).'; $send("HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Type: text/html\r\nETag: \"shell-1\"\r\nContent-Length: ".strlen($b)."\r\n\r\n".$b); }']]);
        $price = '100.00';
        $this->app->instance(RendersPages::class, new class($price) implements RendersPages
        {
            public function __construct(private string &$price) {}

            public function render(Address $address): Arrival
            {
                return new Arrival($address, null, 200, '<title>Lamp</title><script type="application/ld+json">{"@type":"Product","name":"Lamp","offers":{"@type":"Offer","price":"'.$this->price.'","priceCurrency":"AED"}}</script><main>'.str_repeat('A lamp for the desk. ', 10).'</main>', ['content-type' => 'text/html', 'etag' => '"shell-1"']);
            }
        });
        $said = fn (): array => [($read = $this->readPage('https://shop.example.test/lamp', renders: 1))->state, $read->version?->observations()->where('attribute', 'price')->value('number')];

        self::assertSame([PageRead::READ, '100.000000'], $said());
        self::assertNull(ResearchPage::query()->sole()->etag);
        // A mark that was kept before is not sent either.
        ResearchPage::query()->update(['etag' => '"shell-1"']);
        $price = '60.00';
        self::assertSame([PageRead::READ, '60.000000'], $said());
    }

    /** Other parts of the platform stand on the fakes of the client, and are answered through them as well. */
    #[Test]
    public function the_fakes_of_the_client_answer_the_reader_too(): void
    {
        Http::fake(['shop.example.test/lamp' => Http::response(self::LAMP, 200, ['Content-Type' => 'text/html']), '*' => Http::response('', 404)]);

        self::assertSame([PageRead::READ, 'Lamp'], [($read = $this->readPage('https://shop.example.test/lamp'))->state, $read->version?->title]);
    }

    /** What a company looks for is a secret of that company, and these rows are everybody's. */
    #[Test]
    public function no_row_of_the_public_registry_can_say_who_asked_or_why(): void
    {
        $columns = DB::table('information_schema.columns')->where('table_schema', 'public')->where('table_name', 'like', 'research\_%')
            ->whereIn('table_name', ['research_hosts', 'research_pages', 'research_page_versions', 'research_observations', 'research_visits'])->pluck('column_name')->all();

        self::assertGreaterThan(80, count($columns));
        self::assertSame([], array_values(preg_grep('/user|company|entity|purpose|asked|requested|_by$|query|run_id|note|intent/', $columns) ?: []));
    }
}
