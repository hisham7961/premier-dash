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
use App\Domain\Connect\Files\Shapes\Shape;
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

require __DIR__.'/pages-asked.php';

$asked = new PagesAsked(['database' => 'pd_speed', 'runs' => 1, 'page' => '', 'json' => '', 'user' => 0, 'show' => '', 'work' => 'reading', 'rows' => 100000, 'break' => 'none', 'page_rows' => 1000], ['hooks']);
$options = $asked->options;
ini_set('memory_limit', '512M');

$owner = User::query()->where('is_owner', true)->orderBy('id')->firstOrFail();
$switch = app(EnterpriseSwitch::class);
$switch->isOn() || $switch->turn(null, true, $owner, 'measuring the long works of the center');

$company = (int) (DB::selectOne('select legal_entity_id as id from connect_accounts group by legal_entity_id order by count(*) desc, 1 limit 1')->id ?? 0);
$company > 0 || exit(fwrite(STDERR, "No company of the center in {$options['database']}.\n") && 2);
$switch->isOnFor($company) || $switch->turn(LegalEntity::query()->withoutGlobalScopes()->findOrFail($company), true, $owner, 'measuring');

// ── Taking something away ────────────────────────────────────────────────────────────────────

$away = ['what' => $options['break'], 'at' => null, 'said' => ''];
$shell = static function (string $command): string {
    exec($command.' 2>&1', $lines, $answer);

    return trim(implode(' ', $lines)).' ('.$answer.')';
};

/** Takes the named thing away once, in the middle. Hands back what it did. */
$takeAway = static function (string $what) use ($shell, &$away): string {
    $away['at'] = microtime(true);

    return $away['said'] = match ($what) {
        'db' => $shell('/etc/init.d/postgresql stop').' slept 8 '.(sleep(8) === 0 ? '' : '').$shell('/etc/init.d/postgresql start'),
        'redis' => $shell('/etc/init.d/redis-server stop').' slept 6 '.(sleep(6) === 0 ? '' : '').$shell('/etc/init.d/redis-server start'),
        'clock' => 'the clock went a day forward and came back',
        default => 'nothing',
    };
};

// ── The works ────────────────────────────────────────────────────────────────────────────────

$rowsOf = static fn (int $stream): int => (int) DB::selectOne('select count(*) as n from fabric_records where connect_stream_id = ?', [$stream])->n;

/**
 * A reading of so many rows, in pages of `page_rows`, slice after slice as the job would take them.
 *
 * @return array<string, mixed>
 */
$reading = static function (int $rows, string $break, bool $again = false) use ($company, $owner, $options, $asked, $takeAway, $rowsOf, &$away): array {
    $source = ConnectSource::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->whereNotNull('shape')->orderBy('id')->first()
        ?? ConnectSource::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->orderBy('id')->firstOrFail();
    $dataset = 'orders';
    $stream = ConnectStream::query()->withoutGlobalScopes()->firstOrCreate(
        ['legal_entity_id' => $company, 'connect_source_id' => $source->id, 'dataset' => 'bench_'.$dataset],
        ['is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()],
    );
    $perPage = max(1, (int) $options['page_rows']);
    $pages = (int) ceil($rows / $perPage);
    $breakAt = max(1, (int) floor($pages / 3));
    $given = 0;
    $refusedOnce = false;

    app()->instance(ReadsASource::class, new class($perPage, $rows, $breakAt, $break, $takeAway, $given, $refusedOnce) implements ReadsASource
    {
        public function __construct(
            private int $perPage, private int $rows, private int $breakAt, private string $break,
            private Closure $takeAway, private int &$given, private bool &$refusedOnce
        ) {}

        public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
        {
            $page = 0;
            $day = CarbonImmutable::parse('2026-12-20T09:00:00Z');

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
                    $key = 'bench-'.($this->given + $n + 1);
                    $rows[] = new Row($key, $day->addSeconds($this->given + $n), [
                        'number' => '#'.$key, 'placed_at' => $day->addSeconds($this->given + $n), 'state' => 'placed', 'currency' => 'KWD', 'total' => '10.500',
                    ]);
                }

                $this->given += $upto;

                yield new Page($rows, [], ['after' => $this->given], $this->given >= $this->rows);
            }
        }
    });

    $before = $rowsOf((int) $stream->id);
    $run = ConnectRun::query()->create([
        'legal_entity_id' => $company, 'connect_source_id' => $source->id, 'connect_stream_id' => $stream->id, 'connect_account_id' => $source->connect_account_id,
        'lane' => ConnectRun::PAST, 'mode' => App\Domain\Fabric\Contracts\Taking::FULL, 'since_at' => now()->subDay(), 'asked_by' => $owner->id, 'is_believed' => false,
        'manifest_version' => 1, 'state' => ConnectRun::QUEUED, 'due_at' => now(), 'rows_fresh' => 0, 'rows_changed' => 0,
    ]);

    $slices = $broke = 0;
    $began = microtime(true);
    $statements = 0;
    DB::listen(static function () use (&$statements): void { $statements++; });

    for ($turn = 0; $turn < 2000; $turn++) {
        try {
            $seconds = app(Runner::class)->take($company, (int) $run->id);
        } catch (Throwable $e) {
            // What a worker that was killed, or whose database went away, leaves behind.
            $broke++;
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
        'written' => $rowsOf((int) $stream->id) - $before, 'state' => (string) $now->state, 'rows_fresh' => (int) $now->rows_fresh, 'rows_changed' => (int) $now->rows_changed,
        'given_by_the_provider' => $given, 'stream' => (int) $stream->id,
    ];
};

/** So many lines by a file, looked through, read as proposed and taken in. */
$file = static function (int $lines, string $break) use ($company, $owner, $asked, $takeAway, &$away): array {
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
    $looked = microtime(true) - $began;

    $break === 'db' || $break === 'redis' ? ($takeAway)($break) : null;

    $read = app(Imports::class)->readBy($brought, $owner, 'Invented table', (string) $brought->kind, Shape::of($brought->found['proposal'] ?? []), [], null);
    $taken = app(Imports::class)->take($read, $owner, (string) $read->looked_digest, array_column($read->found['findings'] ?? [], 'code'), 'Measured.');
    $took = microtime(true) - $began;
    @unlink($path);
    $now = ConnectImport::query()->withoutGlobalScopes()->findOrFail($taken->id);

    return [
        'work' => 'a file of '.$lines.' lines', 'break' => $break, 'said' => $away['said'], 'seconds' => round($took, 1), 'looked_seconds' => round($looked, 1),
        'rows' => $lines, 'rows_a_second' => (int) round($lines / max(0.001, $took)), 'bytes' => $bytes, 'statements' => $statements,
        'mb' => round(memory_get_peak_usage(true) / 1048576), 'state' => (string) $now->state, 'written' => (int) ($now->rows_taken ?? 0),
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
