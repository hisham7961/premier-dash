<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Fabric\Contracts\HoldsFacts;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectImport;
use App\Models\ConnectImportRow;
use App\Models\ConnectSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Carries out what somebody decided about a file: looks it through, takes it in page after page, or takes back what it
 * brought. Each page stands or falls by itself, so what broke off is gone on with and nothing comes in twice.
 */
final readonly class Takes
{
    private const PAGE = 1_000;

    /** After so many pages the database has to learn that a table which was small is large now. */
    private const COUNTED_ANEW = [2, 10, 50];

    /** So many lines that were turned down are kept one by one; the others are counted. */
    private const REFUSED_KEPT = 5_000;

    /** @param  iterable<HoldsFacts>  $holders  what rests on facts and would lose its ground */
    public function __construct(
        private LegalEntityContext $entities,
        private ForAWhile $files,
        private Looks $looks,
        private Readings $readings,
        private Stands $stands,
        private TakesFactsIn $facts,
        private SaysWhetherToRead $gate,
        private AuditLogger $audit,
        private iterable $holders,
    ) {}

    /** Whatever the import waits for. Asked twice, the second finds nothing to do. */
    public function carryOn(int $company, int $import): void
    {
        $this->entities->runOnly($company, function () use ($import): void {
            $import = ConnectImport::query()->with('connectSource')->find($import);

            match ($import?->state) {
                ConnectImport::LOOKING => $this->look($import),
                ConnectImport::TAKING => $this->take($import),
                ConnectImport::UNDOING => $this->undo($import),
                default => null,
            };
        });
    }

    /** What was being done broke off, or whoever wanted it may not any more. What came in stays and is told. */
    public function brokeOff(int $company, int $import, string $why): void
    {
        $this->entities->runOnly($company, function () use ($import, $why): void {
            $import = ConnectImport::query()->find($import);

            match ($import?->state) {
                ConnectImport::LOOKING => $this->letGo($import, $why),
                ConnectImport::TAKING => $import->update(['state' => ConnectImport::STOPPED, 'state_why' => $why, ...$this->counted($import)]),
                ConnectImport::UNDOING => $import->update(['state' => ConnectImport::TAKEN, 'state_why' => 'undoing_broke_off', 'undone_at' => null, 'undone_by' => null]),
                default => null,
            };
        });
    }

    public function letGo(ConnectImport $import, ?string $why = null): void
    {
        $path = $import->file_path;
        $import->update(['state' => ConnectImport::LET_GO, 'state_why' => $why, 'file_path' => null, 'kept_until' => null]);
        $this->files->drop($path);
    }

    /** @return list<string> why the rows of an import cannot be taken back: what rests on them */
    public function restsOn(ConnectImport $import): array
    {
        $why = [];

        foreach ($this->datasetsOf($import) as $dataset) {
            foreach ($this->stands->without($import->connectSource, $import, $dataset) as $page) {
                foreach ($this->holders as $holder) {
                    $holder->among((int) $import->legal_entity_id, $dataset, $page) === [] || $why[] = $holder->why();
                }
            }
        }

        return array_values(array_unique($why));
    }

    private function look(ConnectImport $import): void
    {
        $this->during($import, fn () => $import->update($this->files->open($import, fn (string $path): array => $this->looks->at($import, $import->connectSource, $path))));
    }

    private function take(ConnectImport $import): void
    {
        $this->during($import, function () use ($import): void {
            $source = $import->connectSource;

            if ($this->isAnotherSince($import, $source)) {
                return;
            }

            $shape = $import->connect_mapping_id === null ? null : Shape::of($import->connectMapping->body);
            // It may have come so far before: what was turned down is told anew, and what came in is met again as the same.
            ConnectImportRow::query()->where('connect_import_id', $import->id)->where('was', ConnectImportRow::REFUSED)->delete();
            $import->update(['rows_read' => 0, 'rows_refused' => 0]);

            $this->files->open($import, function (string $path) use ($import, $source, $shape): void {
                $reading = $this->readings->of($import, $source, $path, $shape);
                $pages = [];
                $done = 0;

                foreach ($reading->rows() as $found) {
                    $pages[$found->dataset][] = $found;

                    if (count($pages[$found->dataset]) === self::PAGE) {
                        $this->page($import, $source, $found->dataset, $pages[$found->dataset]);
                        $pages[$found->dataset] = [];
                        in_array(++$done, self::COUNTED_ANEW, true) && $this->stands->countAnew($found->dataset);
                    }
                }

                foreach ($pages as $dataset => $page) {
                    $page === [] || $this->page($import, $source, $dataset, $page);
                }

                $this->noLongerToCome($import, $source, $reading);
            });

            $path = $import->file_path;
            $import->refresh()->update([...$this->counted($import), 'state' => ConnectImport::TAKEN, 'state_why' => null, 'file_path' => null, 'kept_until' => null]);
            $this->audit->log('enterprise.files.taken', $import, context: [
                'legal_entity_id' => (int) $import->legal_entity_id, 'dataset' => $import->dataset, 'rows' => $import->rows_read, 'fresh' => $import->rows_fresh, 'changed' => $import->rows_changed, 'refused' => $import->rows_refused,
                'acknowledged' => $import->told['acknowledged'] ?? [],
            ], actor: User::query()->withTrashed()->find($import->taken_by));
            $this->files->drop($path);
        });
    }

    /** @param  list<Found>  $page */
    private function page(ConnectImport $import, ConnectSource $source, string $dataset, array $page): void
    {
        $this->mayGoOn($source);

        DB::transaction(function () use ($import, $source, $dataset, $page): void {
            // A page the machine loses with its power is read again: how far it came is written in the same breath.
            DB::statement('SET LOCAL synchronous_commit = off');
            $refused = [];
            $rows = [];
            $lines = [];

            foreach ($page as $found) {
                if ($found->row === null) {
                    $refused[] = [null, $found->line, (string) $found->why, $found->field];

                    continue;
                }

                $lines[$found->row->key] = $found->line;
            }

            $keys = array_map(strval(...), array_keys($lines));
            $stands = $this->standing($source, $dataset, $page);
            $takenBack = $this->stands->takenBack($source, $dataset, $keys);
            $isATable = ! Format::isAStatement($import->format);
            $now = CarbonImmutable::now('UTC');
            $said = [];

            foreach ($page as $found) {
                if ($found->row !== null) {
                    $key = $found->row->key;
                    [$rows[], $said[$key]] = $this->toldFor($found->row, $dataset, $stands[$key] ?? null, array_key_exists($key, $takenBack), $takenBack[$key] ?? null, $isATable, $now);
                }
            }

            $taken = $rows === [] ? null : $this->facts->take($source->asScope(FileSources::PROVIDER), $dataset, $rows, new Taking(Taking::FILE, FileSources::PROVIDER, Format::VERSION));
            $down = [];

            foreach ($taken->refused ?? [] as $one) {
                $down[(string) $one['key']] = true;
                $refused[] = [$one['key'], $lines[$one['key'] ?? ''] ?? 0, $one['why'], $one['field']];
            }

            $its = ['legal_entity_id' => $import->legal_entity_id, 'connect_import_id' => $import->id, 'connect_source_id' => $source->id, 'dataset' => $dataset];
            [$kept, $moments] = [[], []];

            foreach ($rows as $row) {
                if (! isset($down[$row->key])) {
                    $kept[$row->key] = [
                        'key' => $row->key, 'line' => $lines[$row->key], 'was' => ! $row->isGone && ($stands[$row->key]['gone'] ?? true) ? ConnectImportRow::FRESH : ConnectImportRow::KNOWN, 'why' => null, 'field' => null,
                        'revision' => $taken->states[$row->key] ?? null, 'said_at' => $moments[spl_object_id($said[$row->key])] ??= $said[$row->key]->format('Y-m-d\TH:i:s.u\Z'),
                    ];
                }
            }

            foreach ($import->rows_refused >= self::REFUSED_KEPT ? [] : $refused as [$key, $line, $why, $field]) {
                $kept[] = ['key' => $key, 'line' => $line, 'was' => ConnectImportRow::REFUSED, 'why' => mb_substr($why, 0, 40), 'field' => $field === null ? null : mb_substr($field, 0, 80)];
            }

            // One that was written before this broke off keeps what it was then.
            $kept === [] || self::keep(array_values($kept), $its);
            $import->update([
                'rows_read' => $import->rows_read + count($page), 'rows_refused' => $import->rows_refused + count($refused), 'rows_changed' => $import->rows_changed + ($taken->changed ?? 0),
                'rows_older' => $import->rows_older + ($taken->older ?? 0), 'rows_gone' => $import->rows_gone + ($taken->gone ?? 0),
            ]);
        });
    }

    /**
     * What stands of the rows of a page: as it was handed on with those whose numbers were held against it, and asked for the others.
     *
     * @param  list<Found>  $page
     * @return array<array-key, array{gone: bool, revision: int, seen: string, state: ?string, day: ?string, amount: ?string, currency: ?string}>
     */
    private function standing(ConnectSource $source, string $dataset, array $page): array
    {
        [$stands, $open] = [[], []];

        foreach ($page as $found) {
            if ($found->row !== null && ! $found->wasAsked) {
                $open[$found->row->key] = $found->row->key;
            } elseif ($found->stands !== null) {
                $stands[$found->row->key] = $found->stands;
            }
        }

        return $stands + $this->stands->among($source, $dataset, array_values(array_map(strval(...), $open)));
    }

    /**
     * A row as it goes in, and the moment it is told for.
     *
     * What is booked does not become expected again, and what was expected is booked by whatever says so. A table that
     * says something else for the day another one ended with was brought later, and is newer. What was taken back since
     * holds again when it is brought again.
     *
     * @param  ?array{gone: bool, revision: int, seen: string, state: ?string, day: ?string, amount: ?string, currency: ?string}  $stands
     * @param  ?CarbonImmutable  $left  the last moment that a file told of it which is left
     * @return array{Row, CarbonImmutable}
     */
    private function toldFor(Row $row, string $dataset, ?array $stands, bool $wasTakenBack, ?CarbonImmutable $left, bool $isATable, CarbonImmutable $now): array
    {
        $at = $row->seenAt;

        if ($stands !== null && ! $stands['gone'] && ! $row->isGone) {
            $seen = CarbonImmutable::parse($stands['seen'])->utc();
            [$was, $is] = $dataset === 'movements' ? [$stands['state'], $row->values['state'] ?? null] : [null, null];
            $holds = $wasTakenBack && $left !== null ? $left : $seen;

            $at = match (true) {
                $was === 'booked' && $is === 'pending' => $holds->subSecond()->min($at ?? $now),
                $at !== null && $was === 'pending' && $is === 'booked' => $holds->addMicrosecond()->max($at),
                $isATable && $at !== null && $at->equalTo($holds) => $at->addMicrosecond(),
                default => $at,
            };
        }

        $isNewest = $wasTakenBack && ($left === null || ($at ?? $now)->greaterThanOrEqualTo($left));

        $told = $isNewest ? null : $at;

        return [$told === $row->seenAt ? $row : new Row($row->key, $told, $row->values, $row->children, $row->isGone), $at ?? $now];
    }

    /**
     * Another file of the source came in or was taken back since this one was looked at. What was found is asked anew,
     * and where it stops the file or asks something nobody confirmed, the file waits for a person again.
     */
    private function isAnotherSince(ConnectImport $import, ConnectSource $source): bool
    {
        if (($import->found['since'] ?? null) === $this->stands->markOf($source, $import)) {
            return false;
        }

        $looked = $this->files->open($import, fn (string $path): array => $this->looks->at($import, $source, $path));
        $findings = $looked['found']['findings'];
        $isSettled = $looked['looked_digest'] !== null && array_diff(Looks::asked($findings), $import->told['acknowledged'] ?? []) === [];

        if ($isSettled) {
            $import->update(['found' => $looked['found']]);

            return false;
        }

        $by = User::query()->withTrashed()->find($import->taken_by);
        $hasBegun = ConnectImportRow::query()->where('connect_import_id', $import->id)->where('was', '<>', ConnectImportRow::REFUSED)->exists();
        $import->update([
            ...$looked, 'told' => array_diff_key($import->told, ['acknowledged' => true, 'because' => true]), 'state' => $hasBegun ? ConnectImport::STOPPED : ConnectImport::LOOKED, 'state_why' => 'looked_anew',
            ...($hasBegun ? [] : ['taken_by' => null, 'taken_at' => null, 'kept_until' => now()->addMinutes(ForAWhile::MINUTES)]),
        ]);
        $this->audit->log('enterprise.files.read_anew', $import, context: ['legal_entity_id' => (int) $import->legal_entity_id, 'told' => []], actor: $by);

        return true;
    }

    /** A statement that covers a day says what is still to come on it. What an earlier one expected and this one does not name will not come. */
    private function noLongerToCome(ConnectImport $import, ConnectSource $source, Reading $reading): void
    {
        foreach ($reading->chosen() as $section) {
            $madeAt = $section->madeAt === null ? null : CarbonImmutable::parse($section->madeAt, $source->zone)->utc();
            $days = $section->saysAllOf();

            if ($madeAt === null || $days === null) {
                continue;
            }

            foreach (array_chunk($this->stands->pendingWithout($source, $import, $days[0], $days[1], $madeAt), self::PAGE) as $keys) {
                $this->page($import, $source, 'movements', array_map(static fn (string $key): Found => Found::row('movements', 0, new Row($key, $madeAt, [], isGone: true)), $keys));
                $import->update(['rows_read' => $import->rows_read - count($keys)]);
            }
        }
    }

    private function undo(ConnectImport $import): void
    {
        $this->during($import, function () use ($import): void {
            $source = $import->connectSource;

            foreach ($this->datasetsOf($import) as $dataset) {
                foreach ($this->stands->without($source, $import, $dataset) as $page) {
                    $this->mayGoOn($source);
                    $import->increment('rows_gone', $this->facts->bringBack($source->asScope(FileSources::PROVIDER), $dataset, array_column($page, 'state', 'key'), new Taking(Taking::FILE, FileSources::PROVIDER, Format::VERSION))->gone);
                }
            }

            $import->update(['state' => ConnectImport::UNDONE, 'state_why' => null]);
            $this->audit->log('enterprise.files.undone', $import, context: ['legal_entity_id' => (int) $import->legal_entity_id, 'dataset' => $import->dataset, 'rows' => $import->rows_gone], actor: User::query()->withTrashed()->find($import->undone_by));
        });
    }

    /** Does a piece of work, and where it breaks off says so on the import instead of leaving it as if it went on. */
    private function during(ConnectImport $import, callable $work): void
    {
        try {
            $this->mayGoOn($import->connectSource);
            $work();
        } catch (FileRefused $why) {
            $this->brokeOff((int) $import->legal_entity_id, (int) $import->id, $why->why);
            $why->place === null || ConnectImport::query()->whereKey($import->id)->update(['found' => json_encode([...$import->found, 'stopped_at' => $why->place])]);
        } catch (Throwable $why) {
            report($why);
            $this->brokeOff((int) $import->legal_entity_id, (int) $import->id, 'broke_off');
        }
    }

    private function mayGoOn(ConnectSource $source): void
    {
        $why = $source->state !== ConnectSource::GIVEN ? 'source_ended' : $this->gate->whyNot((int) $source->legal_entity_id);

        if ($why !== null) {
            throw new FileRefused($why === 'source_ended' ? $why : 'center_'.$why);
        }
    }

    /** @return array{rows_fresh: int, rows_same: int} */
    private function counted(ConnectImport $import): array
    {
        $fresh = ConnectImportRow::query()->where('connect_import_id', $import->id)->where('was', ConnectImportRow::FRESH)->count();

        return ['rows_fresh' => $fresh, 'rows_same' => max(0, $import->rows_read - $import->rows_refused - $fresh - $import->rows_changed - $import->rows_older)];
    }

    /** @return list<string> */
    private function datasetsOf(ConnectImport $import): array
    {
        return ConnectImportRow::query()->where('connect_import_id', $import->id)->where('was', '<>', ConnectImportRow::REFUSED)->distinct()->orderBy('dataset')->pluck('dataset')->all();
    }

    /**
     * One text for a whole page: as many separate values as a page has take the server longer to read than to write.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $its  what is the same for all of them
     */
    private static function keep(array $rows, array $its): void
    {
        DB::insert('insert into connect_import_rows (legal_entity_id, connect_import_id, connect_source_id, dataset, key, line, was, why, field, revision, said_at)
            select ?, ?, ?, ?, n.key, n.line, n.was, n.why, n.field, n.revision, n.said_at from json_to_recordset(?::json) as n(key text, line int, was text, why text, field text, revision int, said_at timestamptz)
            on conflict (connect_import_id, dataset, key) where was <> \'refused\' do update set revision = excluded.revision, said_at = excluded.said_at where connect_import_rows.said_at <= excluded.said_at', [
            $its['legal_entity_id'], $its['connect_import_id'], $its['connect_source_id'], $its['dataset'], json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
