<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an office learned and has no other home, each with who said it, where it comes from, until when it holds and
 * who agreed to it. What a source of the platform says is read there and is not kept here a second time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_knowledge', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // Whose it is: the company's, a department's or one employee's in this office.
            $table->string('layer', 8);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            // `office`: whoever may enter. `department`: who belongs to it or answers for it. `close`: who answers for it.
            $table->string('visibility', 12);
            $table->string('kind', 12);
            // The words are gone once something was forgotten, and only then.
            $table->string('about', 300)->nullable();
            $table->text('text')->nullable();
            $table->string('language', 2);
            // Other names of what it is about, so that it is found in the other language as well.
            $table->jsonb('known_as')->default('[]');
            $table->string('source_kind', 24)->nullable();
            $table->string('source_id', 160)->nullable();
            $table->string('source_title', 300)->nullable();
            $table->string('source_version', 80)->nullable();
            // Over what the source said then, to notice that it says something else now.
            $table->char('source_mark', 64)->nullable();
            $table->date('source_on')->nullable();
            $table->string('authority', 8);
            $table->string('confidence', 6)->nullable();
            $table->string('applies_to', 300)->nullable();
            $table->date('observed_on');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('state', 8)->default('proposed');
            $table->jsonb('needs')->default('[]');
            // Attempts to give orders that were found in the words. They are data, and no rule approves them.
            $table->jsonb('flags')->default('[]');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('decision_id')->nullable()->constrained('strategy_decisions')->nullOnDelete();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->unsignedBigInteger('replaced_by_id')->nullable();
            $table->foreignId('said_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('said_by_deployment_id')->nullable();
            $table->foreignId('on_behalf_of')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('decided_by_rule')->default(false);
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->text('ended_why')->nullable();
            $table->foreignId('forgotten_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('forgotten_at')->nullable();
            $table->string('forgotten_why', 24)->nullable();
            $table->foreignId('held_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('held_at')->nullable();
            $table->text('held_why')->nullable();
            $table->text('folded')->nullable();
            $table->char('digest', 64)->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state', 'layer']);
            $table->index(['source_kind', 'source_id']);
            foreach (['department_id', 'deployment_id', 'order_id', 'decision_id', 'replaces_id', 'replaced_by_id', 'said_by_user_id', 'said_by_deployment_id', 'on_behalf_of', 'decided_by', 'ended_by', 'forgotten_by', 'held_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['said_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['replaces_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_knowledge')->restrictOnDelete();
            $table->foreign(['replaced_by_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_knowledge')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_knowledge
            ADD CONSTRAINT workforce_knowledge_layer_known CHECK (layer IN ('company', 'work', 'employee')),
            ADD CONSTRAINT workforce_knowledge_whose_it_is CHECK ((layer = 'work') = (department_id IS NOT NULL) AND (layer = 'employee') = (deployment_id IS NOT NULL)),
            ADD CONSTRAINT workforce_knowledge_visibility_known CHECK (visibility IN ('office', 'department', 'close')),
            ADD CONSTRAINT workforce_knowledge_a_department_sees_its_own CHECK (visibility <> 'department' OR layer = 'work'),
            ADD CONSTRAINT workforce_knowledge_kind_known CHECK (kind IN ('fact', 'instruction', 'observation', 'inference', 'draft', 'correction', 'lesson')),
            ADD CONSTRAINT workforce_knowledge_language_known CHECK (language IN ('en', 'ar')),
            ADD CONSTRAINT workforce_knowledge_authority_known CHECK (authority IN ('reviewed', 'person', 'employee')),
            ADD CONSTRAINT workforce_knowledge_confidence_known CHECK (confidence IN ('high', 'medium', 'low')),
            ADD CONSTRAINT workforce_knowledge_state_known CHECK (state IN ('proposed', 'approved', 'refused', 'expired', 'replaced')),
            ADD CONSTRAINT workforce_knowledge_somebody_said_it CHECK (num_nonnulls(said_by_user_id, said_by_deployment_id) = 1),
            ADD CONSTRAINT workforce_knowledge_an_employee_works_for_somebody CHECK (said_by_deployment_id IS NULL OR on_behalf_of IS NOT NULL),
            ADD CONSTRAINT workforce_knowledge_words_until_forgotten CHECK (CASE WHEN forgotten_at IS NULL
                THEN about IS NOT NULL AND btrim(about) <> '' AND text IS NOT NULL AND btrim(text) <> '' AND digest IS NOT NULL
                ELSE num_nonnulls(about, text, source_title, applies_to, folded, digest, decision_note, ended_why) = 0 AND known_as = '[]'::jsonb AND forgotten_why IS NOT NULL END),
            ADD CONSTRAINT workforce_knowledge_forgotten_is_over CHECK (forgotten_at IS NULL OR state NOT IN ('proposed', 'approved')),
            ADD CONSTRAINT workforce_knowledge_held_is_not_forgotten CHECK (held_at IS NULL OR forgotten_at IS NULL),
            ADD CONSTRAINT workforce_knowledge_held_says_why CHECK (held_at IS NULL OR (held_by IS NOT NULL AND btrim(held_why) <> '')),
            ADD CONSTRAINT workforce_knowledge_somebody_agreed CHECK (state <> 'approved' OR (decided_at IS NOT NULL AND (decided_by IS NOT NULL) <> decided_by_rule)),
            ADD CONSTRAINT workforce_knowledge_a_rule_agrees_to_little CHECK (NOT decided_by_rule OR (kind IN ('observation', 'draft') AND authority = 'employee' AND flags = '[]'::jsonb)),
            ADD CONSTRAINT workforce_knowledge_concluded_is_no_fact CHECK (authority <> 'employee' OR kind NOT IN ('fact', 'instruction')),
            ADD CONSTRAINT workforce_knowledge_replaced_by_something CHECK ((state = 'replaced') = (replaced_by_id IS NOT NULL)),
            ADD CONSTRAINT workforce_knowledge_not_by_itself CHECK (replaces_id <> id AND replaced_by_id <> id),
            ADD CONSTRAINT workforce_knowledge_days_in_order CHECK (valid_until >= valid_from),
            ADD CONSTRAINT workforce_knowledge_source_is_whole CHECK ((source_kind IS NULL) = (source_id IS NULL))");
        // The same words are kept once in one place, also when two say them at the same moment.
        DB::statement("CREATE UNIQUE INDEX workforce_knowledge_said_once ON workforce_knowledge (office_id, layer, coalesce(department_id, 0), coalesce(deployment_id, 0), digest) WHERE state IN ('proposed', 'approved')");
        DB::statement('CREATE INDEX workforce_knowledge_folded_trgm ON workforce_knowledge USING gin (folded gin_trgm_ops)');

        Schema::create('workforce_knowledge_terms', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('kind', 12);
            // Whether what an employee proposes of this kind is taken without a person.
            $table->boolean('by_rule')->default(false);
            $table->unsignedInteger('stays_days')->nullable();
            $table->unsignedInteger('forget_after_days')->nullable();
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['office_id', 'kind']);
            $table->index('set_by');
        });
        DB::statement("ALTER TABLE workforce_knowledge_terms
            ADD CONSTRAINT workforce_knowledge_terms_kind_known CHECK (kind IN ('fact', 'instruction', 'observation', 'inference', 'draft', 'correction', 'lesson')),
            ADD CONSTRAINT workforce_knowledge_terms_a_rule_agrees_to_little CHECK (NOT by_rule OR kind IN ('observation', 'draft')),
            ADD CONSTRAINT workforce_knowledge_terms_days CHECK (stays_days > 0 AND forget_after_days > 0)");

        Schema::create('workforce_knowledge_reads', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('purpose', 8);
            $table->string('about', 300)->nullable();
            // Which items, by their keys. Never their words.
            $table->jsonb('items')->default('[]');
            $table->unsignedInteger('told')->default(0);
            $table->timestampTz('read_at');
            $table->index(['office_id', 'read_at']);
            $table->index('user_id');
            $table->index('deployment_id');
            $table->index('order_id');
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_knowledge_reads ADD CONSTRAINT workforce_knowledge_reads_purpose_known CHECK (purpose IN ('recall', 'search', 'opened', 'preview'))");
        DB::statement('CREATE INDEX workforce_knowledge_reads_items ON workforce_knowledge_reads USING gin (items jsonb_path_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_knowledge_reads');
        Schema::dropIfExists('workforce_knowledge_terms');
        Schema::dropIfExists('workforce_knowledge');
    }
};
