<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which providers exist, which models they serve, and what each is allowed to see.
 *
 * Four tables, and the shape of all four follows from one rule in the brief: **nothing is
 * approved by default.** A provider that appears in a catalogue is not a provider the owner
 * has decided to trust with their business, and a model that appears in a provider's list is
 * not a model anyone has seen produce a word. So every column that grants something starts at
 * the most restrictive value it has, and only an explicit act moves it.
 *
 * `ai_providers` is who could serve a request. Its `max_classification` defaults to `none`:
 * approved for nothing at all. The owner raises it per provider, which is the only place in
 * the system where "this company's customer names may leave the building through here" is
 * written down.
 *
 * `ai_models` is what each provider serves. Three facts about a model are kept strictly apart,
 * because the brief forbids collapsing them: it is **listed** by the gateway; a **connection**
 * to it has been checked; and a real **generation** has come back from it. The first is a
 * catalogue entry and proves nothing. Only the third is evidence that the model works, it
 * costs money, and so it happens only when the owner authorises it — `generation_authorised_by`
 * records who.
 *
 * Capabilities and prices are **nullable, and null means unknown**. A context window nobody
 * has confirmed is not zero, and a price nobody has recorded is not free. The brief is
 * explicit: *do not treat missing cost metadata as a known zero-cost request*.
 *
 * `ai_routing_profiles` and `ai_routing_steps` are how a request picks a model: an ordered
 * preference, with the profile's own ceiling on what classification of data it may carry. A
 * fallback is a step like any other and is bound by the same ceiling — which is the point.
 * *Never send protected data to a fallback provider that is not approved for that
 * classification.*
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();

            // openai | anthropic | gemini | deepseek | ollama | openai_compatible | mock
            $table->string('key', 48)->unique();
            $table->string('name', 120);
            $table->string('name_ar', 120);

            // The provider family the gateway routes to. Kept separate from `key` so the owner
            // can have two OpenAI-compatible endpoints without them being the same provider.
            $table->string('kind', 48);

            // Runs on hardware the owner controls. This changes the privacy question entirely:
            // nothing leaves the building, so a local provider can be approved for data no
            // hosted provider should ever see.
            $table->boolean('is_local')->default(false);

            // The highest classification of data this provider may receive.
            // none | public | internal | confidential | restricted — and it starts at `none`,
            // which means approved for nothing. Raising it is the owner's explicit decision and
            // the audit trail records it.
            $table->string('max_classification', 16)->default('none');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();

            // Whether the owner has turned this provider on at all. Separate from approval: a
            // provider can be approved for internal figures and still be switched off.
            $table->boolean('is_enabled')->default(false);

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['is_enabled', 'max_classification']);
        });

        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_provider_id')->constrained('ai_providers')->cascadeOnDelete();

            // What the gateway calls it. This is the string sent as `model`, so it has to match
            // the gateway's own name exactly, and two providers may legitimately both serve a
            // model of the same name.
            $table->string('gateway_name', 160);
            $table->string('name', 160);
            $table->string('name_ar', 160);

            // Null is unknown, not zero. A model whose context window nobody has confirmed is
            // not a model with no context.
            $table->unsignedInteger('context_window')->nullable();
            $table->unsignedInteger('max_output_tokens')->nullable();

            // Null is unknown here too: "we have not established whether it can call tools" is
            // a different statement from "it cannot".
            $table->boolean('supports_tools')->nullable();
            $table->boolean('supports_vision')->nullable();
            $table->boolean('supports_json')->nullable();

            // Three facts, kept apart. `listed_at` is a catalogue entry and proves nothing.
            $table->timestamp('listed_at')->nullable();
            $table->boolean('probe_ok')->default(false);
            $table->timestamp('probe_at')->nullable();

            // A real generation. It costs money, so it happens only on the owner's authority,
            // and who authorised it is part of the record.
            $table->boolean('generation_ok')->default(false);
            $table->timestamp('generation_at')->nullable();
            $table->foreignId('generation_authorised_by')->nullable()->constrained('users')->nullOnDelete();

            // Price per million tokens, in USD as the gateway reports it. Null is unknown —
            // never zero. A budget that meets an unknown price says so rather than charging
            // nothing.
            $table->decimal('cost_input_per_million', 12, 4)->nullable();
            $table->decimal('cost_output_per_million', 12, 4)->nullable();

            $table->boolean('is_enabled')->default(false);
            $table->timestamps();

            $table->unique(['ai_provider_id', 'gateway_name']);
            $table->index(['is_enabled', 'generation_ok']);
        });

        Schema::create('ai_routing_profiles', function (Blueprint $table) {
            $table->id();

            // chat | report | insight | classify | summarise — what the profile is for. A
            // cheap model is right for classifying and wrong for a report.
            $table->string('key', 48)->unique();
            $table->string('name', 120);
            $table->string('name_ar', 120);
            $table->string('purpose', 32);
            $table->text('description')->nullable();

            // The profile's own ceiling, independent of its models'. A profile for public
            // summaries stays capped at `internal` even if every model under it is approved
            // for more, so widening a provider does not silently widen every profile.
            $table->string('max_classification', 16)->default('internal');

            // What a single request may use, in USD. Null is no per-request ceiling; the
            // monthly budget still applies.
            $table->decimal('per_request_ceiling', 12, 6)->nullable();

            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('ai_routing_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_routing_profile_id')->constrained('ai_routing_profiles')->cascadeOnDelete();
            $table->foreignId('ai_model_id')->constrained('ai_models')->cascadeOnDelete();

            // The order they are tried in. Position 1 is the primary; everything after it is a
            // fallback, and a fallback is bound by exactly the same classification ceiling.
            $table->unsignedSmallInteger('position');

            $table->timestamps();

            $table->unique(['ai_routing_profile_id', 'position']);
            $table->unique(['ai_routing_profile_id', 'ai_model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_routing_steps');
        Schema::dropIfExists('ai_routing_profiles');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
    }
};
