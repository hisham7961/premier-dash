<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V4 §30: *"Maintain an execution history showing which AI role contributed which step."*
 *
 * The routing decision has existed since V3 — `TaskClassifier` returns a `TaskClass` carrying
 * the task, the profile that will answer and a sentence saying why — and `Answer` has carried it
 * on `$task` ever since. Nothing read it. It reached the response envelope for the turn it was
 * computed in and then went out of existence, which meant the owner could be told which
 * specialist answered only while they were still looking at the answer.
 *
 * That is the wrong half to keep. The question *why did the Tax specialist answer a question I
 * thought was about sales* is asked days later, about a turn nobody is looking at, and until now
 * it could not be answered at all: the prose does not say, the evidence rows do not say, and
 * re-running the classifier answers a different question — what it would decide **today**, after
 * the vocabulary has been changed, which is exactly the change the owner is trying to understand.
 *
 * Three columns rather than one, because the triple is what makes the history readable:
 *
 *   * `agent_key` — which of the profiles answered. This is the one §30 asks for by name.
 *   * `task` — which of its declared tasks it answered as. One profile serves several, and the
 *     legal officer serves ten; *the legal specialist answered* does not distinguish a standing
 *     reading from a contract review.
 *   * `routed_why` — the classifier's own sentence. `TaskClass` keeps a sentence rather than a
 *     code on purpose, and storing a code here would throw away the part a person can read.
 *
 * All three are nullable, and old turns keep null. There is no honest backfill: the classifier
 * of today is not the classifier that routed a turn last month, so writing today's verdict onto
 * last month's row would manufacture a provenance record that describes nothing that happened.
 * A reader must be able to tell *routed by the legal specialist* from *we did not record this*,
 * and that is what null is for.
 *
 * No `ai_message_steps` table, deliberately. A separate execution-history store would be a
 * second place where a turn's scope, classification and permissions are recorded, and the
 * interesting questions — which specialist answered under which company scope, holding which
 * classification — are then joins across two stores that can disagree. One row per turn, with
 * the routing written on it beside the scope it ran under, cannot disagree with itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            // The profile key, e.g. `legal`, `tax`, `cfo`. Not a foreign key: the registry is
            // declared in PHP, not in a table, and a key that is later retired should still read
            // back as the key that answered rather than resolve to nothing.
            $table->string('agent_key', 48)->nullable()->after('state');
            $table->string('task', 64)->nullable()->after('agent_key');
            $table->string('routed_why', 128)->nullable()->after('task');
        });

        // The question a history answers is "which specialist answered, and when" — asked over
        // the whole account, not within one conversation — so the index leads on the key.
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->index(['agent_key', 'created_at'], 'ai_messages_agent_key_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropIndex('ai_messages_agent_key_created_at_index');
            $table->dropColumn(['agent_key', 'task', 'routed_why']);
        });
    }
};
