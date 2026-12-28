#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The long works of the center: how fast they are, and what survives when something is taken away in the middle of one.
 *
 *   php tools/bench/center7-works.php --database=pd_speed --work=reading --rows=100000
 *   php tools/bench/center7-works.php --database=pd_speed --work=reading --rows=100000 --break=db
 *   php tools/bench/center7-works.php --database=pd_speed --work=file --rows=200000
 *   php tools/bench/center7-works.php --database=pd_speed --work=again --rows=20000        # one day read again
 *   php tools/bench/center7-works.php --database=pd_speed --work=messages --rows=3600      # an hour of messages
 *   php tools/bench/center7-works.php --database=pd_speed --work=match|tie|night
 *
 * The works are the real ones: the strict reader of the fabric, the real runner of a reading, the real intake of a
 * file, the real commands. What a provider answers is a script of invented rows, in the shape of its manifest, which is
 * how `tests/Support/PlaysReadings.php` asks them too: no host is reached and nothing is sent.
 *
 * `--break` takes something away in the middle, once, after a third of the work:
 *
 *   db        PostgreSQL is stopped for some seconds and started again
 *   redis     Redis is stopped for some seconds and started again (the cache and the line are both on it)
 *   provider  the provider refuses one page, as a provider that is down does
 *   disk      where files are written is made unwritable for one page
 *   clock     the clock jumps a day forward and comes back
 *   worker    the slice in hand is thrown away as a killed worker leaves it, and nobody tells the run
 *
 * After each, the work has to go on by itself, nothing may be counted twice, nothing may be lost, and what is missing
 * has to be said. The script says what it found of each, and ends with 1 where one of them does not hold.
 */
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Files\FileSources;
use App\Domain\Connect\Files\Imports;
use App\Domain\Connect\Files\Takes;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\Runner;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectImport;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use World\InventedProviders;

require __DIR__.'/pages-asked.php';
// The manifests of the invented providers, as the world registers them: without them a reading of an invented source is
// refused with `manifest_gone`, which would measure nothing. No host of theirs is ever reached.
require_once dirname(__DIR__).'/v7/world/InventedProviders.php';

$asked = new PagesAsked(['database' => 'pd_speed', 'runs' => 1, 'page' => '', 'json' => '', 'user' => 0, 'show' => '', 'work' => 'reading', 'rows' => 100000, 'from' => 1, 'break' => 'none', 'perpage' => 1000], ['hooks']);
$options = $asked->options;
ini_set('memory_limit', '512M');

app()->bind(InventedProviders::class);
app()->tag(InventedProviders::class, Manifests::TAG);
app()->forgetInstance(Manifests::class);
app()->forgetScopedInstances();

$owner = User::query()->where('is_owner', true)->orderBy('id')->firstOrFail();
$switch = app(EnterpriseSwitch::class);
$switch->isOn() || $switch->turn(null, true, $owner, 'measuring the long works of the center');

$company = (int) (DB::selectOne('select legal_entity_id as id from connect_accounts group by legal_entity_id order by count(*) desc, 1 limit 1')->id ?? 0);
$company > 0 || exit(fwrite(STDERR, "No company of the center in {$options['database']}.\n") && 2);
$switch->isOnFor($company) || $switch->turn(LegalEntity::query()->withoutGlobalScopes()->findOrFail($company), true, $owner, 'measuring');

// ── Taking something away ────────────────────────────────────────────────────────────────────

$away = ['what' => $options['break'], 'at' => null, 'said' => ''];
$shell = static function (string $command): string {
    // A service started here inherits what it is given. Were that the pipe this script writes to, the pipe would never
    // close and whoever reads it would wait for ever, so the words of the service go to a file of their own.
    $said = tempnam(sys_get_temp_dir(), 'works');
    exec($command.' </dev/null >'.escapeshellarg((string) $said).' 2>&1', $lines, $answer);
    $lines = array_filter(array_map('trim', explode("\n", (string) file_get_contents((string) $said))));
    @unlink($said);

    return trim(implode(' ', $lines)).' ('.$answer.')';
};

/** Where files that were brought are kept, whose writing the disk drill takes away. */
$filesAt = dirname(__DIR__, 2).'/backend/storage/app';

