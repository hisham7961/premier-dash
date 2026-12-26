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
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Carries out what somebody decided about a file: looks it through, takes it in page after page, or takes back what it
 * brought. Each page stands or falls by itself, so what broke off is gone on with and nothing comes in twice.
 */
final readonly class Takes
{
    private const PAGE = 500;

    /** After so many pages the database has to learn that a table which was small is large now. */
    private const COUNTED_ANEW = [4, 20, 100];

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
            foreach ($this->stands->broughtBy($import->connectSource, $import, $dataset) as $page) {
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
            $keys = [];

            foreach ($page as $found) {
                if ($found->row === null) {
                    $refused[] = [null, $found->line, (string) $found->why, $found->field];

                    continue;
                }

                $keys[] = $found->row->key;
                $found->otherwise === null || $keys[] = $found->otherwise;
            }

            $stands = $this->stands->among($source, $dataset, array_values(array_unique($keys)));
            $undone = $this->stands->undone($source, $dataset, array_map(strval(...), array_keys(array_filter($stands, static fn (array $one): bool => $one['gone']))));
            $instead = [];

            foreach ($page as $found) {
                if ($found->row === null) {
                    continue;
                }

                $key = $found->row->key;

                // One file gave the number of the bank once and another gave it twice. It is still the same movement.
                if ($found->otherwise !== null && ($stands[$key]['gone'] ?? true) && ($stands[$found->otherwise]['gone'] ?? true) === false && ! isset($lines[$found->otherwise])
                    && BigDecimal::of((string) $stands[$found->otherwise]['amount'])->isEqualTo((string) ($found->row->values['amount'] ?? '0'))) {
                    $key = $instead[$key] = $found->otherwise;
                }

                $lines[$key] = $found->line;
                // What was undone and is brought again is told now, whatever day the statement was made.
                $rows[] = new Row($key, isset($undone[$key]) ? null : $found->row->seenAt, $found->row->values, $found->row->children, $found->row->isGone);
            }

            $rows = array_map(static fn (Row $row): Row => isset($instead[$row->values['reverses_key'] ?? '']) ? new Row($row->key, $row->seenAt, [...$row->values, 'reverses_key' => $instead[$row->values['reverses_key']]], $row->children, $row->isGone) : $row, $rows);
            $taken = $rows === [] ? null : $this->facts->take($source->asScope(FileSources::PROVIDER), $dataset, $rows, new Taking(Taking::FILE, FileSources::PROVIDER, Format::VERSION, byUser: (int) $import->taken_by));
            $down = [];

            foreach ($taken->refused ?? [] as $one) {
                $down[(string) $one['key']] = true;
                $refused[] = [$one['key'], $lines[$one['key'] ?? ''] ?? 0, $one['why'], $one['field']];
            }

            $its = ['legal_entity_id' => $import->legal_entity_id, 'connect_import_id' => $import->id, 'connect_source_id' => $source->id, 'dataset' => $dataset];
            $kept = [];

            foreach ($rows as $row) {
                if (! isset($down[$row->key]) && ! $row->isGone) {
                    $isFresh = ! isset($stands[$row->key]) || isset($undone[$row->key]);
                    $kept[] = ['key' => $row->key, 'line' => $lines[$row->key], 'was' => $isFresh ? ConnectImportRow::FRESH : ConnectImportRow::KNOWN, 'why' => null, 'field' => null];
                }
            }

            foreach ($import->rows_refused >= self::REFUSED_KEPT ? [] : $refused as [$key, $line, $why, $field]) {
                $kept[] = ['key' => $key, 'line' => $line, 'was' => ConnectImportRow::REFUSED, 'why' => mb_substr($why, 0, 40), 'field' => $field === null ? null : mb_substr($field, 0, 80)];
            }

            // One that was written before this broke off keeps what it was then.
            $kept === [] || self::keep($kept, $its);
            $import->update([
                'rows_read' => $import->rows_read + count($page), 'rows_refused' => $import->rows_refused + count($refused), 'rows_changed' => $import->rows_changed + ($taken->changed ?? 0),
                'rows_older' => $import->rows_older + ($taken->older ?? 0), 'rows_gone' => $import->rows_gone + ($taken->gone ?? 0),
            ]);
        });
    }

    /** A statement that covers a day says what is still to come on it. What an earlier one expected and this one does not name will not come. */
    private function noLongerToCome(ConnectImport $import, ConnectSource $source, Reading $reading): void
    {
        foreach ($reading->sections() as $section) {
            $madeAt = $section->madeAt === null ? null : CarbonImmutable::parse($section->madeAt, $source->zone)->utc();

            if (! $section->isWhole || $madeAt === null || $section->from === null || $section->to === null) {
                continue;
            }

            foreach (array_chunk($this->stands->pendingWithout($source, $import, $section->from, $section->to, $madeAt), self::PAGE) as $keys) {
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
                foreach ($this->stands->broughtBy($source, $import, $dataset) as $page) {
                    $this->mayGoOn($source);
                    DB::transaction(function () use ($import, $source, $dataset, $page): void {
                        $keys = array_column($page, 'key');
                        // Another file says the same. From now on that one is why it stands.
                        $others = ConnectImportRow::query()->where(['connect_source_id' => $source->id, 'dataset' => $dataset, 'was' => ConnectImportRow::KNOWN])->whereIn('key', $keys)->where('connect_import_id', '<>', $import->id)
                            ->whereHas('import', static fn ($other) => $other->whereIn('state', [ConnectImport::TAKEN, ConnectImport::STOPPED, ConnectImport::TAKING]))->orderBy('id')->get(['id', 'key'])->unique('key');
                        ConnectImportRow::query()->whereIn('id', $others->pluck('id'))->update(['was' => ConnectImportRow::FRESH]);
                        ConnectImportRow::query()->where(['connect_import_id' => $import->id, 'dataset' => $dataset])->whereIn('key', $others->pluck('key'))->update(['was' => ConnectImportRow::KNOWN]);
                        $rows = array_map(static fn (string $key): Row => new Row($key, null, [], isGone: true), array_values(array_diff($keys, $others->pluck('key')->all())));
                        $rows === [] || $import->increment('rows_gone', $this->facts->take($source->asScope(FileSources::PROVIDER), $dataset, $rows, new Taking(Taking::FILE, FileSources::PROVIDER, Format::VERSION, byUser: (int) $import->undone_by))->gone);
                    });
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
        return ConnectImportRow::query()->where('connect_import_id', $import->id)->where('was', ConnectImportRow::FRESH)->distinct()->orderBy('dataset')->pluck('dataset')->all();
    }

    /**
     * One text for a whole page: as many separate values as a page has take the server longer to read than to write.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $its  what is the same for all of them
     */
    private static function keep(array $rows, array $its): void
    {
        DB::insert('insert into connect_import_rows (legal_entity_id, connect_import_id, connect_source_id, dataset, key, line, was, why, field)
            select ?, ?, ?, ?, n.key, n.line, n.was, n.why, n.field from jsonb_to_recordset(?::jsonb) as n(key text, line int, was text, why text, field text) on conflict do nothing', [
            $its['legal_entity_id'], $its['connect_import_id'], $its['connect_source_id'], $its['dataset'], json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
