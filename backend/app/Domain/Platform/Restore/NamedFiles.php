<?php

declare(strict_types=1);

namespace App\Domain\Platform\Restore;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** The stored files the database names, and how many of them are not on the disk. Never which. */
final class NamedFiles
{
    /** @return array{named: int, missing: int} */
    public function counts(): array
    {
        $disk = Storage::disk('local');
        $counts = ['named' => 0, 'missing' => 0];

        foreach (['ai_attachments' => 'path', 'report_exports' => 'file_path'] as $table => $column) {
            foreach (DB::table($table)->whereNotNull($column)->orderBy('id')->select(['id', $column])->lazyById(500) as $row) {
                $counts['named']++;
                $counts['missing'] += (int) ! $disk->exists((string) $row->{$column});
            }
        }

        return $counts;
    }
}
