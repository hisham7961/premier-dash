<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use World\InventedProviders;

require_once __DIR__.'/../../../tools/v7/world/InventedProviders.php';

/**
 * A scene from its source to a person. Many invented providers answer at once, each from what it holds at that moment.
 * An account is connected through the addresses people use, and what follows is done by the commands of the schedule.
 *
 * A provider knows whose question it is by the right that comes with it, so two companies have a store `store-1` with an
 * order `1001` each. Whatever a scene is about, every question of it was a reading its manifest names, and every one was
 * a GET: see {@see PlaysAProvider::nothingWasAskedButReadings()}.
 */
trait PlaysAScene
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use SignsInAfresh;

    /** As many rows as an answer has, so that pages are turned. */
    private const int A_PAGE = 25;

    /** @var array<string, array<string, array{told: array<string, mixed>, rows: array<string, array<string, array<string, mixed>>>}>> by right, then by source */
    private array $held = [];

    /** @var array<string, string> the rights that ended, with the word the provider has for it */
    private array $ended = [];

    /** @var array<string, int> providers that cannot be reached, by the state they answer with */
    private array $down = [];

    /** Nothing where a test has a queue of its own. */
    private ?QueueWithAClock $clock = null;

    private function openTheScene(string $now, array $permissions): void
    {
        $this->travelTo($now);
        $this->clock = QueueWithAClock::isTheQueue();
        $this->openTheEnterprise($permissions);
        $this->theProvidersAnswer();
    }

    /** Every invented provider answers from now on, each from what is told with {@see at()}. */
    private function theProvidersAnswer(): void
    {
        $this->openTheWire();
        $providers = new InventedProviders;
        // Made again for each request and each piece of work, as in life.
        $this->app->scoped(Manifests::class, static fn (): Manifests => new Manifests([$providers, new ShippedManifests(resource_path('connect'))]));
        $byHost = [];

        foreach ($providers->all() as $written) {
            $byHost[InventedProviders::host($written['key'])] = Manifest::of($written);
        }

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($byHost): PromiseInterface {
            $this->sent[] = $request;
            $manifest = $byHost[parse_url($request->url(), PHP_URL_HOST)] ?? throw new \LogicException('A host nobody invented: '.$request->url());
            $this->readingOf($manifest, $request);

            return $this->answers($manifest->key, $request);
        });
    }

    private function answers(string $provider, Request $request): PromiseInterface
    {
        $right = $request->header('X-Invented-Token')[0] ?? '';
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $asked);

        if (isset($this->down[$provider])) {
            return Http::response('', $this->down[$provider]);
        }

        if (isset($this->ended[$right]) || ! isset($this->held[$right])) {
            return Http::response(['error' => ['code' => $this->ended[$right] ?? 'nobody_knows_this_right']], 401);
        }

        if (preg_match('~^/v1/sources/([^/]+)/([^/]+)$~D', $path, $found) !== 1) {
            return Http::response(match ($path) {
                '/v1/rights' => ['rights' => [['name' => 'read_everything']]],
                '/v1/me' => ['id' => 'invented-'.md5($right), 'name' => 'Invented '.$provider],
                '/v1/sources' => ['data' => array_values(array_map(static fn (array $one): array => $one['told'], $this->held[$right]))],
                default => throw new \LogicException('Nobody invented '.$path),
            });
        }

        $since = $asked['changed_since'] ?? '';
        $rows = array_values(array_filter($this->held[$right][rawurldecode($found[1])]['rows'][$found[2]] ?? [], static fn (array $one): bool => $since === '' || ($one['on_day'] ?? '') >= substr((string) $since, 0, 10) && $found[2] === 'stock' || strtotime($one['changed_at']) >= strtotime((string) $since)));
        $from = (int) ($asked['after'] ?? 0);

        return Http::response(['data' => array_slice($rows, $from, self::A_PAGE)] + (count($rows) > $from + self::A_PAGE ? ['after' => (string) ($from + self::A_PAGE)] : []));
    }

    /**
     * What an account of a company holds at its provider from now on. A row that is there is changed by its key.
     *
     * @param  array<string, list<array<string, mixed>>>  $rows  by dataset; `changed_at` is now where a row says nothing
     */
    private function at(LegalEntity $company, string $provider, string $source, array $rows = [], string $currency = 'KWD'): void
    {
        $its = &$this->held[self::rightTo($company, $provider)][$source];
        $its ??= ['told' => ['id' => $source, 'name' => ucfirst(str_replace('-', ' ', $source)), 'currency' => $currency, 'zone' => 'Asia/Kuwait'], 'rows' => []];

        foreach ($rows as $dataset => $some) {
            foreach ($some as $one) {
                $its['rows'][$dataset][$one['key']] = $one + ['changed_at' => now()->toIso8601ZuluString()] + ($its['rows'][$dataset][$one['key']] ?? []);
            }
        }
    }

    private static function rightTo(LegalEntity $company, string $provider, string $which = 'first'): string
    {
        return "invented words {$which} {$provider} {$company->id}";
    }

    /**
     * A person connects an account as the pages do it: names it, gives its right, finds its sources, gives them to a
     * company, tries it, switches it on, and chooses what is read. The first reading follows by itself.
     *
     * @param  bool  $isAnother  they were told that one of the same name is read already, and say that theirs is another
     * @return array<string, ConnectSource> by their key at the provider
     */
    private function connects(User $by, LegalEntity $company, string $provider, array $settings = [], bool $isAnother = false): array
    {
        // Nobody connects five accounts in a minute, and the door does not let them.
        $this->travel(2)->minutes();
        $say = function (string $how, string $at, array $body = []) use ($by, $company, $provider): TestResponse {
            $said = $this->says($by, $company, $how, $at, $body);
            self::assertTrue($said->isSuccessful(), "{$provider}: {$how} {$at} is answered with ".$said->getContent());

            return $said;
        };
        $told = $say('POST', 'accounts', ['provider' => $provider, 'name' => 'Invented '.$provider] + ($settings === [] ? [] : ['settings' => $settings]))->json('data');
        $at = "accounts/{$told['id']}";
        $say('PUT', "{$at}/secrets", ['secrets' => ['token' => self::rightTo($company, $provider)], 'lock_version' => $told['lock_version']]);

        foreach ($say('POST', "{$at}/sources")->json('data.sources') as $one) {
            $say('PUT', "sources/{$one['id']}/company", ['company_id' => $company->id, 'zone' => 'Asia/Kuwait'] + ($isAnother ? ['is_another' => true] : []));
        }

        $lock = $say('POST', "{$at}/test")->json('data.lock_version');
        $say('POST', "{$at}/activate", ['lock_version' => $lock])->assertJsonPath('data.state', ConnectAccount::ACTIVE);
        $sources = ConnectSource::query()->withoutLegalEntityScope()->where('connect_account_id', $told['id'])->orderBy('id')->get()->keyBy('key')->all();

        foreach ($sources as $source) {
            foreach (InventedProviders::manifest($provider)['datasets'] as $dataset => $how) {
                $say('PUT', "sources/{$source->id}/streams/{$dataset}", ['is_on' => true, 'every_minutes' => 60]);
            }
        }

        return $sources;
    }

    /**
     * The invoices the Odoo of a company holds, synchronised as every night.
     *
     * @param  list<array<string, mixed>>  $invoices  see {@see BooksOfAScene::tables()}
     */
    private function theBooksHold(Company $company, array $invoices): void
    {
        $account = $this->readyToSynchronise(OdooConnection::query()->findOrFail($company->odoo_connection_id));
        $odoo = new TableOdooProvider(BooksOfAScene::tables(array_map(static fn (array $one): array => $one + ['company' => (int) $company->odoo_id], $invoices)));

        foreach (array_diff(MapperRegistry::keys(), ['subscription_plans']) as $step) {
            self::assertNotSame('failed', (new SyncRunner($account->refresh(), $odoo))->run($step, 'initial')->status, $step);
        }

        (new PostSyncPasses($account->refresh()))->runAll();
    }

    /** @param  array<string, mixed>  $body */
    private function says(User $by, LegalEntity $company, string $how, string $at, array $body = []): TestResponse
    {
        return $this->callAs($by, $how, "/api/v1/enterprise/companies/{$company->id}/{$at}", $body);
    }

    /** What the schedule does in an hour, in the order it stands there. The database counts its rows as it does by itself. */
    private function anHourGoesBy(int $times = 1): void
    {
        $its = implode(', ', DB::table('pg_tables')->where('schemaname', 'public')->where('tablename', 'like', 'fabric\_%')->pluck('tablename')->all());

        for ($n = 0; $n < $times; $n++) {
            $this->travel(1)->hours();
            $this->clock?->whatIsDue();

            foreach (['premier:connect-due', 'premier:hub-due', 'premier:things-match --new', 'premier:ties-work', 'premier:trust-look', 'premier:hub-due --listen'] as $command) {
                $this->artisan($command)->assertSuccessful();
            }
        }

        DB::statement("analyze {$its}");
    }

    /**
     * A page of the center as the web and the phone ask for it.
     *
     * @param  array<string, mixed>  $question
     * @return array<string, mixed> what is told, its blocks by their key
     */
    private function sees(User $who, string $view, array $question): array
    {
        $told = $this->callAs($who, 'GET', "/api/v1/enterprise/views/{$view}?".http_build_query($question))->assertOk()->json('data');

        return ['blocks' => array_column($told['blocks'], null, 'key')] + $told;
    }

    /** A figure or a word of an answer, shortly: `300.000 KWD`, `~5`, `none: no_rate`. */
    private static function plain(mixed $one): ?string
    {
        if (! is_array($one)) {
            return $one === null ? null : (string) $one;
        }

        if (! array_key_exists('value', $one)) {
            return $one['text'] ?? $one['said']['text'] ?? (string) json_encode($one);
        }

        $sign = in_array($one['state'] ?? 'ok', ['estimated', 'partial'], true) ? '~' : '';

        return $one['value'] === null ? 'none: '.($one['reason'] ?? '') : $sign.trim((is_array($one['value']) ? ($one['value']['amount'] ?? json_encode($one['value'])) : $one['value']).' '.($one['currency'] ?? ''));
    }

    /** @return array<string, ?string> the tiles of a block, by their key */
    private static function tilesOf(array $told, string $block): array
    {
        return array_map(static fn (array $one): ?string => self::plain($one['value']), array_column($told['blocks'][$block]['tiles'] ?? [], null, 'key'));
    }

    /** @return list<array<string, ?string>> */
    private static function rowsOf(array $told, string $block): array
    {
        return array_map(static fn (array $one): array => array_map(self::plain(...), $one['cells']), $told['blocks'][$block]['rows'] ?? []);
    }
}