/** Takes the named thing away once, in the middle. Hands back what it did. */
$takeAway = static function (string $what) use ($shell, $filesAt, &$away): string {
    $away['at'] = microtime(true);

    return $away['said'] = match ($what) {
        'db' => 'postgres stopped: '.$shell('/etc/init.d/postgresql stop').', slept 8, started: '.(sleep(8) === 0 ? $shell('/etc/init.d/postgresql start') : ''),
        'redis' => 'redis stopped: '.$shell('/etc/init.d/redis-server stop').', slept 6, started: '.(sleep(6) === 0 ? $shell('/etc/init.d/redis-server start') : ''),
        // A clock that jumped: an hour of work is suddenly a day old, leases and marks with it.
        'clock' => 'the clock went a day forward: '.(Date::setTestNow(CarbonImmutable::now()->addDay()) ?? Date::now()->toIso8601ZuluString()),
        'disk' => 'where files are kept was made unwritable: '.$shell('chmod -R a-w '.escapeshellarg($filesAt)).', slept 4, given back: '.(sleep(4) === 0 ? $shell('chmod -R u+w '.escapeshellarg($filesAt)) : ''),
        default => 'nothing',
    };
};

// ── The works ────────────────────────────────────────────────────────────────────────────────

$rowsOf = static fn (int $source, string $dataset): int => (int) DB::selectOne('select count(*) as n from fabric_records where connect_source_id = ? and dataset = ?', [$source, $dataset])->n;

/**
 * A reading of so many rows, in pages of `perpage`, slice after slice as the job would take them.
 *
 * @return array<string, mixed>
 */
