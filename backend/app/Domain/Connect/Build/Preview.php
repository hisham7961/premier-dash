<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Life\WhatWasTyped;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Reading\FixturePlayer;
use App\Domain\Connect\Reading\Reader;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\Raw;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Intake\Broken;
use App\Domain\Fabric\Intake\Reads as Intake;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The first rows as they would be taken in: over an example somebody puts in, or asked of the system itself, once.
 *
 * It is the reader and the gate every account is read by, over a description that is not in force. They read an account
 * and a source out of the database, so there are two for as long as the preview lasts, in a transaction that is always
 * undone: no account, no right, no row and no answer is left of it, not even where the machine stops in the middle.
 */
final readonly class Preview
{
    public const ROWS = 5;

    /** A right that is exchanged for another could be used up by being tried, so these are tried with the account itself. */
    private const TRIED_WITH = ['none', 'header', 'bearer', 'basic', 'query', 'signed'];

    /** What asks a further question. One question is all there is, so what it would add is left out and told. */
    private const FURTHER = ['then', 'beside', 'parts', 'one'];

    public function __construct(private Container $app, private LegalEntityContext $entities, private Intake $intake) {}

    /**
     * Over an example, without any question. What the other steps still lack is made up for it, so the fields can be
     * tried before the rest is written.
     *
     * @param  array<string, mixed>  $told
     * @param  array{body: string, kind: string}  $example
     * @param  array{currency: ?string, zone: ?string, numbers?: list<string>}  $of  the source it is as if from
     * @return array<string, mixed>
     *
     * @throws NotBuilt
     */
    public function example(LegalEntity $company, array $told, string $dataset, array $example, array $of): array
    {
        $found = $example['kind'] === 'json' ? LooksLikeAKey::in(Steps::json($example['body'])) : null;

        if ($found !== null || LooksLikeAKey::inText($example['body'])) {
            throw NotBuilt::because('key_in_example:'.($found ?? 'text'));
        }

        $manifest = self::only($told, $dataset, isAsked: false);
        $type = ['json' => 'application/json', 'csv' => 'text/csv', 'text' => 'text/plain'][$example['kind']] ?? throw NotBuilt::because('kind_unknown');
        $player = new FixturePlayer($manifest, [$dataset => [new Raw(200, ['content-type' => $type], $example['body'], 0)]]);

        return $this->looked($company, $manifest, $dataset, $player, self::settingsFor($manifest), [], $of) + ['asked' => false, 'without' => self::leftOut($told, $dataset)];
    }

    /**
     * Asked of the system itself. The right goes to a server somebody else has approved, for one question the
     * description names, and is forgotten with the preview.
     *
     * @param  array<string, mixed>  $told
     * @param  array<string, string>  $settings
     * @param  array<string, string>  $secrets
     * @param  array{key?: ?string, currency: ?string, zone: ?string, numbers?: list<string>}  $of
     * @return array<string, mixed>
     *
     * @throws NotBuilt
     */
    public function asked(LegalEntity $company, array $told, string $dataset, array $settings, #[\SensitiveParameter] array $secrets, array $of, User $by): array
    {
        $manifest = self::only($told, $dataset, isAsked: true);
        $problems = [...WhatWasTyped::unfit($manifest, $settings), ...WhatWasTyped::missing($manifest, $settings)];
        $problems === [] || throw new NotBuilt($problems, 'enterprise_wire');
        $this->mayBeAsked($company, $manifest, $dataset, $settings);
        in_array($manifest->auth['kind'], self::TRIED_WITH, true) || throw NotBuilt::because('right_is_exchanged');
        $needed = array_column(array_filter($manifest->auth['secrets'] ?? [], static fn (array $one): bool => ! ($one['optional'] ?? false)), 'key');
        $given = array_filter(array_map(trim(...), array_intersect_key($secrets, array_flip($manifest->secrets()))), static fn (string $one): bool => $one !== '');
        array_diff($needed, array_keys($given)) === [] || throw new NotBuilt(['no_right'], 'enterprise_wire');

        foreach ($given as $key => $value) {
            WhatWasTyped::isASecret($value) || throw new NotBuilt(["secret_unfit:{$key}"], 'enterprise_wire');
        }

        $gate = $this->app->make(Gate::class, ['manifests' => Trial::of($manifest->told)]);

        return $this->looked($company, $manifest, $dataset, $gate, $settings, $given, $of, $by) + ['asked' => true, 'without' => self::leftOut($told, $dataset)];
    }

    /**
     * One person alone asks only what cannot change anything: by GET, at an address that names no deed once it is filled
     * in, or a graph whose text is a query. Anything else by POST waits until somebody else has said yes to that very
     * question at that very server.
     *
     * @param  array<string, string>  $settings
     *
     * @throws NotBuilt
     */
    private function mayBeAsked(LegalEntity $company, Manifest $manifest, string $dataset, array $settings): void
    {
        $ask = $manifest->told['datasets'][$dataset]['ask'];

        foreach (Blanks::in($ask['path']) as $word) {
            ManifestCheck::isADeed('/'.($settings[$word] ?? '').'/') && throw NotBuilt::because("fault:datasets.{$dataset}.ask.path:path_changes");
        }

        if (strtoupper($ask['method'] ?? 'GET') === 'GET' || $manifest->dataset($dataset)->ask->isGraph()) {
            return;
        }

        $at = static fn (array $told): array => [$told['datasets'][$dataset]['ask'] ?? null, $told['datasets'][$dataset]['ask']['host'] ?? $told['hosts'][0] ?? null];
        $written = $this->app->make(WrittenManifests::class);
        $approved = $this->entities->runOnly((int) $company->id, static fn () => ConnectManifest::query()->where('legal_entity_id', $company->id)->where('key', $manifest->key)->whereIn('state', ConnectManifest::USED)->get());
        $approved->contains(static fn (ConnectManifest $one): bool => $at($one->told) == $at($manifest->told) && $written->isAsApproved($one)) || throw NotBuilt::because('post_waits_for_a_yes');
    }

    /** What a try does not ask, though the description names it: whoever reads the proof has to know. @param array<string, mixed> $told @return list<string> */
    private static function leftOut(array $told, string $dataset): array
    {
        return array_values(array_filter(self::FURTHER, static fn (string $one): bool => (array) ($told['datasets'][$dataset][$one] ?? []) !== []));
    }

    /**
     * @param  array<string, string>  $settings
     * @param  array<string, string>  $secrets
     * @param  array{key?: ?string, currency: ?string, zone: ?string, numbers?: list<string>}  $of
     * @return array<string, mixed>
     */
    private function looked(LegalEntity $company, Manifest $manifest, string $dataset, AsksAProvider $way, array $settings, #[\SensitiveParameter] array $secrets, array $of, ?User $by = null): array
    {
        $once = new AskedOnce($way);
        $reader = $this->app->make(Reader::class, ['gate' => $once, 'manifests' => Trial::of($manifest->told), 'numbers' => new TheseNumbers(array_values(array_map(strval(...), $of['numbers'] ?? [])))]);

        return $this->entities->runOnly((int) $company->id, function () use ($company, $manifest, $dataset, $reader, $once, $settings, $secrets, $of, $by): array {
            DB::beginTransaction();

            try {
                $source = $this->forNow($company, $manifest, $settings, $secrets, $of, $by);

                try {
                    // The first page and no other: what follows would be a second question.
                    foreach ($reader->pages($source, $dataset, new Wanted('incremental', since: self::since($manifest, $dataset))) as $page) {
                        break;
                    }
                } catch (Refused $refused) {
                    throw NotBuilt::of($refused);
                }

                return $this->told($manifest, $dataset, $page ?? new Page([], [], null, true), $source, $once);
            } finally {
                DB::rollBack();
            }
        });
    }

    /** @param  array<string, string>  $settings  @param  array<string, string>  $secrets  @param  array{key?: ?string, currency: ?string, zone: ?string}  $of */
    private function forNow(LegalEntity $company, Manifest $manifest, array $settings, #[\SensitiveParameter] array $secrets, array $of, ?User $by): ConnectSource
    {
        $account = ConnectAccount::query()->create([
            'legal_entity_id' => $company->id, 'provider' => $manifest->key, 'origin' => ConnectAccount::WRITTEN, 'manifest_version' => $manifest->version, 'name' => 'preview',
            'settings' => $settings, 'state' => ConnectAccount::AUTHORISED, 'state_at' => now(), 'created_by' => $by?->id,
        ]);

        foreach ($secrets as $key => $value) {
            ConnectSecret::query()->create(['legal_entity_id' => $company->id, 'connect_account_id' => $account->id, 'key' => $key, 'sealed' => $value, 'given_by' => $by?->id]);
        }

        return ConnectSource::query()->create([
            'legal_entity_id' => $company->id, 'held_by' => $company->id, 'connect_account_id' => $account->id, 'key' => ($of['key'] ?? null) ?: 'preview', 'kind' => $manifest->told['sources']['kind'], 'name' => 'preview',
            'state' => ConnectSource::GIVEN, 'currency' => $of['currency'], 'zone' => $of['zone'] ?: 'UTC', 'given_at' => now(), 'given_by' => $by?->id,
        ])->refresh();
    }

    /**
     * Every dataset of a manifest read to its end from invented answers, by the reader and the judgement every account is
     * read by. Nobody is asked and nothing is kept.
     *
     * @param  array<string, mixed>  $as  what the answers were invented for: `@settings`, `@key`, `@currency`, `@zone`, `@numbers`, `@now`, `@since`
     * @return array<string, array{rows: int, refused: int, why: ?string}> by dataset
     */
    public function played(LegalEntity $company, Manifest $manifest, string $folder, array $as): array
    {
        $trial = new Manifests([new Trial($manifest->told)]);

        return $this->entities->runOnly((int) $company->id, function () use ($company, $manifest, $folder, $as, $trial): array {
            DB::beginTransaction();

            try {
                $source = $this->forNow($company, $manifest, ($as['@settings'] ?? []) + self::settingsFor($manifest), [], ['key' => $as['@key'] ?? null, 'currency' => $as['@currency'] ?? 'KWD', 'zone' => $as['@zone'] ?? null], null);
                $told = [];

                foreach (array_keys($manifest->datasets) as $dataset) {
                    $told[$dataset] = ['rows' => 0, 'refused' => 0, 'why' => null];
                    $reader = $this->app->make(Reader::class, ['gate' => FixturePlayer::of($manifest, $folder), 'manifests' => $trial, 'numbers' => new TheseNumbers(array_merge(...array_values($as['@numbers'] ?? [[]])))]);

                    [$cursor, $turns] = [null, 0];

                    do {
                        $isWaiting = false;

                        try {
                            foreach ($reader->pages($source, $dataset, new Wanted('incremental', since: CarbonImmutable::parse($as['@since'][$dataset] ?? $as['@now'] ?? 'now')->subDays(isset($as['@since'][$dataset]) ? 0 : 1), cursor: $cursor, readAt: CarbonImmutable::parse($as['@now'] ?? 'now'))) as $page) {
                                $told[$dataset]['rows'] += count($page->rows);
                                $told[$dataset]['refused'] += count($page->refused);
                                $cursor = $page->cursor;
                            }
                        } catch (Refused $refused) {
                            // Nobody waits for a report that was made long ago.
                            $isWaiting = $refused->detail === 'report_not_ready' && $manifest->dataset($dataset)->made !== null && ++$turns < 10;
                            $told[$dataset]['why'] = $isWaiting ? null : $refused->why;
                        }
                    } while ($isWaiting);
                }

                return $told;
            } finally {
                DB::rollBack();
            }
        });
    }

    /**
     * What one page would bring, as it would stand here.
     *
     * @return array<string, mixed>
     */
    public function shownOf(Manifest $manifest, string $dataset, Page $page, ConnectSource $source): array
    {
        return $this->told($manifest, $dataset, $page, $source, null);
    }

    /** @return array<string, mixed> */
    private function told(Manifest $manifest, string $dataset, Page $page, ConnectSource $source, ?AskedOnce $once): array
    {
        $reads = $manifest->dataset($dataset);
        $set = $reads->dataset();
        [$rows, $refused] = [[], $page->refused];

        foreach ($page->rows as $row) {
            try {
                // Held to the dataset as the intake holds it, which is where the last of them fall out.
                $its = $this->intake->row($set, $row, $source->asScope($manifest->key), CarbonImmutable::now());
                $rows[] = ['key' => $its->key, 'at' => $its->at, 'is_gone' => $its->isGone, 'fields' => self::shown($set, $its->body)];
            } catch (Broken $broken) {
                $refused[] = ['key' => $row->key, 'why' => $broken->why, 'field' => $broken->field];
            }
        }

        try {
            $raws = $once?->reply === null ? [] : array_column(Reader::raws($reads->ask, $once->reply), 0);
        } catch (Throwable) {
            $raws = [];
        }

        return [
            'dataset' => $dataset,
            // What was read through the account itself is here only as rows: of them each was taken or refused.
            'came' => $once === null ? count($rows) + count($refused) : count($raws),
            'taken' => count($rows),
            'rows' => array_slice($rows, 0, self::ROWS),
            'refused' => array_map(static fn (array $one): array => ['key' => $one['key'], 'why' => $one['why'], 'field' => $one['field'] ?? null], array_slice($refused, 0, 50)),
            'refused_all' => count($refused),
            'unknown_words' => $page->unknownWords,
            // Named in the description and in no row: a place that is written wrongly looks like this.
            'missing' => $page->missing,
            'undescribed' => array_map(static fn (Leaf $one): array => ['place' => $one->place, 'kind' => $one->kind], array_slice(Leaves::undescribed(Leaves::of($raws), Leaves::used($manifest->told['datasets'][$dataset])), 0, 100)),
            'untold' => $reads->untold(),
            'goes_on' => ! $page->isLast,
        ];
    }

    /** What a field holds, as it would stand here. A person is a sign already, and words of a bank stay closed. @param array<string, mixed> $body @return list<array{field: string, type: string, value: mixed}> */
    private static function shown(Dataset $set, array $body): array
    {
        $shown = [];

        foreach ($body as $field => $value) {
            $type = isset($set->children[$field]) ? 'rows' : ($set->fields[$field]->type ?? 'text');
            $shown[] = ['field' => (string) $field, 'type' => $type, 'value' => match (true) {
                $type === 'rows' => array_map(static fn (array $one): array => self::shown($set->children[$field], $one), array_slice((array) $value, 0, 3)),
                $value === null => null,
                in_array($type, ['person', 'private'], true) => true,
                default => $value,
            }];
        }

        return $shown;
    }

    /**
     * The description with this dataset alone, whole enough to be read by.
     *
     * @param  array<string, mixed>  $told
     *
     * @throws NotBuilt
     */
    private static function only(array $told, string $dataset, bool $isAsked): Manifest
    {
        $one = $told['datasets'][$dataset] ?? null;
        is_array($one) || throw NotBuilt::because('not_asked_about:'.(preg_match('/^[a-z_]{1,40}$/D', $dataset) === 1 ? $dataset : 'other'));
        Steps::hold($told);
        $one = array_diff_key($one, array_flip(self::FURTHER));
        $told = array_diff_key($told, ['messages' => 1]) + ['version' => 1];
        $told['datasets'] = [$dataset => $one];
        $isAsked || $told = self::madeWhole($told);
        $problems = Steps::problems($told);
        $problems === [] || throw NotBuilt::because(...array_map(static fn (array $fault): string => "fault:{$fault['at']}:{$fault['why']}", array_slice($problems, 0, 20)));

        return Manifest::of($told);
    }

    /**
     * What a preview over an example does not turn on. Nothing is asked, so no server and no right is needed.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private static function madeWhole(array $told): array
    {
        $names = ['en' => 'Preview', 'ar' => 'معاينة'];
        $settings = array_values(array_filter((array) ($told['settings'] ?? []), is_array(...)));
        $wordsTyped = array_column($settings, 'key');
        // Named in a question and nowhere else yet: anything stands there for now.
        foreach (self::blanksOf($told['datasets']) as $word) {
            in_array($word, $wordsTyped, true) || $settings[] = ['key' => $word, 'names' => $names, 'one_of' => ['preview']];
        }

        $whole = [
            'names' => $names, 'area' => 'own', 'api' => ['read_on' => '2027-01-01', 'documents' => ['of' => 'https://preview.example/']],
            'settings' => $settings, 'hosts' => ['preview.example'], 'auth' => ['kind' => 'none', 'reads' => [], 'how' => $names], 'probe' => ['path' => '/', 'must' => ['id']],
            'sources' => ['kind' => $told['sources']['kind'] ?? 'system', 'one' => ['key' => 'id', 'name' => 'id']], 'limits' => ['every_ms' => 0],
        ];
        $told = array_intersect_key($told, ['key' => 1, 'version' => 1, 'datasets' => 1]) + $whole;

        foreach ($told['datasets'] as $name => $one) {
            if (is_array($one['ask'] ?? null)) {
                unset($told['datasets'][$name]['ask']['host']);
            }
        }

        return $told;
    }

    /** @return list<string> */
    private static function blanksOf(mixed $told): array
    {
        preg_match_all('/\{([a-z][a-z0-9_]{0,39})\}/', (string) json_encode($told), $found);

        return array_values(array_diff(array_unique($found[1]), Blanks::WORDS));
    }

    /** @return array<string, string> */
    private static function settingsFor(Manifest $manifest): array
    {
        return array_map(static fn (array $one): string => (string) ($one['one_of'][0] ?? $one['example'] ?? match ($one['is'] ?? null) {
            'zone' => 'UTC', 'currency' => 'USD', default => 'preview',
        }), $manifest->settings);
    }

    /** Only a little is asked for: what changed in the last week, or since as far back as there is anything. */
    public static function since(Manifest $manifest, string $dataset): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(max(0, min(7, $manifest->dataset($dataset)->daysBack - 1)));
    }
}
