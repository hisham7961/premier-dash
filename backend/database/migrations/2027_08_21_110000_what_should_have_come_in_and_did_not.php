<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What an order, a subscription or an agreement lets expect and nothing shows, where no case of `fabric_cases` says it already. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_leaks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 24);
            // The record it is about, as `fabric_ties` names one: `source:4`, `odoo:1`, or the word of an agreement.
            $table->string('about_kind', 12);
            $table->string('about_origin', 28);
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->string('about_key', 200);
            // Which period of it, by its first day, where it comes again.
            $table->string('period', 10)->default('');
            $table->char('currency', 3);
            $table->decimal('expected', 20, 6);
            // Empty where nothing was seen, which is not that nought was seen.
            $table->decimal('observed', 20, 6)->nullable();
            // What is missing by it, whichever of the two is the larger.
            $table->decimal('exposure', 20, 6);
            $table->string('reason', 20);
            $table->jsonb('evidence')->default('{}');
            $table->date('on_day');
            $table->date('due_on')->nullable();
            $table->string('state', 10);
            // When nothing was left that makes it right, and how much was missing then.
            $table->timestampTz('suspected_at', 6)->nullable();
            $table->decimal('suspected', 20, 6)->nullable();
            // What of that came in since. Nobody has said yet that it came because of anything.
            $table->decimal('recovered', 20, 6)->nullable();
            $table->timestampTz('recovered_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampTz('opened_at', 6)->useCurrent();
            $table->timestampTz('moved_at', 6)->useCurrent();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('why', 500)->nullable();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'kind', 'about_origin', 'about_kind', 'about_key', 'period', 'currency'], 'enterprise_leaks_one_for_one_thing');
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_leaks_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state', 'kind', 'on_day']);
            $table->index(['legal_entity_id', 'moved_at']);
            $table->index('approval_id');
            $table->index('accepted_by');
        });

        DB::statement("ALTER TABLE enterprise_leaks
            ADD CONSTRAINT enterprise_leaks_kind_known CHECK (kind IN ('order_unpaid', 'bill_unpaid', 'subscription_unbilled', 'billed_too_little', 'service_uninvoiced', 'reduction_over', 'commission_over', 'credit_missing')),
            ADD CONSTRAINT enterprise_leaks_reason_known CHECK (reason IN ('suspected', 'trial', 'grace', 'credit', 'written_off', 'tax', 'timing', 'too_little_evidence')),
            ADD CONSTRAINT enterprise_leaks_state_known CHECK (state IN ('open', 'explained', 'settled', 'accepted')),
            ADD CONSTRAINT enterprise_leaks_state_follows CHECK ((state = 'open') = (state IN ('open', 'explained') AND reason = 'suspected') AND (state IN ('settled', 'accepted')) = (closed_at IS NOT NULL)),
            ADD CONSTRAINT enterprise_leaks_amounts_fit CHECK (currency ~ '^[A-Z]{3}$' AND expected >= 0 AND exposure >= 0 AND (recovered IS NULL OR recovered >= 0 AND recovered <= suspected) AND (suspected_at IS NULL) = (suspected IS NULL) AND (state <> 'open' OR suspected IS NOT NULL)),
            ADD CONSTRAINT enterprise_leaks_let_go_by_somebody CHECK ((state = 'accepted') = (accepted_by IS NOT NULL) AND (state <> 'accepted' OR why IS NOT NULL)),
            ADD CONSTRAINT enterprise_leaks_origin_told CHECK (connect_source_id IS NULL OR about_origin = 'source:' || connect_source_id),
            ADD CONSTRAINT enterprise_leaks_shaped CHECK (jsonb_typeof(evidence) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_leaks');
    }
};
