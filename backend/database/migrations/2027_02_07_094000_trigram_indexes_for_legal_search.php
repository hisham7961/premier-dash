<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The legal columns the search box reads, indexed the way every other one it reads is.
 *
 * `ILIKE '%term%'` cannot use an ordinary index. These registers are written a row at a time by
 * people, so what a trigram index costs a write is never noticed, and what it saves is.
 */
return new class extends Migration
{
    private const SEARCHED = [
        'legal_entities' => ['name', 'name_ar', 'short_name', 'registration_number'],
        'legal_rules' => ['title', 'title_ar'],
        'legal_documents' => ['title', 'title_ar', 'reference'],
        'legal_governance_acts' => ['title', 'title_ar', 'minute_reference'],
        'legal_correspondence' => ['subject', 'subject_ar', 'authority_reference'],
        'legal_cases' => ['title', 'title_ar', 'counterparty', 'reference'],
        'legal_risks' => ['title', 'title_ar'],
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
