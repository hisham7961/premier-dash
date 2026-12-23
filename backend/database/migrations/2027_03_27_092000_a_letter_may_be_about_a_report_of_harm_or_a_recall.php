<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A letter to an authority can be about a report of harm or about a recall.
 *
 * It names the case, so that its words are held against what the report keeps about a person, and it
 * belongs to the company of the case, so that nobody reads it who may not open that.
 */
return new class extends Migration
{
    private const CASES = ['product_adverse_event_id' => 'product_adverse_events', 'product_recall_id' => 'product_recalls'];

    public function up(): void
    {
        Schema::table('product_recalls', function (Blueprint $table): void {
            $table->unique(['id', 'legal_entity_id'], 'product_recalls_id_entity_unique');
        });

        Schema::table('legal_correspondence', function (Blueprint $table): void {
            foreach (array_keys(self::CASES) as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
        });

        foreach (self::CASES as $column => $table) {
            DB::statement(sprintf(
                'ALTER TABLE legal_correspondence ADD CONSTRAINT legal_correspondence_%1$s_foreign FOREIGN KEY (%1$s, legal_entity_id)
                 REFERENCES %2$s (id, legal_entity_id) ON DELETE RESTRICT',
                $column,
                $table,
            ));
            DB::statement(sprintf('CREATE INDEX legal_correspondence_%1$s_index ON legal_correspondence (%1$s) WHERE %1$s IS NOT NULL', $column));
        }

        DB::statement('ALTER TABLE legal_correspondence ADD CONSTRAINT legal_correspondence_about_one_case
            CHECK (num_nonnulls(product_adverse_event_id, product_recall_id) <= 1)');
        DB::statement('ALTER TABLE legal_correspondence ADD CONSTRAINT legal_correspondence_about_a_case_names_its_company
            CHECK (num_nonnulls(product_adverse_event_id, product_recall_id) = 0 OR company_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::table('legal_correspondence', function (Blueprint $table): void {
            $table->dropColumn(array_keys(self::CASES));
        });

        Schema::table('product_recalls', function (Blueprint $table): void {
            $table->dropUnique('product_recalls_id_entity_unique');
        });
    }
};
