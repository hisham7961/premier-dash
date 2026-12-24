<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A conversation can have a last day, and one question begins one conversation.
 *
 * What led to a conversation says that it is gone, and since when, in place of a link that opens nothing. A
 * decision remembers the conversation it was offered in, so that this one is kept while the decision runs.
 * `waiting_for` stands on a conversation until its first answer: what is asked meanwhile about the same thing,
 * by the same person, belongs to it.
 */
return new class extends Migration
{
    private const LED_FROM = ['strategy_meetings', 'strategy_decisions', 'legal_executive_runs'];

    public function up(): void
    {
        Schema::table('ai_conversations', static function (Blueprint $table): void {
            $table->char('waiting_for', 64)->nullable();
            $table->unique(['user_id', 'waiting_for'], 'ai_conversations_one_waits_for_its_first_answer');
            $table->index('last_message_at');
        });

        Schema::table('strategy_decisions', static function (Blueprint $table): void {
            $table->foreignId('ai_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->index('ai_conversation_id');
        });

        foreach (self::LED_FROM as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->timestampTz('conversation_gone_at')->nullable();
            });
            DB::statement("alter table {$name} add constraint {$name}_conversation_is_there_or_gone check (conversation_gone_at is null or ai_conversation_id is null)");
        }
    }

    public function down(): void
    {
        foreach (self::LED_FROM as $name) {
            DB::statement("alter table {$name} drop constraint if exists {$name}_conversation_is_there_or_gone");
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('conversation_gone_at');
            });
        }

        Schema::table('strategy_decisions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ai_conversation_id');
        });

        Schema::table('ai_conversations', static function (Blueprint $table): void {
            $table->dropIndex(['last_message_at']);
            $table->dropUnique('ai_conversations_one_waits_for_its_first_answer');
            $table->dropColumn('waiting_for');
        });
    }
};
