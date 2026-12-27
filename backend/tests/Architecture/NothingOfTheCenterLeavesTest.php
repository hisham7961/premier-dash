<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\FederatedToken;
use App\Domain\Ai\Control\GatewayProbe;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Connect\Way\Line;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Platform\SentryForwarder;
use App\Domain\Platform\SentryVerifier;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Workforce\Academy\Judging\AskedForReal;
use App\Domain\Workforce\Academy\Judging\Doing;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ReadsTheLegalCode;
use Tests\Support\WhatMayLeave;
use Tests\TestCase;

/**
 * No address, job, command or tool of the strategic center publishes, answers, sends, buys, pays, contacts,
 * files or changes anything outside, and nothing leaves but through the reader of public pages, the searches,
 * the gateway of the models and the notices to people of the house.
 *
 * It is read from the code and from the router, so what is written tomorrow is held to it tomorrow. The center
 * is every class of its modules, every class elsewhere that uses one of them, and every class an address of it
 * leads to. From there each class that is named is followed, through every contract to whoever fulfils it.
 *
 * `StrategyBoundaryTest` asks what the center names itself. `NothingLeavesUnseen` asks the same as this of
 * everything that runs in a test.
 */
final class NothingOfTheCenterLeavesTest extends TestCase
{
    use ReadsTheLegalCode;

    private const MODULES = '#^App\\\\(?:Domain\\\\(?:Strategy|Research)|Providers\\\\(?:Strategy|Research)|Jobs\\\\Strategy|Http\\\\(?:Controllers\\\\Api\\\\V1|Requests|Resources)\\\\Strategy)\\\\#';

    /** What a class outside the modules names when it does something for the center. */
    private const ITS_THINGS = '#^App\\\\(?:Domain\\\\(?:Strategy|Research)\\\\|Models\\\\(?:Strategy|Research)[A-Z])#';

    /** Doors of the house that nothing of the center comes to. */
    private const NOT_FOR_THE_CENTER = [
        OdooClient::class, 'App\Domain\Odoo\ProviderFactory', 'App\Providers\OdooServiceProvider',
        FederatedToken::class, GatewayProbe::class, SentryForwarder::class, SentryVerifier::class,
        // Whoever judges the cases of the employees asks for these, from a command alone.
        AskedForReal::class, Doing::class,
        // The providers of the connectivity center.
        Line::class,
    ];

    /**
     * These name what speaks to Odoo, and are asked for what is on record about an account. What of it they may
     * use is the third test here.
     */
    private const ASKED_FOR_WHAT_IS_ON_RECORD = [ProvenanceLine::class, OdooProvider::class, PrivateDestinations::class];

    /** Words for something done to somebody else. */
    private const OUTWARD = [
        'publish', 'send', 'reply', 'respond', 'post', 'comment', 'follow', 'unfollow', 'like', 'message', 'contact', 'email', 'mail', 'call',
        'buy', 'purchase', 'order', 'pay', 'payment', 'invest', 'transfer', 'file', 'lodge', 'login', 'signin', 'advertise', 'push', 'notify',
        'invite', 'subscribe', 'book', 'connect', 'webhook', 'odoo', 'deliver', 'dispatch', 'transmit', 'share',
    ];

    /** @var array<string, string> address => what the word means there */
    private const ANOTHER_MEANING = [
        'followFind' => 'puts something that was found on a list of the company, which is looked at again',
        'follow' => 'puts a name or an address on a list of the company, which is looked at again',
    ];

    /** @var array<class-string, string>|null every class under app/, without its comments */
    private static ?array $code = null;

    #[Test]
    public function every_class_that_opens_a_connection_sends_or_starts_a_program_is_named_with_whom_it_speaks_to(): void
    {
        $doors = array_keys(array_filter(self::code(), self::isADoor(...)));

        self::assertEqualsCanonicalizing(array_keys(WhatMayLeave::DOORS), $doors, 'Say in WhatMayLeave to whom the new one speaks, and what it tells.');
        self::assertSame([], array_diff(WhatMayLeave::ASKS_WITH_A_BODY, $doors));

        foreach (array_keys(WhatMayLeave::CHANGES_THE_COPY) as $place) {
            self::assertFileExists(app_path($place));
        }
    }

    #[Test]
    public function whatever_the_center_uses_comes_to_no_other_door_than_these(): void
    {
        [$from, $start] = $this->reachedFromTheCenter();
        self::assertGreaterThan(700, $start, 'The center was not found, so this reads nothing.');
        self::assertGreaterThan(2 * $start, count($from), 'Nothing was followed.');

        $reached = array_values(array_intersect(array_keys(WhatMayLeave::DOORS), array_keys($from)));
        $wrong = array_intersect($reached, self::NOT_FOR_THE_CENTER);

        self::assertSame([], array_values(array_map(static fn (string $door): string => self::way($door, $from), $wrong)));
        self::assertEqualsCanonicalizing(array_values(array_diff(array_keys(WhatMayLeave::DOORS), self::NOT_FOR_THE_CENTER)), $reached);
    }

