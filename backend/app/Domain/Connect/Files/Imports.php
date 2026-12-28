<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Models\ConnectImport;
use App\Models\ConnectMapping;
use App\Models\ConnectSource;
use App\Models\ReportExport;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What a person does with a file: brings it, says what its columns mean, takes it, takes it back, or lets it go. The
 * work itself is carried out by {@see Takes}, here for a small file and in a worker for a large one.
 */
final readonly class Imports
{
    /** So many files of a company wait at once, each of them sealed on the disk. */
    public const MOST_WAITING = 20;

    /** While a file is taken in it stays a day, so that what broke off can be gone on with. */
    private const HOURS_WHILE_TAKING = 24;

    private const LEAST_WORDS = 3;

    public function __construct(private LegalEntityContext $entities, private ForAWhile $files, private Takes $takes, private ShapeDesk $shapes, private SaysWhetherToRead $gate, private AuditLogger $audit) {}

    /**
     * @param  array{name: string, extension: string, bytes: int, sha256: string, path: string}  $file  as the door checked it
     * @param  array<string, mixed>  $told  `kind`, `letters`, `headings_at`, `sheet`, `given`, `account`
     *
     * @throws ImportRefused|FileRefused
     */
    public function bring(ConnectSource $source, User $by, array $file, array $told = []): ConnectImport
    {
        $company = (int) $source->legal_entity_id;
        $this->mayWork($company);

        if (ConnectImport::query()->where('legal_entity_id', $company)->whereNotNull('file_path')->count() >= self::MOST_WAITING) {
            throw new ImportRefused('too_many_waiting');
        }

        $letters = $file['extension'] === Format::XLSX ? null : LettersOfAFile::of($file['path'], is_string($told['letters'] ?? null) ? $told['letters'] : null);
        $format = Format::of($file['path'], $file['extension'], $letters);

        if ($format !== Format::XLSX && $letters === null) {
            throw new ImportRefused('letters_unknown');
        }

        $path = $this->files->put($company, $file['path']);

        try {
            return DB::transaction(function () use ($source, $by, $file, $told, $company, $format, $letters, $path): ConnectImport {
                $import = ConnectImport::query()->create([
                    'legal_entity_id' => $company, 'connect_source_id' => $source->id, 'file_name' => mb_substr(Unwelcome::without($file['name']), 0, 255), 'file_sha256' => $file['sha256'], 'file_bytes' => $file['bytes'], 'format' => $format,
                    'letters' => $format === Format::XLSX ? null : $letters, 'file_path' => $path, 'kept_until' => now()->addMinutes(ForAWhile::MINUTES), 'told' => $this->said($told), 'state' => ConnectImport::LOOKING,
                    'brought_by' => $by->id, 'looked_by' => $by->id, 'looked_at' => now(),
                ])->refresh();
                $this->audit->log('enterprise.files.brought', $import, context: ['legal_entity_id' => $company, 'format' => $format], actor: $by);

                return $import;
            });
        } catch (\Throwable $why) {
            $this->files->drop($path);

            throw $why;
        }
    }

    /**
     * Looks again, with what was said since: another kind, another line for the headings, the account that is meant.
     *
     * @param  array<string, mixed>  $told
     */
    public function lookAgain(ConnectImport $import, User $by, array $told, ?ConnectMapping $mapping = null): ConnectImport
    {
        return $this->changing($import, [ConnectImport::LOOKED], function (ConnectImport $import) use ($by, $told, $mapping): void {
            $import->update([
                'told' => [...$import->told, ...$this->said($told)], 'connect_mapping_id' => $mapping?->id ?? (isset($told['kind']) || isset($told['headings_at']) || isset($told['sheet']) ? null : $import->connect_mapping_id), 'looked_digest' => null,
                'state' => ConnectImport::LOOKING, 'looked_by' => $by->id, 'looked_at' => now(), 'kept_until' => now()->addMinutes(ForAWhile::MINUTES),
            ]);
            // A shape that was confirmed has its own line on the trail.
            $mapping !== null || $this->audit->log('enterprise.files.read_anew', $import, context: ['legal_entity_id' => (int) $import->legal_entity_id, 'told' => array_values(array_diff(array_keys($told), ['given']))], actor: $by);
        });
    }

    /** @param  array<string, mixed>  $told */
    public function readBy(ConnectImport $import, User $by, string $name, string $kind, Shape $shape, array $told, ?ConnectMapping $instead): ConnectImport
    {
        $this->mayWork((int) $import->legal_entity_id);

        if ($import->state !== ConnectImport::LOOKED || Format::isAStatement($import->format)) {
            throw new ImportRefused('not_now');
        }

        if ((Kinds::find($kind)?->dataset) !== $shape->dataset) {
            throw new ImportRefused('kind_unknown');
        }

        if (Shape::digestOf($shape->headings) !== Shape::digestOf($import->found['headings'] ?? [])) {
            throw new ImportRefused('shape_of_another_table');
        }

        return $this->lookAgain($import, $by, $told, $this->shapes->confirm((int) $import->legal_entity_id, $by, $name, $kind, $shape, $instead));
    }

    /**
     * @param  string  $digest  of what the person was shown
     * @param  list<string>  $acknowledged  the findings that are taken in spite of
     */
    public function take(ConnectImport $import, User $by, string $digest, array $acknowledged, ?string $because): ConnectImport
    {
        $this->mayWork((int) $import->legal_entity_id);

        try {
            return $this->changing($import, [ConnectImport::LOOKED, ConnectImport::STOPPED], function (ConnectImport $import) use ($by, $digest, $acknowledged, $because): void {
                if ($import->looked_digest === null || ! hash_equals($import->looked_digest, $digest)) {
                    throw new ImportRefused($import->looked_digest === null ? 'something_stops_it' : 'looked_at_meanwhile');
                }

                if ($import->file_path === null || $import->kept_until?->isPast() === true) {
                    throw new ImportRefused('no_longer_there');
                }

                $this->isAlone($import);
                $asked = Looks::asked($import->found['findings'] ?? []);
                $because = Str::squish((string) $because);

                if (array_diff($asked, $acknowledged) !== []) {
                    throw new ImportRefused('not_acknowledged');
                }

                if ($asked !== [] && mb_strlen($because) < self::LEAST_WORDS) {
                    throw new ImportRefused('without_a_reason');
                }

                $import->update([
                    'state' => ConnectImport::TAKING, 'state_why' => null, 'taken_by' => $by->id, 'taken_at' => now(), 'kept_until' => now()->addHours(self::HOURS_WHILE_TAKING),
                    'told' => [...$import->told, ...($asked === [] ? [] : ['acknowledged' => $asked, 'because' => mb_substr($because, 0, 500)])],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ImportRefused('brought_before');
        }
    }

    public function undo(ConnectImport $import, User $by, ?string $because): ConnectImport
    {
        $this->mayWork((int) $import->legal_entity_id);
        $because = Str::squish((string) $because);

        if (mb_strlen($because) < self::LEAST_WORDS) {
            throw new ImportRefused('without_a_reason');
        }

        $path = $import->file_path;
        $import = $this->changing($import, [ConnectImport::TAKEN, ConnectImport::STOPPED], function (ConnectImport $import) use ($by, $because): void {
            $this->isAlone($import);

            if ($this->takes->restsOn($import->load('connectSource')) !== []) {
                throw new ImportRefused('something_rests_on_it');
            }

            $import->update(['state' => ConnectImport::UNDOING, 'state_why' => null, 'undone_by' => $by->id, 'undone_at' => now(), 'undone_because' => mb_substr($because, 0, 500), 'file_path' => null, 'kept_until' => null]);
        });
        $this->files->drop($path);

        return $import;
    }

    public function letGo(ConnectImport $import, User $by): ConnectImport
    {
        return $this->changing($import, [ConnectImport::LOOKING, ConnectImport::LOOKED], function (ConnectImport $import) use ($by): void {
            $this->takes->letGo($import, 'not_wanted');
            $this->audit->log('enterprise.files.let_go', $import, context: ['legal_entity_id' => (int) $import->legal_entity_id], actor: $by);
        });
    }

    /** Files nobody took in time go, whatever they are waiting for, and so does what lies on the disk without a row. */
    public function sweep(int $company): int
    {
        $gone = 0;

        foreach (ConnectImport::query()->where('legal_entity_id', $company)->whereNotNull('file_path')->where('kept_until', '<', now())->orderBy('id')->get() as $import) {
            if ($import->state === ConnectImport::LOOKED || $import->state === ConnectImport::LOOKING) {
                $this->takes->letGo($import, 'not_taken_in_time');
            } else {
                $path = $import->file_path;
                $import->update(['state' => ConnectImport::STOPPED, 'state_why' => 'no_longer_there', 'file_path' => null, 'kept_until' => null]);
                $this->files->drop($path);
            }

            $gone++;
        }

        $disk = Storage::disk(ReportExport::disk());

        foreach ($disk->allFiles(ForAWhile::FOLDER.'/'.$company) as $path) {
            if ($disk->lastModified($path) < now()->subHours(2 * self::HOURS_WHILE_TAKING)->getTimestamp() && ConnectImport::query()->where('file_path', $path)->doesntExist()) {
                $this->files->drop($path);
                $gone++;
            }
        }

        return $gone;
    }

    /**
     * One file of a source at a time: what the next one finds rests on what the one before brought.
     *
     * @throws ImportRefused
     */
    private function isAlone(ConnectImport $import): void
    {
        $source = ConnectSource::query()->whereKey($import->connect_source_id)->lockForUpdate()->firstOrFail();

        if ($source->state !== ConnectSource::GIVEN) {
            throw new ImportRefused('source_ended');
        }

        if (ConnectImport::query()->where('connect_source_id', $source->id)->whereKeyNot($import->id)->whereIn('state', [ConnectImport::TAKING, ConnectImport::UNDOING])->exists()) {
            throw new ImportRefused('another_is_being_taken');
        }
    }

    /**
     * @param  list<string>  $states
     * @param  Closure(ConnectImport): void  $change
     */
    private function changing(ConnectImport $import, array $states, Closure $change): ConnectImport
    {
        return $this->entities->runOnly((int) $import->legal_entity_id, static fn (): ConnectImport => DB::transaction(static function () use ($import, $states, $change): ConnectImport {
            $stands = ConnectImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! in_array($stands->state, $states, true)) {
                throw new ImportRefused('not_now');
            }

            $change($stands);

            return $stands->refresh();
        }));
    }

    private function mayWork(int $company): void
    {
        $why = $this->gate->whyNot($company);

        if ($why !== null) {
            throw new ImportRefused('center_'.$why);
        }
    }

    /**
     * What a person said of a file, and only that.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function said(array $told): array
    {
        return array_filter([
            'kind' => Kinds::find(is_string($told['kind'] ?? null) ? $told['kind'] : null)?->key, 'headings_at' => is_int($told['headings_at'] ?? null) ? $told['headings_at'] : null, 'sheet' => is_int($told['sheet'] ?? null) ? $told['sheet'] : null,
            'account' => is_string($told['account'] ?? null) ? $told['account'] : null,
            'given' => is_array($told['given'] ?? null) ? array_map(static fn (string $one): string => mb_substr(trim($one), 0, 200), array_filter($told['given'], is_string(...))) : null,
        ], static fn (mixed $one): bool => $one !== null);
    }
}
