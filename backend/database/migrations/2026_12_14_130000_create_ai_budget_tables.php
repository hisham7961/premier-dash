<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the AI is allowed to spend, and what it has actually spent.
 *
 * A language model is the first thing in this application that costs money per use. Everything
 * else is a query against a database the owner already pays for; this is a meter. So the
 * budget is not a report written afterwards — it is a gate in front of the call, and the shape
 * of these two tables is what lets it be one.
 *
 * `ai_budgets` is a ceiling over a window: the whole installation's, or one person's. Nothing
 * is enforced until the owner sets one, and nothing is pre-set on their behalf.
 *
 * `ai_spend` is one row per call, and it has a **lifecycle** rather than a single cost. A row
 * is written as `reserved` *before* the request goes out, carrying an estimate; it becomes
 * `settled` with the real cost afterwards, or `released` if the call never happened. Writing
 * it afterwards would let two concurrent requests each read a budget with room in it and both
 * spend it — the brief asks for *atomic reservations* precisely because the obvious design has
 * that race in it.
 *
 * Three columns carry the rule that matters most. `cost_known` records whether the gateway
 * actually told us what the call cost. `estimated_cost` is what was held. `actual_cost` is
 * what came back — and when nothing came back, the row **settles at the estimate and keeps
 * `cost_known` false**, because *"do not treat missing cost metadata as a known zero-cost
 * request."* A call nobody priced is not a free call, and a budget that assumed it was would
 * drift further from the truth with every one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_budgets', function (Blueprint $table) {
            $table->id();

            // global | user. A global budget caps everything; a user budget caps one person
            // inside it. Both apply, and the tighter one decides.
            $table->string('scope', 16);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();

            // daily | monthly
            $table->string('period', 16)->default('monthly');

            // In USD, which is what the gateway reports costs in. Six decimals because a single
            // cheap call can cost a fraction of a cent and a thousand of them should still add
            // up to the right number.
            $table->decimal('limit_usd', 12, 6);

            // Warn the owner at this fraction of the limit — 0.80 for four fifths. Null for no
            // warning.
            $table->decimal('warn_at_fraction', 4, 3)->nullable();

            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            // One budget per scope and window. A second global monthly budget would be two
            // answers to the same question.
            $table->unique(['scope', 'user_id', 'period']);
        });

        Schema::create('ai_spend', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // reserved | settled | released
            $table->string('state', 16)->default('reserved');

            // What was held before the call went out.
            $table->decimal('estimated_cost', 12, 6);

            // What it actually cost. Null until settled, and null forever on a call the gateway
            // never priced — which is why `cost_known` exists beside it rather than null being
            // read as zero.
            $table->decimal('actual_cost', 12, 6)->nullable();
            $table->boolean('cost_known')->default(false);

            // What the gateway reported. Null is unknown, as everywhere else here.
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();

            // The gateway's own id for the call, so a figure here can be traced to its logs.
            $table->string('call_id', 120)->nullable();

            // What the request was for: chat | report | insight | classify | summarise |
            // probe | voice.
            $table->string('purpose', 32)->nullable();

            $table->timestamp('reserved_at');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            // The query the gate runs on every reservation: everything in this window that is
            // still held or already spent.
            $table->index(['state', 'reserved_at']);
            $table->index(['user_id', 'state', 'reserved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_spend');
        Schema::dropIfExists('ai_budgets');
    }
};