    #[Test]
    public function what_is_on_record_about_an_account_is_told_without_asking_odoo(): void
    {
        $line = self::code()[ProvenanceLine::class];
        self::assertSame(substr_count($line, '->providers->'), substr_count($line, 'Freshness::overall($connection, $this->providers->for($connection))'));

        preg_match_all('/PrivateDestinations::(\w+)/', self::code()[OdooSetupGuide::class], $asked);
        self::assertEqualsCanonicalizing(['isOpenFor', 'latestOf'], array_values(array_unique($asked[1])));

        // To ask Odoo something, somebody has to be made who can. Nothing else that the center comes to makes one.
        [$from] = $this->reachedFromTheCenter();

        foreach (array_diff(array_keys($from), self::ASKED_FOR_WHAT_IS_ON_RECORD, self::NOT_FOR_THE_CENTER) as $class) {
            self::assertSame(0, preg_match('/\bProviderFactory\b|\bOdooProvider::class|\bPrivateDestinations \$|\bapp\(PrivateDestinations::class\)/', self::code()[$class]), $class.' may have Odoo asked');
        }
    }

    /** A page is asked for. No form is sent, nobody signs in and nothing is remembered from one page to the next. */
    #[Test]
    public function the_public_is_asked_for_a_page_and_for_nothing_else(): void
    {
        $sends = [];

        foreach (self::code() as $class => $code) {
            if (! str_starts_with($class, 'App\Domain\Research\\')) {
                continue;
            }

            self::assertDoesNotMatchRegularExpression('/withCookies|CookieJar|withBasicAuth|withDigestAuth|CURLOPT_(?:POST|USERPWD|COOKIE)|[\'"](?:Cookie|Authorization)[\'"]/', $code, $class);

            if (self::isADoor($code) && preg_match('/->(?:post|put|patch|delete|send|attach|asForm|asMultipart|withToken)\(/', $code) === 1) {
                $sends[] = $class;
            }
        }

        // The browser of the house is given an address, and a search service is given words with the key of the installation.
        self::assertEqualsCanonicalizing([BrowserService::class, SearchService::class], $sends);
        self::assertSame(1, preg_match_all('/->post\((.+?),/', self::code()[BrowserService::class], $where));
        self::assertSame(["'/render'"], $where[1]);
    }

