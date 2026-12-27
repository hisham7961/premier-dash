<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Build\Preview;
use App\Domain\Connect\Build\Trial;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Reading\Reader;
use App\Domain\Connect\Registry\Connectors;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\Signing;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectEvidence;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What shows that a connector reads what it says: its invented answers, played by the reader of every account; one page
 * out of the real account, which is shown and kept nowhere; and the word of a person that what came is right. Only the
 * last is written down as proof in a trial account or a real one, and nobody can say it of a page that never came.
 */
final readonly class Proof
{
    /** So long after a page came somebody can say that it was right. */
    public const HOURS = 24;

    /** What a setting is called in where a provider keeps a trial apart from what is real. */
    private const TRIAL = '/^(?:sandbox|test|testing|trial|staging|demo)$/i';

    public function __construct(private Container $app, private Cache $cache, private LegalEntityContext $entities, private AccountDesk $desk, private Preview $preview, private Connectors $connectors, private ReadsASource $reader, private AuditLogger $audit) {}

    /**
     * The contract of a manifest, held now: the check, the proof that came with it, and where its invented answers are at
     * hand, each of them played once more.
     *
     * @return array{state: 'passed'|'failed'|'not_tried', answers: ?int, datasets: array<string, array{rows: int, refused: int, why: ?string}>}
     */
    public function contract(LegalEntity $company, string $origin, Manifest $manifest): array
    {
        $proof = $this->connectors->triedOn((int) $company->id, $origin, $manifest);
        $folder = $origin === ConnectAccount::SHIPPED && $proof !== null ? $this->answersOf($manifest) : null;
        $expected = $folder === null ? null : (array) json_decode((string) file_get_contents("{$folder}/expected.json"), true);
        $played = $expected === null ? [] : $this->preview->played($company, $manifest, $folder, $expected);
        $isBroken = ManifestCheck::problems($manifest->told) !== [] || array_any($played, static fn (array $one, string $dataset): bool => $one['why'] !== null || $one['refused'] > 0 || $one['rows'] !== count($expected[$dataset] ?? []));

        return ['state' => match (true) {
            $isBroken => 'failed', $proof === null => 'not_tried', default => 'passed'
        }, 'answers' => $proof['answers'] ?? null, 'datasets' => $played];
    }

    /**
     * One page out of the account as it is read, or as it would be by another version. The answer is judged and told and
     * kept nowhere. Where the provider writes a report first nothing came yet, which proves nothing: what is kept is where
     * the report stands, so that whoever tries again asks for that one and orders no second.
     *
     * @param  ?Manifest  $by  another version than the one the account runs on
     * @return array<string, mixed> as {@see Preview} tells it, with the source it came from
     */
    public function onePage(ConnectAccount $account, ?ConnectSource $source, ?string $dataset, ?Manifest $by = null): array
    {
        $manifest = $by ?? $this->desk->manifestOf($account);
        $source ??= $this->sourceOf($account) ?? throw NotSo::because('needs_a_source');
        $source->state === ConnectSource::GIVEN || throw NotSo::because('needs_a_source');
        $source->held_back_at === null || throw NotSo::because($source->held_back_why === ConnectSource::WHOSE_NOT_TOLD ? 'say_whose_it_is' : 'look_for_sources_first');
        $dataset ??= $this->datasetOf($source, $manifest);
        isset($manifest->datasets[$dataset]) || throw NotSo::because('no_such_dataset');

        $right = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => Signing::rightOf($account));
        $ordered = 'connect:tried:'.hash('sha256', (string) json_encode([$account->id, $source->id, $dataset, $manifest->digest(), $right]));
        // Asked for once and no longer there, the next try orders another.
        $cursor = $this->cache->pull($ordered);

        try {
            foreach ($this->readerBy($account, $by)->pages($source, $dataset, new Wanted('incremental', since: Preview::since($manifest, $dataset), cursor: $cursor)) as $page) {
                break;
            }
        } catch (Refused $refused) {
            $cursor !== null && $refused->mayPass() && $this->cache->put($ordered, $cursor, now()->addHours(self::HOURS));

            throw $refused;
        }

        isset($page) || throw new Refused(Refused::NOT_AN_ANSWER, 'ended_without_an_end');

        if ($page->isWaiting) {
            $this->cache->put($ordered, $page->cursor, now()->addHours(self::HOURS));

            throw new Refused(Refused::TOO_FAST, 'report_not_ready');
        }

        return $this->entities->runOnly((int) $source->legal_entity_id, fn (): array => $this->preview->shownOf($manifest, $dataset, $page, $source)) + ['source' => (int) $source->id];
    }

    /**
     * Whether the rows of a page are shown to a person: only where the source is of the company that holds the account and
     * they may see facts of that kind there.
     */
    public function isShownTo(User $reader, ConnectAccount $account, int $source, string $dataset): bool
    {
        $company = (int) $account->legal_entity_id;

        return $this->entities->runOnly($company, static fn (): bool => ConnectSource::query()->where('legal_entity_id', $company)->whereKey($source)->exists())
            && CompanyAuthority::holdsForEntity($reader, Datasets::all()[$dataset]->permission, $company);
    }

    /** Why nobody can say any more that a page was right, or null: it came by another version, too long ago, or from an account that was another one then. */
    public function whyOver(ConnectAccount $account, ConnectChange $tested): ?string
    {
        $facts = (array) $tested->facts;

        return match (true) {
            $tested->what !== 'tested' || (int) $tested->connect_account_id !== (int) $account->id => 'nothing_was_read',
            ($facts['manifest'] ?? null) !== $this->desk->manifestOf($account)->digest() => 'read_by_another_version',
            $tested->at->lessThanOrEqualTo(now()->subHours(self::HOURS)) => 'page_is_old',
            $this->desk->isAnotherSince($tested) => 'changed_since_it_came',
            default => null,
        };
    }

    /** Why this person cannot say that a page was right, or null. Only whoever had it brought and saw its rows can. */
    public function whyNotSaidBy(User $by, ConnectAccount $account, ConnectChange $tested): ?string
    {
        $facts = (array) $tested->facts;

        return $this->whyOver($account, $tested) ?? match (true) {
            ($facts['rows'] ?? 0) <= 0 => 'nothing_to_confirm',
            (int) $tested->by !== (int) $by->id || ($facts['is_shown'] ?? false) !== true => 'page_not_seen',
            default => null,
        };
    }

    /** Somebody looked at what came and says that it is right. It is proof of this very version and of no other. */
    public function confirm(ConnectAccount $account, ConnectChange $tested, bool $isTrial, User $by): ConnectEvidence
    {
        $facts = (array) $tested->facts;
        // Where the account itself said that it was a trial when the page came, nobody makes it a real one by a word.
        $kind = $isTrial || ($facts['is_trial'] ?? true) ? ConnectEvidence::SANDBOX : ConnectEvidence::LIVE;

        $this->desk->move($account, null, function (ConnectAccount $now) use ($facts, $tested, $kind, $by, &$evidence): void {
            $why = $this->whyNotSaidBy($by, $now, $tested);
            $why === null || throw NotSo::because($why);
            $manifest = $this->desk->manifestOf($now);
            $its = ['legal_entity_id' => $now->legal_entity_id, 'connect_account_id' => $now->id, 'manifest_digest' => $manifest->digest(), 'kind' => $kind, 'dataset' => $facts['dataset']];
            $evidence = ConnectEvidence::query()->firstOrCreate($its, ['provider' => $now->provider, 'manifest_version' => $manifest->version, 'rows' => $facts['rows'], 'seen_at' => $tested->at, 'confirmed_by' => $by->id, 'confirmed_at' => now()]);

            if ($evidence->wasRecentlyCreated) {
                $this->desk->written($now, 'proof_confirmed', $now->state, $by, ['dataset' => $facts['dataset'], 'kind' => $kind]);
                $this->audit->log('enterprise.account.proof_confirmed', $now, context: ['dataset' => $facts['dataset'], 'kind' => $kind, 'version' => $manifest->version], actor: $by);
            }
        });

        /** @var ConnectEvidence $evidence */
        return $evidence;
    }

    /** Where the answers of just this version lie. Those of the newest say nothing about one before it. */
    private function answersOf(Manifest $manifest): ?string
    {
        $newest = is_file(Connectors::proofOf($manifest->key)) ? json_decode((string) file_get_contents(Connectors::proofOf($manifest->key)), true) : null;
        $folder = config('premier.connect.answers')."/{$manifest->key}".(($newest['manifest'] ?? null) === $manifest->digest() ? '' : ".v{$manifest->version}");

        return is_file("{$folder}/expected.json") ? $folder : null;
    }

    public static function isATrial(ConnectAccount $account): bool
    {
        return array_any((array) $account->settings, static fn (mixed $one): bool => is_string($one) && preg_match(self::TRIAL, $one) === 1);
    }

    /** What stands with a company and is not held back, the company of the account first: whoever tries it may see what is its own. */
    private function sourceOf(ConnectAccount $account): ?ConnectSource
    {
        $all = $this->desk->sourcesOf($account, static fn (Builder $its): Collection => $its->where('state', ConnectSource::GIVEN)->orderBy('id')->get());

        return $all->whereNull('held_back_at')->sortBy(static fn (ConnectSource $one): int => (int) $one->legal_entity_id === (int) $account->legal_entity_id ? 0 : 1)->first() ?? $all->first();
    }

    /** One that is read already, and otherwise the first that costs nothing and needs no number to ask for. */
    private function datasetOf(ConnectSource $source, Manifest $manifest): string
    {
        $on = $this->entities->runOnly((int) $source->legal_entity_id, static fn (): array => ConnectStream::query()->where('connect_source_id', $source->id)->where('is_on', true)->orderBy('id')->pluck('dataset')->all());
        $all = array_keys($manifest->datasets);
        $free = array_filter($all, static fn (string $one): bool => $manifest->costsOf($one) === null && ($manifest->datasets[$one]->by['kind'] ?? null) !== 'numbers');

        return array_first(array_intersect($on, $free)) ?? array_first($free) ?? $all[0];
    }

    private function readerBy(ConnectAccount $account, ?Manifest $by): ReadsASource
    {
        if ($by === null) {
            return $this->reader;
        }

        $only = new Manifests([new Trial($by->told, $account->origin)]);

        return $this->app->make(Reader::class, ['gate' => $this->app->make(Gate::class, ['manifests' => $only]), 'manifests' => $only]);
    }
}
