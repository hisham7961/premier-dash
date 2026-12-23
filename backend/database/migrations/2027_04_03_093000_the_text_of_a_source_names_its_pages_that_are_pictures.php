<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which pages of a published text are pictures, so that nobody takes the words that were kept for all of it.
 *
 * A law is never read from a picture. A gazette with one scanned page in it still gives the words of the
 * others, and without this nothing would say that a page is missing among them. Null where every page had
 * words, where nobody could tell, and in every copy from before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_source_texts', function (Blueprint $table): void {
            $table->jsonb('picture_pages')->nullable();
        });

        DB::statement("
            ALTER TABLE legal_source_texts ADD CONSTRAINT legal_source_texts_picture_pages_are_named
            CHECK (picture_pages IS NULL OR (jsonb_typeof(picture_pages) = 'array' AND picture_pages <> '[]'::jsonb))
        ");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_source_texts DROP CONSTRAINT IF EXISTS legal_source_texts_picture_pages_are_named');

        Schema::table('legal_source_texts', function (Blueprint $table): void {
            $table->dropColumn('picture_pages');
        });
    }
};
