<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What happened, who hears of it and what came of that, what follows by the choice of a company, and what was played again by whom and why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_events', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->string('type', 40);
            $table->unsignedSmallInteger('version');
            $table->string('severity', 8);
            // The same thing told twice has the same key and is one event.
            $table->string('key', 191);
            // One number for the message or the reading it came with and everything that follows from it.
            $table->string('correlation', 64);
            $table->timestampTz('occurred_at', 6);
            $table->timestampTz('received_at', 6);
            // What it is about: a dataset or a kind of thing, and its number there.
            $table->string('about', 32)->nullable();
            $table->string('about_key', 191)->nullable();
            // The state of the source that says so. Taken away by the rule of a company it is gone, and the event stands.
            $table->unsignedBigInteger('fabric_record_id')->nullable();
            $table->jsonb('facts');

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['legal_entity_id', 'key']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'received_at']);
            $table->index(['legal_entity_id', 'type', 'occurred_at']);
            $table->index(['connect_source_id', 'about', 'about_key']);
            $table->index('correlation');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE fabric_events
                ADD CONSTRAINT fabric_events_severity_known CHECK (severity IN ('info', 'notice', 'warning', 'critical')),
                ADD CONSTRAINT fabric_events_facts_named CHECK (jsonb_typeof(facts) = 'object'),
                ADD CONSTRAINT fabric_events_about_whole CHECK ((about IS NULL) = (about_key IS NULL));
            create or replace function premier_fabric_event_is_kept() returns trigger as $$
            begin
                if tg_op = 'DELETE' then
                    if current_setting('premier.fabric_clears', true) is distinct from 'yes' then
                        raise exception 'what happened is kept until a rule lets it go' using errcode = 'check_violation';
                    end if;

                    return old;
                end if;

                raise exception 'what happened is kept as it was told' using errcode = 'check_violation';
            end;
            $$ language plpgsql;
            create trigger fabric_events_are_kept before update or delete on fabric_events for each row execute function premier_fabric_event_is_kept();
            SQL);

        Schema::create('fabric_event_turns', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('fabric_event_id');
            $table->string('hearer', 40);
            $table->string('state', 12)->default('waiting');
            $table->string('why', 64)->nullable();
            $table->string('detail', 80)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('due_at', 6);
            $table->uuid('lease')->nullable();
            $table->timestampTz('lease_until')->nullable();
            // What came of it: codes and numbers.
            $table->jsonb('came')->default('{}');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['fabric_event_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('fabric_events')->cascadeOnDelete();
            $table->unique(['fabric_event_id', 'hearer']);
            $table->index(['legal_entity_id', 'state']);
        });
        DB::statement("CREATE INDEX fabric_event_turns_due ON fabric_event_turns (legal_entity_id, due_at) WHERE state IN ('waiting', 'working', 'held_back')");
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_event_turns
                ADD CONSTRAINT fabric_event_turns_state_known CHECK (state IN ('waiting', 'working', 'done', 'held_back', 'set_aside', 'dropped')),
                ADD CONSTRAINT fabric_event_turns_over_or_not CHECK ((state IN ('waiting', 'working', 'held_back')) = (ended_at IS NULL)),
                ADD CONSTRAINT fabric_event_turns_a_lease_while_it_is_heard CHECK ((state = 'working') = (lease IS NOT NULL) AND (lease IS NULL) = (lease_until IS NULL)),
                ADD CONSTRAINT fabric_event_turns_says_why CHECK (state NOT IN ('held_back', 'set_aside', 'dropped') OR why IS NOT NULL),
                ADD CONSTRAINT fabric_event_turns_came_named CHECK (jsonb_typeof(came) = 'object')
            SQL);

        // What a company chose to follow from a kind of event. Without a row the usual holds.
        Schema::create('fabric_event_follows', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('type', 40);
            $table->jsonb('follows');
            // From this severity on. What is milder is only written down.
            $table->string('from_severity', 8);
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('set_at');

            $table->unique(['legal_entity_id', 'type']);
            $table->index('set_by');
        });
        DB::statement("ALTER TABLE fabric_event_follows ADD CONSTRAINT fabric_event_follows_severity_known CHECK (from_severity IN ('info', 'notice', 'warning', 'critical')), ADD CONSTRAINT fabric_event_follows_listed CHECK (jsonb_typeof(follows) = 'array')");

        Schema::create('fabric_event_replays', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('hearer', 40)->nullable();
            $table->string('why', 300);
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('asked_at');

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'asked_at']);
            $table->index('asked_by');
        });
        Schema::create('fabric_event_replayed', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('fabric_event_replay_id');
            $table->unsignedBigInteger('fabric_event_id');
            $table->string('hearer', 40);
            // What was foreseen when it was asked for, and what came of it.
            $table->string('foreseen', 16);
            $table->string('came', 12)->nullable();
            $table->string('why', 64)->nullable();
            $table->timestampTz('ended_at')->nullable();

            $table->foreign(['fabric_event_replay_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('fabric_event_replays')->cascadeOnDelete();
            $table->foreign(['fabric_event_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('fabric_events')->cascadeOnDelete();
            $table->unique(['fabric_event_replay_id', 'fabric_event_id', 'hearer']);
            $table->index(['fabric_event_id', 'hearer']);
            $table->index('legal_entity_id');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_event_replayed
                ADD CONSTRAINT fabric_event_replayed_foreseen_known CHECK (foreseen IN ('heard_again', 'heard_first', 'under_way', 'had_its_effect', 'not_any_more')),
                ADD CONSTRAINT fabric_event_replayed_came_known CHECK (came IS NULL OR came IN ('done', 'set_aside', 'dropped', 'unchanged')),
                ADD CONSTRAINT fabric_event_replayed_over_or_not CHECK ((came IS NULL) = (ended_at IS NULL))
            SQL);
    }

    public function down(): void
    {
        foreach (['fabric_event_replayed', 'fabric_event_replays', 'fabric_event_follows', 'fabric_event_turns', 'fabric_events'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('drop function if exists premier_fabric_event_is_kept()');
    }
};
