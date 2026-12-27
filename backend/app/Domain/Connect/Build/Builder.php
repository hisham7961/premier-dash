<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Ports\DocumentPage;
use App\Domain\Connect\Ports\ProposesFromPages;
use App\Domain\Fabric\Datasets\Datasets;
use App\Jobs\Enterprise\ReadDocumentation;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Where a connector is written: begun, filled in step by step, tried, handed in and approved by somebody else. What it
 * makes is a manifest like those that come with the platform, held to the same contract, read by the same reader
 * through the same gate. There is nothing in it that could run.
 */
final readonly class Builder
{
    private const MOST_OPEN = 40;

    public function __construct(private LegalEntityContext $entities, private AuditLogger $audit, private Approving $approving, private ApprovalGate $gate, private OwnContracts $contracts, private Preview $preview) {}

    /**
     * From nothing, from a contract for a system of one's own, or from a version of one's own.
     *
     * @param  array{en: string, ar: string}  $names
     *
     * @throws NotBuilt
     */
    public function begin(LegalEntity $company, string $name, array $names, User $by, ?string $contract = null): ConnectProposal
    {
        $key = "own{$company->id}_{$name}";
        preg_match('/^[a-z0-9][a-z0-9_]{1,39}$/D', $name) === 1 || throw NotBuilt::because('name_unfit');
        $from = $contract === null ? null : ($this->contracts->find($contract) ?? throw NotBuilt::because('no_such_contract'));
        $told = ['key' => $key, 'version' => 1, 'names' => $names] + ($from ?? ['area' => 'own', 'api' => ['version' => '1', 'read_on' => now()->toDateString(), 'documents' => []], 'settings' => [], 'hosts' => [], 'datasets' => []]);

        return $this->inside($company, function () use ($company, $key, $told, $from, $by): ConnectProposal {
            ConnectManifest::query()->where('key', $key)->exists() && throw NotBuilt::because('name_taken');

            return $this->opened($company, $key, $from === null ? ConnectProposal::BY_A_PERSON : ConnectProposal::FROM_A_CONTRACT, $told, null, $by);
        });
    }

    /** The next version, beginning as this one is. @throws NotBuilt */
    public function goOnFrom(ConnectManifest $version, User $by): ConnectProposal
    {
        return $this->inside($version->legal_entity_id, fn (): ConnectProposal => $this->opened(LegalEntity::query()->findOrFail($version->legal_entity_id), $version->key, ConnectProposal::FROM_A_VERSION, $version->told, $version, $by,
            // Nobody has said yes to these words yet, so whoever wrote them is among those who wrote the next.
            in_array($version->state, [ConnectManifest::WAITING, ConnectManifest::REFUSED, ConnectManifest::WITHDRAWN], true) ? $version->authors : []));
    }

    /** One step as it is now. It may have faults: they are told with it, and only handing in asks for none. @param array<array-key, mixed> $part */
    public function put(ConnectProposal $proposal, string $step, array $part, int $seen, User $by): ConnectProposal
    {
        return $this->moved($proposal, $seen, function (ConnectProposal $now) use ($step, $part, $by): void {
            $told = Steps::put($now->told, $step, $part);

            if ($told == $now->told) {
                return;
            }

            $now->told = $told;
            $now->lines = Lines::after($now->lines, $told);
            self::wroteIn($now, $by);
            $this->audit->log('enterprise.connector.written_in', $now, context: ['connector' => $now->key, 'step' => $step], actor: $by);
        });
    }

    /**
     * What a person says to lines that wait: taken on, they stand in the description as if the person had written them.
     *
     * @param  list<int>  $take
     * @param  list<int>  $leave
     */
    public function answer(ConnectProposal $proposal, array $take, array $leave, int $seen, User $by): ConnectProposal
    {
        return $this->moved($proposal, $seen, function (ConnectProposal $now) use ($take, $leave, $by): void {
            [$told, $lines, $taken] = [$now->told, $now->lines, 0];

            foreach ($lines as $nth => $line) {
                if (in_array($line['id'], $take, true) && $line['state'] !== Lines::TAKEN) {
                    $told = Lines::put($told, $line);
                    $lines[$nth]['state'] = Lines::TAKEN;
                    $taken++;
                } elseif (in_array($line['id'], $leave, true) && $line['state'] === Lines::WAITING) {
                    $lines[$nth]['state'] = Lines::LEFT;
                }
            }

            Steps::hold($told);
            [$now->told, $now->lines] = [$told, Lines::after($lines, $told)];
            self::wroteIn($now, $by);
            $this->audit->log('enterprise.connector.lines_answered', $now, context: ['connector' => $now->key, 'taken' => $taken], actor: $by);
        });
    }

    /** What a published description of the interface says, put beside what stands. The text itself is not kept. */
    public function describe(ConnectProposal $proposal, string $text, int $seen, User $by): ConnectProposal
    {
        $read = FromOpenApi::read($text);
        $proposed = (new Proposing($this->mappings((int) $proposal->legal_entity_id)))->from($read, 'description');

        return $this->moved($proposal, $seen, function (ConnectProposal $now) use ($read, $proposed, $by): void {
            $this->beside($now, $proposed, $read);
            $now->came_from = $now->came_from === ConnectProposal::BY_A_PERSON ? ConnectProposal::FROM_A_DESCRIPTION : $now->came_from;
            self::wroteIn($now, $by);
            $this->audit->log('enterprise.connector.described', $now, context: ['connector' => $now->key, 'questions' => count($read->questions), 'lines' => count($proposed['lines'])], actor: $by);
        });
    }

    /** Public pages about the interface are to be read. The worker of the research reads them, with nothing of ours. @param non-empty-list<string> $addresses */
    public function lookUp(ConnectProposal $proposal, array $addresses, int $seen, User $by): ConnectProposal
    {
        $now = $this->moved($proposal, $seen, function (ConnectProposal $now) use ($addresses, $by): void {
            $now->state = ConnectProposal::READING;
            $now->pages = array_map(static fn (string $one): array => ['address' => $one, 'why' => null, 'read' => false], $addresses);
            self::wroteIn($now, $by);
            $this->audit->log('enterprise.connector.pages_asked', $now, context: ['connector' => $now->key, 'pages' => count($addresses)], actor: $by);
        });
        ReadDocumentation::dispatch((int) $now->legal_entity_id, (int) $now->id, (int) $now->lock_version);

        return $now;
    }

    /**
     * The pages came. What they say is put beside what stands, each line with its passage.
     *
     * @param  list<DocumentPage>  $pages
     */
    public function pagesCame(ConnectProposal $proposal, array $pages, int $seen, ?ProposesFromPages $model): void
    {
        $read = FromPages::read($pages);
        $proposed = (new Proposing($this->mappings((int) $proposal->legal_entity_id)))->from($read, 'pages');
        $told = $proposal->told;

        foreach ($proposed['lines'] as $line) {
            $told = Lines::put($told, $line);
        }

        $more = FromPages::proposed($model, (int) $proposal->legal_entity_id, $pages, $told);
        $proposed['lines'] = [...$proposed['lines'], ...$more['lines']];
        $more['was_asked'] || $proposed['open'][] = 'no_model';
        $more['thrown'] === 0 || $read->without('not_on_the_page', $more['thrown']);

        $this->inside($proposal->legal_entity_id, function () use ($proposal, $pages, $seen, $read, $proposed): void {
            $now = ConnectProposal::query()->lockForUpdate()->find($proposal->id);

            if ($now === null || $now->state !== ConnectProposal::READING || $now->lock_version !== $seen) {
                return;
            }

            $this->beside($now, $proposed, $read);
            $now->state = ConnectProposal::OPEN;
            $now->came_from = $now->came_from === ConnectProposal::BY_A_PERSON ? ConnectProposal::FROM_PAGES : $now->came_from;
            $now->pages = array_map(static fn (DocumentPage $one): array => ['address' => $one->address, 'why' => $one->why, 'read' => $one->text !== null, 'title' => $one->title === null ? null : mb_substr($one->title, 0, 200), 'read_on' => $one->readOn], $pages);
            $now->lock_version++;
            $now->save();
            $this->audit->log('enterprise.connector.pages_came', $now, context: ['connector' => $now->key, 'read' => count(array_filter($now->pages, static fn (array $one): bool => $one['read'])), 'lines' => count($proposed['lines'])]);
        });
    }

    /** Which field of an example is which of a dataset. The example is read and forgotten. */
    public function match(ConnectProposal $proposal, string $dataset, string $example, int $seen, User $by): ConnectProposal
    {
        $set = Datasets::all()[$dataset] ?? throw NotBuilt::because('no_such_dataset:other');
        $answer = Steps::json($example);
        $key = LooksLikeAKey::in($answer);
        $key === null || throw NotBuilt::because("key_in_example:{$key}");
        $rows = Leaves::rowsIn($answer);
        $named = $proposal->told['datasets'][$dataset]['rows'] ?? null;

        if (is_string($named) && $named !== '' && Place::isOne($named) && is_array($answer)) {
            $rows = $named;
        }

        $list = match ($rows) {
            null => is_array($answer) ? [$answer] : [], '' => $answer, default => is_array($answer) ? (Place::read($rows)->in($answer)[1] ?? []) : []
        };
        $list = is_array($list) ? (array_is_list($list) ? $list : [$list]) : [];
        $list === [] && throw NotBuilt::because('no_rows_in_it');
        $lines = $this->mappings((int) $proposal->legal_entity_id)->propose($set, Leaves::of($list));
        array_unshift($lines, Lines::line("datasets.{$dataset}.rows", $rows ?? '', 'stands_there', Lines::LIKELY, 'rules'));

        return $this->moved($proposal, $seen, function (ConnectProposal $now) use ($lines, $dataset, $by): void {
            isset($now->told['datasets'][$dataset]) || throw NotBuilt::because("not_asked_about:{$dataset}");
            $this->beside($now, ['lines' => $lines, 'open' => [], 'questions' => []], new Described);
            self::wroteIn($now, $by);
            $this->audit->log('enterprise.connector.matched', $now, context: ['connector' => $now->key, 'dataset' => $dataset, 'lines' => count($lines)], actor: $by);
        });
    }

    /**
     * Tried over an example. What came of it is kept as proof of exactly this description; the example is not.
     *
     * @param  array{body: string, kind: string}  $example
     * @param  array{currency: ?string, zone: ?string, numbers?: list<string>}  $of
     * @return array<string, mixed>
     */
    public function tryOut(ConnectProposal $proposal, string $dataset, array $example, array $of, User $by): array
    {
        $company = LegalEntity::query()->findOrFail($proposal->legal_entity_id);
        $seen = $this->preview->example($company, $proposal->told, $dataset, $example, $of);

        $this->inside($proposal->legal_entity_id, function () use ($proposal, $dataset, $seen, $example, $by): void {
            $now = ConnectProposal::query()->lockForUpdate()->findOrFail($proposal->id);

            // Changed meanwhile, it says nothing of what stands now.
            if ($now->isOpen() && Steps::digestOf($now->told, $dataset) === Steps::digestOf($proposal->told, $dataset)) {
                $now->proven = [$dataset => [
                    'digest' => Steps::digestOf($now->told, $dataset), 'answer' => hash('sha256', $example['body']), 'came' => $seen['came'], 'taken' => $seen['taken'], 'refused' => $seen['refused_all'], 'without' => $seen['without'], 'at' => now()->toIso8601String(),
                ]] + $now->proven;
                $now->save();
                $this->audit->log('enterprise.connector.tried', $now, context: ['connector' => $now->key, 'dataset' => $dataset, 'taken' => $seen['taken'], 'refused' => $seen['refused_all']], actor: $by);
            }
        });

        return $seen;
    }

    /**
     * Asked of the system itself, once. That somebody asked stays on the trail; the right and the answer do not.
     *
     * @param  array<string, string>  $settings
     * @param  array<string, string>  $secrets
     * @param  array{key?: ?string, currency: ?string, zone: ?string, numbers?: list<string>}  $of
     * @return array<string, mixed>
     */
    public function askOnce(ConnectProposal $proposal, string $dataset, array $settings, #[\SensitiveParameter] array $secrets, array $of, User $by): array
    {
        $proposal->isOpen() || throw NotBuilt::because('closed_already');
        $company = LegalEntity::query()->findOrFail($proposal->legal_entity_id);
        $this->audit->log('enterprise.connector.asked_once', $proposal, context: ['connector' => $proposal->key, 'dataset' => isset(Datasets::all()[$dataset]) ? $dataset : 'other'], actor: $by);

        return $this->preview->asked($company, $proposal->told, $dataset, $settings, $secrets, $of, $by);
    }

    /**
     * Handed in: from here on it is a version and does not change, and somebody else decides. What waits for a person is
     * answered before, and the contract finds nothing against it.
     *
     * @throws NotBuilt
     */
    public function handIn(ConnectProposal $proposal, string $because, int $seen, User $by): ConnectManifest
    {
        $made = null;
        $this->moved($proposal, $seen, function (ConnectProposal $now) use ($because, $by, &$made): void {
            $waits = count(Lines::waiting($now->lines));
            $waits === 0 || throw NotBuilt::because('lines_wait');
            self::wroteIn($now, $by);
            $before = ConnectManifest::query()->where('key', $now->key)->orderByDesc('version')->lockForUpdate()->get(['id', 'version', 'state', 'told']);
            $before->contains('state', ConnectManifest::WAITING) && throw NotBuilt::because('one_waits_already');
            $told = ['key' => $now->key, 'version' => (int) ($before->first()->version ?? 0) + 1] + $now->told;
            $problems = Steps::problems($told);
            $problems === [] || throw NotBuilt::because(...array_map(static fn (array $one): string => "fault:{$one['at']}:{$one['why']}", array_slice($problems, 0, 30)));
            Steps::hold($told);
            $standing = $before->firstWhere('state', ConnectManifest::IN_FORCE);
            $standing !== null && array_diff_key($standing->told, ['version' => 1]) == array_diff_key($told, ['version' => 1]) && throw NotBuilt::because('nothing_changed');
            $made = ConnectManifest::query()->create([
                'legal_entity_id' => $now->legal_entity_id, 'key' => $now->key, 'version' => $told['version'], 'told' => $told, 'digest' => WrittenManifests::digestOf($told), 'because' => $because, 'authors' => $now->authors,
                'proven' => array_filter($now->proven, static fn (array $one, string $dataset): bool => $one['digest'] === Steps::digestOf($told, $dataset), ARRAY_FILTER_USE_BOTH) ?: new stdClass, 'written_by' => $by->id, 'written_at' => now(),
            ])->refresh();
            $this->approving->ask($made, $by);
            [$now->state, $now->became_id] = [ConnectProposal::WRITTEN, $made->id];
            $this->audit->log('enterprise.connector.handed_in', $made, context: Approving::named($made), actor: $by);
        });

        return $made->refresh();
    }

    public function drop(ConnectProposal $proposal, User $by): ConnectProposal
    {
        return $this->moved($proposal, null, function (ConnectProposal $now) use ($by): void {
            $now->state = ConnectProposal::DROPPED;
            $this->audit->log('enterprise.connector.dropped', $now, context: ['connector' => $now->key], actor: $by);
        }, mayBeReading: true);
    }

    /** Taken back before anybody decided. @throws NotBuilt */
    public function withdraw(ConnectManifest $version, User $by): ConnectManifest
    {
        $version->state === ConnectManifest::WAITING && $version->approval_id !== null || throw NotBuilt::because('decided_already');
        [$row, $problems] = $this->gate->withdraw((int) $version->approval_id, $by);
        $row === null && throw new NotBuilt($problems);

        return $version->refresh();
    }

    /**
     * The version before this one is in force again. It was approved once and these are the same words, so nobody is
     * asked anew. Accounts go on with the version they run on until each is moved.
     *
     * @throws NotBuilt
     */
    public function goBack(ConnectManifest $version, User $by): ConnectManifest
    {
        return $this->inside($version->legal_entity_id, function () use ($version, $by): ConnectManifest {
            $all = ConnectManifest::query()->where('key', $version->key)->orderByDesc('version')->lockForUpdate()->get();
            $now = $all->firstWhere('id', $version->id);
            $now?->state === ConnectManifest::IN_FORCE || throw NotBuilt::because('not_in_force');
            $before = $all->first(static fn (ConnectManifest $one): bool => $one->version < $now->version && $one->state === ConnectManifest::REPLACED) ?? throw NotBuilt::because('nothing_before_it');
            app(WrittenManifests::class)->isAsApproved($before) || throw NotBuilt::because('not_as_approved');
            $wasShared = $now->shared_at !== null;
            $now->update(['state' => ConnectManifest::LEFT]);
            $before->update(['state' => ConnectManifest::IN_FORCE]);
            $this->audit->log('enterprise.connector.gone_back', $before, context: Approving::named($before) + ['from' => $now->version, 'was_shared' => $wasShared], actor: $by);

            return $before;
        });
    }

    /** Nothing is read by this version from now on, by no account of any company. @throws NotBuilt */
    public function stop(ConnectManifest $version, User $by): ConnectManifest
    {
        return $this->inside($version->legal_entity_id, function () use ($version, $by): ConnectManifest {
            $now = ConnectManifest::query()->lockForUpdate()->findOrFail($version->id);
            in_array($now->state, ConnectManifest::USED, true) || throw NotBuilt::because('not_in_force');
            $now->update(['state' => ConnectManifest::STOPPED]);
            $this->audit->log('enterprise.connector.stopped', $now, context: Approving::named($now), actor: $by);

            return $now;
        });
    }

    /** Whether the other companies of the center may read by this version. @throws NotBuilt */
    public function share(ConnectManifest $version, bool $isShared, User $by): ConnectManifest
    {
        return $this->inside($version->legal_entity_id, function () use ($version, $isShared, $by): ConnectManifest {
            $now = ConnectManifest::query()->lockForUpdate()->findOrFail($version->id);
            in_array($now->state, ConnectManifest::USED, true) || throw NotBuilt::because('not_in_force');

            if (($now->shared_at !== null) === $isShared) {
                return $now;
            }

            $now->update($isShared ? ['shared_at' => now(), 'shared_by' => $by->id] : ['shared_at' => null, 'shared_by' => null]);
            $this->audit->log($isShared ? 'enterprise.connector.shared' : 'enterprise.connector.kept_to_itself', $now, context: Approving::named($now), actor: $by);

            return $now;
        });
    }

    /** By which names what was approved before goes: this company's own connectors, and those shared with it. */
    public function mappings(int $company): Mappings
    {
        return Mappings::after(app(WrittenManifests::class)->all($company));
    }

    /**
     * Lines go beside what stands. One that needs nobody goes in where nothing stands yet; one that would change what
     * a person has written waits for a person like the others.
     *
     * @param  array{lines: list<array<string, mixed>>, open: list<string>, questions: list<array<string, mixed>>}  $proposed
     */
    private function beside(ConnectProposal $now, array $proposed, Described $read): void
    {
        [$told, $lines, $thrown] = [$now->told, [], 0];

        foreach ($proposed['lines'] as $line) {
            if (LooksLikeAKey::in(['value' => $line['value'], 'says' => $line['says']]) !== null || ($line['says'] !== null && LooksLikeAKey::inText($line['says']))) {
                $thrown++;

                continue;
            }

            $stands = Arr::get($told, $line['at']);

            if ($stands == $line['value']) {
                // A person wrote it so, or it went in by itself before.
                $line['state'] = array_any($now->lines, static fn (array $its): bool => $its['at'] === $line['at'] && $its['state'] === Lines::STOOD) ? Lines::STOOD : Lines::TAKEN;
            } elseif (! $line['needs'] && ($stands === null || $stands === [])) {
                $told = Lines::put($told, $line);
            } else {
                $line['state'] = Lines::WAITING;
            }

            $lines[] = $line;
        }

        $thrown === 0 || $read->without('looks_like_a_key', $thrown);
        Steps::hold($told);
        $left = $now->left_out;
        $now->told = $told;
        $now->lines = Lines::with($now->lines, $lines);
        $now->left_out = [
            'counts' => array_filter(array_merge((array) ($left['counts'] ?? []), $read->leftOut)) ?: new stdClass,
            'open' => array_values(array_unique([...(array) ($left['open'] ?? []), ...$proposed['open']])),
            'questions' => $proposed['questions'] === [] ? (array) ($left['questions'] ?? []) : $proposed['questions'],
            'rights' => $read->rights === [] ? ($left['rights'] ?? []) : array_keys($read->rights),
        ];
    }

    /** @param  array<string, mixed>  $told  @param  list<int>  $wrote  whose words they are already */
    private function opened(LegalEntity $company, string $key, string $from, array $told, ?ConnectManifest $follows, User $by, array $wrote = []): ConnectProposal
    {
        ConnectProposal::query()->where('key', $key)->whereIn('state', [ConnectProposal::OPEN, ConnectProposal::READING])->exists() && throw NotBuilt::because('one_open_already');
        ConnectProposal::query()->whereIn('state', [ConnectProposal::OPEN, ConnectProposal::READING])->count() < self::MOST_OPEN || throw NotBuilt::because('too_many_open');
        Steps::hold($told);
        $row = ConnectProposal::query()->create(['legal_entity_id' => $company->id, 'key' => $key, 'came_from' => $from, 'told' => $told, 'authors' => array_values(array_unique([...array_map(intval(...), $wrote), $by->id])), 'follows_id' => $follows?->id, 'created_by' => $by->id])->refresh();
        $this->audit->log('enterprise.connector.begun', $row, context: ['connector' => $key, 'from' => $from], actor: $by);

        return $row;
    }

    /** @param  ?int  $seen  @param  Closure(ConnectProposal): void  $change */
    private function moved(ConnectProposal $proposal, ?int $seen, Closure $change, bool $mayBeReading = false): ConnectProposal
    {
        return $this->inside($proposal->legal_entity_id, static function () use ($proposal, $seen, $change, $mayBeReading): ConnectProposal {
            $now = ConnectProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $now->state === ConnectProposal::READING && ! $mayBeReading && throw NotBuilt::because('pages_are_read');
            $now->isOpen() || ($mayBeReading && $now->state === ConnectProposal::READING) || throw NotBuilt::because('closed_already');
            $seen === null || $seen === $now->lock_version || throw NotBuilt::because('changed_meanwhile');
            $change($now);

            if ($now->isDirty()) {
                $now->lock_version++;
                $now->save();
            }

            return $now;
        });
    }

    private static function wroteIn(ConnectProposal $now, User $by): void
    {
        in_array($by->id, $now->authors, true) || $now->authors = [...$now->authors, $by->id];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function inside(LegalEntity|int $company, Closure $does): mixed
    {
        return $this->entities->runOnly($company instanceof LegalEntity ? (int) $company->id : (int) $company, static fn (): mixed => DB::transaction($does));
    }
}
