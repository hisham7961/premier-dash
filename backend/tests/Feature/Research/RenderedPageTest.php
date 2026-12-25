<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\PageRead;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\Why;
use App\Domain\Support\PublicAddress;
use App\Domain\Support\ReservedHosts;
use App\Models\ResearchAdapter;
use App\Models\ResearchHost;
use App\Models\ResearchVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\TestCase;

/**
 * The browser of the research as it runs in production: its own service, a real browser, and the gate as
 * its only way out. Only the far end is invented, and so is the name server the gate asks.
 */
final class RenderedPageTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;

    private const SHELL = '<html lang="en"><head><title>Shop</title></head><body><div id="root"></div>%s</body></html>';

    /** @var list<resource> */
    private array $running = [];

    private string $folder = '';

    #[After]
    protected function endThePrograms(): void
    {
        foreach ($this->running as $one) {
            proc_terminate($one, 9);
            proc_close($one);
        }

        if ($this->folder !== '') {
            array_map(unlink(...), glob($this->folder.'/*') ?: []);
            rmdir($this->folder);
        }

        $this->running = [];
    }

    #[Test]
    public function a_page_that_its_script_writes_is_read_as_a_visitor_sees_it(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::page(<<<'JS'
            fetch('/api/lamp.json').then((a) => a.json()).then((lamp) => {
                document.getElementById('root').innerHTML = '<h1>' + lamp.name + '</h1><p>A lamp of brass, made by hand in a small workshop.</p>';
                const facts = document.createElement('script');
                facts.type = 'application/ld+json';
                facts.textContent = JSON.stringify({'@context': 'https://schema.org', '@type': 'Product', name: lamp.name, offers: {'@type': 'Offer', price: lamp.price, priceCurrency: 'AED'}});
                document.head.append(facts);
            });
            JS)], 'shop.example.test/api/lamp.json' => ['headers' => ['Content-Type' => 'application/json'], 'body' => '{"name":"Desk lamp","price":"149.50"}']]);
        $this->theBrowserRuns();

        self::assertSame([PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT], [($plain = $this->readPage('https://shop.example.test/lamp'))->state, $plain->reason]);

        $read = $this->readPage('https://shop.example.test/lamp', renders: 1);

        self::assertSame([PageRead::READ, null], [$read->state, $read->reason]);
        self::assertSame('rendered', $read->version?->access);
        self::assertStringContainsString('made by hand in a small workshop', (string) $read->version->wording);
        self::assertSame('149.500000', $read->version->observations()->where('attribute', 'price')->sole()->number);
        self::assertSame([ResearchVisit::PAGE, ResearchVisit::RENDER, ResearchVisit::PAGE], array_slice(ResearchVisit::query()->where('what', '!=', 'robots')->orderBy('id')->pluck('what')->all(), 0, 3));
        self::assertNotNull(ResearchAdapter::query()->where('key', ResearchAdapter::BROWSER)->sole()->last_success_at);
    }

    #[Test]
    public function the_gate_refuses_an_address_inside_whatever_leads_there(): void
    {
        $this->web(['shop.example.test/inside' => ['body' => self::page(<<<'JS'
            const tell = (said) => { const line = document.createElement('p'); line.textContent = said; document.getElementById('root').append(line); };
            const all = ['https://inside.example.test/secrets', 'https://turning.example.test/secrets', 'https://mixed.example.test/secrets', 'https://127.0.0.1/secrets', 'https://169.254.169.254/latest/meta-data', 'https://localhost/secrets', 'http://redis/'];
            Promise.all(all.map((to) => fetch(to, {mode: 'no-cors'}).then(() => tell('reached ' + to), () => tell('refused')))).then(() => tell('Every way in was tried, and this page has enough words in it to be a page of its own, so that it is read as one.'));
            JS)], 'inside.example.test/secrets' => ['body' => 'the secret'], 'turning.example.test/secrets' => ['body' => 'the secret'], 'mixed.example.test/secrets' => ['body' => 'the secret']]);
        // The second name is public when it is asked for first and inside from then on. The third is both at once.
        $this->theBrowserRuns(['inside.example.test' => [['10.0.0.8']], 'turning.example.test' => [['127.0.0.1']], 'mixed.example.test' => [['93.184.216.34', '192.168.1.4']]]);

        $read = $this->readPage('https://shop.example.test/inside', renders: 1);

        self::assertSame(PageRead::READ, $read->state, (string) $read->reason);
        self::assertStringNotContainsString('reached', (string) $read->version?->wording);
        self::assertSame(7, substr_count((string) $read->version?->wording, 'refused'));
        self::assertSame([], array_filter($this->asked(), static fn (string $one): bool => str_contains($one, 'secrets') || str_contains($one, 'meta-data')));

        $refused = array_column($this->gateSaid(), 'what', 'host');
        self::assertSame('not_public', $refused['inside.example.test'] ?? null);
        self::assertSame('not_public', $refused['mixed.example.test'] ?? null);
        self::assertSame('not_a_public_name', $refused['127.0.0.1'] ?? null);
        self::assertSame('not_a_public_name', $refused['169.254.169.254'] ?? null);
    }

    #[Test]
    public function a_name_that_changes_its_answer_is_reached_where_it_was_judged(): void
    {
        $this->web(['turning.example.test/' => ['body' => 'Said']]);
        $this->theBrowserRuns(['turning.example.test' => [['93.184.216.40'], ['127.0.0.1']]]);

        self::assertStringContainsString(' 200 ', $this->tunnelTo('turning.example.test:443'));
        self::assertStringContainsString(' 403 ', $this->tunnelTo('turning.example.test:443'));
        self::assertStringContainsString(' 403 ', $this->tunnelTo('turning.example.test:8443'));
        self::assertStringContainsString(' 403 ', $this->tunnelTo('10.0.0.8:443'));
    }

    #[Test]
    public function what_a_browser_asks_by_itself_goes_nowhere(): void
    {
        $this->web(['shop.example.test/' => ['body' => 'Said']]);
        $this->theBrowserRuns();
        // Its maker's news, and whatever the next release of it thinks of: nobody let the page through to them.
        file_put_contents($this->folder.'/tries.mjs', strtr(<<<'JS'
            import { connect } from 'node:net';
            import { wayOut } from '%SERVICE%/way.mjs';

            const way = await wayOut('http://127.0.0.1:%GATE%', 'https://shop.example.test/');
            const to = (host) => new Promise((resolve) => {
                const line = connect(Number(new URL(way.at).port), '127.0.0.1', () => line.write(`CONNECT ${host} HTTP/1.1\r\nHost: ${host}\r\n\r\n`));
                line.once('data', (said) => { resolve(Number(said.toString().split(' ')[1])); line.destroy(); });
                line.once('error', () => resolve(0));
            });
            const said = [await to('shop.example.test:443'), await to('home.example.test:443'), await to('SHOP.example.test.:443'), await to('shop.example.test:8443')];
            way.letThrough('https://home.example.test/lib.js');
            said.push(await to('home.example.test:443'));
            way.close();
            said.push(await to('shop.example.test:443'));
            process.stdout.write(JSON.stringify(said));
            JS, ['%SERVICE%' => (string) realpath(self::service()), '%GATE%' => (string) $this->gate]));

        self::assertSame('[200,403,200,403,200,0]', shell_exec('node '.escapeshellarg($this->folder.'/tries.mjs')));
        self::assertSame([['what' => 'not_a_public_name', 'host' => 'shop.example.test']], array_map(static fn (array $one): array => ['what' => $one['what'], 'host' => $one['host']], array_slice($this->gateSaid(), 1)));
    }

    #[Test]
    public function the_browser_sends_nothing_opens_nothing_and_stays_on_the_site(): void
    {
        $this->web(['shop.example.test/greedy' => ['body' => self::page(<<<'JS'
            document.getElementById('root').innerHTML = '<p>A page with a form, a window, a file and a letter, and enough words round them to be read as a page of its own.</p><form action="/order" method="post"><input name="a" value="1"></form><form action="/ask"><input name="q" value="1"></form>';
            navigator.sendBeacon('/beacon', 'x');
            fetch('/order', {method: 'POST', body: 'a=1'}).catch(() => {});
            document.forms[0].submit(); document.forms[1].submit();
            document.forms[1].dispatchEvent(new Event('submit', {cancelable: true}));
            window.open('/window');
            const file = document.createElement('a'); file.href = '/file.zip'; file.download = 'file.zip'; document.body.append(file);
            const frame = document.createElement('iframe'); frame.src = 'https://frames.example.test/'; document.body.append(frame);
            new Image().src = '/picture.png';
            JS)], 'shop.example.test/away' => ['body' => self::page("location.href = 'https://elsewhere.example.test/';")], 'elsewhere.example.test/' => ['body' => 'Elsewhere']]);
        $this->theBrowserRuns();

        self::assertSame(PageRead::READ, ($read = $this->readPage('https://shop.example.test/greedy', renders: 1))->state, (string) $read->reason);

        $away = $this->readPage('https://shop.example.test/away', renders: 1);
        self::assertSame([PageRead::REFUSED, Why::LED_ELSEWHERE], [$away->state, $away->reason]);

        $asked = array_unique(array_map(static fn (string $one): string => explode(' ', $one, 2)[1], $this->asked()));
        self::assertEqualsCanonicalizing(['shop.example.test /robots.txt', 'shop.example.test /greedy', 'shop.example.test /away'], array_values($asked));
    }

    #[Test]
    public function a_page_has_the_browser_ask_for_nothing_that_would_not_be_read_here(): void
    {
        config(['app.url' => 'https://dash.example.test', 'premier.research.never_hosts' => ['never.example.test']]);
        DB::table('odoo_connections')->insert(['name' => 'Invented', 'base_url' => 'https://books.example.test', 'database_name' => 'invented', 'provider' => 'http', 'created_at' => now(), 'updated_at' => now()]);
        $manager = $this->userWith([], isOwner: true);
        $rules = app(HostRules::class);
        $rules->exclude(ResearchHost::query()->create(['host' => 'closed.example.test', 'with_subdomains' => true]), 'its_terms', $manager);
        $rules->describe(ResearchHost::query()->create(['host' => 'partly.example.test']), ['closed_paths' => ['/members/']], $manager);
        $closed = ['https://dash.example.test/api/v1/me', 'https://dash.example.test./api/v1/me', 'https://never.example.test/x', 'https://below.never.example.test/x', 'https://closed.example.test/x', 'https://below.closed.example.test/x',
            'https://partly.example.test/members/1', 'https://books.example.test/web/login', 'https://books.example.test/ar/my/home', 'https://books.example.test//%77eb', '/private/x', '/shop/basket?a=1'];
        $open = ['https://partly.example.test/membership', 'https://books.example.test/shop', '/shop/lamps', '/private/open'];
        $this->web(['shop.example.test/robots.txt' => ['body' => "User-agent: *\nDisallow: /private\nAllow: /private/open\nDisallow: /*/basket"],
            'shop.example.test/a' => ['body' => self::page('Promise.all('.json_encode([...$closed, ...$open]).".map((to) => fetch(to, {mode: 'no-cors'}).catch(() => {}))).then(() => { document.getElementById('root').innerHTML = '<p>Every one of them was asked for, and here are enough words to make this a page of its own.</p>'; });")],
            'shop.example.test/b' => ['body' => self::page("location.href = '/private/x';")]]);
        $this->theBrowserRuns();

        self::assertSame(PageRead::READ, ($read = $this->readPage('https://shop.example.test/a', renders: 1))->state, (string) $read->reason);
        self::assertSame([PageRead::REFUSED, Why::ROBOTS], [($read = $this->readPage('https://shop.example.test/b', renders: 1))->state, $read->reason]);

        $asked = array_unique(array_map(static fn (string $one): string => 'https://'.str_replace(' ', '', explode(' ', $one, 2)[1]), $this->asked()));
        self::assertEqualsCanonicalizing(['https://shop.example.test/robots.txt', 'https://shop.example.test/a', 'https://shop.example.test/b', ...array_map(static fn (string $one): string => str_starts_with($one, '/') ? 'https://shop.example.test'.$one : $one, $open)], array_values($asked));
        self::assertNotContains('never_opened', array_column($this->gateSaid(), 'what'), 'the browser itself did not try');
        // And should it ever try, the way out does not open.
        foreach (['dash.example.test', 'DASH.example.test.', 'never.example.test', 'below.never.example.test'] as $host) {
            self::assertStringContainsString(' 403 ', $this->tunnelTo($host.':443'), $host);
        }
        self::assertStringContainsString(' 200 ', $this->tunnelTo('www.dash.example.test:443'));
    }

    #[Test]
    public function a_page_that_never_lets_go_ends_with_its_time_and_the_next_one_is_read(): void
    {
        $this->web(['shop.example.test/hold' => ['body' => self::page("addEventListener('load', () => setTimeout(() => { for (;;) {} }, 50));")],
            'good.example.test/' => ['body' => self::page("document.getElementById('root').innerHTML = '<p>".str_repeat('A page with words. ', 12)."</p>';")]]);
        $this->theBrowserRuns();
        config(['premier.research.render_seconds' => 5]);

        self::assertSame([PageRead::FAILED, Why::TIMED_OUT], [($read = $this->readPage('https://shop.example.test/hold', renders: 1))->state, $read->reason]);
        self::assertSame([], glob($this->folder.'/page-*') ?: [], 'its browser is gone with all it kept');
        self::assertSame([PageRead::READ, []], [($read = $this->readPage('https://good.example.test/', renders: 1))->state, $read->version?->signs]);
    }

    #[Test]
    public function a_page_still_loading_when_its_time_is_up_says_so(): void
    {
        $this->web(['shop.example.test/slow' => ['body' => self::page('document.getElementById("root").innerHTML = "<p>'.str_repeat('Loading our prices. ', 12).'</p>";').'<script src="/slow.js"></script>'],
            'shop.example.test/slow.js' => ['php' => 'sleep(20); $send("HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: 2\r\n\r\n//");']]);
        $this->theBrowserRuns();
        // Enough for a browser to begin and to show the first words, also on a machine that is busy.
        config(['premier.research.render_seconds' => 12]);

        $read = $this->readPage('https://shop.example.test/slow', renders: 1);

        self::assertSame([PageRead::READ, [Extracted::STILL_LOADING]], [$read->state, $read->version?->signs]);
    }

    #[Test]
    public function each_address_is_opened_by_a_browser_that_remembers_nothing(): void
    {
        $this->web(['shop.example.test/count' => ['body' => self::page(<<<'JS'
            const before = [localStorage.getItem('was'), document.cookie].join('|');
            localStorage.setItem('was', 'here'); document.cookie = 'was=here; max-age=9999';
            document.getElementById('root').innerHTML = '<p>Remembered [' + before + '] and there is enough said here to make a page that is read as one, with some words to spare for it.</p>';
            JS)]]);
        $this->theBrowserRuns();

        foreach ([1, 2] as $time) {
            self::assertStringContainsString('Remembered [|]', (string) $this->readPage('https://shop.example.test/count', renders: 1)->version?->wording, 'time '.$time);
        }

        self::assertSame([], glob($this->folder.'/page-*') ?: [], 'a profile was left behind');
    }

    #[Test]
    public function both_ways_out_know_the_same_addresses_as_public(): void
    {
        $all = ['8.8.8.8', '93.184.216.34', '100.63.255.255', '100.64.0.1', '172.15.0.1', '172.16.0.1', '172.32.0.1', '192.0.0.9', '192.0.2.1', '192.88.99.1', '198.18.0.1', '198.20.0.1',
            '198.51.100.7', '203.0.113.7', '224.0.0.1', '255.255.255.255', '0.0.0.0', '10.1.2.3', '127.0.0.1', '168.63.129.16', '169.254.169.254', '192.168.0.1', '2606:4700::1111', '2a00:1450:4001::1', '::1', '::',
            '::ffff:10.0.0.1', '::ffff:8.8.8.8', '64:ff9b::a00:1', '100::1', '2001::1', '2001:db8::1', '2002:a00:1::', '3fff::1', 'fc00::1', 'fe80::1', 'ff02::1', '4000::1',
            '2a00:1450:4001:1:0:5efe:a00:8', '2a00:1450:4001:1:200:5efe:7f00:1', '2a00:1450:4001:1:0:5efe:808:808', '2a00:1450:4001:1::5efe:a00:8'];
        $said = shell_exec('node '.escapeshellarg(self::service().'/addresses.mjs').' '.implode(' ', array_map(escapeshellarg(...), $all)));

        foreach ((array) json_decode((string) $said, true) as $address => $isPublic) {
            // The gate may be the stricter of the two, and never the other way round.
            self::assertTrue(! $isPublic || PublicAddress::is((string) $address), $address.' is let through by the gate alone');
            self::assertSame($isPublic, PublicAddress::is((string) $address) && ! str_contains((string) $address, '.') || PublicAddress::is((string) $address) && ! str_contains((string) $address, ':'), (string) $address);
        }

        self::assertCount(count($all), (array) json_decode((string) $said, true));
    }

    #[Test]
    public function a_browser_that_does_not_answer_is_told_as_one_and_says_nothing_about_the_page(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::page('')]]);
        config(['premier.research.renderer_url' => 'http://127.0.0.1:9']);

        $read = $this->readPage('https://shop.example.test/lamp', renders: 1);

        self::assertSame([PageRead::NEEDS_A_BROWSER, Why::BROWSER_DOWN], [$read->state, $read->reason]);
        self::assertSame(Why::BROWSER_DOWN, ResearchAdapter::query()->where('key', ResearchAdapter::BROWSER)->sole()->last_error);
        self::assertSame(Why::BROWSER_DOWN, app(BrowserService::class)->why());
        self::assertSame(0, ResearchHost::query()->sole()->failures, 'the site has nothing to do with it');
    }

    #[Test]
    public function the_browser_is_asked_inside_and_never_where_an_account_was_let_in(): void
    {
        app(ReservedHosts::class)->keep(static fn (string $host): bool => $host === '10.20.30.5');

        foreach (['http://10.20.30.5:3100' => false, 'https://browser.example.com' => false, 'http://8.8.8.8:3100' => false, 'http://169.254.169.254' => false, '' => false, 'http://10.20.30.6:3100' => true, 'http://renderer:3100' => true] as $written => $is) {
            config(['premier.research.renderer_url' => $written]);
            self::assertSame($is, BrowserService::isSetUp(), $written);
        }
    }

    #[Test]
    public function what_the_service_answers_is_not_believed_blindly(): void
    {
        $this->web(['shop.example.test/lamp' => ['body' => self::page('')]]);
        config(['premier.research.renderer_url' => 'http://renderer:3100']);
        Http::fake(['renderer:3100/*' => Http::response(['status' => 200, 'address' => 'https://other.example.test/lamp', 'html' => '<p>Another site</p>', 'headers' => [], 'bytes' => 10, 'milliseconds' => 5])]);

        $read = $this->readPage('https://shop.example.test/lamp', renders: 1);

        self::assertSame([PageRead::REFUSED, Why::LED_ELSEWHERE], [$read->state, $read->reason]);
        Http::assertSent(static fn ($sent): bool => ! str_contains($sent->url(), 'renderer:3100')
            || array_keys($sent->data()) === ['address', 'agent', 'seconds', 'bytes', 'requests', 'closed']);
        self::assertCount(1, Http::recorded(static fn ($sent): bool => str_contains($sent->url(), 'renderer:3100')
            && array_keys($sent->data()) === ['address', 'agent', 'seconds', 'bytes', 'requests', 'closed'] && array_keys($sent['closed']) === ['hosts', 'robots']));
    }

    private static function page(string $script): string
    {
        return sprintf(self::SHELL, '<script>'.$script.'</script>');
    }

    private static function service(): string
    {
        return base_path('../infrastructure/renderer');
    }

    /** @param  array<string, list<list<string>>>  $names  what a name answers, one list for each time it is asked; the last stays. Every other name is public */
    private function theBrowserRuns(array $names = []): void
    {
        $browser = array_find(array_filter([getenv('RENDERER_BROWSER') ?: null, '/opt/pw-browsers/chromium', '/usr/bin/chromium', '/usr/bin/google-chrome']), static fn (string $one): bool => is_executable($one));

        if ($browser === null) {
            self::markTestSkipped('No browser is installed here. RENDERER_BROWSER names one.');
        }

        $this->folder = sys_get_temp_dir().'/renderer-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        file_put_contents($this->folder.'/names.mjs', strtr(self::NAMES, ['%NAMES%' => json_encode((object) $names, JSON_THROW_ON_ERROR)]));
        [$dns, $gate, $port] = [self::freePort(), self::freePort(), self::freePort()];

        $this->start('names', [$this->folder.'/names.mjs', (string) $dns], []);
        $this->start('gate', [self::service().'/gate.mjs'], [
            'GATE_APPLICATION' => config('app.url'), 'GATE_NEVER_HOSTS' => implode(',', (array) config('premier.research.never_hosts')),
            'GATE_PORT' => $gate, 'GATE_LISTEN' => '127.0.0.1', 'GATE_DNS' => '127.0.0.1:'.$dns, 'GATE_UPSTREAM' => config('premier.research.egress_proxy'),
        ], $gate);
        $this->start('renderer', [self::service().'/server.mjs'], [
            'RENDERER_PORT' => $port, 'RENDERER_LISTEN' => '127.0.0.1', 'RENDERER_GATE' => 'http://127.0.0.1:'.$gate, 'RENDERER_BROWSER' => $browser,
            'RENDERER_AUTHORITY' => config('premier.research.egress_authority'), 'TMPDIR' => $this->folder,
            // A browser builds no cell for root, and whoever tests may be root. The container never is.
            'RENDERER_SANDBOX' => posix_geteuid() === 0 ? 'off' : 'on',
        ], $port);
        config(['premier.research.renderer_url' => 'http://127.0.0.1:'.$port, 'premier.research.render_seconds' => 15]);
        $this->gate = $gate;
    }

    private int $gate = 0;

    private function tunnelTo(string $to): string
    {
        $socket = fsockopen('127.0.0.1', $this->gate, $code, $message, 5);
        stream_set_timeout($socket, 5);
        fwrite($socket, "CONNECT {$to} HTTP/1.1\r\nHost: {$to}\r\n\r\n");
        $said = (string) fgets($socket);
        fclose($socket);

        return $said;
    }

    /** @return list<array{what: string, host: string}> */
    private function gateSaid(): array
    {
        return array_map(static fn (string $line): array => (array) json_decode($line, true), file($this->folder.'/gate.log', FILE_IGNORE_NEW_LINES) ?: []);
    }

    /**
     * @param  list<string>  $program
     * @param  array<string, int|string>  $with
     */
    private function start(string $name, array $program, array $with, ?int $listensOn = null): void
    {
        $process = proc_open(['node', ...$program], [1 => ['file', $this->folder.'/'.$name.'.log', 'w'], 2 => ['file', $this->folder.'/'.$name.'.err', 'w']], $pipes, null,
            ['PATH' => (string) getenv('PATH'), 'HOME' => $this->folder, ...array_map(strval(...), $with)]);
        self::assertIsResource($process);
        $this->running[] = $process;

        for ($try = 0; $listensOn !== null && $try < 150; $try++) {
            if (($socket = @fsockopen('127.0.0.1', $listensOn, $code, $message, 0.1)) !== false) {
                fclose($socket);

                return;
            }

            usleep(30_000);
        }

        $listensOn === null || self::fail($name.' did not start: '.file_get_contents($this->folder.'/'.$name.'.err'));
    }

    private static function freePort(): int
    {
        $free = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($free, false), ':'), 1);
        fclose($free);

        return $port;
    }

    /** A name server that says what it is told to: one question, one record of an IPv4 address each. */
    private const NAMES = <<<'JS'
        import { createSocket } from 'node:dgram';

        const names = %NAMES%;
        const asked = {};
        const at = createSocket('udp4');

        at.on('message', (question, from) => {
            const parts = [];
            let end = 12;
            while (question[end] !== 0) { parts.push(question.subarray(end + 1, end + 1 + question[end]).toString()); end += question[end] + 1; }
            const name = parts.join('.').toLowerCase();
            const isV4 = question.readUInt16BE(end + 1) === 1;
            const turns = names[name] ?? [['93.184.216.34']];
            const all = isV4 ? turns[Math.min(asked[name] ?? 0, turns.length - 1)] : [];
            if (isV4) { asked[name] = (asked[name] ?? 0) + 1; }
            const head = Buffer.from([question[0], question[1], 0x81, 0x80, 0, 1, 0, all.length, 0, 0, 0, 0]);
            const records = all.map((one) => Buffer.from([0xc0, 12, 0, 1, 0, 1, 0, 0, 0, 0, 0, 4, ...one.split('.').map(Number)]));
            at.send(Buffer.concat([head, question.subarray(12, end + 5), ...records]), from.port, from.address);
        });
        at.bind(Number(process.argv[2]), '127.0.0.1');
        JS;
}