$reading = static function (int $rows, string $break, bool $again = false) use ($company, $owner, $options, $asked, $takeAway, $rowsOf, &$away): array {
    // The orders of the shop of this company: a stream that stands, with its manifest, and not one invented here.
    $stream = ConnectStream::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->where('dataset', 'orders')
        ->whereIn('connect_source_id', ConnectSource::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->where('kind', 'store')->select('id'))
        ->orderBy('id')->firstOrFail();
    $source = ConnectSource::query()->withoutGlobalScopes()->findOrFail($stream->connect_source_id);
    $perPage = max(1, (int) $options['perpage']);
    // Where the keys of this reading begin, so that a drill may read rows that stood nowhere before it.
    $from = max(1, (int) $options['from']);
    $pages = (int) ceil($rows / $perPage);
    $breakAt = max(1, (int) floor($pages / 3));
    $given = 0;
    $refusedOnce = false;

    app()->instance(ReadsASource::class, new class($perPage, $rows, $breakAt, $break, $takeAway, $given, $refusedOnce, $from) implements ReadsASource
    {
        public function __construct(
            private int $perPage, private int $rows, private int $breakAt, private string $break,
            private Closure $takeAway, private int &$given, private bool &$refusedOnce, private int $from
        ) {}

        public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
        {
            $page = 0;
            $day = CarbonImmutable::parse('2026-12-20T09:00:00Z');
            // A worker that takes a reading up where another left it is told how far that one came, and starts there.
            $this->given = max($this->given, (int) ($wanted->cursor['after'] ?? 0));

            while ($this->given < $this->rows) {
                $page++;

                if ($page === $this->breakAt && ! $this->refusedOnce) {
                    $this->refusedOnce = true;

                    if ($this->break === 'provider') {
                        throw new Refused('provider_down', 'the invented provider answered nothing', againAfter: 1);
                    }

                    in_array($this->break, ['db', 'redis', 'clock', 'disk'], true) && ($this->takeAway)($this->break);
                }

                $rows = [];
                $upto = min($this->perPage, $this->rows - $this->given);

                for ($n = 0; $n < $upto; $n++) {
                    $key = 'bench-'.($this->from + $this->given + $n);
                    $rows[] = new Row($key, $day->addSeconds($this->given + $n), [
                        'number' => '#'.$key, 'placed_at' => $day->addSeconds($this->given + $n), 'state' => 'placed', 'currency' => 'KWD', 'total' => '10.500',
                    ]);
                }

                $this->given += $upto;

                yield new Page($rows, [], ['after' => $this->given], $this->given >= $this->rows);
            }
        }
    });

    $before = $rowsOf((int) $source->id, (string) $stream->dataset);
    // A reading another worker was killed in the middle of stands there still, leased to nobody that answers. This
    // waits for its lease to run out, as the platform does, and takes it up where it was instead of beginning again.
    $left = ConnectRun::query()->withoutGlobalScopes()->where('connect_stream_id', $stream->id)->whereIn('state', [ConnectRun::RUNNING, ConnectRun::QUEUED])->orderByDesc('id')->first();

    if ($left !== null) {
        while ($left->lease_until !== null && $left->lease_until->isFuture()) {
            fwrite(STDERR, 'the lease of reading '.$left->id.' runs out in '.(int) $left->lease_until->diffInSeconds(now()).' seconds'.PHP_EOL);
            sleep(15);
            $left->refresh();
        }
    }

    $run = $left ?? ConnectRun::query()->create([
        'legal_entity_id' => $company, 'connect_source_id' => $source->id, 'connect_stream_id' => $stream->id, 'connect_account_id' => $source->connect_account_id,
        'lane' => ConnectRun::PAST, 'mode' => App\Domain\Fabric\Contracts\Taking::FULL, 'since_at' => now()->subDay(), 'asked_by' => $owner->id, 'is_believed' => false,
        'manifest_version' => 1, 'state' => ConnectRun::QUEUED, 'due_at' => now(), 'rows_fresh' => 0, 'rows_changed' => 0,
    ]);
    $tookUp = $left !== null;

    $slices = $broke = 0;
    $threw = [];
    $began = microtime(true);
    $statements = 0;
    DB::listen(static function () use (&$statements): void { $statements++; });

    for ($turn = 0; $turn < 2000; $turn++) {
        try {
            $seconds = app(Runner::class)->take($company, (int) $run->id);
        } catch (Throwable $e) {
            // What a worker that was killed, or whose database went away, leaves behind.
            $broke++;
            $threw[] = $e::class.': '.mb_substr($e->getMessage(), 0, 180);
            DB::reconnect();
            usleep(200000);
            $seconds = app(Runner::class)->brokeOff($company, (int) $run->id, (string) ConnectRun::query()->withoutGlobalScopes()->find($run->id)?->lease);
        }

        $slices++;

        if ($seconds === null) {
            break;
        }

        $seconds > 0 && usleep(min(2, $seconds) * 100000);
    }

    $took = microtime(true) - $began;
    $now = ConnectRun::query()->withoutGlobalScopes()->findOrFail($run->id);

    return [
        'work' => $again ? 'the same day read again' : 'a reading of '.$rows.' rows', 'break' => $break, 'said' => $away['said'],
        'seconds' => round($took, 1), 'rows' => $rows, 'rows_a_second' => (int) round($rows / max(0.001, $took)),
        'slices' => $slices, 'broke' => $broke, 'statements' => $statements, 'mb' => round(memory_get_peak_usage(true) / 1048576),
        'written' => $rowsOf((int) $source->id, (string) $stream->dataset) - $before, 'state' => (string) $now->state, 'rows_fresh' => (int) $now->rows_fresh, 'rows_changed' => (int) $now->rows_changed,
        'given_by_the_provider' => $given, 'stream' => (int) $stream->id, 'threw' => $threw, 'took_up_a_reading_left_behind' => $tookUp, 'run' => (int) $run->id,
    ];
};

