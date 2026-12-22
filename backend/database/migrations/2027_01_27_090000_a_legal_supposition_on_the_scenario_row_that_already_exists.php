<?php

declare(strict_types=1);

use App\Domain\Legal\Simulation\LegalScenarioVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §20's legal supposition, on the scenario table V3 already has — V4 R20.1, R20.17, R20.25, R20.26.
 *
 * R20.1 is explicit about what this migration may not do: *"no second simulator class, no legal-only
 * baseline and no separate legal_scenarios table."* `ARCHITECTURE_AND_REUSE.md` names the specific
 * mistake — *"do not create a LegalSimulator with its own baseline or a `legal_scenarios` table in
 * place of `what_if_scenarios`"* — so the legal half of a scenario is columns on the row that holds
 * the financial half, and a §20 scenario and a V3 one are the same record with different parts of it
 * filled in.
 *
 * Every column added here is nullable, and that is the whole compatibility story: a V3 finance
 * scenario is a row whose `legal_scenario_type` is null, and it is unaffected by all of this.
 *
 * ## The row still holds the question and never the answer
 *
 * The original migration's title is the design, and §20 does not get to relax it: a comparison
 * computed from rule versions that move would go on saying what was true the day it was computed,
 * under a heading that says what the law requires. So `legal_definition` holds inputs and
 * `pinned_rule_versions` holds identifiers — nothing here is a figure, and there is nowhere for one
 * to be.
 *
 * ## Why the pinned rule versions are stored, when the answer is not
 *
 * R20.17: *"a replay under a changed lever vocabulary or a superseded rule pack reports the scenario
 * unrunnable with the reason named instead of silently dropping an assumption."* A rule version id is
 * not an answer; it is part of the question — *"what did this look like under the rules that were in
 * force when I asked?"* — and without it a replay cannot tell the difference between a rule that
 * never applied and one that was withdrawn after the scenario was saved. Those two produce the same
 * screen and mean opposite things.
 *
 * So the ids are recorded, and the replay re-reads each one. A version that is no longer active
 * makes the scenario unrunnable; it does **not** quietly fall through to whichever version succeeded
 * it, because the successor may say something different and the owner asked about the predecessor.
 *
 * ## `planning_status`, and why an approved scenario is still not a fact
 *
 * R20.25 asks that a saved scenario carry draft versus approved-planning, *"decided through the
 * shared approval primitive with decider and timestamp"*, and that *"an approved scenario confers no
 * compliance status and enters no compliance count."* The status column is therefore two words and
 * not a third: there is no `verified`, because a planning scenario cannot become a fact by being
 * approved. What approval means here is that somebody decided this is the plan — not that the law
 * agrees with it.
 *
 * The approval itself lives in `approvals`, which is the one record an official act hangs on, and
 * `planning_approval_id` points at it. A database CHECK refuses the combination that would make the
 * claim without the record: approved with no approval id behind it.
 *
 * ## `legal_entity_id`, nullable for the reason a study's is
 *
 * A scenario may be about a company nobody has formed — forming one is the fourth thing §20 names —
 * so the scope column is nullable exactly as `expansion_studies.legal_entity_id` is, and for the
 * same reason: the alternative is inventing a legal entity to hold a question about whether to
 * create one. What bounds a row that names no entity is `user_id`, which `WhatIfScenario` has
 * enforced since V3: a scenario is the author's unless the author shared it.
 *
 * ## And it writes nothing that exists
 *
 * There is no foreign key here to `companies`, to any Odoo-mirrored table, to `legal_obligations`,
 * to `legal_entity_registrations` or to anything a filing hangs on. R20.24 is that a simulation is
 * never an actual filing, liability or ledger change, and the schema is where that is cheapest to
 * guarantee: the write path does not exist rather than being guarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('what_if_scenarios', function (Blueprint $table): void {
            /*
             * Which of §20's twelve this row supposes, or null for a V3 finance scenario. Not
             * constrained to the catalogue by the database: the catalogue is a PHP list that may
             * gain an entry without a migration, and a CHECK over it would make the next addition a
             * schema change. `LegalScenarioDefinition` refuses an undeclared type on read, which is
             * the wall that still stands when a type is withdrawn.
             */
            $table->string('legal_scenario_type', 48)->nullable();

            /*
             * The inputs the type needs — jurisdictions, a stated amount, a currency, an as-of date.
             * jsonb rather than columns, for the reason `expansion_studies.profile` is jsonb: the
             * inputs differ per type, nothing queries them, and a column nothing queries is a column
             * that will be queried wrongly one day.
             */
            $table->jsonb('legal_definition')->nullable();

            /** Which generation of §20's catalogue the question was written against. */
            $table->unsignedSmallInteger('legal_definition_version')->nullable();

            /*
             * Nullable, like a study's: the point of a §20 scenario may be a company nobody has
             * formed. `user_id` bounds a row that names no entity.
             */
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->nullOnDelete();

            /** draft | approved_planning. There is no third value, and never a verified one. */
            $table->string('planning_status', 24)->nullable();

            /** The decision behind an approved planning scenario: decider and time live on it. */
            $table->foreignId('planning_approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            /*
             * The rule version ids the last run rested on, as a list. Part of the question, not the
             * answer: without them a replay cannot tell a rule that never applied from one that was
             * withdrawn, and those two produce the same screen and mean opposite things.
             */
            $table->jsonb('pinned_rule_versions')->nullable();

            $table->index(['legal_entity_id', 'legal_scenario_type'], 'what_if_scenarios_legal_scope_index');
        });

        /*
         * A legal row carries a type, a version and inputs together or carries none of them. A row
         * with a type and no version would be replayed against whatever catalogue happened to be
         * current, which is the one thing R20.17 forbids.
         */
        $this->check('what_if_scenarios', 'what_if_scenarios_legal_half_is_whole', <<<'SQL'
            (legal_scenario_type IS NULL AND legal_definition IS NULL AND legal_definition_version IS NULL)
            OR (legal_scenario_type IS NOT NULL AND legal_definition IS NOT NULL AND legal_definition_version IS NOT NULL)
        SQL);

        $this->check('what_if_scenarios', 'what_if_scenarios_legal_version_is_known', sprintf(
            'legal_definition_version IS NULL OR legal_definition_version BETWEEN 1 AND %d',
            LegalScenarioVersion::CURRENT,
        ));

        /*
         * Two words, and the third that is deliberately absent. A planning scenario cannot become a
         * verified fact by being approved — R20.25 — and the shortest way to say so is a schema that
         * cannot store the word.
         */
        $this->check('what_if_scenarios', 'what_if_scenarios_planning_status_is_declared', <<<'SQL'
            planning_status IS NULL OR planning_status IN ('draft', 'approved_planning')
        SQL);

        /*
         * The claim and its record, together. An approved planning scenario with no approval behind
         * it is a status somebody set, and §29's whole argument is that an official act hangs on a
         * record naming who decided it and when.
         */
        $this->check('what_if_scenarios', 'what_if_scenarios_approved_planning_names_its_approval', <<<'SQL'
            planning_status IS DISTINCT FROM 'approved_planning' OR planning_approval_id IS NOT NULL
        SQL);

        /* A status, a scope or a pin without a legal supposition to carry it is a row half-written. */
        $this->check('what_if_scenarios', 'what_if_scenarios_legal_columns_need_a_legal_scenario', <<<'SQL'
            legal_scenario_type IS NOT NULL
            OR (planning_status IS NULL AND planning_approval_id IS NULL
                AND pinned_rule_versions IS NULL AND legal_entity_id IS NULL)
        SQL);
    }

    public function down(): void
    {
        foreach ([
            'what_if_scenarios_legal_half_is_whole',
            'what_if_scenarios_legal_version_is_known',
            'what_if_scenarios_planning_status_is_declared',
            'what_if_scenarios_approved_planning_names_its_approval',
            'what_if_scenarios_legal_columns_need_a_legal_scenario',
        ] as $constraint) {
            DB::statement('ALTER TABLE what_if_scenarios DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('what_if_scenarios', function (Blueprint $table): void {
            $table->dropIndex('what_if_scenarios_legal_scope_index');
            $table->dropConstrainedForeignId('legal_entity_id');
            $table->dropConstrainedForeignId('planning_approval_id');
            $table->dropColumn([
                'legal_scenario_type',
                'legal_definition',
                'legal_definition_version',
                'planning_status',
                'pinned_rule_versions',
            ]);
        });
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
