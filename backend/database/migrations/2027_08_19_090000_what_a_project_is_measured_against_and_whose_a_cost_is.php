<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_project_plans', static function (Blueprint $table): void {
            self::whose($table, 'enterprise_project_plans');
            $table->string('name', 160);
            // When the approved one began to be what the project is measured against, and when a later one took its place.
            $table->timestampTz('since', 6)->nullable();
            $table->timestampTz('until', 6)->nullable();
        });
        self::decided('enterprise_project_plans');
        DB::statement("CREATE UNIQUE INDEX enterprise_project_plans_one_waits ON enterprise_project_plans (fabric_entity_id) WHERE state = 'proposed'");
        DB::statement("CREATE UNIQUE INDEX enterprise_project_plans_one_holds ON enterprise_project_plans (fabric_entity_id) WHERE state = 'holds'");

        Schema::create('enterprise_project_plan_items', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('enterprise_project_plan_id');
            // The same item in a later version has the same code, and what was shown of it goes on to count.
            $table->string('code', 40);
            $table->string('title', 200);
            $table->unsignedSmallInteger('weight')->default(1);
            // From which step on it is done.
            $table->string('needs', 9);
            // What would show it, as `change:12`, `milestone:3`, `release:v2.0` or `feature:reports`.
            $table->jsonb('shown_by');
            $table->foreignId('seen_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('seen_at', 6)->nullable();
            $table->string('seen_how', 500)->nullable();

            $table->foreign(['enterprise_project_plan_id', 'legal_entity_id'], 'enterprise_project_plan_items_plan')->references(['id', 'legal_entity_id'])->on('enterprise_project_plans')->cascadeOnDelete();
            $table->unique(['enterprise_project_plan_id', 'code'], 'enterprise_project_plan_items_once');
            $table->index('legal_entity_id');
            $table->index('seen_by');
        });
        DB::statement("ALTER TABLE enterprise_project_plan_items
            ADD CONSTRAINT enterprise_project_plan_items_needs_known CHECK (needs IN ('committed', 'merged', 'tested', 'released', 'seen')),
            ADD CONSTRAINT enterprise_project_plan_items_weight CHECK (weight BETWEEN 1 AND 100),
            ADD CONSTRAINT enterprise_project_plan_items_shown CHECK (jsonb_typeof(shown_by) = 'array'),
            ADD CONSTRAINT enterprise_project_plan_items_seen_by_somebody CHECK ((seen_at IS NULL) = (seen_by IS NULL) AND (seen_at IS NULL) = (seen_how IS NULL))");

        Schema::create('enterprise_cost_rules', static function (Blueprint $table): void {
            self::whose($table, 'enterprise_cost_rules', true);
            // `label`: what is marked so belongs to a project. `driver`: how a cost that several share is divided.
            $table->string('kind', 6);
            // Which costs: those with a mark, of a service or of a category. None of the three is every shared cost.
            $table->string('tag', 120)->nullable();
            $table->string('value', 500)->nullable();
            $table->string('service', 500)->nullable();
            $table->string('category', 24)->nullable();
            $table->string('grows', 8)->nullable();
            $table->string('divided_by', 11)->nullable();
            $table->string('measure', 120)->nullable();
            $table->jsonb('shares')->nullable();
            $table->date('from_day');
            $table->date('until_day')->nullable();
        });
        self::decided('enterprise_cost_rules');
        DB::statement("ALTER TABLE enterprise_cost_rules
            ADD CONSTRAINT enterprise_cost_rules_says_what CHECK (CASE kind
                WHEN 'label' THEN fabric_entity_id IS NOT NULL AND divided_by IS NULL AND measure IS NULL AND shares IS NULL AND category IS NULL AND (tag IS NULL) = (value IS NULL) AND (tag IS NULL) <> (service IS NULL)
                WHEN 'driver' THEN fabric_entity_id IS NULL AND tag IS NULL AND value IS NULL AND grows IS NULL AND divided_by IS NOT NULL ELSE false END),
            ADD CONSTRAINT enterprise_cost_rules_grows_known CHECK (grows IN ('fixed', 'variable')),
            ADD CONSTRAINT enterprise_cost_rules_divided_known CHECK (divided_by IN ('subscribers', 'revenue', 'use', 'named')),
            ADD CONSTRAINT enterprise_cost_rules_divided_whole CHECK ((divided_by = 'use') = (measure IS NOT NULL) AND (divided_by = 'named') = (shares IS NOT NULL) OR divided_by IS NULL)");
        $about = "legal_entity_id, kind, coalesce(tag, ''), coalesce(value, ''), coalesce(service, ''), coalesce(category, '')";
        DB::statement("CREATE UNIQUE INDEX enterprise_cost_rules_one_waits ON enterprise_cost_rules ({$about}) WHERE state = 'proposed'");
        DB::statement("CREATE UNIQUE INDEX enterprise_cost_rules_one_holds ON enterprise_cost_rules ({$about}) WHERE state = 'holds'");
    }

    /** A company, one of its projects, and the way from a proposal of one person to the word of another. */
    private static function whose(Blueprint $table, string $name, bool $mayBeOfNoProject = false): void
    {
        $table->id();
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->unsignedBigInteger('fabric_entity_id')->nullable($mayBeOfNoProject);
        $table->string('thing', 8)->default('project');
        $table->unsignedInteger('version');
        $table->string('why', 500);
        $table->string('state', 9)->default('proposed');
        $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
        $table->timestampTz('proposed_at', 6)->useCurrent();
        $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
        $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('decided_at', 6)->nullable();
        $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('ended_at', 6)->nullable();

        $table->unique(['id', 'legal_entity_id'], $name.'_whose');
        $table->foreign(['fabric_entity_id', 'legal_entity_id', 'thing'], $name.'_project')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
        $table->index(['fabric_entity_id', 'legal_entity_id', 'thing']);

        foreach (['legal_entity_id', 'proposed_by', 'approval_id', 'decided_by', 'ended_by'] as $column) {
            $table->index($column);
        }
    }

    private static function decided(string $name): void
    {
        DB::statement("ALTER TABLE {$name}
            ADD CONSTRAINT {$name}_of_a_project CHECK (thing = 'project'),
            ADD CONSTRAINT {$name}_state_known CHECK (state IN ('proposed', 'holds', 'replaced', 'refused', 'withdrawn', 'ended')),
            ADD CONSTRAINT {$name}_said_by_somebody CHECK ((state IN ('holds', 'replaced', 'ended')) <= (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
            ADD CONSTRAINT {$name}_two_people CHECK (state NOT IN ('holds', 'replaced') OR decided_by <> proposed_by)");
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_cost_rules');
        Schema::dropIfExists('enterprise_project_plan_items');
        Schema::dropIfExists('enterprise_project_plans');
    }
};
