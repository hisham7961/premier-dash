<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How sure text recognition was of each page of a paper, kept beside the words it read.
 *
 * Words recognised from a picture are a guess, and how good a guess differs from page to page. A reading
 * from before this has none of it, which is not the same as having been sure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_document_extractions', function (Blueprint $table): void {
            $table->jsonb('recognition')->nullable();
        });

        DB::statement("
            ALTER TABLE legal_document_extractions ADD CONSTRAINT legal_document_extractions_recognition_names_pages
            CHECK (recognition IS NULL OR (
                jsonb_typeof(recognition -> 'pages') = 'array' AND jsonb_typeof(recognition -> 'not_looked_at') = 'array'
                AND (recognition -> 'pages' = '[]'::jsonb OR recogniser IS NOT NULL)
            ))
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_document_extractions DROP CONSTRAINT IF EXISTS legal_document_extractions_recognition_names_pages');

        Schema::table('legal_document_extractions', function (Blueprint $table): void {
            $table->dropColumn('recognition');
        });
    }
};
