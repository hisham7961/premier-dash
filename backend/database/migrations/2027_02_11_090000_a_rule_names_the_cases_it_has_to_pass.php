<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a rule has to answer before anybody may publish it, and the record that it was asked.
 *
 * A case is evidence with the answer a reader of the law expects from it. It is part of what a rule
 * version says, so it freezes with the rest of the version when that comes into force: a rule in force
 * whose cases could still be edited would be a rule tested by whatever it now happens to answer.
 *
 * A dry run holds what the whole pack version came to on a day. It names the version it was measured
 * against, because "which rules differ" is about two versions and goes stale when either moves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_rule_versions', function (Blueprint $table): void {
            $table->jsonb('cases')->default('[]');
        });

        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_cases_are_a_list
            check (jsonb_typeof(cases) = 'array')");

        $this->freeze(['cases']);

        Schema::create('country_pack_dry_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_pack_version_id')->constrained('country_pack_versions')->cascadeOnDelete();
            // The version in force when it ran, or none where the pack had none.
            $table->foreignId('compared_with_id')->nullable()->constrained('country_pack_versions')->nullOnDelete();
            // Everything that was put to the test, so that a run for an earlier wording is not this one's.
            $table->char('reading_digest', 64);
            $table->string('verdict', 16);
            $table->unsignedInteger('rules');
            $table->unsignedInteger('cases_passed');
            $table->unsignedInteger('cases_failed');
            $table->unsignedInteger('rules_without_cases');
            $table->jsonb('results');
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('ran_at');
            $table->timestamps();

            $table->index(['country_pack_version_id', 'id']);
        });

        DB::statement("alter table country_pack_dry_runs add constraint country_pack_dry_runs_verdict_known
            check (verdict in ('passed', 'failed'))");
        DB::statement("alter table country_pack_dry_runs add constraint country_pack_dry_runs_digest_is_hex
            check (reading_digest ~ '^[0-9a-f]{64}$')");
        // A run with a case that failed did not pass, whoever wrote the row.
        DB::statement("alter table country_pack_dry_runs add constraint country_pack_dry_runs_a_failure_is_a_failure
            check (verdict = 'failed' or cases_failed = 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('country_pack_dry_runs');
        $this->freeze([]);
        DB::statement('alter table legal_rule_versions drop constraint legal_rule_versions_cases_are_a_list');
        Schema::table('legal_rule_versions', function (Blueprint $table): void {
            $table->dropColumn('cases');
        });
    }

    /** @param  list<string>  $more  the columns of the version that freeze beside those it froze before */
    private function freeze(array $more): void
    {
        $columns = [
            'legal_rule_id', 'country_pack_version_id', 'version_label', 'expression::text', 'expression_digest',
            'inputs::text', 'outcome::text', 'effective_from', 'effective_to', 'provenance', 'confidence',
            'approval_id', 'supersedes_id', 'reviewed_by', 'reviewed_at', 'recorded_by', 'recorded_at',
            ...array_map(static fn (string $column): string => $column.'::text', $more),
        ];
        $moved = implode("\n                    or ", array_map(
            static fn (string $column): string => "NEW.{$column} is distinct from OLD.{$column}",
            $columns,
        ));

        DB::unprepared(<<<SQL
            create or replace function premier_rule_version_is_immutable() returns trigger as \$\$
            begin
                if {$moved}
                then
                    raise exception 'Rule version % is active and its content cannot be changed. Supersede it with a new version instead; a figure already computed from this rule must still read as having been computed from it.', OLD.id;
                end if;

                return NEW;
            end;
            \$\$ language plpgsql;
        SQL);
    }
};
