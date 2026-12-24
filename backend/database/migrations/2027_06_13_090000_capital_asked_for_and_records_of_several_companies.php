<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company would use capital for is a row of that company. What was written about several of them, a
 * comparison, a joint work, a scenario, is a row that names its companies in a table of its own, and is there
 * only for whoever holds every one of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_capital_options', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->uuid('request_key')->nullable();
            $table->string('title', 200);
            $table->char('language', 2);
            $table->string('act', 16);
            $table->string('subject', 16);
            $table->char('country', 2)->nullable();
            $table->string('activity', 160)->nullable();
            $table->text('because');
            // The first day of the month it would begin in.
            $table->date('starts_on')->nullable();
            // What somebody states where there is no plan with months yet.
            $table->decimal('amount', 24, 6)->nullable();
            $table->decimal('amount_low', 24, 6)->nullable();
            $table->decimal('amount_high', 24, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('amount_basis', 16)->nullable();
            $table->string('amount_source', 500)->nullable();
            $table->jsonb('plan')->nullable();
            $table->string('state', 16)->default('draft');
            $table->text('state_because')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('asked_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'created_by', 'request_key'], 'strategy_capital_options_asked_once');
            $table->index(['legal_entity_id', 'state']);
            $table->index('created_by');
            $table->index('updated_by');
            $table->index('asked_by');
            $table->index('profile_version_id');
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_capital_options ADD CONSTRAINT strategy_capital_options_known CHECK (
            act IN ('start', 'grow', 'go_on', 'adjust', 'stop')
            AND subject IN ('company', 'market', 'product', 'brand', 'place', 'equipment', 'people', 'other')
            AND state IN ('draft', 'asked', 'withdrawn', 'went_ahead', 'turned_down') AND language IN ('ar', 'en') AND version > 0
            AND (state = 'draft' OR asked_at IS NOT NULL OR state = 'withdrawn')
            AND (state NOT IN ('withdrawn', 'went_ahead', 'turned_down') OR state_because IS NOT NULL)
            AND (amount IS NULL OR (amount >= 0 AND currency IS NOT NULL AND amount_basis IN ('verified', 'quoted', 'observed', 'assumed') AND amount_source IS NOT NULL))
            AND (amount_low IS NULL OR (amount IS NOT NULL AND amount_low >= 0 AND amount_low <= amount))
            AND (amount_high IS NULL OR (amount IS NOT NULL AND amount_high >= amount)))");

        Schema::create('strategy_capital_ties', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('option_id')->constrained('strategy_capital_options')->restrictOnDelete();
            $table->foreignId('other_option_id')->constrained('strategy_capital_options')->restrictOnDelete();
            $table->string('kind', 16);
            $table->text('because');
            $table->char('language', 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->text('ended_because')->nullable();
            $table->timestampsTz();

            $table->index('option_id');
            $table->index('other_option_id');
            $table->index('created_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE strategy_capital_ties ADD CONSTRAINT strategy_capital_ties_known CHECK (
            option_id <> other_option_id AND kind IN ('depends_on', 'conflicts', 'same_investment', 'instead_of', 'helps')
            AND (ended_at IS NULL) = (ended_because IS NULL) AND language IN ('ar', 'en'))");
        DB::statement('CREATE UNIQUE INDEX strategy_capital_ties_once ON strategy_capital_ties (least(option_id, other_option_id), greatest(option_id, other_option_id), kind) WHERE ended_at IS NULL');

        Schema::create('strategy_group_views', static function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->uuid('request_key')->nullable();
            $table->string('name', 200);
            $table->char('language', 2);
            $table->string('state', 16);
            $table->jsonb('content')->default('{}');
            // How many it names. A record of which one could not be found any more would be of something else.
            $table->unsignedSmallInteger('companies_count');
            $table->unsignedInteger('version')->default(1);
            $table->jsonb('needs')->default('[]');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['created_by', 'request_key'], 'strategy_group_views_asked_once');
            $table->index(['kind', 'state']);
            $table->index('updated_by');
        });
        DB::statement("ALTER TABLE strategy_group_views ADD CONSTRAINT strategy_group_views_known CHECK (
            language IN ('ar', 'en') AND version > 0 AND companies_count > 0 AND (
                (kind = 'selection' AND state IN ('kept', 'set_aside'))
                OR (kind = 'comparison' AND state IN ('draft', 'proposed', 'set_aside'))
                OR (kind = 'scenario' AND state IN ('draft', 'set_aside'))
                OR (kind = 'collaboration' AND companies_count > 1 AND state IN ('idea', 'under_review', 'agreed', 'running', 'ended', 'set_aside'))))");

        Schema::create('strategy_group_view_members', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('strategy_group_view_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedSmallInteger('position');

            $table->unique(['strategy_group_view_id', 'legal_entity_id'], 'strategy_group_view_members_once');
            $table->index('legal_entity_id');
        });

        Schema::create('strategy_group_view_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('strategy_group_view_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 200);
            $table->string('state', 16);
            $table->jsonb('content');
            $table->text('because')->nullable();
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('made_at');

            $table->unique(['strategy_group_view_id', 'version'], 'strategy_group_view_versions_once');
            $table->index('made_by');
        });
        DB::unprepared('CREATE TRIGGER strategy_group_view_versions_are_kept BEFORE UPDATE ON strategy_group_view_versions
            FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept();');
    }

    public function down(): void
    {
        foreach (['strategy_group_view_versions', 'strategy_group_view_members', 'strategy_group_views', 'strategy_capital_ties', 'strategy_capital_options'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
