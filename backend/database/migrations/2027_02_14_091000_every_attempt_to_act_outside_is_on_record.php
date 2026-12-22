<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every attempt to do something outside this platform, and what stopped it.
 *
 * Nothing waits in here. A row is written once the attempt is over, so there is no state in which one
 * is lined up to be tried again, and the word for having handed something over is not a word for the
 * other side having accepted it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_outward_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            // As it was asked for. One that is on no list is kept under the name it was tried by.
            $table->string('operation', 64);
            // A person, a schedule or the assistant.
            $table->string('made_by', 12);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_kind', 32)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            // Deferred to the end of the statement: an entity takes its approvals and these with it.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->noActionOnDelete();
            $table->char('payload_digest', 64)->nullable();
            // The host it would have gone to. Never a person's name.
            $table->string('destination', 190)->nullable();
            $table->string('state', 16);
            $table->jsonb('reasons')->default(DB::raw("'[]'::jsonb"));
            $table->timestampTz('attempted_at');
            $table->timestamps();

            $table->index(['legal_entity_id', 'attempted_at'], 'legal_outward_attempts_by_entity');
            $table->index(['subject_kind', 'subject_id'], 'legal_outward_attempts_by_subject');
            $table->index('company_id');
            $table->index('actor_id');
            $table->index('approval_id');
        });

        foreach ([
            'legal_outward_attempts_made_by_known' => "made_by in ('person', 'schedule', 'assistant')",
            'legal_outward_attempts_state_known' => "state in ('blocked', 'handed_over', 'unknown')",
            'legal_outward_attempts_blocked_says_why' => "state <> 'blocked' or reasons <> '[]'::jsonb",
            // What went out went out on one approval, asked for by a person.
            'legal_outward_attempts_out_on_an_approval' => "state = 'blocked' or (approval_id is not null and payload_digest is not null and made_by = 'person')",
            'legal_outward_attempts_digest_is_hex' => "payload_digest is null or payload_digest ~ '^[0-9a-f]{64}$'",
        ] as $name => $condition) {
            DB::statement("ALTER TABLE legal_outward_attempts ADD CONSTRAINT {$name} CHECK ({$condition})");
        }

        DB::statement('CREATE UNIQUE INDEX legal_outward_attempts_an_approval_goes_out_once ON legal_outward_attempts (approval_id) WHERE state <> \'blocked\'');

        // What a person did outside after it was allowed: signed, paid, handed over or carried out. It is
        // on record only with the paper that shows it and the approval it was done on.
        Schema::create('legal_outward_outcomes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('operation', 64);
            $table->string('subject_kind', 32);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('approval_id')->unique()->constrained('approvals')->noActionOnDelete();
            $table->char('payload_digest', 64);
            $table->foreignId('evidence_document_id')->constrained('legal_documents')->noActionOnDelete();
            $table->char('evidence_sha256', 64);
            $table->date('done_on');
            $table->string('reference', 160)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'done_on'], 'legal_outward_outcomes_by_entity');
            $table->index(['subject_kind', 'subject_id'], 'legal_outward_outcomes_by_subject');
            $table->index('company_id');
            $table->index('evidence_document_id');
            $table->index('recorded_by');
        });

        foreach ([
            'legal_outward_outcomes_operation_known' => "operation in ('pay', 'sign_a_contract', 'act_for_the_company', 'share_a_document')",
            'legal_outward_outcomes_digests_are_hex' => "payload_digest ~ '^[0-9a-f]{64}$' and evidence_sha256 ~ '^[0-9a-f]{64}$'",
        ] as $name => $condition) {
            DB::statement("ALTER TABLE legal_outward_outcomes ADD CONSTRAINT {$name} CHECK ({$condition})");
        }

        // Work for a person: find out what became of something no answer came to.
        $this->taskKinds(static fn (array $kinds): array => array_values(array_unique([...$kinds, 'outward_answer'])));
    }

    public function down(): void
    {
        DB::table('tasks')->where('kind', '=', 'outward_answer')->delete();
        $this->taskKinds(static fn (array $kinds): array => array_values(array_diff($kinds, ['outward_answer'])));

        Schema::dropIfExists('legal_outward_outcomes');
        Schema::dropIfExists('legal_outward_attempts');
    }

    /**
     * The list as it stands, extended. Several migrations add to it, and one that wrote the whole of it
     * would drop whatever a neighbour had added.
     *
     * @param  callable(list<string>): list<string>  $change
     */
    private function taskKinds(callable $change): void
    {
        $definition = (string) DB::scalar(<<<'SQL'
            SELECT pg_get_constraintdef(oid) FROM pg_constraint
             WHERE conrelid = 'tasks'::regclass AND conname = 'tasks_kind_known'
        SQL);
        preg_match_all("/'([a-z_]+)'/", $definition, $found);

        if ($found[1] === []) {
            throw new RuntimeException('tasks_kind_known names no kinds; refusing to replace it with a guess.');
        }

        $kinds = $change(array_values(array_unique($found[1])));

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_kind_known');
        DB::statement(sprintf(
            'ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN (%s))',
            implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds)),
        ));
    }
};
