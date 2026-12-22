<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whoever writes down that a filing was handed in, and has neither the authority's number for it
 * nor its receipt, says so in as many words.
 *
 * It is what they said that day. A number or a receipt that comes later stands beside it. A row
 * from before the question was asked is left alone, because nobody said anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_filing_submissions', static function (Blueprint $table): void {
            $table->boolean('said_nothing_to_show')->default(false);
        });

        DB::statement("alter table legal_filing_submissions
            add constraint legal_filing_submissions_only_a_person_says_so check (not said_nothing_to_show or channel = 'manual')");
    }

    public function down(): void
    {
        DB::statement('alter table legal_filing_submissions drop constraint if exists legal_filing_submissions_only_a_person_says_so');
        Schema::table('legal_filing_submissions', static function (Blueprint $table): void {
            $table->dropColumn('said_nothing_to_show');
        });
    }
};
