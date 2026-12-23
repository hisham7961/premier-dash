<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An authority's system is asked what became of a filing that was sent to it from here, by a person or
 * by this platform itself, and what it answers is kept as it came.
 *
 * When it was last asked, who asked and what came of it stand on the submission. A time of asking with
 * nobody beside it means that the platform asked by itself. When it asks again is there for as long as
 * no decision is on record. One that was sent before this is asked about at the next turn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_filing_submissions', static function (Blueprint $table): void {
            $table->timestampTz('asked_at')->nullable();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            // decided | undecided | no_answer | not_understood
            $table->string('asked_came_to', 16)->nullable();
            $table->timestampTz('ask_again_at')->nullable();
            // Every answer the authority's system gave when it was asked, the last one at the end.
            $table->jsonb('heard')->default('[]');
        });

        DB::statement(<<<'SQL'
            alter table legal_filing_submissions
                add constraint legal_filing_submissions_asked_came_to_known
                    check (asked_came_to is null or asked_came_to in ('decided', 'undecided', 'no_answer', 'not_understood')),
                add constraint legal_filing_submissions_asking_says_what_came_of_it
                    check ((asked_at is null) = (asked_came_to is null) and (asked_by is null or asked_at is not null)),
                add constraint legal_filing_submissions_asked_about_what_was_sent
                    check ((asked_at is null and ask_again_at is null) or (channel = 'connector' and submission_reference is not null)),
                add constraint legal_filing_submissions_not_asked_about_once_decided
                    check (ask_again_at is null or outcome is null),
                add constraint legal_filing_submissions_heard_is_a_list
                    check (jsonb_typeof(heard) = 'array')
        SQL);

        DB::statement('create index legal_filing_submissions_asked_about_next on legal_filing_submissions (ask_again_at) where ask_again_at is not null');

        DB::statement("update legal_filing_submissions set ask_again_at = now()
            where channel = 'connector' and submission_reference is not null and outcome is null");
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            alter table legal_filing_submissions
                drop constraint if exists legal_filing_submissions_asked_came_to_known,
                drop constraint if exists legal_filing_submissions_asking_says_what_came_of_it,
                drop constraint if exists legal_filing_submissions_asked_about_what_was_sent,
                drop constraint if exists legal_filing_submissions_not_asked_about_once_decided,
                drop constraint if exists legal_filing_submissions_heard_is_a_list
        SQL);
        DB::statement('drop index if exists legal_filing_submissions_asked_about_next');

        Schema::table('legal_filing_submissions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('asked_by');
            $table->dropColumn(['asked_at', 'asked_came_to', 'ask_again_at', 'heard']);
        });
    }
};