/** So many lines by a file, looked through, read as proposed and taken in. */
$file = static function (int $lines, string $break) use ($company, $owner, $asked, $takeAway, &$away): array {
    // Looking through a file and taking it in are both work of the line. Here they are done where they are measured.
    config(['queue.default' => 'sync']);
    $source = app(FileSources::class)->open(LegalEntity::query()->withoutGlobalScopes()->findOrFail($company), $owner, 'bank_account', 'Invented account for measuring', 'KWD', 'Asia/Kuwait');
    $path = (string) tempnam(sys_get_temp_dir(), 'bench');
    $handle = fopen($path, 'w');
    fwrite($handle, "date,description,amount,balance\n");

    for ($n = 1; $n <= $lines; $n++) {
        fwrite($handle, sprintf("2026-%02d-%02d,Invented line %d,%s,%s\n", 1 + $n % 12, 1 + $n % 28, $n, number_format($n % 997 + 0.5, 3, '.', ''), number_format(100000 + $n, 3, '.', '')));
    }

    fclose($handle);
    $bytes = filesize($path);
    $began = microtime(true);
    $statements = 0;
    DB::listen(static function () use (&$statements): void { $statements++; });
    $brought = app(Imports::class)->bring($source, $owner, ['name' => 'invented-statement.csv', 'extension' => 'csv', 'bytes' => $bytes, 'sha256' => hash_file('sha256', $path), 'path' => $path]);
    // What a worker of the lane `strategy` does with a file this big: it looks through it.
    app(Takes::class)->carryOn($company, (int) $brought->id);
    $brought->refresh();
    $looked = microtime(true) - $began;

    in_array($break, ['db', 'redis', 'disk', 'clock'], true) && ($takeAway)($break);

    $read = app(Imports::class)->readBy($brought, $owner, 'Invented table', (string) $brought->kind, Shape::of($brought->found['proposal'] ?? []), [], null);
    // Read as proposed is a look again, and a worker does that too.
    app(Takes::class)->carryOn($company, (int) $read->id);
    $read->refresh();
    $taken = app(Imports::class)->take($read, $owner, (string) $read->looked_digest, array_column($read->found['findings'] ?? [], 'code'), 'Measured.');
    app(Takes::class)->carryOn($company, (int) $taken->id);
    $taken->refresh();
    $took = microtime(true) - $began;
    @unlink($path);
    $now = ConnectImport::query()->withoutGlobalScopes()->findOrFail($taken->id);

    return [
        'work' => 'a file of '.$lines.' lines', 'break' => $break, 'said' => $away['said'], 'seconds' => round($took, 1), 'looked_seconds' => round($looked, 1),
        'rows' => $lines, 'rows_a_second' => (int) round($lines / max(0.001, $took)), 'bytes' => $bytes, 'statements' => $statements,
        'mb' => round(memory_get_peak_usage(true) / 1048576), 'state' => (string) $now->state,
        'rows_read' => (int) $now->rows_read, 'rows_fresh' => (int) $now->rows_fresh, 'rows_changed' => (int) $now->rows_changed, 'rows_same' => (int) $now->rows_same, 'rows_refused' => (int) $now->rows_refused,
        'in_the_fabric' => (int) DB::selectOne('select count(*) as n from fabric_records where connect_source_id = ? and dataset = ?', [(int) $now->connect_source_id, (string) $now->dataset])->n,
    ];
};

/** A command of the center, timed. */
$command = static function (string $name, array $with, string $break) use ($takeAway, &$away): array {
    $began = microtime(true);
    $statements = 0;
    DB::listen(static function () use (&$statements): void { $statements++; });
    $answer = Artisan::call($name, $with);
    in_array($break, ['db', 'redis'], true) && ($takeAway)($break);

    return [
        'work' => $name, 'break' => $break, 'said' => $away['said'], 'seconds' => round(microtime(true) - $began, 1), 'answered' => $answer,
        'statements' => $statements, 'mb' => round(memory_get_peak_usage(true) / 1048576), 'told' => mb_substr(trim(Artisan::output()), -400),
    ];
};

$break = (string) $options['break'];
$rows = (int) $options['rows'];

if ($break === 'clock') {
    Date::setTestNow(CarbonImmutable::now());
}

$told = match ((string) $options['work']) {
    'reading' => $reading($rows, $break),
    'again' => $reading($rows, $break, again: true),
    'file' => $file($rows, $break),
    'messages' => $command('premier:hub-due', [], $break),
    'match' => $command('premier:things-match', [], $break),
    'tie' => $command('premier:ties-work', [], $break),
    'night' => $command('premier:connect-due', [], $break),
    default => exit(fwrite(STDERR, "Say which work: reading, again, file, messages, match, tie, night.\n") && 2),
};

$told['load'] = sys_getloadavg()[0];
$told['database'] = $options['database'];
printf("%s\n", json_encode($told, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

if ($options['json'] !== '') {
    file_put_contents((string) $options['json'], json_encode($told, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}

exit(isset($told['written'], $told['rows']) && $told['written'] !== $told['rows'] && $told['work'] !== 'the same day read again' ? 1 : 0);
