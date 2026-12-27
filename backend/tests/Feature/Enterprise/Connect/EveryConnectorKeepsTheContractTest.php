<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Registry\Connectors;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\ConnectStorage;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/**
 * Every manifest there is, the invented ones beside those that come with the platform, through the real gate and the
 * real reader against its invented answers: the rows that must come out, and every answer that is none. A new manifest
 * is found by its file and needs no line here.
 *
 * With `CONNECT_PROOF=write` it writes `resources/connect/proof/<provider>.json` for those that pass, which is what
 * the catalogue calls "tried on invented answers". Without, it holds what is written to what is true.
 */
final class EveryConnectorKeepsTheContractTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    /** The day the invented answers were given. */
    private const NOW = '2026-12-23 12:00:00';

    /** @var array<string, mixed> */
    private array $expected = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        $this->openTheEnterprise();
        $this->openTheWire(clockGoesOn: true);
        // What costs money to ask is asked with an approved budget. Without one it is not asked: `TheOneWayOutTest`, `WhatSystemsSayTest`.
        $this->app->instance(SaysWhetherItMayCost::class, new class implements SaysWhetherItMayCost
        {
            public function mayAsk(ConnectAccount $account): bool
            {
                return true;
            }
        });
    }

    /** @return array<string, array{0: string}> */
    public static function manifests(): array
    {
        $root = dirname(__DIR__, 4);
        $files = [...(glob($root.'/resources/connect/*.php') ?: []), ...(glob($root.'/tests/Fixtures/connect/_shape/*.php') ?: [])];
        $all = [];

        foreach ($files as $file) {
            if (! in_array(basename($file, '.php'), ShippedManifests::NO_CONNECTOR, true)) {
                $all[basename($file, '.php')] = [$file];
            }
        }

        return $all;
    }

    #[Test]
    #[DataProvider('manifests')]
    public function it_is_a_manifest_and_what_must_come_out_comes_out(string $file): void
    {
        self::assertSame([], ManifestCheck::problems(require $file));
        $manifest = Manifest::of(require $file);
        self::assertSame(preg_replace('/\.v\d+$/', '', basename($file, '.php')), $manifest->key);
        [$account, $source] = $this->begun($manifest, $this->ownBooks);
        $expected = $this->expected;
        self::assertEqualsCanonicalizing(array_keys($manifest->datasets), array_keys(array_filter($expected, static fn (string $of): bool => ! str_starts_with($of, '@'), ARRAY_FILTER_USE_KEY)), 'a dataset without an expected row');

        foreach ($manifest->datasets as $dataset => $reads) {
            // Each is read at the moment the answers were given, however long the one before had to wait.
            $this->travelTo(CarbonImmutable::parse($expected['@now'] ?? self::NOW));
            Cache::flush();
            $this->provider($manifest);
            $read = $this->readOut($source, $dataset, $this->wanted($manifest, $dataset));
            self::assertNull($read['refused'], $dataset.' '.$read['refused']?->getMessage());
            self::assertTrue(array_last($read['pages'])->isLast);
            $rows = array_merge(...array_map(static fn (Page $page): array => $page->rows, $read['pages']));
            self::assertSame([], array_merge(...array_map(static fn (Page $page): array => $page->refused, $read['pages'])), $dataset);
            self::assertSame(self::sorted($expected[$dataset]), self::sorted(array_map(self::plain(...), $rows)), $dataset);

            // Every row fits the dataset by the strict eye of the intake and carries the company of the source, not of the account.
            $this->taken($source, $dataset, $rows);

            foreach ($this->sent as $request) {
                self::assertSame('https', parse_url($request->url(), PHP_URL_SCHEME));
                $host = (string) parse_url($request->url(), PHP_URL_HOST);

                // Where a report lies nothing of ours goes along, and it is a name the manifest says whole or a person said yes to.
                if ($reads->made !== null && ($reads->made->isNamed($host) || in_array($host, $expected['@storages'] ?? [], true))) {
                    self::assertSame('GET', $request->method());
                    self::assertStringNotContainsString('invented-', (string) json_encode($request->headers()), $dataset);
                    self::assertSame([], array_values(array_diff(array_map(strtolower(...), array_keys($request->headers())), ['host', 'user-agent', 'content-length'])), $dataset);

                    continue;
                }

                self::assertContains($host, $manifest->hostsFor(self::settingsOf($account, $manifest)));
            }
        }
    }

    #[Test]
    #[DataProvider('manifests')]
    public function what_is_no_answer_is_never_data(string $file): void
    {
        $manifest = Manifest::of(require $file);
        [$account, $source] = $this->begun($manifest);
        $logged = [];
        Log::listen(static function ($line) use (&$logged): void {
            $logged[] = json_encode([$line->message, $line->context]);
        });

        foreach ($manifest->datasets as $dataset => $reads) {
            $of = match (true) {
                $reads->made !== null => "{$dataset}.asks",
                default => $reads->report === null ? $dataset : "{$dataset}.order",
            };
            $first = $reads->report === null ? $this->first($manifest, $of) : null;
            $hostile = array_map(static fn (array $one): array => [$of, ...$one], self::hostile($first, $reads->ask->answer));

            foreach ([...$hostile, ...($reads->made === null ? [] : $this->hostileWhenMade($manifest, $dataset))] as $name => [$of, $answers, $why, $detail]) {
                Cache::flush();
                ConnectAccount::query()->withoutLegalEntityScope()->update(['answered_at' => null, 'failing_since' => null, 'failing_why' => null, 'state' => ConnectAccount::ACTIVE]);
                $this->provider($manifest, [$of => $answers()]);
                $read = $this->readOut($source, $dataset, $this->wanted($manifest, $dataset));

                // A carrier that says so of a parcel that is not ours: then nothing comes of it, and it is counted.
                if ($reads->by['kind'] === 'numbers' && $detail === null && in_array($why, [Refused::NOT_ALLOWED], true) && in_array(403, $reads->ask->nothing, true)) {
                    self::assertNull($read['refused'], "{$dataset}: {$name}");
                    self::assertSame([], array_merge(...array_map(static fn (Page $page): array => [...$page->rows, ...$page->refused], $read['pages'])), "{$dataset}: {$name}");
                    self::assertSame(count(array_merge(...$this->expected['@numbers'])), array_sum(array_map(static fn (Page $page): int => $page->notThere, $read['pages'])), "{$dataset}: {$name}");

                    continue;
                }

                self::assertNotNull($read['refused'], "{$dataset}: {$name} was taken for an answer");
                self::assertSame($manifest->errors['status'][$read['refused']->status] ?? $why, $read['refused']->why, "{$dataset}: {$name}");
                $detail === null || self::assertContains($read['refused']->detail, (array) $detail, "{$dataset}: {$name}");
                self::assertSame([], $read['pages'], "{$dataset}: {$name}");
                $now = ConnectAccount::query()->withoutLegalEntityScope()->find($account->id);
                // What orders a report and what looks after it may have been answered well before that.
                $of === ($reads->made === null ? $of : "{$dataset}.asks") && self::assertNull($now->answered_at, "{$dataset}: {$name} counted as a sign that the account does well");

                foreach ($this->sent as $request) {
                    self::assertNotContains(parse_url($request->url(), PHP_URL_HOST), ['elsewhere.example', 'inside.elsewhere.example'], "{$dataset}: {$name} led away");
                }
            }
        }

        $written = implode("\n", $logged);
        self::assertNotSame('', $written);
        self::assertStringNotContainsString('invented-', $written, 'a secret in the log');
        self::assertStringNotContainsString('ignature=', $written, 'the address of a report in the log');
    }

    #[Test]
    #[DataProvider('manifests')]
    public function a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart(string $file): void
    {
        $manifest = Manifest::of(require $file);
        [, $source] = $this->begun($manifest);

        foreach ($manifest->datasets as $dataset => $reads) {
            if ($reads->report !== null || $reads->made !== null || $reads->ask->answer !== 'json') {
                continue;
            }

            [$body, $head] = $this->first($manifest, $dataset);
            $told = json_decode($body, true);
            $wanted = $this->wanted($manifest, $dataset);

            // One word more than before breaks nothing. Where the answer is the list itself, it stands in each of its things.
            $word = ['a_word_nobody_described' => ['x' => 1]];
            $more = array_is_list($told) ? array_map(static fn (array $one): array => $word + $one, $told) : $word + $told;
            $this->provider($manifest, [$dataset => [Http::response($more, 200, $head), ...$this->others($manifest, $dataset)]]);
            self::assertNull($this->readOut($source, $dataset, $wanted)['refused'], $dataset);

            // The same page for ever is no end and no loop.
            if (in_array($reads->pages['kind'], ['link', 'cursor', 'address', 'number', 'offset'], true) && count(self::files($manifest, $dataset)) > 1) {
                $this->provider($manifest, [$dataset => [Http::response($body, 200, $head)]]);
                $read = $this->readOut($source, $dataset, $wanted);
                self::assertContains($read['refused']?->detail, ['page_repeats', 'cursor_stands_still'], $dataset);
                self::assertFalse(array_last($read['pages'])->isLast, $dataset);
            }
        }
    }

    /** What the catalogue says of a connector is what this test found, by a number of the manifest and of its answers. */
    #[Test]
    #[DataProvider('manifests')]
    public function what_is_written_of_its_proof_is_true(string $file): void
    {
        if (dirname($file) !== resource_path('connect')) {
            self::assertFileDoesNotExist(resource_path('connect/proof/'.basename($file, '.php').'.json'), 'an invented connector is no proof of anything');

            return;
        }

        $manifest = Manifest::of(require $file);
        $answers = glob(base_path("tests/Fixtures/connect/{$manifest->key}/*")) ?: [];
        $proof = ['version' => $manifest->version, 'manifest' => $manifest->digest(), 'answers' => count($answers), 'of' => hash('sha256', implode('', array_map(static fn (string $one): string => (string) hash_file('sha256', $one), $answers)))];
        $at = Connectors::proofOf($manifest->key);

        if (getenv('CONNECT_PROOF') === 'write') {
            is_dir(dirname($at)) || mkdir(dirname($at));
            file_put_contents($at, json_encode($proof, JSON_PRETTY_PRINT)."\n");
        }

        self::assertFileExists($at, 'run this test with CONNECT_PROOF=write once the others pass');
        self::assertSame($proof, json_decode((string) file_get_contents($at), true), 'the manifest or its answers changed since: run this test with CONNECT_PROOF=write');
    }

    /**
     * An account of this provider as its `expected.json` wants it: `@now` is the moment the answers were given,
     * `@since` from when a dataset is read, `@settings` what a person typed,
     * `@numbers` the numbers of parcels it is asked about, one list for each question, `@key`, `@currency` and `@zone` the source.
     *
     * @return array{0: ConnectAccount, 1: ConnectSource}
     */
    private function begun(Manifest $manifest, ?LegalEntity $to = null): array
    {
        $folder = base_path('tests/Fixtures/connect/'.(str_starts_with($manifest->key, 'shape_') ? '_shape/' : '').$manifest->key);
        $this->expected = json_decode((string) file_get_contents("{$folder}/expected.json"), true, flags: JSON_THROW_ON_ERROR);
        $this->travelTo(CarbonImmutable::parse($this->expected['@now'] ?? self::NOW));
        [$account, $source] = $this->connected($manifest, $this->ours, $this->expected['@settings'] ?? [], $to, $this->expected['@key'] ?? 'store-1', $this->expected['@currency'] ?? 'KWD');
        isset($this->expected['@numbers']) && $this->theseNumbers($this->expected['@numbers']);
        // What a family of names ends in opens nothing: somebody said yes to the whole one.
        $this->app->make(LegalEntityContext::class)->runOnly((int) $account->legal_entity_id, function () use ($account): void {
            foreach ($this->expected['@storages'] ?? [] as $host) {
                ConnectStorage::query()->create(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'host' => $host, 'state' => ConnectStorage::APPROVED, 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            }
        });
        isset($this->expected['@zone']) && $source->update(['zone' => $this->expected['@zone']]);

        return [$account, $source];
    }

    /** What is read of it: from the day before, where `@since` does not say. */
    private function wanted(Manifest $manifest, string $dataset): Wanted
    {
        return new Wanted('incremental', since: isset($this->expected['@since'][$dataset]) ? CarbonImmutable::parse($this->expected['@since'][$dataset]) : now()->subDay()->toImmutable());
    }

    /**
     * @param  array{0: string, 1: array<string, string>}|null  $good
     * @return array<string, array{0: \Closure(): list<PromiseInterface>, 1: string, 2: string|list<string>|null}>
     */
    private static function hostile(?array $good, string $answer): array
    {
        $page = '<!DOCTYPE html><html><body><form><input type="password" name="p"></form></body></html>';
        $kind = ['csv' => 'text/csv', 'xml' => 'application/xml'][$answer] ?? 'application/json';
        $one = static fn (mixed $body, int $status = 200, array $headers = []): \Closure => static fn (): array => [Http::response($body, $status, $headers + ['Content-Type' => 'application/json'])];

        return [
            'a right that ended' => [$one(['message' => 'no'], 401), Refused::AUTHORITY_ENDED, null],
            'a right that does not reach' => [$one(['message' => 'no'], 403), Refused::NOT_ALLOWED, null],
            'too much, with a wait' => [$one([], 429, ['Retry-After' => '40']), Refused::TOO_FAST, null],
            'too much, without one' => [$one([], 429), Refused::TOO_FAST, null],
            'a fault of theirs' => [$one('oops', 500), Refused::THEIR_FAULT, null],
            'a question they do not know' => [$one([], 400), Refused::BAD_QUESTION, null],
            'a redirect to another host' => [$one('', 302, ['Location' => 'https://elsewhere.example/in']), Refused::NOT_AN_ANSWER, 'redirect'],
            'a sign-in page that says it went well' => [$one($page, 200, ['Content-Type' => 'text/html; charset=utf-8']), Refused::NOT_AN_ANSWER, 'sign_in_page'],
            'a sign-in page that calls itself data' => [$one($page, 200, ['Content-Type' => $kind]), Refused::NOT_AN_ANSWER, 'sign_in_page'],
            'nothing at all' => [$one('', 200, ['Content-Type' => $kind]), Refused::NOT_AN_ANSWER, 'empty'],
            ...($good === null ? [] : ['a body cut off' => [static fn (): array => [Http::response(substr($good[0], 0, intdiv(strlen($good[0]) * 2, 3)), 200, ['Content-Length' => (string) strlen($good[0]), 'Content-Type' => $kind])], Refused::NOT_AN_ANSWER, 'cut_off']]),
            ...($answer !== 'xml' ? [] : ['another shape' => [$one('<told><something>else</something></told>', 200, ['Content-Type' => $kind]), Refused::NOT_AN_ANSWER, 'other_shape'], 'a text' => [$one('<told>well</told>', 200, ['Content-Type' => $kind]), Refused::NOT_AN_ANSWER, 'other_shape'], 'half an answer without a word of it' => [$one('<told><a>1</a><b>', 200, ['Content-Type' => $kind]), Refused::NOT_AN_ANSWER, 'cut_off']]),
            ...(in_array($answer, ['csv', 'xml'], true) ? [] : ['another shape' => [$one(['something' => 'else']), Refused::NOT_AN_ANSWER, 'other_shape'], 'a text' => [$one('"well"'), Refused::NOT_AN_ANSWER, 'other_shape'], 'half an answer without a word of it' => [$one('{"a":[1,2'), Refused::NOT_AN_ANSWER, 'cut_off']]),
        ];
    }

    /**
     * What can come in the second and in the third step of a report that is made first. The step before went well.
     *
     * @return array<string, array{0: string, 1: \Closure(): list<PromiseInterface>, 2: string, 3: string}>
     */
    private function hostileWhenMade(Manifest $manifest, string $dataset): array
    {
        $made = $manifest->dataset($dataset)->made;
        $told = json_decode((string) file_get_contents(array_last(self::files($manifest, "{$dataset}.waits"))), true);
        $packed = (string) file_get_contents(self::files($manifest, "{$dataset}.lies_at")[0]);
        $page = '<!DOCTYPE html><html><body><form><input type="password" name="p"></form></body></html>';
        $put = static function (string $place, mixed $value) use ($told): \Closure {
            $body = $told;
            $here = &$body;

            foreach (preg_split('/[.\[\]]+/', $place, -1, PREG_SPLIT_NO_EMPTY) as $step) {
                $here = &$here[$step];
            }

            $here = $value;

            return static fn (): array => [Http::response($body)];
        };
        $waits = static fn (\Closure $answers, string $why, string $detail): array => ["{$dataset}.waits", $answers, $why, $detail];
        $lies = static fn (mixed $body, int $status, array $head, string $why, string $detail): array => ["{$dataset}.lies_at", static fn (): array => [Http::response($body, $status, $head)], $why, $detail];
        $huge = str_repeat(str_repeat('0', 1_048_575)."\n", 3);
        $bomb = $made->packed === 'zip' ? self::zipped($huge) : gzencode($huge, 9);

        return [
            'a report that is never ready' => $waits($put($made->state, $made->works[0]), Refused::GONE, 'report_never_ready'),
            'a report that comes to nothing each time' => $waits($put($made->state, $made->failed[0]), Refused::GONE, 'report_failed_twice'),
            'a state nobody described' => $waits($put($made->state, 'something else'), Refused::NOT_AN_ANSWER, 'other_shape'),
            'an address at another host' => $waits($put($made->address, 'https://elsewhere.example/made.gz?Signature=1'), Refused::NOT_ASKED, 'storage_not_named'),
            'an address that only ends like it' => $waits($put($made->address, 'https://'.array_first([...array_keys($made->storage), ...array_keys($made->family)]).'.elsewhere.example/made.gz'), Refused::NOT_ASKED, 'storage_not_named'),
            'an address without a lock' => $waits($put($made->address, 'http://elsewhere.example/made.gz'), Refused::NOT_ASKED, 'storage_unfit'),
            'an address with a port' => $waits($put($made->address, 'https://elsewhere.example:8443/made.gz'), Refused::NOT_ASKED, 'storage_unfit'),
            'an address with a user in it' => $waits($put($made->address, 'https://'.array_first([...array_keys($made->storage), 'x']).'@elsewhere.example/made.gz'), Refused::NOT_ASKED, 'storage_unfit'),
            'an address inside' => $waits($put($made->address, 'https://169.254.169.254/latest/meta-data'), Refused::NOT_ASKED, 'storage_unfit'),
            'a report behind a redirect' => $lies('', 302, ['Location' => 'https://elsewhere.example/in'], Refused::NOT_AN_ANSWER, 'redirect'),
            'a report whose address is over' => $lies('<Error><Code>AccessDenied</Code></Error>', 403, [], Refused::THEIR_FAULT, 'storage_refused'),
            'a report that holds far more than it is long' => $lies($bomb, 200, [], Refused::NOT_AN_ANSWER, 'too_large'),
            'a report cut in the middle' => $lies(substr($packed, 0, intdiv(strlen($packed) * 2, 3)), 200, [], Refused::NOT_AN_ANSWER, 'cut_off'),
            'a report shorter than it was said to be' => $lies($packed, 200, ['Content-Length' => (string) (strlen($packed) + 1)], Refused::NOT_AN_ANSWER, 'cut_off'),
            'a sign-in page in the place of a report' => $lies($page, 200, ['Content-Type' => 'application/zip'], Refused::NOT_AN_ANSWER, 'sign_in_page'),
            'nothing in the place of a report' => $lies('', 200, [], Refused::NOT_AN_ANSWER, 'empty'),
        ];
    }

    private static function zipped(string $text): string
    {
        $at = (string) tempnam(sys_get_temp_dir(), 'made');
        $zip = new \ZipArchive;
        $zip->open($at, \ZipArchive::OVERWRITE);
        $zip->addFromString('made.csv', $text);
        $zip->close();
        $packed = (string) file_get_contents($at);
        unlink($at);

        return $packed;
    }

    /** @return array{0: string, 1: array<string, string>} the first invented answer, with its headers */
    private function first(Manifest $manifest, string $of): array
    {
        $file = self::files($manifest, $of)[0];
        $head = (string) preg_replace('/\.[a-z]+$/', '.head.json', $file);

        return [(string) file_get_contents($file), ['Content-Type' => ['csv' => 'text/csv', 'xml' => 'application/xml'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/json', ...(is_file($head) ? json_decode((string) file_get_contents($head), true) : [])]];
    }

    /** @return list<PromiseInterface> */
    private function others(Manifest $manifest, string $of): array
    {
        return array_map(static function (string $file): PromiseInterface {
            $head = (string) preg_replace('/\.[a-z]+$/', '.head.json', $file);

            return Http::response((string) file_get_contents($file), 200, ['Content-Type' => 'application/json', ...(is_file($head) ? json_decode((string) file_get_contents($head), true) : [])]);
        }, array_slice(self::files($manifest, $of), 1));
    }

    /** @return list<string> */
    private static function files(Manifest $manifest, string $of): array
    {
        $folder = base_path('tests/Fixtures/connect/'.(str_starts_with($manifest->key, 'shape_') ? '_shape/' : '').$manifest->key);
        $files = array_values(array_filter(glob("{$folder}/{$of}*") ?: [], static fn (string $file): bool => preg_match('~/'.preg_quote($of, '~').'(?:-\d+)?\.(?:json|csv|xml|txt|gz|zip)$~D', $file) === 1));
        sort($files, SORT_NATURAL);

        return $files;
    }

    /** @param  list<Row>  $rows */
    private function taken($source, string $dataset, array $rows): void
    {
        $taken = $this->takeIn($source, $dataset, $rows);
        self::assertSame([], $taken->refused, $dataset);
        $table = Datasets::get($dataset)->table();
        // What the source says is gone, and was never here, is not kept.
        self::assertSame(count(array_filter($rows, static fn (Row $row): bool => ! $row->isGone)), \DB::table($table)->where('legal_entity_id', $this->ownBooks->id)->where('connect_source_id', $source->id)->count(), $dataset);
        self::assertSame(0, \DB::table($table)->where('legal_entity_id', $this->ours->id)->count(), $dataset);
    }

    /** The order of fields says nothing, that of rows does. */
    private static function sorted(mixed $told): mixed
    {
        if (! is_array($told)) {
            return $told;
        }

        array_is_list($told) || ksort($told);

        return array_map(self::sorted(...), $told);
    }

    /** @return array<string, mixed> */
    private static function plain(Row $row): array
    {
        $values = array_map(static fn (mixed $one): mixed => $one instanceof DateTimeInterface ? CarbonImmutable::instance($one)->toIso8601ZuluString() : $one, $row->values);

        foreach ($values as $key => $value) {
            if (is_string($value) && preg_match('/^[a-z][0-9a-f]{64}$/D', $value) === 1) {
                $values[$key] = '@person';
            }
        }

        $children = array_map(static fn (array $rows): array => array_map(static fn (array $one): array => array_map(static fn (mixed $value): mixed => $value instanceof DateTimeInterface ? CarbonImmutable::instance($value)->toIso8601ZuluString() : $value, $one), $rows), $row->children);

        return ['key' => $row->key, 'seen_at' => $row->seenAt?->toIso8601ZuluString(), 'values' => $values, 'children' => $children];
    }
}
