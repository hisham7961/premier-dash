<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The columns the rest of the records of the legal centre are found by, indexed the way every other one
 * the search box reads is. `ILIKE '%term%'` cannot use an ordinary index.
 */
return new class extends Migration
{
    private const SEARCHED = [
        'legal_obligations' => ['manual_title', 'manual_title_ar'],
        'country_packs' => ['title', 'title_ar', 'code'],
        'legal_sources' => ['name', 'name_ar', 'document_identifier'],
        'tax_treaties' => ['title', 'title_ar', 'code'],
        'legal_form_definitions' => ['code'],
        'legal_taxonomies' => ['title', 'title_ar', 'code'],
        'legal_guardrail_policy_versions' => ['title', 'title_ar'],
        'compliance_requirements' => ['title', 'title_ar'],
        'legal_entity_registrations' => ['number'],
        'product_recalls' => ['reference', 'title'],
        'product_adverse_events' => ['reference', 'batch'],
        'related_parties' => ['name'],
        'intercompany_arrangements' => ['title'],
        'expansion_studies' => ['title', 'title_ar'],
        'what_if_scenarios' => ['name', 'description'],
        'tasks' => ['title'],
        'legal_closing_periods' => ['label'],
        'user_legal_entity_access' => ['purpose'],
        'legal_data_rooms' => ['name', 'recipient', 'purpose'],
        'books_audit_findings' => ['reference'],
        'books_audit_methods' => ['title', 'title_ar'],
        'consolidation_groups' => ['name', 'name_ar'],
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
