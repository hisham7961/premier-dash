<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An account knows how far somebody let its right reach, since when a reading with what it holds now worked, and which
 * version it was read by before. What asking may cost in a month is said by one person and approved by another, and what
 * was asked is counted before it is asked.
 */
return new class extends Migration
{
    private const BEFORE = ['drafted', 'settings_changed', 'secret_given', 'secret_taken_back', 'right_ended', 'right_too_wide', 'sources_looked_for', 'source_given', 'source_given_back', 'source_says_otherwise', 'door_made', 'door_secret_changed', 'door_paused', 'door_opened', 'door_closed'];

    private const NEW = ['tested', 'activated', 'paused', 'resumed', 'right_renewed', 'right_beyond', 'rights_allowed', 'version_moved', 'version_back', 'disconnected', 'retired', 'proof_confirmed', 'budget_proposed', 'budget_approved', 'budget_ended'];

    public function up(): void
    {
        Schema::table('connect_accounts', static function (Blueprint $table): void {
            // What the provider said the right reaches and somebody agreed to. Empty until it was told once.
            $table->jsonb('rights_allowed')->nullable();
            // A page was read with this right, these settings and this version. Empty again as soon as one of them is another.
            $table->timestampTz('proven_at')->nullable();
            $table->unsignedInteger('version_before')->nullable();
        });
        DB::statement("ALTER TABLE connect_accounts
            ADD CONSTRAINT connect_accounts_rights_listed CHECK (rights_allowed IS NULL OR jsonb_typeof(rights_allowed) = 'array'),
            ADD CONSTRAINT connect_accounts_another_version_before CHECK (version_before IS NULL OR version_before <> manifest_version)");
        $this->changesKnow([...self::BEFORE, ...self::NEW]);

        Schema::create('connect_budgets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_account_id');
            $table->foreign(['connect_account_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            $table->unsignedInteger('version');
            // For one month of the calendar.
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('state', 12)->default('proposed');
            $table->string('why', 500);
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('proposed_at')->useCurrent();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('approval_id')->nullable();
            $table->foreign('approval_id')->references('id')->on('approvals')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['connect_account_id', 'version']);
            $table->index(['connect_account_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('proposed_by');
            $table->index('approved_by');
            $table->index('ended_by');
            $table->index('approval_id');
        });
        DB::statement("ALTER TABLE connect_budgets
            ADD CONSTRAINT connect_budgets_state_known CHECK (state IN ('proposed', 'approved', 'refused', 'ended')),
            ADD CONSTRAINT connect_budgets_a_sum CHECK (amount > 0),
            ADD CONSTRAINT connect_budgets_by_somebody_else CHECK (state <> 'approved' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL AND approved_by <> proposed_by))");
        DB::statement("CREATE UNIQUE INDEX connect_budgets_one_in_force ON connect_budgets (connect_account_id) WHERE state = 'approved'");
        DB::statement("CREATE UNIQUE INDEX connect_budgets_one_asked_for ON connect_budgets (connect_account_id) WHERE state = 'proposed'");

        Schema::create('connect_spendings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_account_id');
            $table->foreign(['connect_account_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            // Its first day, by the clock of the world: most providers bill by that one.
            $table->date('month');
            $table->char('currency', 3);
            $table->unsignedInteger('questions')->default(0);
            // Worked out from the price the connector names. Never what the provider billed.
            $table->decimal('amount', 14, 6)->default(0);
            $table->timestampsTz();

            $table->unique(['connect_account_id', 'month', 'currency']);
            $table->index(['connect_account_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
        DB::statement('ALTER TABLE connect_spendings
            ADD CONSTRAINT connect_spendings_nothing_less CHECK (amount >= 0),
            ADD CONSTRAINT connect_spendings_a_month CHECK (extract(day from month) = 1)');
        DB::statement("CREATE INDEX connect_secrets_that_end ON connect_secrets (ends_at) WHERE ended_at IS NULL AND ends_at IS NOT NULL AND key <> 'short'");
        DB::statement("CREATE INDEX connect_sources_given_by_key ON connect_sources (kind, key) WHERE state = 'given'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS connect_sources_given_by_key');
        DB::statement('DROP INDEX IF EXISTS connect_secrets_that_end');
        Schema::dropIfExists('connect_spendings');
        Schema::dropIfExists('connect_budgets');
        DB::table('connect_changes')->whereIn('what', self::NEW)->delete();
        $this->changesKnow(self::BEFORE);
        DB::statement('ALTER TABLE connect_accounts DROP CONSTRAINT IF EXISTS connect_accounts_rights_listed, DROP CONSTRAINT IF EXISTS connect_accounts_another_version_before');
        Schema::table('connect_accounts', static function (Blueprint $table): void {
            $table->dropColumn(['rights_allowed', 'proven_at', 'version_before']);
        });
    }

    /** @param  list<string>  $words */
    private function changesKnow(array $words): void
    {
        DB::statement('ALTER TABLE connect_changes DROP CONSTRAINT connect_changes_what_known');
        DB::statement("ALTER TABLE connect_changes ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('".implode("', '", $words)."'))");
    }
};
