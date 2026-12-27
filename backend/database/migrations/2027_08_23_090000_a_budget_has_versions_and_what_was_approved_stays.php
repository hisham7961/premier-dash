<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A budget gets versions. What one person writes and another approves stays as it was approved; a revision stands
 * beside it. The rows of `budgets` go on as they are: what is approved for one of the scopes they know is written there
 * too, so that every page that reads them, and the release before this one, has the plan that holds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // The books it is measured in. A company without any plans what its other sources tell.
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            // What makes several versions one budget: books, figure, scope, member, length of a period and first day of the year.
            $table->char('series', 64);
            $table->unsignedInteger('number');
            $table->string('measure', 48);
            $table->string('scope', 32);
            $table->string('member_key', 500);
            $table->string('member_label', 500);
            $table->string('member_label_ar', 500)->nullable();
            // What a department or a line of business is made of, as it was approved: {"dimension": "...", "members": [{"key", "label"}]}.
            $table->jsonb('covers')->nullable();
            $table->string('period_type', 12);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('spread', 9);
            $table->char('currency_code', 3);
            $table->string('basis', 10);
            // Null: whoever tells the figure does not say whether tax is in it.
            $table->boolean('with_tax')->nullable();
            $table->decimal('total', 20, 6);
            $table->unsignedSmallInteger('alert_at_percent')->default(80);
            $table->boolean('minds_the_pace')->default(true);
            // The figure that counts the pieces behind the money, where the plan names how many it expects.
            $table->string('counted_by', 48)->nullable();
            // The rates it was made with, one unit of the key in the currency of the plan.
            $table->jsonb('rates')->default('{}');
            $table->string('state', 8)->default('draft');
            $table->string('origin', 9)->default('planned');
            $table->text('why');
            // What it was made of: the year before with its figures, or nothing but the words.
            $table->jsonb('ground')->default('{}');
            $table->foreignId('written_by')->nullable()->constrained('users')->restrictOnDelete();
            // Everybody who wrote any of it. None of them approves it.
            $table->jsonb('writers')->default('[]');
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('asked_at', 6)->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            // How the last question about a draft ended, where it was asked before.
            $table->string('last_answer', 9)->nullable();
            // The first day it is measured against. Periods that were over by then keep the amount they had.
            $table->date('holds_from')->nullable();
            $table->timestampTz('replaced_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id'], 'budget_versions_whose');
            $table->unique(['legal_entity_id', 'series', 'number'], 'budget_versions_once');
            $table->index(['legal_entity_id', 'state', 'starts_on']);

            foreach (['company_id', 'written_by', 'asked_by', 'approval_id', 'decided_by'] as $column) {
                $table->index($column);
            }
        });
        DB::statement("ALTER TABLE budget_versions
            ADD CONSTRAINT budget_versions_state_known CHECK (state IN ('draft', 'asked', 'approved', 'replaced')),
            ADD CONSTRAINT budget_versions_origin_known CHECK (origin IN ('planned', 'was_there')),
            ADD CONSTRAINT budget_versions_period_known CHECK (period_type IN ('month', 'quarter', 'year')),
            ADD CONSTRAINT budget_versions_spread_known CHECK (spread IN ('even', 'last_year', 'by_hand')),
            ADD CONSTRAINT budget_versions_basis_known CHECK (basis IN ('recognised', 'billed', 'paid', 'ordered')),
            ADD CONSTRAINT budget_versions_last_answer_known CHECK (last_answer IN ('refused', 'withdrawn')),
            ADD CONSTRAINT budget_versions_days CHECK (ends_on > starts_on),
            ADD CONSTRAINT budget_versions_amount CHECK (total >= 0),
            ADD CONSTRAINT budget_versions_alert CHECK (alert_at_percent BETWEEN 1 AND 500),
            ADD CONSTRAINT budget_versions_covers_said CHECK ((scope IN ('department', 'line')) = (covers IS NOT NULL)),
            ADD CONSTRAINT budget_versions_asked CHECK (origin = 'was_there' OR state = 'draft' OR (asked_by IS NOT NULL AND asked_at IS NOT NULL)),
            ADD CONSTRAINT budget_versions_two_people CHECK (origin = 'was_there' OR state NOT IN ('approved', 'replaced') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL AND holds_from IS NOT NULL AND decided_by <> asked_by)),
            ADD CONSTRAINT budget_versions_replaced CHECK ((state = 'replaced') = (replaced_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX budget_versions_one_in_work ON budget_versions (legal_entity_id, series) WHERE state IN ('draft', 'asked')");
        DB::statement("CREATE UNIQUE INDEX budget_versions_one_holds ON budget_versions (legal_entity_id, series) WHERE state = 'approved'");

        Schema::create('budget_version_periods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('budget_version_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount', 20, 6);
            $table->decimal('pieces', 20, 6)->nullable();

            $table->foreign(['budget_version_id', 'legal_entity_id'], 'budget_version_periods_version')->references(['id', 'legal_entity_id'])->on('budget_versions')->cascadeOnDelete();
            $table->unique(['budget_version_id', 'period_start'], 'budget_version_periods_once');
            $table->index('legal_entity_id');
        });
        DB::statement('ALTER TABLE budget_version_periods
            ADD CONSTRAINT budget_version_periods_days CHECK (period_end >= period_start),
            ADD CONSTRAINT budget_version_periods_amount CHECK (amount >= 0 AND (pieces IS NULL OR pieces >= 0))');

        // Which approved version a row of the older pages says again. Whoever writes a budget there by hand leaves it empty.
        Schema::table('budgets', static function (Blueprint $table): void {
            $table->foreignId('budget_version_id')->nullable()->constrained('budget_versions')->nullOnDelete();
            $table->index('budget_version_id');
        });

        // What was asked for or approved is not written over, whoever writes. A version may move on, its amounts may not.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION budget_version_stays() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.state <> 'draft' AND (NEW.series, NEW.number, NEW.measure, NEW.scope, NEW.member_key, NEW.covers, NEW.period_type, NEW.starts_on, NEW.ends_on, NEW.currency_code, NEW.basis, NEW.with_tax, NEW.total,
                    NEW.alert_at_percent, NEW.minds_the_pace, NEW.counted_by, NEW.rates, NEW.why, NEW.legal_entity_id)
                    IS DISTINCT FROM (OLD.series, OLD.number, OLD.measure, OLD.scope, OLD.member_key, OLD.covers, OLD.period_type, OLD.starts_on, OLD.ends_on, OLD.currency_code, OLD.basis, OLD.with_tax, OLD.total,
                    OLD.alert_at_percent, OLD.minds_the_pace, OLD.counted_by, OLD.rates, OLD.why, OLD.legal_entity_id) THEN
                    RAISE EXCEPTION 'a budget that was asked for or approved is not changed';
                END IF;
                IF OLD.state IN ('approved', 'replaced') AND NEW.state IN ('draft', 'asked') OR OLD.state = 'replaced' AND NEW.state <> 'replaced' THEN
                    RAISE EXCEPTION 'an approved budget does not go back to a draft';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER budget_versions_stay BEFORE UPDATE ON budget_versions FOR EACH ROW EXECUTE FUNCTION budget_version_stays();

            CREATE OR REPLACE FUNCTION budget_version_periods_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM budget_versions v WHERE v.id = OLD.budget_version_id AND v.state <> 'draft') THEN
                    RAISE EXCEPTION 'the amounts of a budget that was asked for or approved are not changed';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER budget_version_periods_stay BEFORE UPDATE ON budget_version_periods FOR EACH ROW EXECUTE FUNCTION budget_version_periods_stay();
            SQL);
    }

    public function down(): void
    {
        Schema::table('budgets', static fn (Blueprint $table) => $table->dropConstrainedForeignId('budget_version_id'));
        Schema::dropIfExists('budget_version_periods');
        Schema::dropIfExists('budget_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS budget_version_periods_stay(); DROP FUNCTION IF EXISTS budget_version_stays();');
    }
};
