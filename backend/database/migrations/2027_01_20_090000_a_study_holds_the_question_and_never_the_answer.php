<?php

declare(strict_types=1);

use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Models\ExpansionStudy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An expansion study: what is being asked, and never what the answer was — V4 §19 R19.1.
 *
 * *"Store an expansion study as a scoped, versioned record holding the user-defined business
 * profile … plus the list of jurisdiction ids being compared; the stored row holds the question
 * only, never the computed figures."*
 *
 * ## Why the answer is not stored
 *
 * The same reason `scenario_definitions` stores a supposition and no result. A comparison is
 * computed from the country packs, the rule versions in force and the source versions behind them,
 * and every one of those moves: a pack is published, a rate changes, a source is re-fetched and
 * found to have changed. A stored answer would go on saying what was true the day it was computed,
 * under a heading that says what the law requires — which is the one thing §19 cannot afford to get
 * wrong, because a formation cost two years stale is indistinguishable on screen from a current one.
 *
 * So the row holds the question, and the comparison is replayed on every read.
 *
 * ## `definition_version`, and what it is for
 *
 * A study is replayed against a catalogue that may have changed. A dimension this platform no longer
 * declares, or a jurisdiction whose pack has been withdrawn, makes the study **unrunnable with a
 * named reason** rather than runnable with a quiet hole — {@see ScenarioDefinition::fromRow()}
 * draws that line one module over, and this follows it. The version is what tells a later reader
 * which catalogue the question was written against.
 *
 * ## Scope, and the entity that does not exist yet
 *
 * R19.20 asks that a study may target a PLANNED legal entity — the point of a study is a company
 * nobody has formed. `legal_entity_id` is therefore nullable, which is the one place in this module
 * a nullable scope column is right: a study about going somewhere new belongs to the business, not
 * to any legal person inside it, and the alternative is inventing a legal entity to hold a question
 * about whether to create one.
 *
 * What makes that safe is `created_by`: a study with no entity is visible to its author and to
 * nobody else, which {@see ExpansionStudy::scopeReadableBy()} enforces, and the route
 * applies on every read. A study that NAMES an entity is scoped to it like everything else here.
 *
 * ## And it writes nothing that exists
 *
 * R19.20's second half: *"creating or running a study writes nothing to a registered legal entity,
 * to `companies`, or to any Odoo-mirrored table."* There is no foreign key here to `companies` and
 * none to anything Odoo fills, which is not an accident of design but the requirement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expansion_studies', function (Blueprint $table): void {
            $table->id();

            /*
             * Nullable, and the only nullable scope column in this module. A study about whether to
             * form a company somewhere belongs to the business rather than to any legal person in
             * it; `created_by` is what bounds one that names no entity.
             */
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();

            $table->string('title', 255);
            $table->string('title_ar', 255);

            /*
             * ── The question (R19.1's eight profile fields) ──
             *
             * jsonb rather than eight columns, because the profile is a question somebody typed and
             * is replayed whole: no engine filters a study by its intended headcount, and a column
             * nothing queries is a column that will be queried wrongly one day. The shape is
             * validated on the way in and again on replay.
             */
            $table->jsonb('profile')->default(DB::raw("'{}'::jsonb"));

            /*
             * The jurisdictions being compared, as an array of ids. Not a pivot table: the list is
             * part of the question, ordered as the owner wrote it, and a pivot would lose the order
             * and invite somebody to join through it as though it were a fact about jurisdictions.
             */
            $table->jsonb('jurisdiction_ids')->default(DB::raw("'[]'::jsonb"));

            /*
             * Which catalogue the question was written against. A study replayed against a different
             * one is reported unrunnable with the reason named, rather than run with a hole.
             */
            $table->unsignedSmallInteger('definition_version');

            /** The currency the comparison is normalised into — R19.9. */
            $table->string('reporting_currency', 3);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->index(['legal_entity_id', 'created_at'], 'expansion_studies_scope_index');
            $table->index('created_by');
        });

        $this->check('expansion_studies', 'expansion_studies_titles_are_not_blank', <<<'SQL'
            btrim(title) <> '' AND btrim(title_ar) <> ''
        SQL);

        /*
         * A comparison of one jurisdiction is not a comparison. R19.3 asks for a matrix over "two or
         * more", and a study naming one would publish a column with nothing to read it against —
         * which is a profile, not a study.
         */
        $this->check('expansion_studies', 'expansion_studies_compare_at_least_two_jurisdictions', <<<'SQL'
            jsonb_array_length(jurisdiction_ids) >= 2
        SQL);

        $this->check('expansion_studies', 'expansion_studies_version_is_known', sprintf(
            'definition_version BETWEEN 1 AND %d',
            ExpansionStudyVersion::CURRENT,
        ));

        // The currency is three letters, as everywhere. Membership of what this installation has
        // synchronised is the application's check, because a study may name a currency no company
        // trades in yet — which is rather the point of expanding.
        $this->check('expansion_studies', 'expansion_studies_currency_is_a_code', <<<'SQL'
            reporting_currency ~ '^[A-Z]{3}$'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('expansion_studies');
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
