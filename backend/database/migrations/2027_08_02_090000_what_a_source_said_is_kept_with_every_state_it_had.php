<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a source said, state after state, and how long it is kept.
 *
 * A record is only ever added. Which of them holds now is the one thing about it that changes, and the database refuses
 * every other change by itself: only the work that forgets a person may put another digest in, and only the work that
 * clears by a rule may take a record away. Each says so for the length of its own transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_records', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('dataset', 32);
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            // The moment the source gives for this state. Where it gives none, the moment it was read, which is `taken_at`.
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->char('digest', 64);
            $table->jsonb('body');
            // The source no longer had it. The body is then empty: what it was stands in the revision before.
            $table->boolean('is_gone')->default(false);
            // The state that holds now. An older one that came late is kept and never becomes it.
            $table->boolean('is_last');
            // Whom it is about, as the digest in the body, so that a person can be forgotten without reading everything.
            $table->string('person', 72)->nullable();
            $table->string('read_by', 80);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('run')->nullable();
            $table->string('mode', 12);
            $table->foreignId('taken_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'dataset', 'key', 'revision']);
            $table->index(['legal_entity_id', 'dataset', 'taken_at']);
        });
        DB::statement('CREATE UNIQUE INDEX fabric_records_one_holds ON fabric_records (connect_source_id, dataset, key) WHERE is_last');
        DB::statement('CREATE INDEX fabric_records_person_index ON fabric_records (legal_entity_id, person) WHERE person IS NOT NULL');
        DB::statement('CREATE INDEX fabric_records_run_index ON fabric_records (run) WHERE run IS NOT NULL');
        DB::statement('CREATE INDEX fabric_records_taken_by_index ON fabric_records (taken_by) WHERE taken_by IS NOT NULL');
        DB::statement("ALTER TABLE fabric_records
            ADD CONSTRAINT fabric_records_mode_known CHECK (mode IN ('full', 'incremental', 'backfill', 'reconcile', 'replay', 'file', 'message')),
            ADD CONSTRAINT fabric_records_revision_counted CHECK (revision > 0),
            ADD CONSTRAINT fabric_records_body_shaped CHECK (jsonb_typeof(body) = 'object' AND (NOT is_gone OR body = '{}')),
            ADD CONSTRAINT fabric_records_person_is_nobody_by_name CHECK (person ~ '^[etasx][0-9a-f]{64}$')");
        DB::unprepared(<<<'SQL'
            create or replace function premier_fabric_record_is_kept() returns trigger as $$
            begin
                if tg_op = 'DELETE' then
                    if current_setting('premier.fabric_clears', true) is distinct from 'yes' then
                        raise exception 'a record of a source is kept until a rule lets it go' using errcode = 'check_violation';
                    end if;

                    return old;
                end if;

                if to_jsonb(new) - 'is_last' is distinct from to_jsonb(old) - 'is_last'
                    and (current_setting('premier.fabric_forgets', true) is distinct from 'yes'
                        or to_jsonb(new) - 'is_last' - 'person' - 'body' - 'digest' is distinct from to_jsonb(old) - 'is_last' - 'person' - 'body' - 'digest') then
                    raise exception 'what a source said is kept as it was told' using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql;
            create trigger fabric_records_are_kept before update or delete on fabric_records for each row execute function premier_fabric_record_is_kept();
            SQL);

        // What the digests of a company's persons are made with. Its own in each company, so one person is two in two of them.
        Schema::create('fabric_person_keys', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->unique()->constrained('legal_entities')->restrictOnDelete();
            $table->text('secret');
            $table->timestampsTz();
        });

        // How long a company keeps what a dataset told. Without a rule nothing is taken away.
        Schema::create('fabric_keep_rules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('dataset', 32);
            $table->unsignedInteger('version');
            // Empty: kept without an end again.
            $table->unsignedInteger('days')->nullable();
            $table->string('why', 300);
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('set_at');

            $table->unique(['legal_entity_id', 'dataset', 'version']);
            $table->index('set_by');
        });
        DB::statement('ALTER TABLE fabric_keep_rules ADD CONSTRAINT fabric_keep_rules_days_counted CHECK (days >= 30)');
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_keep_rules');
        Schema::dropIfExists('fabric_person_keys');
        Schema::dropIfExists('fabric_records');
        DB::unprepared('drop function if exists premier_fabric_record_is_kept()');
    }
};
