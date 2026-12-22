<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a notice needs before anybody can say it was acted on, or that it arrived.
 *
 * `read_at` says a screen was opened. It does not say that somebody took the thing on, and an
 * escalation built on it would stop the moment a reader scrolled past. So acknowledging is its own
 * act, with a person and a time, and a notice carries the level it was raised at.
 *
 * `push_result` holds one word about one channel, overwritten by whatever happened last. A
 * delivery is a row of its own here: which channel, when, what came of it and what the provider
 * gave back. "We queued it" and "it was accepted" stop being the same sentence.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const OUTCOMES = [
        'accepted', 'quiet_hours', 'dead_address', 'no_address',
        'not_configured', 'not_permitted', 'failed',
    ];

    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            /*
             * The legal person a notice is about, when it is about one. Cascading and not nulling:
             * a notice whose entity went away would otherwise become one that is about nobody, and
             * a notice about nobody is shown to everybody who holds the type's permission.
             */
            $table->foreignId('legal_entity_id')->nullable()->after('company_id')
                ->constrained('legal_entities')->cascadeOnDelete();

            $table->unsignedSmallInteger('level')->default(1)->after('severity');

            $table->timestampTz('acknowledged_at')->nullable()->after('read_at');
            $table->foreignId('acknowledged_by')->nullable()->after('acknowledged_at')
                ->constrained('users')->nullOnDelete();

            $table->index('legal_entity_id', 'notifications_by_legal_entity');
            $table->index('acknowledged_by', 'notifications_by_acknowledger');

            // The escalation pass asks for one type's unanswered notices older than a moment.
            $table->index(['type', 'level', 'created_at'], 'notifications_unanswered_by_type');

            // Answering a notice answers it for everybody who was told, so the rows are found by
            // the event and not by the person.
            $table->index('dedupe_key', 'notifications_by_event');
        });

        $this->check('notifications', 'notifications_level_is_on_the_ladder', 'level BETWEEN 1 AND 2');

        $this->check('notifications', 'notifications_an_answer_has_a_time', '
            acknowledged_by IS NULL OR acknowledged_at IS NOT NULL
        ');

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_id')->constrained('notifications')->cascadeOnDelete();
            $table->string('channel', 16);
            $table->string('driver', 32);
            $table->string('outcome', 24);

            // What the provider returned for it: a message name, never the address it went to.
            $table->string('receipt', 191)->nullable();
            $table->string('detail', 191)->nullable();
            $table->timestampTz('attempted_at');

            $table->index(['notification_id', 'channel'], 'notification_deliveries_by_notice');
            $table->index(['attempted_at', 'channel', 'outcome'], 'notification_deliveries_by_time');
        });

        $this->check('notification_deliveries', 'notification_deliveries_outcome_known', sprintf(
            'outcome IN (%s)', implode(', ', array_map(static fn (string $o): string => "'{$o}'", self::OUTCOMES)),
        ));

        // A receipt is what a provider gives for something it took. One beside a refusal would be
        // a claim that both happened.
        $this->check('notification_deliveries', 'notification_deliveries_a_receipt_is_for_an_acceptance', "
            receipt IS NULL OR outcome = 'accepted'
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');

        DB::statement('ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_level_is_on_the_ladder');
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_an_answer_has_a_time');

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_by_legal_entity');
            $table->dropIndex('notifications_by_acknowledger');
            $table->dropIndex('notifications_unanswered_by_type');
            $table->dropIndex('notifications_by_event');
            $table->dropConstrainedForeignId('legal_entity_id');
            $table->dropConstrainedForeignId('acknowledged_by');
            $table->dropColumn(['level', 'acknowledged_at']);
        });
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)', $table, $name, $expression));
    }
};
