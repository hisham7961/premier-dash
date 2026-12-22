<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The columns a place and a filing are found by, indexed the way every other one the search box reads
 * is. `ILIKE '%term%'` cannot use an ordinary index.
 */
return new class extends Migration
{
    private const SEARCHED = [
        'jurisdictions' => ['name', 'name_ar'],
        'legal_filings' => ['form_code'],
        'legal_form_definitions' => ['title', 'title_ar'],
        'legal_filing_submissions' => ['submission_reference'],
    ];

    public function up(): void
    {
        DB::statement('create extension if not exists pg_trgm');

        foreach (self::SEARCHED as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("create index if not exists {$table}_{$column}_trgm on {$table} using gin ({$column} gin_trgm_ops)");
            }
        }
    }

    public function down(): void
    {
        foreach (self::SEARCHED as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("drop index if exists {$table}_{$column}_trgm");
            }
        }
    }
};
