<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What is read of a source and how often, each reading with how far it came, and what was turned down on the way. */
return new class extends Migration
{
    public function up(): void
    {
        $ofASource = static function (Blueprint $table, bool $mayBeNone = false): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_source_id')->nullable($mayBeNone);
            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
        };

        Schema::create('connect_streams', static function (Blueprint $table) use ($ofASource): void {
            $ofASource($table);
            $table->string('dataset', 40);
            $table->boolean('is_on')->default(false);
            $table->unsignedInteger('every_minutes');
            // How far back it is wanted. Empty is as far as the provider goes.
            $table->date('from_day')->nullable();
            $table->unsignedSmallInteger('compare_days')->nullable();
            $table->string('state', 8)->default('never');
            $table->string('why', 64)->nullable();
            // Up to when what is new was read: the next reading begins there, a little earlier.
            $table->timestampTz('mark_at')->nullable();
            // The mark a provider gives itself, for one that tells what is new since then.
            $table->jsonb('cursor')->nullable();
            // From when to when it was read whole, as a list of pairs. A part of a reading is never in it.
            $table->jsonb('covers')->default('[]');
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('whole_at')->nullable();
            // The newest moment the source itself gave to anything.
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('next_at')->nullable();
            $table->timestampTz('compare_at')->nullable();
            // Since when it is known, and was told, that nothing new came for too long.
            $table->timestampTz('late_since')->nullable();
            $table->timestampTz('on_since')->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['connect_source_id', 'dataset']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('set_by');
        });
        DB::statement("ALTER TABLE connect_streams
            ADD CONSTRAINT connect_streams_state_known CHECK (state IN ('never', 'well', 'partial', 'failing', 'stands')),
            ADD CONSTRAINT connect_streams_says_why CHECK (state IN ('never', 'well') OR why IS NOT NULL),
            ADD CONSTRAINT connect_streams_covers_listed CHECK (jsonb_typeof(covers) = 'array'),
            ADD CONSTRAINT connect_streams_every_some_minutes CHECK (every_minutes BETWEEN 1 AND 44640)");
        DB::statement('CREATE INDEX connect_streams_due ON connect_streams (next_at) WHERE is_on');

        Schema::create('connect_runs', static function (Blueprint $table) use ($ofASource): void {
            $ofASource($table);
            $table->unsignedBigInteger('connect_stream_id');
            // Its account may be held by another company than the one the facts belong to.
            $table->foreignId('connect_account_id')->constrained('connect_accounts')->restrictOnDelete();
            // What is new and what is past are read beside each other, one of each at a time.
            $table->string('lane', 4);
            $table->string('mode', 12);
            $table->date('from_day')->nullable();
            $table->date('to_day')->nullable();
            $table->timestampTz('since_at')->nullable();
            // Empty is the clock.
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            // Somebody looked and says that so much really is gone.
            $table->boolean('is_believed')->default(false);
            $table->unsignedInteger('manifest_version')->nullable();
            $table->string('state', 8)->default('queued');
            $table->string('why', 64)->nullable();
            $table->string('detail', 64)->nullable();
            $table->jsonb('cursor_before')->nullable();
            $table->jsonb('cursor')->nullable();
            $table->unsignedInteger('pages')->default(0);
            foreach (['seen', 'fresh', 'changed', 'same', 'older', 'gone', 'refused'] as $outcome) {
                $table->unsignedInteger('rows_'.$outcome)->default(0);
            }
            $table->unsignedInteger('told_total')->nullable();
            // Words of the provider nobody described and fields that were in no row, by name and number.
            $table->jsonb('told')->default('{}');
            $table->unsignedInteger('slices')->default(0);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('due_at')->useCurrent();
            $table->uuid('lease')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('beat_at')->nullable();
            // Every page came. What is left is to say what is missing and that it is whole.
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('seconds')->default(0);
            $table->timestampsTz();

            $table->foreign(['connect_stream_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_streams')->restrictOnDelete();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['connect_stream_id', 'legal_entity_id', 'id']);
            $table->index(['connect_source_id', 'legal_entity_id', 'id']);
            $table->index(['legal_entity_id', 'id']);
            $table->index('connect_account_id');
            $table->index('asked_by');
            $table->index('stopped_by');
        });
        DB::statement("ALTER TABLE connect_runs
            ADD CONSTRAINT connect_runs_lane_known CHECK (lane IN ('news', 'past')),
            ADD CONSTRAINT connect_runs_mode_known CHECK (mode IN ('full', 'incremental', 'backfill', 'reconcile', 'replay')),
            ADD CONSTRAINT connect_runs_state_known CHECK (state IN ('queued', 'running', 'whole', 'partial', 'failed', 'stopped')),
            ADD CONSTRAINT connect_runs_leased_while_running CHECK ((state = 'running') = (lease IS NOT NULL) AND (lease IS NULL) = (lease_until IS NULL)),
            ADD CONSTRAINT connect_runs_over_or_not CHECK ((state IN ('whole', 'partial', 'failed')) = (ended_at IS NOT NULL)),
            ADD CONSTRAINT connect_runs_says_why CHECK (state NOT IN ('partial', 'failed', 'stopped') OR why IS NOT NULL),
            ADD CONSTRAINT connect_runs_whole_days CHECK ((from_day IS NULL) = (to_day IS NULL) AND (from_day IS NULL OR from_day <= to_day)),
            ADD CONSTRAINT connect_runs_told_named CHECK (jsonb_typeof(told) = 'object')");
        // One that is stopped still has its place: it goes on where it was, and no second one begins beside it.
        DB::statement("CREATE UNIQUE INDEX connect_runs_one_at_a_time ON connect_runs (connect_stream_id, lane) WHERE state IN ('queued', 'running', 'stopped')");
        DB::statement("CREATE INDEX connect_runs_live ON connect_runs (state, due_at) WHERE state IN ('queued', 'running', 'stopped')");

        // The keys a reading met, for as long as it takes to say which are missing.
        Schema::create('connect_run_keys', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_run_id');
            $table->jsonb('keys');
            $table->foreign(['connect_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_runs')->restrictOnDelete();
            $table->index(['connect_run_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
        DB::statement("ALTER TABLE connect_run_keys ADD CONSTRAINT connect_run_keys_listed CHECK (jsonb_typeof(keys) = 'array')");

        Schema::create('connect_refused', static function (Blueprint $table) use ($ofASource): void {
            $ofASource($table, true);
            $table->foreignId('connect_account_id')->constrained('connect_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('connect_run_id')->nullable();
            $table->string('kind', 8)->default('row');
            $table->string('dataset', 40)->nullable();
            $table->string('key', 191)->nullable();
            $table->string('why', 64);
            $table->string('field', 64)->nullable();
            // Which kind of value stood there. Never the value.
            $table->string('given', 32)->nullable();
            $table->unsignedInteger('times')->default(1);
            $table->timestampTz('first_at')->useCurrent();
            $table->timestampTz('last_at')->useCurrent();
            $table->string('state', 8)->default('open');
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('ended_why', 500)->nullable();
            $table->timestampsTz();

            $table->foreign(['connect_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_runs')->restrictOnDelete();
            $table->index(['legal_entity_id', 'state', 'last_at']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('connect_run_id');
            $table->index('connect_account_id');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE connect_refused
            ADD CONSTRAINT connect_refused_kind_known CHECK (kind IN ('row', 'message')),
            ADD CONSTRAINT connect_refused_state_known CHECK (state IN ('open', 'played', 'given_up')),
            ADD CONSTRAINT connect_refused_over_or_not CHECK ((state = 'open') = (ended_at IS NULL)),
            ADD CONSTRAINT connect_refused_a_row_of_something CHECK (kind = 'message' OR (connect_source_id IS NOT NULL AND dataset IS NOT NULL))");
        // Turned down for the same reason with every reading, it is one thing to look at.
        DB::statement("CREATE UNIQUE INDEX connect_refused_once ON connect_refused (connect_source_id, dataset, coalesce(key, ''), why, coalesce(field, '')) WHERE state = 'open' AND kind = 'row'");
    }

    public function down(): void
    {
        foreach (['connect_refused', 'connect_run_keys', 'connect_runs', 'connect_streams'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
