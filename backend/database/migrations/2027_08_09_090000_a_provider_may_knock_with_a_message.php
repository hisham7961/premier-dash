<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The door for messages of a provider, what was turned away at it, and what was let in and waits for its work. */
return new class extends Migration
{
    private const CHANGES = ['drafted', 'settings_changed', 'secret_given', 'secret_taken_back', 'right_ended', 'right_too_wide', 'sources_looked_for', 'source_given', 'source_given_back', 'source_says_otherwise'];

    private const OF_A_DOOR = ['door_made', 'door_secret_changed', 'door_paused', 'door_opened', 'door_closed'];

    public function up(): void
    {
        Schema::create('connect_hooks', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->foreignId('connect_account_id')->constrained('connect_accounts')->restrictOnDelete();
            // The name in the address is shown once and kept as its digest, with its last letters to know it again.
            $table->char('door', 64)->unique();
            $table->string('ends_with', 4);
            // What the messages are signed with, sealed, and the one before for as long as messages signed with it are on their way.
            $table->text('sealed')->nullable();
            $table->text('sealed_before')->nullable();
            $table->timestampTz('before_until')->nullable();
            $table->timestampTz('secret_at')->nullable();
            $table->string('state', 8);
            $table->timestampTz('opened_at')->nullable();
            // The last message that was let in, and since when none comes though readings find what one should have told.
            $table->timestampTz('quiet_since')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('connect_account_id');
            $table->index('made_by');
            $table->index('closed_by');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE connect_hooks
                ADD CONSTRAINT connect_hooks_state_known CHECK (state IN ('waits', 'open', 'paused', 'closed')),
                ADD CONSTRAINT connect_hooks_opens_with_a_secret CHECK (state NOT IN ('open', 'paused') OR sealed IS NOT NULL),
                ADD CONSTRAINT connect_hooks_the_one_before_ends CHECK ((sealed_before IS NULL) = (before_until IS NULL)),
                ADD CONSTRAINT connect_hooks_closed_keeps_no_secret CHECK (state <> 'closed' OR (sealed IS NULL AND sealed_before IS NULL)),
                ADD CONSTRAINT connect_hooks_says_when_it_closed CHECK ((state = 'closed') = (closed_at IS NOT NULL))
            SQL);
        DB::statement("CREATE UNIQUE INDEX connect_hooks_one_of_a_source ON connect_hooks (connect_source_id) WHERE state <> 'closed'");

        // Counted by day and reason, so that whoever knocks a million times writes a handful of rows. Nothing of what came is kept.
        Schema::create('connect_hook_refusals', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_hook_id');
            $table->date('on_day');
            $table->string('why', 24);
            $table->unsignedBigInteger('times')->default(1);
            // For one that names another time than ours: by how many seconds the last one was off, before is below nought.
            $table->integer('off_by')->nullable();
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');

            $table->foreign(['connect_hook_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_hooks')->cascadeOnDelete();
            $table->unique(['connect_hook_id', 'on_day', 'why']);
            $table->index('legal_entity_id');
        });
        DB::statement("ALTER TABLE connect_hook_refusals ADD CONSTRAINT connect_hook_refusals_why_known CHECK (why IN ('not_signed', 'signed_wrongly', 'moment_missing', 'moment_off', 'not_readable'))");

        Schema::create('connect_deliveries', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_hook_id');
            $table->unsignedBigInteger('connect_source_id');
            // Its own number at the provider, as a digest: the same number is the same message.
            $table->char('once', 64);
            // The same words under another number are done again, but only so often.
            $table->char('digest', 64);
            $table->string('kind', 120);
            $table->uuid('correlation');
            // What it said, sealed, only until its work is done.
            $table->text('sealed')->nullable();
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('times')->default(1);
            $table->timestampTz('said_at')->nullable();
            $table->timestampTz('received_at', 6);
            $table->string('state', 12)->default('waiting');
            $table->string('why', 64)->nullable();
            $table->string('detail', 64)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('due_at', 6);
            $table->uuid('lease')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->string('dataset', 40)->nullable();
            $table->string('key', 191)->nullable();
            // What came of it, in numbers.
            $table->jsonb('came')->default('{}');
            $table->timestampTz('worked_at')->nullable();
            // Somebody let it be worked off again.
            $table->foreignId('again_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('again_at')->nullable();
            $table->string('again_why', 300)->nullable();

            $table->foreign(['connect_hook_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_hooks')->cascadeOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_hook_id', 'once']);
            $table->index(['connect_hook_id', 'digest', 'received_at']);
            $table->index(['connect_hook_id', 'received_at']);
            $table->index(['legal_entity_id', 'received_at']);
            $table->index(['connect_source_id', 'dataset', 'key']);
            $table->index('again_by');
        });
        DB::statement("CREATE INDEX connect_deliveries_due ON connect_deliveries (legal_entity_id, due_at) WHERE state IN ('waiting', 'working', 'held_back')");
        DB::statement(<<<'SQL'
            ALTER TABLE connect_deliveries
                ADD CONSTRAINT connect_deliveries_state_known CHECK (state IN ('waiting', 'working', 'done', 'not_for_us', 'held_back', 'set_aside', 'dropped')),
                ADD CONSTRAINT connect_deliveries_worked_or_not CHECK ((state IN ('waiting', 'working', 'held_back')) = (worked_at IS NULL)),
                ADD CONSTRAINT connect_deliveries_a_lease_while_it_is_worked CHECK ((state = 'working') = (lease IS NOT NULL) AND (lease IS NULL) = (lease_until IS NULL)),
                ADD CONSTRAINT connect_deliveries_done_keeps_no_words CHECK (state NOT IN ('done', 'not_for_us', 'dropped') OR sealed IS NULL),
                ADD CONSTRAINT connect_deliveries_says_why CHECK (state NOT IN ('held_back', 'set_aside', 'dropped', 'not_for_us') OR why IS NOT NULL),
                ADD CONSTRAINT connect_deliveries_came_counted CHECK (jsonb_typeof(came) = 'object')
            SQL);
        $this->changesKnow([...self::CHANGES, ...self::OF_A_DOOR]);
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_deliveries');
        Schema::dropIfExists('connect_hook_refusals');
        Schema::dropIfExists('connect_hooks');
        DB::table('connect_changes')->whereIn('what', self::OF_A_DOOR)->delete();
        $this->changesKnow(self::CHANGES);
    }

    /** @param  list<string>  $words */
    private function changesKnow(array $words): void
    {
        DB::statement('ALTER TABLE connect_changes DROP CONSTRAINT connect_changes_what_known');
        DB::statement("ALTER TABLE connect_changes ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('".implode("', '", $words)."'))");
    }
};
