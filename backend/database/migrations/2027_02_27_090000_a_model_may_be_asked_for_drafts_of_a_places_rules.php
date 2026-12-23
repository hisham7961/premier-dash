<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asking a model to draft the rules of one place on one subject, from the official texts held for it.
 *
 * A run is a record: who asked, which texts were read and how far, what was written, what was not and
 * why, and why it stopped. What it writes are drafts of rules like anybody's, and each of them names
 * the words it stands on.
 *
 * A model can make up a passage as easily as a figure. So the database looks for the words itself: a
 * draft whose passage is not in the stored text cannot be put in the table, whoever writes the row.
 */
return new class extends Migration
{
    private const TOPICS = [
        'corporate_tax', 'value_added_tax', 'sales_tax', 'withholding_tax', 'payroll_and_social',
        'customs_and_trade', 'company_formation', 'licensing', 'accounting_and_audit',
        'governance_and_filings', 'employment', 'sector_specific', 'data_and_privacy', 'penalties',
    ];

    public function up(): void
    {
        Schema::create('legal_rule_research_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('topic', 32);
            $table->string('state', 16)->default('waiting');
            // Why it stopped before its end, as a code. What the gateway said stays in the gateway's log.
            $table->string('why', 48)->nullable();
            // Where its drafts were written. None where it had nothing to write.
            $table->foreignId('country_pack_version_id')->nullable()->constrained('country_pack_versions')->nullOnDelete();
            $table->string('model', 160)->nullable();
            // What was proposed and not written: how many, by the reason, and none of the model's words.
            $table->jsonb('left_out')->default('{}');
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('asked_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestamps();

            $table->index(['jurisdiction_id', 'id']);
        });

        $topics = implode(', ', array_map(static fn (string $topic): string => "'".$topic."'", self::TOPICS));

        DB::statement("alter table legal_rule_research_runs
            add constraint legal_rule_research_runs_topic_known check (topic in ({$topics})),
            add constraint legal_rule_research_runs_state_known check (state in ('waiting', 'running', 'done', 'stopped')),
            add constraint legal_rule_research_runs_stopping_has_a_reason check ((state = 'stopped') = (why is not null)),
            add constraint legal_rule_research_runs_an_end_has_a_time check ((state in ('done', 'stopped')) = (ended_at is not null)),
            add constraint legal_rule_research_runs_left_out_is_counted check (jsonb_typeof(left_out) = 'object')");
        // Two at once would pay for the same answer twice.
        DB::statement("create unique index legal_rule_research_runs_one_at_a_time on legal_rule_research_runs (jurisdiction_id, topic)
            where state in ('waiting', 'running')");

        Schema::create('legal_rule_research_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_rule_research_run_id')->constrained('legal_rule_research_runs')->cascadeOnDelete();
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->restrictOnDelete();
            $table->unsignedInteger('letters');
            // How far it was read. A long text can be longer than one run reads.
            $table->unsignedInteger('letters_read')->default(0);
            // Lines that speak to an assistant and not to a reader. They were not sent.
            $table->unsignedInteger('held_back')->default(0);
            $table->timestamps();

            $table->unique(['legal_rule_research_run_id', 'legal_source_version_id'], 'legal_rule_research_texts_once_in_a_run');
        });

        DB::statement('alter table legal_rule_research_texts
            add constraint legal_rule_research_texts_no_further_than_its_end check (letters_read <= letters)');

        Schema::create('legal_rule_research_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_rule_research_run_id')->constrained('legal_rule_research_runs')->cascadeOnDelete();
            $table->foreignId('legal_rule_version_id')->unique()->constrained('legal_rule_versions')->cascadeOnDelete();
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->restrictOnDelete();
            $table->text('passage');
            // The same draft in an earlier version of the subject, where this one was carried on from it.
            $table->foreignId('carried_from_id')->nullable()->constrained('legal_rule_research_proposals')->nullOnDelete();
            $table->timestamps();

            $table->index('legal_rule_research_run_id');
        });

        DB::statement("alter table legal_rule_research_proposals
            add constraint legal_rule_research_proposals_stands_on_words check (btrim(passage) <> '')");

        DB::statement(<<<'SQL'
            create or replace function premier_research_stands_on_the_stored_text() returns trigger as $$
            declare
                said text;
                of_place bigint;
            begin
                select v.original_text, s.jurisdiction_id into said, of_place
                from legal_source_versions v
                join legal_sources s on s.id = v.legal_source_id
                where v.id = new.legal_source_version_id;

                if said is null or position(new.passage in said) = 0 then
                    raise exception 'the passage of proposal % is not in the stored text', new.legal_rule_version_id using errcode = 'check_violation';
                end if;

                if not exists (
                    select 1 from legal_rule_research_runs r
                    where r.id = new.legal_rule_research_run_id and r.jurisdiction_id = of_place
                ) then
                    raise exception 'proposal % rests on a text of another place', new.legal_rule_version_id using errcode = 'check_violation';
                end if;

                if not exists (
                    select 1 from legal_rule_version_sources c
                    where c.legal_rule_version_id = new.legal_rule_version_id and c.legal_source_version_id = new.legal_source_version_id
                ) then
                    raise exception 'proposal % does not cite the text it rests on', new.legal_rule_version_id using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::statement('create trigger legal_rule_research_proposals_stand_on_the_stored_text
            before insert or update of passage, legal_source_version_id, legal_rule_version_id, legal_rule_research_run_id
            on legal_rule_research_proposals
            for each row execute function premier_research_stands_on_the_stored_text()');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_rule_research_proposals');
        DB::statement('drop function if exists premier_research_stands_on_the_stored_text()');
        Schema::dropIfExists('legal_rule_research_texts');
        Schema::dropIfExists('legal_rule_research_runs');
    }
};
