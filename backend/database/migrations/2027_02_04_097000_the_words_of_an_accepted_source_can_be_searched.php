<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An index over the words of the sources that were accepted.
 *
 * Trigrams rather than word search: Arabic joins its article and its prepositions to the word, so
 * looking for whole words would miss most of the places a word is used.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS legal_source_versions_words ON legal_source_versions
            USING gin ((coalesce(original_text, '') || ' ' || coalesce(translation, '') || ' ' || coalesce(article_section, '')) gin_trgm_ops)
            WHERE status = 'accepted'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS legal_source_versions_words');
    }
};
