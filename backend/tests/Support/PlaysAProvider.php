<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Connect\Contracts\KnowsTheNumbers;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Contracts\WhichNumbers;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Made;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Way\Destinations;
use App\Domain\Support\HostNames;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\PostCondition;

/**
 * An invented provider at the other end of the real gate: names lead to an address of the open internet, answers come
 * from `tests/Fixtures/connect/<provider>` or from a test, and what was asked is written down. Over {@see EnterpriseWorld}.
 */
trait PlaysAProvider
{
    /** @var array<string, list<string>> what a name leads to; every other one leads to an address outside */
    private array $leadsTo = [];

    /** @var list<Request> */
    private array $sent = [];

    /** @var array<string, int> */
    private array $played = [];

    /** @var list<string> */
    private array $notAReading = [];

    private ?string $reading = null;

    /** @param  list<string>  $folders  of manifests beside those of the platform */
    private function openTheWire(array $folders = [], bool $clockGoesOn = false): void
    {
        // With the clock, whoever waits for a turn has waited: a provider that allows few questions is read to its end.
        Sleep::fake(syncWithCarbon: $clockGoesOn);
        Cache::flush();
        $this->app->instance(HostNames::class, new class(fn (string $host): array => $this->leadsTo[$host] ?? ['93.184.216.34']) extends HostNames
        {
            public function __construct(private readonly \Closure $of) {}

            public function resolve(string $host): array
            {
                return ($this->of)($host);
            }
        });
        $this->app->instance(Manifests::class, new Manifests(array_map(static fn (string $folder): ShippedManifests => new ShippedManifests($folder), [resource_path('connect'), base_path('tests/Fixtures/connect/_shape'), ...$folders])));
    }

