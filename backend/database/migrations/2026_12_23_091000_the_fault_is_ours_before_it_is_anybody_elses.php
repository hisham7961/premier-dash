<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's own error store, which the dashboard's explorer reads.
 *
 * The owner asked for a Sentry connection and an error explorer. Those could be the same thing — a
 * screen that calls Sentry's API — but they should not be, for two reasons that both matter here.
 *
 * **The explorer has to work when Sentry is off.** The owner may never paste a key, may pause
 * reporting, or may be looking at a fault that happened before monitoring was turned on. An
 * explorer that is a window onto somebody else's service is an explorer that is empty on the day it
 * is most needed.
 *
 * **The data should not have to leave to be read.** This platform holds customer names, invoice
 * numbers, commercial figures and the hostname of a production Odoo. Capturing here first means the
 * owner reads the WHOLE fault, with its context intact, inside their own system — and only a
 * scrubbed summary is forwarded, if they allowed forwarding at all. The alternative is to send
 * everything out and read it back, which is the one shape the owner has ruled out repeatedly.
 *
 * ## Grouped by fingerprint, not listed
 *
 * One deploy's worth of a single broken query is thousands of rows, and a list of thousands of
 * identical rows tells the owner less than one row saying "this, 4,000 times, since Tuesday".
 * `fingerprint` is computed from the exception class, the normalised message and the top frame of
 * the application's own code — not the full trace, which differs between two instances of the same
 * fault, and not the raw message, which carries ids that differ per request.
 *
 * ## Nothing in here is trusted to be clean
 *
 * `context` is whatever was in scope when the fault was raised, so it is written by the capturer
 * after scrubbing and is never rendered as HTML. The columns a reader sorts and groups by are
 * separate from it, so the explorer never has to parse the payload to draw a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_error_groups', function (Blueprint $table): void {
            $table->id();

            // The identity of a fault, not of an occurrence.
            $table->string('fingerprint', 64)->unique();

            $table->string('surface', 16);          // api | web | mobile | worker | scheduler
            $table->string('kind', 160);            // the exception class, or a client error name
            $table->text('title');                  // the normalised message, scrubbed
            $table->string('top_frame', 512)->nullable();

            $table->unsignedBigInteger('occurrences')->default(0);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');

            /*
             * Which release each end of the window was on. An owner asking "did we break this on
             * Tuesday" is asking a question about a deploy, and a group that cannot answer it sends
             * them to the git log with a timestamp.
             */
            $table->string('first_seen_release', 64)->nullable();
            $table->string('last_seen_release', 64)->nullable();

            // How many distinct people hit it. A fault one person hits forty times and a fault
            // forty people hit once are different problems with the same count.
            $table->unsignedInteger('affected_users')->default(0);

            /*
             * Triage, by a person. Deliberately not derived: "we know about this one" is a
             * judgement, and a status a machine moved is a status nobody trusts.
             */
            $table->string('state', 16)->default('open');   // open | acknowledged | resolved | ignored
            $table->foreignId('state_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('state_changed_at')->nullable();
            $table->text('state_note')->nullable();

            // Set when, and only when, this group was actually accepted by the provider.
            $table->string('forwarded_event_id', 64)->nullable();
            $table->timestampTz('forwarded_at')->nullable();

            $table->timestampsTz();

            $table->index(['state', 'last_seen_at']);
            $table->index(['surface', 'last_seen_at']);
        });

        Schema::create('platform_error_events', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('platform_error_group_id')
                ->constrained('platform_error_groups')
                ->cascadeOnDelete();

            $table->timestampTz('occurred_at');
            $table->string('release', 64)->nullable();

            /*
             * Who hit it, where that is known and the owner allows it to be recorded. Nullable and
             * ON DELETE SET NULL: a staff member leaving must not take the fault they found with
             * them, and must not block their own deletion either.
             */
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Which company's screen it happened on, for a platform where the answer matters.
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();

            $table->string('route', 255)->nullable();
            $table->string('method', 10)->nullable();
            $table->unsignedSmallInteger('status')->nullable();

            /*
             * The scrubbed context: the stack trace through the application's own frames, the
             * client's platform and version, and whatever the capturer's policy allowed. Never
             * rendered as HTML, never used for grouping, never read to draw a list.
             */
            $table->jsonb('context')->default(DB::raw("'{}'::jsonb"));

            $table->timestampTz('created_at')->nullable();

            $table->index(['platform_error_group_id', 'occurred_at']);
            $table->index('occurred_at');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_surface_known
            CHECK (surface IN ('api', 'web', 'mobile', 'worker', 'scheduler'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_state_known
            CHECK (state IN ('open', 'acknowledged', 'resolved', 'ignored'))
        SQL);

        /*
         * A state that is not `open` was moved by somebody. Triage is a judgement and the point of
         * recording it is that the owner can see who made it — a group that says "resolved" and
         * cannot say who resolved it is worse than one that says nothing.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_somebody_triaged_this
            CHECK (
                state = 'open'
                OR (state_changed_by IS NOT NULL AND state_changed_at IS NOT NULL)
            )
        SQL);

        // A window has two ends and they are in order.
        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_a_window_runs_forwards
            CHECK (last_seen_at >= first_seen_at)
        SQL);

        /*
         * A group with occurrences recorded has at least one, and one with none is a group that was
         * created by something other than a fault happening.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_a_group_is_at_least_one_fault
            CHECK (occurrences >= 1)
        SQL);

        // Forwarded means the provider accepted it and gave an id back.
        DB::statement(<<<'SQL'
            ALTER TABLE platform_error_groups
            ADD CONSTRAINT platform_error_groups_forwarded_means_accepted
            CHECK (
                (forwarded_event_id IS NULL AND forwarded_at IS NULL)
                OR (forwarded_event_id IS NOT NULL AND forwarded_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE platform_error_groups IS
            'One fault, however many times it happened. Captured by this platform itself so the '
            'dashboard''s error explorer works whether or not an outside monitoring service is '
            'connected, and so the owner reads the whole fault inside their own system while only a '
            'scrubbed summary is ever forwarded. Grouped by a fingerprint of the exception class, '
            'the normalised message and the top application frame — not the raw message, whose ids '
            'differ per request, and not the full trace, which differs between instances of one fault.'
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE platform_error_events IS
            'One occurrence of a fault, with the scrubbed context that was in scope. Written by the '
            'capturer after its privacy policy has been applied; never rendered as HTML and never '
            'read to draw a list — the columns the explorer sorts and groups by are separate from it.'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_error_events');
        Schema::dropIfExists('platform_error_groups');
    }
};
