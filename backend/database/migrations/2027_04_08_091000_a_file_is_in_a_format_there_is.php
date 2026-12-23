<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A file is kept under the name of a format this platform writes.
 *
 * What a person may ask for is checked where they ask. The row is what the file is downloaded by, and it
 * took any word of eight letters, whoever wrote it.
 */
return new class extends Migration
{
    /** What a table can be saved as. A report that is sent on a day is one of these. */
    private const TABLES = ['csv', 'xlsx', 'pdf'];

    /** A program reads these, a taxonomy names every figure in the next two, and the last is as wide as an authority wants it. */
    private const FOR_A_FILING = [...self::TABLES, 'xml', 'json', 'xbrl', 'ixbrl', 'txt'];

    private const KNOWN = [
        'report_schedules' => self::TABLES,
        'legal_filing_artifacts' => self::FOR_A_FILING,
        // Several files in one are only ever made as an export.
        'report_exports' => [...self::FOR_A_FILING, 'zip'],
    ];

    public function up(): void
    {
        foreach (self::KNOWN as $table => $formats) {
            $known = implode("', '", $formats);
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_format_known CHECK (format IN ('{$known}'))");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::KNOWN) as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_format_known");
        }
    }
};
