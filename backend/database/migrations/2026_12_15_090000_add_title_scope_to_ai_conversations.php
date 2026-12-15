<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The companies a conversation's title is about.
 *
 * A title is the first eighty characters of the reader's own question, so "Why did Al-Faisal's
 * margin drop in November?" names a customer of a company. Every turn in a conversation is
 * re-authorised on each read and replaced with a notice when the reader has lost one of its
 * companies — but the title beside those withheld turns was returned raw, in the list and in
 * the conversation itself, which told the reader the subject of the very turns the same
 * response refused to show them.
 *
 * The conversation's own `company_ids` is not the right gate: it is the scope at `start()`,
 * and a reader who gains a company and then titles a conversation with a question about it
 * would have that title judged against a scope the question was never asked under. So the
 * scope is stamped where the title is written, which is the only place that knows.
 *
 * Existing rows are backfilled from `company_ids`. For a conversation titled by its first
 * question — every one made by asking, which is all of them until someone renames one — those
 * are the same list, because `start()` and the first `ask()` run in one request under one
 * scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            // Nullable, and read through `AiConversation::titleCompanyIds()`, which falls back
            // to the conversation's scope. A row with no title has nothing to gate.
            $table->json('title_company_ids')->nullable()->after('title');
        });

        DB::table('ai_conversations')
            ->whereNotNull('title')
            ->update(['title_company_ids' => DB::raw('company_ids')]);
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropColumn('title_company_ids');
        });
    }
};
