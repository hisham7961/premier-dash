#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * One worker of the lane `research` that never runs out of work, for measuring what goes on beside it.
 *
 * It reads the followed pages of the competitors of every company in a copy that `strategy-records.php` filled, one
 * competitor after another and round after round, with the code the lane runs: the judged address, the tunnel, TLS,
 * the rules of the site, the words and the links of the page, a new version of it, and whatever changed at the
 * competitor. Only the far end is not there: a server of its own on this machine answers for every name with a shop
 * whose prices are others each minute. Nothing leaves the machine.
 *
 *   php tools/bench/research-walk.php --database=premier_bench_strategy --serve=/tmp/walk
 *   php tools/bench/research-walk.php --database=premier_bench_strategy --folder=/tmp/walk --worker=0 --of=2 --told=0.json
 *
 * The first is the server and writes `ready` when it answers; the second is a worker. Both end when they are told to.
 * `beside-research.php` starts them. A shop answers at once and nobody waits between two pages, so this is the lane
 * at its busiest: against real sites it stands still most of the time.
 */

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Domain\Support\HostNames;
use App\Models\LegalEntity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$options = ['database' => '', 'serve' => '', 'folder' => '', 'worker' => 0, 'of' => 1, 'told' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

if (! preg_match('/bench|perf/', $options['database'])) {
    fwrite(STDERR, "A walk writes what it reads. \"{$options['database']}\" is not named as a database for measuring.\n");
    exit(1);
}

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
// Its cache and its queue are its own, so that what it lets go of is nobody else's, and it tells nobody anything.
config(['database.connections.pgsql.database' => $options['database'], 'cache.default' => 'array', 'mail.default' => 'array', 'premier.notifications.fcm_enabled' => false, 'queue.connections.nowhere' => ['driver' => 'null'], 'queue.default' => 'nowhere']);
DB::purge('pgsql');

if ($options['serve'] !== '') {
    $names = DB::table('strategy_rival_pages')->where('is_followed', true)->distinct()->pluck('address')
        ->map(static fn (string $one): string => (string) parse_url($one, PHP_URL_HOST))->unique()->values()->all();
    DB::disconnect();
    serve($options['serve'], $names);
}

$folder = $options['folder'];
config([
    'premier.research.enabled' => true, 'premier.research.seconds_between' => 0, 'premier.research.pages_a_day' => 1_000_000, 'premier.research.renderer_url' => null,
    'premier.research.egress_proxy' => 'http://127.0.0.1:'.trim((string) file_get_contents($folder.'/ready')), 'premier.research.egress_authority' => $folder.'/authority.pem',
]);
$app->instance(HostNames::class, new class extends HostNames
{
    public function resolve(string $host): array
    {
        return ['93.184.216.34'];
    }
});

$told = ['rounds' => 0, 'competitors' => 0, 'pages' => 0, 'not_read' => 0, 'changes' => 0, 'broke' => 0, 'because' => null];
$isOver = false;
pcntl_async_signals(true);
pcntl_signal(SIGTERM, static function () use (&$isOver): void {
    $isOver = true;
});

$companies = LegalEntity::query()->withoutGlobalScopes()->whereIn('id', DB::table('strategy_rival_pages')->where('is_followed', true)->distinct()->select('legal_entity_id'))->orderBy('id')->get();
$parties = $companies->flatMap(static fn (LegalEntity $company) => app(LegalEntityContext::class)->runOnly((int) $company->id, static fn () => RivalBook::followed()->whateverItNeeds()->orderBy('id')->get()
    ->map(static fn ($party): array => [$company, $party])))->filter(static fn (array $one, int $at): bool => $at % $options['of'] === $options['worker'])->shuffle(17)->values();

while (! $isOver && $parties->isNotEmpty()) {
    $told['rounds']++;

    foreach ($parties as [$company, $party]) {
        if ($isOver) {
            break;
        }

        // As if the day of the next visit had come. What a competitor has read is let go of before it is asked again.
        DB::table('research_pages')->whereIn('id', DB::table('strategy_rival_pages')->where('strategy_party_id', $party->id)->whereNotNull('research_page_id')->select('research_page_id'))
            ->update(['visited_at' => now()->subDays(2), 'read_at' => now()->subDays(2)]);
        Cache::flush();
        $app->forgetScopedInstances();

        try {
            $read = app(LegalEntityContext::class)->runOnly((int) $company->id, static fn (): array => app(RivalsAtWork::class)
                ->read(app(CompanyKnowledge::class)->of($company), now()->addMinutes(10)->toDateTimeImmutable(), $party->fresh()));
            $told['competitors']++;

            foreach (['pages', 'not_read', 'changes'] as $what) {
                $told[$what] += $read[$what];
            }
        } catch (Throwable $e) {
            $told['broke']++;
            $told['because'] = mb_substr($e::class.': '.$e->getMessage(), 0, 300);
        }

        file_put_contents($options['told'], json_encode($told, JSON_THROW_ON_ERROR));
    }
}

/** @param  list<string>  $names */
function serve(string $folder, array $names): never
{
    is_dir($folder) || mkdir($folder, 0700, true);
    file_put_contents($folder.'/openssl.cnf', "[req]\ndistinguished_name=dn\nx509_extensions=v3\n[dn]\n[v3]\nbasicConstraints=critical,CA:TRUE\nsubjectAltName="
        .implode(',', array_map(static fn (string $name): string => 'DNS:'.$name, $names))."\n");
    $with = ['config' => $folder.'/openssl.cnf', 'digest_alg' => 'sha256', 'private_key_bits' => 2_048, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'x509_extensions' => 'v3'];
    $key = openssl_pkey_new($with);
    openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'walk.example'], $key, $with), null, $key, 30, $with), $certificate);
    openssl_pkey_export($key, $secret, null, $with);
    file_put_contents($folder.'/authority.pem', $certificate);
    file_put_contents($folder.'/site.pem', $certificate.$secret);

    $at = stream_socket_server('tcp://127.0.0.1:0');
    file_put_contents($folder.'/ready.new', (string) substr((string) strrchr((string) stream_socket_get_name($at, false), ':'), 1));
    rename($folder.'/ready.new', $folder.'/ready');
    pcntl_signal(SIGCHLD, SIG_IGN);

    while (true) {
        $one = @stream_socket_accept($at, 60);

        if ($one === false) {
            continue;
        }

        if (pcntl_fork() !== 0) {
            fclose($one);

            continue;
        }

        stream_set_timeout($one, 5);
        said($one);
        fwrite($one, "HTTP/1.1 200 Connection established\r\n\r\n");
        stream_context_set_option($one, ['ssl' => ['local_cert' => $folder.'/site.pem', 'verify_peer' => false]]);

        if (@stream_socket_enable_crypto($one, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true && preg_match('/^GET (\S+) .*?\r\nHost: ([^\r\n]+)/s', said($one), $asked) === 1) {
            [$status, $kind, $body] = $asked[1] === '/robots.txt' ? [200, 'text/plain', "User-agent: *\nAllow: /\n"] : [200, 'text/html; charset=utf-8', shop($asked[2], $asked[1])];
            @fwrite($one, "HTTP/1.1 {$status} Said\r\nConnection: close\r\nContent-Type: {$kind}\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body);
        }

        @fclose($one);
        // Nothing of the application is let go of by one that only answers.
        posix_kill(posix_getpid(), SIGKILL);
    }
}

/** @param  resource  $one */
function said($one): string
{
    for ($all = ''; ! str_contains($all, "\r\n\r\n");) {
        $more = fread($one, 1);

        if ($more === '' || $more === false) {
            return $all;
        }

        $all .= $more;
    }

    return $all;
}

/** A page of a shop as they are: some eighty kilobytes, sixty links, twelve products of which three cost something else each minute. */
function shop(string $host, string $path): string
{
    $of = crc32($host.$path);
    $minute = intdiv(time(), 60);
    $products = $links = $words = '';

    for ($n = 0; $n < 12; $n++) {
        $name = 'Rose care '.($of % 900 + $n).' '.(50 * (1 + $n % 6)).' ml';
        $price = number_format(1 + ($of >> $n) % 9 + ($n < 3 ? ($minute % 20) / 20 : 0), 3, '.', '');
        $products .= '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'sku' => 'W'.($of % 900 + $n),
            'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'KWD', 'availability' => 'https://schema.org/InStock']]).'</script>';
        $words .= "<article class=\"product-card product-card--wide\" data-n=\"{$n}\"><h2>{$name}</h2><p>{$price} KWD</p><p>".str_repeat('Made in small batches and sent the same day within the city. ', 40).'</p></article>';
    }

    for ($n = 0; $n < 60; $n++) {
        $links .= '<li><a class="nav__link nav__link--level-2" href="/p/'.($of % 900 + $n).'">Rose care '.($of % 900 + $n).'</a></li>';
    }

    return "<!doctype html><html lang=\"en\"><head><title>{$host}{$path}</title>{$products}</head><body><nav><ul>{$links}</ul></nav><main><h1>{$host}</h1>{$words}</main><footer>".str_repeat('<div class="spacer"></div>', 900).'</footer></body></html>';
}
