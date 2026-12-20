<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where conversations live: Premier's own database, never the gateway's and never a provider's.
 *
 * The column that matters most on both tables is `company_ids`. A conversation is held under a
 * company scope, and the scope is written down on every message rather than inferred later,
 * because the rule it serves is about the past: *"if company access is revoked, prevent the
 * user from recovering restricted data through old conversations, summaries, attachments,
 * embeddings, cached responses, or reports."*
 *
 * Without the scope on the row there is no way to answer, a year later, whether a stored answer
 * is still one this reader may see. With it, every read is a fresh authorisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->id();
            // A conversation belongs to one person. There is no sharing: a shared conversation
            // would carry one reader's company access to another, which is the whole problem.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Null until the first question names it: a conversation with no turn in it
            // has no title, and inventing one would be a label for nothing.
            $table->string('title', 200)->nullable();
            $table->string('locale', 5)->default('en');
            // The scope the conversation was held under, as a sorted list of company ids.
            $table->json('company_ids');
            $table->string('profile_key', 64)->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_archived', 'last_message_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->text('content')->nullable();
            // The answer as a closed vocabulary of blocks. Never HTML, never a chart the model
            // drew: *"do not permit arbitrary executable HTML, JavaScript, or untrusted
            // model-generated chart code."*
            $table->json('blocks')->nullable();
            $table->string('state', 24)->default('answered');
            $table->string('failure', 48)->nullable();
            // Repeated from the conversation, deliberately. The scope can differ between
            // messages if the reader changed companies mid-conversation, and a read has to
            // judge each message on the scope it was actually answered under.
            $table->json('company_ids');
            $table->foreignId('ai_model_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->decimal('cost', 12, 6)->nullable();
            $table->boolean('cost_known')->default(false);
            $table->string('call_id', 128)->nullable();
            $table->unsignedSmallInteger('tool_calls')->default(0);
            // What the answer was built from: which tools ran, with which arguments, and what
            // the application itself measured. Evidence, not the model's account of it.
            $table->json('evidence')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['ai_conversation_id', 'id']);
        });

        Schema::create('ai_message_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_message_id')->constrained()->cascadeOnDelete();
            // Built by the application from the records a tool actually returned. A model
            // cannot add one: *"source links must be created and validated by the application.
            // Do not let the model invent arbitrary source URLs or record IDs."*
            $table->string('kind', 32);
            // Text, not a number: a cited record is an Odoo id for a customer or an order,
            // and a registry key — a metric id, a dataset name — for everything else. A
            // numeric column would silently drop the second kind.
            $table->string('record_id', 64)->nullable();
            $table->string('label', 255);
            $table->string('href', 255)->nullable();
            $table->unsignedBigInteger('company_id')->nullable();

            $table->index(['ai_message_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_message_sources');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