    /**
     * An account that reads, with every secret its manifest names, and one source in it.
     *
     * @param  array<string, string>  $settings
     * @return array{0: ConnectAccount, 1: ConnectSource}
     */
    private function connected(Manifest $manifest, LegalEntity $company, array $settings = [], ?LegalEntity $to = null, string $key = 'store-1', ?string $currency = 'KWD'): array
    {
        $settings += array_map(static fn (array $one): string => (string) ($one['example'] ?? $one['one_of'][0] ?? 'x'), $manifest->settings);
        $account = $this->accountOf($company, $manifest->key, ['settings' => $settings, 'manifest_version' => $manifest->version]);

        foreach ($manifest->secrets() as $secret) {
            ConnectSecret::query()->create(['legal_entity_id' => $company->id, 'connect_account_id' => $account->id, 'key' => $secret, 'sealed' => self::secretOf($manifest, $secret, (int) $account->id), 'given_by' => $this->owner->id]);
        }

        foreach ($manifest->hosts as $written) {
            $own = Manifest::ownHost($written);

            if ($own !== null) {
                ConnectHost::query()->withoutLegalEntityScope()->firstOrCreate(['legal_entity_id' => $company->id, 'host' => $settings[$own]], ['why' => 'invented', 'state' => ConnectHost::APPROVED, 'asked_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now()]);
            }
        }

        return [$account, $this->giveSource($account, $to ?? $company, $manifest->told['sources']['kind'], $key, ['currency' => $currency])];
    }

    private static function secretOf(Manifest $manifest, string $secret, int $account): string
    {
        static $keys = [];
        $kind = $manifest->auth['assertion']['kind'] ?? $manifest->auth['by'] ?? null;

        // A key that signs has to be one.
        if (str_contains($secret, 'private_key') && in_array($kind, ['jwt_es256', 'jwt_rs256'], true)) {
            if (! isset($keys[$kind])) {
                $made = openssl_pkey_new($kind === 'jwt_es256' ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] : ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
                openssl_pkey_export($made, $keys[$kind]);
            }

            return $keys[$kind];
        }

        return "invented-{$secret}-of-{$account}";
    }

    /**
     * What the provider answers, by the key of the question, one after the other; the last one stays. Without a word
     * about one, the files of its folder answer.
     *
     * @param  array<string, list<PromiseInterface>>  $answers
     */
    private function provider(Manifest $manifest, array $answers = [], array $settings = [], ?string $folder = null): void
    {
        $folder ??= base_path('tests/Fixtures/connect/'.(str_starts_with($manifest->key, 'shape_') ? '_shape/' : '').$manifest->key);
        [$this->sent, $this->played] = [[], []];
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($manifest, $answers, $folder): PromiseInterface {
            $this->sent[] = $request;
            $of = $this->readingOf($manifest, $request);
            $turn = $this->played[$of] = ($this->played[$of] ?? 0) + 1;

            if (isset($answers[$of])) {
                $one = $answers[$of][min($turn, count($answers[$of])) - 1];

                return $one instanceof \Closure ? $one($request) : $one;
            }

            if ($of === 'auth' && $manifest->auth['gives']['token'] === Manifest::COOKIES) {
                return Http::response([], 200, ['Set-Cookie' => ["session=invented-{$turn}; Path=/; Expires=Wed, 30 Dec 2026 10:00:00 GMT; HttpOnly", "seen={$turn}; Secure"]]);
            }

            if ($of === 'auth') {
                return Http::response(array_reduce(array_keys((array) $manifest->auth['gives']), static function (array $told, string $what) use ($manifest, $turn): array {
                    $told[$manifest->auth['gives'][$what]] = ['token' => "invented-short-{$turn}", 'lasts' => 3_600, 'lasting' => "invented-lasting-{$turn}", 'scopes' => implode(' ', $manifest->auth['reads'])][$what];

                    return $told;
                }, []));
            }

            return self::fromFile($folder, $of, $turn);
        });
    }

    private static function fromFile(string $folder, string $of, int $turn): PromiseInterface
    {
        $files = array_values(array_filter(glob("{$folder}/{$of}*") ?: [], static fn (string $file): bool => preg_match('~/'.preg_quote($of, '~').'(?:-\d+)?\.(?:json|csv|xml|txt|gz|zip)$~D', $file) === 1));
        natsort($files);
        $file = $files[min($turn, count($files)) - 1] ?? throw new \LogicException("Nobody invented an answer to {$of} in {$folder}.");
        $head = (string) preg_replace('/\.[a-z]+$/', '.head.json', $file);
        $kind = ['json' => 'application/json', 'csv' => 'text/csv', 'xml' => 'application/xml', 'gz' => 'application/octet-stream'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'text/plain';

        return Http::response((string) file_get_contents($file), 200, ['Content-Type' => $kind, ...(is_file($head) ? (array) json_decode((string) file_get_contents($head), true) : [])]);
    }

    /** The question a request is, which has to be one that its manifest names as a reading. */
    private function readingOf(Manifest $manifest, Request $request): string
    {
        $asked = $request->method().' '.$request->url();

        try {
            $of = $this->questionOf($manifest, $request);
        } catch (\LogicException $nobodyNamesIt) {
            $this->notAReading[] = "{$manifest->key}: {$asked}, which no manifest names";

            throw $nobodyNamesIt;
        }

        // A right is got by a post, a file that was made is fetched, and everything else is asked as its question is written.
        $may = match (true) {
            $of === 'auth' => ['GET', 'POST'],
            str_ends_with($of, '.lies_at') => ['GET'],
            default => array_intersect([$manifest->asks[$of]->method], ['GET', 'POST']),
        };
        in_array($request->method(), $may, true) || $this->notAReading[] = "{$manifest->key}: {$asked}, asked as {$of}";

        return $of;
    }

    /** Whoever plays a provider in a test is held to this, whatever the test is about and whatever became of the question. */
    #[PostCondition]
    protected function nothingWasAskedButReadings(): void
    {
        if ($this->notAReading !== []) {
            self::fail("A provider is asked what its manifest names as a reading, and nothing else:\n - ".implode("\n - ", array_unique($this->notAReading)));
        }
    }

    /**
     * Which question of the manifest a request is: of those whose method, path and body fit the one that shares most
     * fixed words of its query. Among equals it is the one that is being read, and then the first.
     */
    private function questionOf(Manifest $manifest, Request $request): string
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        foreach (array_filter([$manifest->auth['ask'] ?? null, $manifest->auth['consent']['ask'] ?? null]) as $ask) {
            if (Blanks::fits($ask['path'], $path, isPath: true)) {
                return 'auth';
            }
        }

        // Where a report lies is no question of the manifest.
        $made = $this->reading === null ? null : ($manifest->datasets[$this->reading]->made ?? null);
        $host = (string) parse_url($request->url(), PHP_URL_HOST);

        if ($made !== null && ($made->isNamed($host) || $made->isOfAFamily($host))) {
            return "{$this->reading}.lies_at";
        }

        // Read name by name: PHP itself would make lists of `criteria[size]` and change a dot.
        $query = [];

        foreach (array_filter(explode('&', (string) parse_url($request->url(), PHP_URL_QUERY))) as $one) {
            [$name, $value] = explode('=', $one, 2) + [1 => ''];
            $query[urldecode($name)] = urldecode($value);
        }

        [$found, $most] = [null, PHP_INT_MIN];

        // The balance can also be what an account is tried with.
        foreach (array_filter($manifest->asks, fn (string $of): bool => explode('.', $of)[0] === $this->reading, ARRAY_FILTER_USE_KEY) + $manifest->asks as $of => $asked) {
            $body = $request->method() === 'POST' ? (array) json_decode($request->body(), true) : [];

            if ($asked->method === $request->method() && ($asked->path === '*' || Blanks::fits($asked->path, $path, isPath: true)) && (! $asked->isGraph() || ($asked->body['query'] ?? null) === ($body['query'] ?? null))
                // Two questions at one address differ in what they say.
                && ($asked->body === null || $asked->isGraph() || $asked->bodyAs !== 'json' || Blanks::fits($asked->body, $body))
                && array_all($asked->headers, static fn (string $value, string $name): bool => Blanks::in($value) === [] ? $request->header($name) === [$value] : ! in_array($request->header($name)[0] ?? 'a word nobody knows', ['', $value], true))) {
                $names = array_keys($asked->query);
                $isFixed = static fn (string $name): bool => is_scalar($asked->query[$name]) && ! str_contains((string) $asked->query[$name], '{');
                $asks = array_intersect_key($query, array_flip($names));
                // Fixed words count most, for it and against it, then the names that stand in both; a name this question does not know speaks against it.
                $fixed = array_filter($names, static fn (string $name): bool => $isFixed($name));
                $same = array_filter($fixed, static fn (string $name): bool => ($query[$name] ?? null) === (string) $asked->query[$name]);
                $shares = 300 * count($same) - 200 * count($fixed) + 2 * count($asks) - count($query);
                [$found, $most] = $shares > $most ? [$of, $shares] : [$found, $most];
            }
        }

        return $found ?? throw new \LogicException('Something was asked that no manifest names: '.$request->method().' '.$path);
    }

    /**
     * The numbers of parcels the company is said to know, one list for each question. How they are found is tried by
     * itself.
     *
     * @param  list<non-empty-list<string>>  $lists
     */
    private function theseNumbers(array $lists): void
    {
        $this->app->instance(KnowsTheNumbers::class, new class($lists) implements KnowsTheNumbers
        {
            /** @param  list<non-empty-list<string>>  $lists */
            public function __construct(private readonly array $lists) {}

            public function toAsk(ConnectSource $source, WhichNumbers $which, ?string $after, int $most): array
            {
                $lists = array_filter($this->lists, static fn (array $one): bool => $after === null || $one[0] > $after);

                return array_first($lists) ?? [];
            }

            public function hasAny(ConnectSource $source, WhichNumbers $which): bool
            {
                return $this->lists !== [];
            }
        });
    }

    /**
     * Reads a dataset to its end. For one that is made first the clock goes on, and it is taken up again where it waited.
     *
     * @return array{pages: list<Page>, refused: ?Refused}
     */
    private function readOut(ConnectSource $source, string $dataset, ?Wanted $wanted = null): array
    {
        $pages = [];
        $this->reading = $dataset;
        $made = $this->madeOf($source, $dataset);
        $wanted ??= new Wanted('incremental', since: now()->subDay()->toImmutable());

        try {
            foreach (app(ReadsASource::class)->pages($source, $dataset, $wanted) as $page) {
                $pages[] = $page;
            }
        } catch (Refused $refused) {
            if ($made !== null && $refused->detail === 'report_not_ready') {
                $this->travel(max($made->againAfter, 60 * intdiv($made->mostMinutes, 8)))->seconds();
                $further = $this->readOut($source, $dataset, new Wanted($wanted->mode, $wanted->since, $wanted->days, array_last($pages)->cursor));

                return ['pages' => array_values(array_filter([...$pages, ...$further['pages']], static fn (Page $page): bool => ! $page->isWaiting)), 'refused' => $further['refused']];
            }

            return ['pages' => $pages, 'refused' => $refused];
        }

        return ['pages' => $pages, 'refused' => null];
    }

    private function madeOf(ConnectSource $source, string $dataset): ?Made
    {
        $account = ConnectAccount::query()->withoutLegalEntityScope()->find($source->connect_account_id);

        return $account === null ? null : (app(Manifests::class)->of($account)->datasets[$dataset]->made ?? null);
    }

    private function shape(string $key): Manifest
    {
        return Manifest::of(require base_path("tests/Fixtures/connect/_shape/{$key}.php"));
    }

    /** @return array<string, string> */
    private static function settingsOf(ConnectAccount $account, Manifest $manifest): array
    {
        return Destinations::settings($account, $manifest);
    }
}
