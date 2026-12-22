<?php

declare(strict_types=1);

use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What went wrong with a product, and what this business decided to do about it.
 *
 * Both are internal records. An adverse event names a person who was hurt, so its personal half is
 * encrypted at rest, sits in columns of its own and is read only with a permission that says so. A
 * recall is a case with a history: there is no column anywhere here for a notice having been sent,
 * because nothing on this platform sends one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_adverse_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();

            // ── What anybody who may open the centre can read ──
            $table->string('reference', 64);
            $table->date('reported_on');
            $table->date('occurred_on')->nullable();
            $table->string('source', 32);
            $table->string('severity', 32);
            $table->string('state', 24)->default(ProductSafetyVocabulary::EVENT_RECORDED);
            $table->string('batch', 96)->nullable();

            // ── The person, encrypted, and masked for everybody without the permission ──
            $table->text('reporter_name')->nullable();
            $table->text('reporter_contact')->nullable();
            $table->text('patient_description')->nullable();
            $table->text('narrative')->nullable();
            $table->text('assessment')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assessed_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'reference'], 'product_adverse_events_reference_once');
            $table->index(['legal_entity_id', 'company_id']);
            $table->index('product_id');
            $table->index('jurisdiction_id');
        });

        $this->known('product_adverse_events', 'source', ProductSafetyVocabulary::EVENT_SOURCES);
        $this->known('product_adverse_events', 'severity', ProductSafetyVocabulary::SEVERITIES);
        $this->known('product_adverse_events', 'state', ProductSafetyVocabulary::EVENT_STATES);
        $this->check('product_adverse_events', 'product_adverse_events_reported_after_it_happened', <<<'SQL'
            occurred_on IS NULL OR reported_on >= occurred_on
        SQL);
        $this->check('product_adverse_events', 'product_adverse_events_assessment_is_attributed', <<<'SQL'
            state <> 'assessed' OR (assessed_by IS NOT NULL AND assessed_at IS NOT NULL)
        SQL);

        Schema::create('product_recalls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('reference', 64);
            $table->string('kind', 32);
            $table->string('title', 200);
            $table->text('reason');
            $table->string('state', 24)->default(ProductSafetyVocabulary::RECALL_OPEN);
            $table->foreignId('product_adverse_event_id')->nullable()
                ->constrained('product_adverse_events')->nullOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at');
            $table->timestampTz('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'reference'], 'product_recalls_reference_once');
            $table->index(['legal_entity_id', 'company_id']);
            $table->index('product_id');
        });

        $this->known('product_recalls', 'kind', ProductSafetyVocabulary::RECALL_KINDS);
        $this->known('product_recalls', 'state', ProductSafetyVocabulary::RECALL_STATES);
        $this->check('product_recalls', 'product_recalls_settled_on_a_date', <<<'SQL'
            (state IN ('closed', 'not_needed')) = (settled_at IS NOT NULL)
        SQL);

        Schema::create('product_recall_markets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_recall_id')->constrained('product_recalls')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_recall_id', 'jurisdiction_id'], 'product_recall_markets_once');
            $table->index('jurisdiction_id');
        });

        Schema::create('product_recall_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_recall_id')->constrained('product_recalls')->cascadeOnDelete();

            /** As printed on the pack. The mirror may never have held it. */
            $table->string('batch', 96);
            $table->foreignId('inventory_lot_id')->nullable()->constrained('inventory_lots')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_recall_id', 'batch'], 'product_recall_batches_once');
            $table->index('inventory_lot_id');
        });

        /*
         * What was decided, in order, by whom. Added to and never changed: the reason a case was
         * closed is worth nothing if the next decision can rewrite it.
         */
        Schema::create('product_recall_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_recall_id')->constrained('product_recalls')->cascadeOnDelete();
            $table->string('action', 32);
            $table->string('from_state', 24)->nullable();
            $table->string('to_state', 24)->nullable();
            $table->text('note');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at');

            $table->index('product_recall_id');
            $table->index('legal_entity_id');
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_recall_history_is_kept() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'a recall''s history is added to and never changed';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        // The words and the order, not the actor: removing a person from the platform clears their
        // id here as it does everywhere else.
        DB::statement(<<<'SQL'
            CREATE TRIGGER product_recall_events_are_kept
            BEFORE UPDATE OF product_recall_id, action, from_state, to_state, note, occurred_at
            ON product_recall_events
            FOR EACH ROW EXECUTE FUNCTION premier_recall_history_is_kept()
        SQL);

        Schema::create('product_recall_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_recall_id')->constrained('product_recalls')->cascadeOnDelete();
            $table->string('audience', 24);
            $table->char('language', 2);
            $table->text('body');
            $table->string('state', 16)->default(ProductSafetyVocabulary::TEXT_DRAFT);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('drafted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('product_recall_id');
            $table->index('legal_entity_id');
        });

        $this->known('product_recall_texts', 'audience', ProductSafetyVocabulary::TEXT_AUDIENCES);
        $this->known('product_recall_texts', 'state', ProductSafetyVocabulary::TEXT_STATES);
        $this->check('product_recall_texts', 'product_recall_texts_language_is_a_code', "language ~ '^[a-z]{2}$'");
        $this->check('product_recall_texts', 'product_recall_texts_approved_by_somebody', <<<'SQL'
            state <> 'approved' OR (approval_id IS NOT NULL AND approved_at IS NOT NULL)
        SQL);

        $this->tasks(Task::KINDS, Task::PLURAL_KINDS, Task::MUST_BE_ASSIGNED);
    }

    public function down(): void
    {
        foreach ([
            'product_recall_texts', 'product_recall_events', 'product_recall_batches',
            'product_recall_markets', 'product_recalls', 'product_adverse_events',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS premier_recall_history_is_kept()');

        DB::table('tasks')->where('kind', Task::RECALL_ACTION)->delete();

        $without = static fn (array $kinds): array => array_values(array_diff($kinds, [Task::RECALL_ACTION]));
        $this->tasks($without(Task::KINDS), $without(Task::PLURAL_KINDS), $without(Task::MUST_BE_ASSIGNED));
    }

    /**
     * Let a recall have as many things to do as it needs, each with a name on it.
     *
     * Read from the model rather than listed, so that this and the next kind to be added say the
     * same thing whichever runs last.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $plural
     * @param  list<string>  $assigned
     */
    private function tasks(array $kinds, array $plural, array $assigned): void
    {
        $quoted = static fn (array $values): string => implode(', ', array_map(static fn (string $value): string => "'{$value}'", $values));

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ({$quoted($kinds)}))");

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_a_corrective_action_names_somebody');
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_a_corrective_action_names_somebody
            CHECK (kind NOT IN ({$quoted($assigned)}) OR assigned_to IS NOT NULL)");

        DB::statement('DROP INDEX IF EXISTS tasks_one_live_per_subject_and_kind');
        DB::statement("CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind
            ON tasks (subject_type, subject_id, kind)
            WHERE subject_type IS NOT NULL
              AND state IN ('open', 'in_progress', 'blocked')
              AND kind NOT IN ({$quoted($plural)})");
    }

    /** @param  list<string>  $values */
    private function known(string $table, string $column, array $values): void
    {
        $quoted = implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));

        $this->check($table, "{$table}_{$column}_known", "{$column} IN ({$quoted})");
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
