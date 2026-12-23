<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Support\KeptFile;
use App\Models\AiAttachment;
use App\Models\ReportExport;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Files that were stored before everything stored was sealed, and their sealing.
 *
 * Each is read as it is until then, so nobody waits for this. It can be stopped at any moment and
 * started again: every file is finished by itself, and what lies on the disk is a whole one at every
 * moment of it. Like the change of a key it reads the files of every company, because sealing them
 * belongs to none, and nothing leaves here but how many there were.
 */
final class UnsealedFiles
{
    public const SEALED = 'sealed';

    /** The database names it and it is not on the disk. */
    public const MISSING = 'missing';

    /** Not the file that was recorded. Left as it is, for whoever looks into it. */
    public const CHANGED = 'changed';

    /** Read, and could not be written again. Left as it is. */
    public const UNWRITTEN = 'unwritten';

    /** Where files that arrived are kept. */
    private const ARRIVED_IN = ['ai-attachments', 'closing-documents', 'legal-documents', 'legal-sources'];

    /** Where files the platform made are kept. */
    private const MADE_IN = 'exports';

    /** How many are on the disk and not sealed, without opening one. */
    public function left(): int
    {
        // Asked before an upgrade as well, when the column is still to come.
        if (! Schema::hasColumn('report_exports', 'encryption')) {
            return 0;
        }

        $on = static fn (Builder $rows, string $column, string $disk): int => $rows->select(['id', $column])->lazyById(500)
            ->filter(static fn (object $row): bool => Storage::disk($disk)->exists((string) $row->{$column}))->count();

        return $on($this->arrived(), 'path', (new AiAttachment)->disk()) + $on($this->made(), 'file_path', ReportExport::disk());
    }

    /** @return array<string, int> what became of each */
    public function seal(): array
    {
        $became = [self::SEALED => 0, self::MISSING => 0, self::CHANGED => 0, self::UNWRITTEN => 0];

        foreach ([[$this->arrived(), $this->sealOriginal(...)], [$this->made(), $this->sealExport(...)]] as [$rows, $one]) {
            foreach ($rows->select('id')->lazyById(100) as $row) {
                // Held for as long as this takes, so that one whose time to go comes meanwhile is not put back.
                $outcome = DB::transaction(static fn (): ?string => $one((int) $row->id));

                if ($outcome !== null) {
                    $became[$outcome]++;
                }
            }
        }

        return $became;
    }

    /**
     * Files in the platform's own folders that are not sealed and that no record names.
     *
     * A worker that was stopped left them there, or a database from before them was put back. Nobody
     * can open one through the platform, and nobody can say what is in it, so it is sealed where it lies.
     *
     * @return int how many there were, and with `$write` how many of them are sealed now
     */
    public function inNoRecord(bool $write): int
    {
        $disk = Storage::disk((new AiAttachment)->disk());
        $found = 0;

        foreach ($this->arrivedInNoRecord() as $path) {
            $stored = (string) $disk->get($path);

            if (AiAttachment::unsealed($stored) === null) {
                $found += ! $write || $this->replace($disk, $path, AiAttachment::seal($stored)) ? 1 : 0;
            }
        }

        foreach ($this->madeInNoRecord() as $path) {
            $file = KeptFile::on(ReportExport::disk(), $path);

            if ($file?->isSealed() === false) {
                $found += ! $write || $file->sealAgain() ? 1 : 0;
            }
        }

        return $found;
    }

    /** @return list<string> files where those that arrived are kept, which no row names */
    public function arrivedInNoRecord(): array
    {
        $disk = Storage::disk((new AiAttachment)->disk());

        return array_merge(...array_map(fn (string $folder): array => $this->unnamed($disk, $folder, 'ai_attachments', 'path'), self::ARRIVED_IN));
    }

    /** @return list<string> files where those the platform made are kept, which no row names */
    public function madeInNoRecord(): array
    {
        return $this->unnamed(Storage::disk(ReportExport::disk()), self::MADE_IN, 'report_exports', 'file_path');
    }

    private function sealOriginal(int $id): ?string
    {
        $row = $this->arrived()->where('id', $id)->lockForUpdate()->first(['path', 'sha256']);

        if ($row === null) {
            return null;
        }

        $disk = Storage::disk((new AiAttachment)->disk());
        $stored = $disk->get($row->path);

        if ($stored === null) {
            return self::MISSING;
        }

        $isIt = static fn (?string $bytes): bool => $bytes !== null && hash_equals((string) $row->sha256, hash('sha256', $bytes));

        // Sealed already where an earlier run was cut off between the file and its row.
        if (! $isIt($stored) && ! $isIt(AiAttachment::unsealed($stored))) {
            return self::CHANGED;
        }

        if ($isIt($stored) && ! $this->replace($disk, $row->path, AiAttachment::seal($stored))) {
            return self::UNWRITTEN;
        }

        DB::table('ai_attachments')->where('id', $id)->update(['encryption' => AiAttachment::SEALED_WITH_APP_KEY]);

        return self::SEALED;
    }

    private function sealExport(int $id): ?string
    {
        $row = $this->made()->where('id', $id)->lockForUpdate()->first(['file_path', 'content_sha256']);

        if ($row === null) {
            return null;
        }

        $file = KeptFile::on(ReportExport::disk(), $row->file_path);
        $digest = $file?->digest();

        if ($file === null) {
            return self::MISSING;
        }

        // One from before digests were taken has none to be compared with.
        if ($digest === null || ($row->content_sha256 !== null && ! hash_equals($row->content_sha256, $digest))) {
            return self::CHANGED;
        }

        if (! $file->isSealed() && ! $file->sealAgain()) {
            return self::UNWRITTEN;
        }

        DB::table('report_exports')->where('id', $id)->update(['encryption' => ReportExport::SEALED_WITH_APP_KEY]);

        return self::SEALED;
    }

    /** Beside it, read back, and then under its name, so that a whole file lies there at every moment. */
    public function replace(Filesystem $disk, string $path, string $sealed): bool
    {
        $beside = $path.'.new';

        if ($disk->put($beside, $sealed, 'private') && $disk->get($beside) === $sealed && $disk->move($beside, $path)) {
            return true;
        }

        $disk->delete($beside);

        return false;
    }

    /** @return list<string> */
    private function unnamed(Filesystem $disk, string $folder, string $table, string $column): array
    {
        $unnamed = [];

        foreach (array_chunk($disk->allFiles($folder), 500) as $paths) {
            $unnamed = [...$unnamed, ...array_diff($paths, DB::table($table)->whereIn($column, $paths)->pluck($column)->all())];
        }

        return $unnamed;
    }

    private function arrived(): Builder
    {
        return DB::table('ai_attachments')->whereNotNull('path')->whereNull('encryption');
    }

    private function made(): Builder
    {
        return DB::table('report_exports')->whereNotNull('file_path')->whereNull('encryption');
    }
}