    #[Test]
    public function no_address_of_the_center_is_for_an_act_outside(): void
    {
        $changes = 0;
        $found = [];

        foreach (self::addresses() as $route) {
            if (array_diff($route->methods(), ['GET', 'HEAD']) === []) {
                continue;
            }

            $changes++;
            $does = Str::afterLast($route->getActionName(), '@');
            $said = mb_strtolower(preg_replace('/\{[^}]*\}/', '', $route->uri()).' '.$route->getName().' '.Str::snake($does, ' '));

            foreach (self::OUTWARD as $word) {
                if (preg_match('/(?<![a-z])'.$word.'s?(?![a-z])/', $said) === 1 && ! isset(self::ANOTHER_MEANING[$does])) {
                    $found[] = $route->uri().' says '.$word;
                }
            }
        }

        self::assertGreaterThan(150, $changes, 'The addresses were not found, so this reads nothing.');
        self::assertSame([], $found, 'Nothing here acts on somebody else. Where the word means something else, a clearer one is better than a line in this test.');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function statements(): iterable
    {
        yield 'a request' => ['Http::post($url, $body);', true];
        yield 'a client that is handed in' => ['use Illuminate\Http\Client\Factory; class X { public function __construct(private Factory $http) {} }', true];
        yield 'a client of its own' => ['$client = new \GuzzleHttp\Client();', true];
        yield 'a socket' => ['$to = fsockopen($host, 25);', true];
        yield 'an address opened like a file' => ['file_get_contents("https://example.com/");', true];
        yield 'a letter' => ['Mail::to($who)->send($letter);', true];
        yield 'a notice of the framework' => ['Notification::route("mail", $to)->notify($n);', true];
        yield 'an event told to browsers' => ['class X implements ShouldBroadcast {}', true];
        yield 'a program' => ['Process::run("curl https://example.com");', true];
        yield 'a shell' => ['shell_exec($command);', true];
        yield 'a file on another machine' => ['Storage::disk("sftp")->put($name, $what);', true];

        yield 'a record' => ['StrategyPlan::query()->create($values);', false];
        yield 'a file that is there' => ['file_get_contents($path);', false];
        yield 'a statement to the database' => ['$pdo->exec($sql);', false];
        yield 'work for later' => ['LookAgain::dispatch($id);', false];
    }

    /** The reading is worth something only if it notices. */
    #[Test]
    #[DataProvider('statements')]
    public function each_way_out_is_noticed_and_ordinary_work_is_not(string $statement, bool $isAWayOut): void
    {
        self::assertSame($isAWayOut, self::isADoor($statement));
    }

    private static function isADoor(string $code): bool
    {
        return preg_match('/\bHttp::(?!fake|assert)|Http\\\\Client\\\\(?:Factory|PendingRequest)\b|\bGuzzleHttp\\\\Client\b|\bcurl_(?:multi_)?init\(|\bp?fsockopen\(|\bstream_socket_client\(|\bsocket_connect\('
            .'|(?:file_get_contents|fopen|copy)\(\s*[\'"](?:https?|ftps?|sftp):|\bftp_\w+\(|\bssh2_\w+\(|\bSoapClient\b|\bMail::|(?<![\w>:])mail\(|\bMailable\b|\bMailMessage\b|\bMailer\b|\bNotification::(?:send|route)|\bShouldBroadcast|\bBroadcast::'
            .'|\bProcess::(?!ERR|OUT)|\bnew Process\(|\bproc_open\(|\bpopen\(|\bshell_exec\(|\bpassthru\(|(?<![\w>:])(?:exec|system)\(|\bRedis::publish\(|\bLog::channel\([\'"]slack|disk\([\'"](?:s3|ftp|sftp)[\'"]\)/', $code) === 1;
    }

    /** @return list<RoutingRoute> */
    private static function addresses(): array
    {
        return array_values(array_filter(iterator_to_array(Route::getRoutes()), static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/strategy/')));
    }

    /** @return array{0: array<class-string, class-string|null>, 1: int} each class and the one that led to it, and with how many it began */
    private function reachedFromTheCenter(): array
    {
        static $found = null;

        if ($found !== null) {
            return $found;
        }

        [$names, $fulfils] = self::followed();
        $of = array_filter(array_keys(self::code()), static fn (string $class): bool => preg_match(self::MODULES, $class) === 1 || preg_grep(self::ITS_THINGS, $names[$class]) !== []);

        foreach (self::addresses() as $route) {
            foreach ([Str::before($route->getActionName(), '@'), ...app('router')->gatherRouteMiddleware($route)] as $class) {
                $of[] = is_string($class) ? Str::before($class, ':') : '';
            }
        }

        $wait = array_values(array_unique(array_filter($of, static fn (string $class): bool => isset(self::code()[$class]))));
        $start = count($wait);
        $from = array_fill_keys($wait, null);

        while (($class = array_shift($wait)) !== null) {
            if (in_array($class, self::ASKED_FOR_WHAT_IS_ON_RECORD, true)) {
                continue;
            }

            foreach ([...$names[$class], ...($fulfils[$class] ?? [])] as $next) {
                if (! array_key_exists($next, $from)) {
                    $from[$next] = $class;
                    $wait[] = $next;
                }
            }
        }

        return $found = [$from, $start];
    }

    /** @param  array<class-string, class-string|null>  $from */
    private static function way(string $class, array $from): string
    {
        $way = [$class];

        while (($class = $from[$class] ?? null) !== null) {
            $way[] = $class;
        }

        return implode(' < ', $way);
    }

    /** @return array{0: array<class-string, list<class-string>>, 1: array<class-string, list<class-string>>} whom a class names, and who fulfils a contract */
    private static function followed(): array
    {
        [$names, $fulfils] = [[], []];

        foreach (self::code() as $class => $code) {
            $space = Str::beforeLast($class, '\\');
            // What is brought in from elsewhere, `Illuminate\Database\Eloquent\Builder` for one, hides the class of that short name in the same namespace.
            preg_match_all('/^use (\w+(?:\\\\\w+)*)(?: as (\w+))?;/m', $code, $used, PREG_SET_ORDER);
            $short = [];

            foreach ($used as $one) {
                $short[$one[2] ?? class_basename($one[1])] = $one[1];
            }

            $body = (string) preg_replace('/^use App\\\\.*;$/m', '', $code);
            preg_match_all('/(?<![\w\\\\$>])([A-Z]\w+)\b/', $body, $said);
            preg_match_all('/\\\\(App\\\\[\w\\\\]+)/', $body, $whole);
            $there = static fn (string $name): bool => $name !== $class && isset(self::code()[$name]);
            $called = static fn (string $name): string => $short[$name] ?? $space.'\\'.$name;
            $names[$class] = array_values(array_unique(array_filter([...array_map($called, array_unique($said[1])), ...$whole[1]], $there)));

            if (preg_match('/^(?:final |readonly |abstract )*(?:class|enum) \w+[^{]*?\b(?:extends|implements)\b([^{]+)/m', $body, $above) === 1) {
                foreach (array_filter(array_map($called, preg_split('/[\s,]+|\bimplements\b/', $above[1], flags: PREG_SPLIT_NO_EMPTY) ?: []), $there) as $contract) {
                    // Every controller extends one class, and what one of them does is not done by the others.
                    if (preg_match('/^(?:interface |abstract class )/m', self::code()[$contract]) === 1 && ! str_starts_with($contract, 'App\Http\Controllers\\') && ! str_starts_with($contract, 'App\Models\\')) {
                        $fulfils[$contract][] = $class;
                    }
                }
            }
        }

        return [$names, $fulfils];
    }

    /** @return array<class-string, string> */
    private static function code(): array
    {
        if (self::$code === null) {
            self::$code = [];

            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$code['App\\'.strtr(substr($file->getPathname(), strlen(app_path()) + 1, -4), '/', '\\')] = self::withoutItsComments((string) file_get_contents($file->getPathname()));
                }
            }
        }

        return self::$code;
    }
}
