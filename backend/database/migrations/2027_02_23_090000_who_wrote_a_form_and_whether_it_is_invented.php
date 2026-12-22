<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things nobody could tell of a described form or taxonomy.
 *
 * Who wrote in it, so that none of them takes it into use. And whether it is an authority's own or
 * invented for trying the software, so that nothing made with an invented one is taken for proof.
 *
 * The mark is part of what a version is, as it is for a pack: an invented version can stand beside
 * the authority's own of the same name, and the one never turns into the other.
 */
return new class extends Migration
{
    /** Table => what the audit log calls one, and the entries there that say somebody wrote in it. */
    private const TABLES = [
        'legal_form_definitions' => ['App\Models\LegalFormDefinition', ['legal.filing_reference_described', 'legal.filing_reference_changed']],
        'legal_taxonomies' => ['App\Models\LegalTaxonomy', [
            'legal.filing_reference_described', 'legal.filing_reference_changed', 'legal.taxonomy_file_added',
            'legal.taxonomy_file_removed', 'legal.taxonomy_figure_mapped', 'legal.taxonomy_figure_unmapped',
        ]],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => [$called, $written]) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->boolean('test_only')->default(false);
                // Everybody who wrote in it, by their number.
                $table->jsonb('writers')->default('[]');
                $table->dropUnique($name.'_one_row_per_version');
                $table->unique(['authority_id', 'code', 'version', 'test_only'], $name.'_one_row_per_version');
            });

            DB::statement("alter table {$name}
                add constraint {$name}_writers_is_a_list check (jsonb_typeof(writers) = 'array'),
                add constraint {$name}_an_invented_one_proves_nothing check (proven_on is null or not test_only)");

            DB::update(
                "update {$name} t set writers = coalesce((
                    select jsonb_agg(w.who order by w.who) from (
                        select t.created_by as who where t.created_by is not null
                        union
                        select a.user_id from audit_logs a
                        where a.user_id is not null and a.subject_type = ? and a.subject_id = t.id::text
                            and a.action in (".implode(', ', array_fill(0, count($written), '?')).')
                    ) w
                ), \'[]\'::jsonb)',
                [$called, ...$written],
            );
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $name) {
            DB::statement("alter table {$name}
                drop constraint if exists {$name}_an_invented_one_proves_nothing,
                drop constraint if exists {$name}_writers_is_a_list");

            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->dropUnique($name.'_one_row_per_version');
                $table->dropColumn(['writers', 'test_only']);
                $table->unique(['authority_id', 'code', 'version'], $name.'_one_row_per_version');
            });
        }
    }
};
