<?php

declare(strict_types=1);

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\CompanyMailbox;
use App\Models\LegalCorrespondenceDraft;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a letter asks for, what we mean to answer, and who agreed to the exact words.
 *
 * The register held a letter and its states. It did not hold the answer, so an approval covered a
 * subject line and nothing a person would actually send.
 *
 *  - A reply has a text. Each saving of it is a new version, and a saved version is never changed:
 *    an approval names one by its hash, and the trail has to be able to show it again.
 *  - What the authority asked for is a list, and each item is found, known to be missing, or still
 *    to be looked for.
 *  - A period ("within 30 days of receipt") is kept as the letter gives it beside the date that was
 *    counted from it, so that a person can check the counting.
 *  - A task taken from a letter is closed on something: a note or a document.
 *  - A company's mailbox is read only after somebody authorised that, per company. There is no
 *    connector yet, and no credential is ever stored here.
 */
return new class extends Migration
{
    private const DAY_TYPES = ['calendar', 'working', 'unstated'];

    private const RUNS_FROM = ['receipt', 'issue', 'unstated'];

    /** What a person looks for a letter by. */
    private const SEARCHED = ['subject', 'subject_ar', 'authority_reference', 'requested_action'];

    public function up(): void
    {
        $this->letRowsGo();
        $this->keepHowADeadlineWasReached();
        $this->createDrafts();
        $this->createRequirements();
        $this->letALetterGiveWork();
        $this->createMailboxes();

        foreach (self::SEARCHED as $column) {
            DB::statement(sprintf(
                'CREATE INDEX legal_correspondence_%1$s_trgm_index ON legal_correspondence USING gin (%1$s gin_trgm_ops)',
                $column,
            ));
        }
    }

    public function down(): void
    {
        foreach (self::SEARCHED as $column) {
            DB::statement('DROP INDEX IF EXISTS legal_correspondence_'.$column.'_trgm_index');
        }

        Schema::dropIfExists('company_mailboxes');

        DB::statement('DELETE FROM tasks WHERE kind = '.self::quoted([Task::CORRESPONDENCE_ACTION]));
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_some_work_closes_on_evidence');
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_completion_document_foreign');
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn(['completion_note', 'completion_document_id']);
        });
        $this->rebuildTaskKinds(
            array_values(array_diff(Task::KINDS, [Task::CORRESPONDENCE_ACTION])),
            array_values(array_diff(Task::PLURAL_KINDS, [Task::CORRESPONDENCE_ACTION])),
        );

        Schema::dropIfExists('legal_correspondence_requirements');
        Schema::dropIfExists('legal_correspondence_drafts');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_correspondence_drafts_stay_as_written();');

        // Where the period was read is kept beside a deadline somebody read, and this is no longer one.
        DB::statement("
            UPDATE legal_correspondence
            SET response_due_state = 'not_read', response_due_citation = NULL, response_due_confidence = NULL
            WHERE response_due_state = 'period_not_counted'
        ");

        foreach (['period_is_whole', 'uncounted_period_is_stated', 'stated_amount_has_a_currency'] as $constraint) {
            DB::statement('ALTER TABLE legal_correspondence DROP CONSTRAINT IF EXISTS legal_correspondence_'.$constraint);
        }

        $this->replaceCheck('legal_correspondence', 'legal_correspondence_deadline_state_known', sprintf(
            'response_due_state IN (%s)',
            self::quoted(array_values(array_diff(CorrespondenceVocabulary::DEADLINE_STATES, [CorrespondenceVocabulary::DEADLINE_NOT_COUNTED]))),
        ));

        Schema::table('legal_correspondence', function (Blueprint $table): void {
            $table->dropColumn([
                'response_period_days', 'response_period_day_type', 'response_period_runs_from',
                'stated_amount', 'stated_currency',
            ]);
        });
    }

    /**
     * Two foreign keys and two checks that would have refused an ordinary deletion.
     *
     * `ON DELETE SET NULL` on a pair of columns empties both, and the second is the legal person,
     * which may not be empty: removing a letter's document, or the letter a reply answers, failed on
     * that. Only the first is emptied now. And a check that a review names its reviewer refused the
     * deletion of that person's account. A review keeps its moment when the account goes.
     */
    private function letRowsGo(): void
    {
        foreach ([
            'legal_correspondence_document_foreign' => ['legal_document_id', 'legal_documents'],
            'legal_correspondence_parent_foreign' => ['replies_to_id', 'legal_correspondence'],
        ] as $name => [$column, $target]) {
            DB::statement('ALTER TABLE legal_correspondence DROP CONSTRAINT '.$name);
            DB::statement(sprintf(
                'ALTER TABLE legal_correspondence ADD CONSTRAINT %1$s FOREIGN KEY (%2$s, legal_entity_id)
                 REFERENCES %3$s (id, legal_entity_id) ON DELETE SET NULL (%2$s)',
                $name,
                $column,
                $target,
            ));
        }

        foreach ([
            'legal_correspondence_action_review_is_attributed' => 'requested_action_reviewed',
            'legal_correspondence_deadline_review_is_attributed' => 'response_due_reviewed',
        ] as $name => $column) {
            $this->replaceCheck('legal_correspondence', $name, sprintf('%1$s_by IS NULL OR %1$s_at IS NOT NULL', $column));
        }
    }

    private function keepHowADeadlineWasReached(): void
    {
        Schema::table('legal_correspondence', function (Blueprint $table): void {
            $table->unsignedSmallInteger('response_period_days')->nullable();
            $table->string('response_period_day_type', 16)->nullable();
            $table->string('response_period_runs_from', 16)->nullable();

            // What the letter itself puts a figure on: an assessment, a fine, a fee. Never an estimate.
            $table->decimal('stated_amount', 20, 6)->nullable();
            $table->string('stated_currency', 3)->nullable();
        });

        $this->replaceCheck('legal_correspondence', 'legal_correspondence_deadline_state_known', sprintf(
            'response_due_state IN (%s)', self::quoted(CorrespondenceVocabulary::DEADLINE_STATES),
        ));

        $this->check('legal_correspondence', 'legal_correspondence_period_is_whole', sprintf('
            (response_period_days IS NULL AND response_period_day_type IS NULL AND response_period_runs_from IS NULL)
            OR (response_period_days > 0 AND response_period_day_type IN (%s) AND response_period_runs_from IN (%s))
        ', self::quoted(self::DAY_TYPES), self::quoted(self::RUNS_FROM)));

        $this->check('legal_correspondence', 'legal_correspondence_uncounted_period_is_stated', sprintf(
            "response_due_state <> '%s' OR response_period_days IS NOT NULL",
            CorrespondenceVocabulary::DEADLINE_NOT_COUNTED,
        ));

        $this->check('legal_correspondence', 'legal_correspondence_stated_amount_has_a_currency', '
            (stated_amount IS NULL) = (stated_currency IS NULL) AND (stated_amount IS NULL OR stated_amount > 0)
        ');
    }

    private function createDrafts(): void
    {
        Schema::create('legal_correspondence_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_correspondence_id');
            $table->unsignedSmallInteger('version');

            // Put together by the platform from what is on file, or written by a person.
            $table->string('method', 16);
            $table->string('method_version', 16)->nullable();

            // The paragraphs in order, each with what it rests on and whether that held when it was
            // saved. A snapshot: the files it cites are named by version and hash.
            $table->jsonb('paragraphs');
            $table->char('text_sha256', 64);
            $table->unsignedSmallInteger('unsupported')->default(0);
            $table->unsignedSmallInteger('gaps')->default(0);

            $table->foreignId('authored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('authored_at');

            $table->unique(['legal_correspondence_id', 'version'], 'legal_correspondence_drafts_version_unique');
            $table->index('legal_entity_id', 'legal_correspondence_drafts_by_entity');
        });

        $this->belongsToALetter('legal_correspondence_drafts');

        $this->check('legal_correspondence_drafts', 'legal_correspondence_drafts_method_known', sprintf(
            'method IN (%s)', self::quoted(LegalCorrespondenceDraft::METHODS),
        ));

        $this->check('legal_correspondence_drafts', 'legal_correspondence_drafts_has_paragraphs', "
            jsonb_typeof(paragraphs) = 'array' AND jsonb_array_length(paragraphs) > 0
        ");

        // Everything but the author's account, which may be deleted from under it.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_correspondence_drafts_stay_as_written() RETURNS trigger AS $$
            BEGIN
                IF ROW(NEW.legal_entity_id, NEW.legal_correspondence_id, NEW.version, NEW.method, NEW.method_version,
                       NEW.paragraphs, NEW.text_sha256, NEW.unsupported, NEW.gaps, NEW.authored_at)
                   IS DISTINCT FROM
                   ROW(OLD.legal_entity_id, OLD.legal_correspondence_id, OLD.version, OLD.method, OLD.method_version,
                       OLD.paragraphs, OLD.text_sha256, OLD.unsupported, OLD.gaps, OLD.authored_at)
                THEN
                    RAISE EXCEPTION 'a saved draft stays as it was written; a change is a new version'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_correspondence_drafts_stay_as_written
                BEFORE UPDATE ON legal_correspondence_drafts
                FOR EACH ROW EXECUTE FUNCTION legal_correspondence_drafts_stay_as_written();
        SQL);
    }

    private function createRequirements(): void
    {
        Schema::create('legal_correspondence_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_correspondence_id');

            $table->string('title', 255);
            $table->string('title_ar', 255)->nullable();
            $table->boolean('is_required')->default(true);
            $table->string('state', 16)->default(LegalCorrespondenceRequirement::OUTSTANDING);
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->text('note')->nullable();

            // Where the letter asks for it, in the letter's own words.
            $table->text('quote')->nullable();
            $table->unsignedSmallInteger('cited_page')->nullable();
            $table->unsignedInteger('cited_line')->nullable();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestamps();

            $table->index('legal_correspondence_id', 'legal_correspondence_requirements_by_letter');
            $table->index('legal_document_id', 'legal_correspondence_requirements_by_document');
            $table->index('legal_entity_id', 'legal_correspondence_requirements_by_entity');
        });

        $this->belongsToALetter('legal_correspondence_requirements');
        $this->pinnedDocument('legal_correspondence_requirements', 'legal_correspondence_requirements_document_foreign', 'legal_document_id');

        $this->check('legal_correspondence_requirements', 'legal_correspondence_requirements_state_known', sprintf(
            'state IN (%s)', self::quoted(LegalCorrespondenceRequirement::STATES),
        ));

        // Found means a document is named, and naming one is the only way to be found.
        $this->check('legal_correspondence_requirements', 'legal_correspondence_requirements_found_names_a_document', sprintf(
            "(state = '%s') = (legal_document_id IS NOT NULL)", LegalCorrespondenceRequirement::SATISFIED,
        ));

        $this->check('legal_correspondence_requirements', 'legal_correspondence_requirements_decision_is_dated', sprintf(
            "state = '%s' OR decided_at IS NOT NULL", LegalCorrespondenceRequirement::OUTSTANDING,
        ));

        $this->check('legal_correspondence_requirements', 'legal_correspondence_requirements_title_is_not_blank', "btrim(title) <> ''");
    }

    private function letALetterGiveWork(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->text('completion_note')->nullable();
            $table->unsignedBigInteger('completion_document_id')->nullable();
            $table->index('completion_document_id', 'tasks_by_completion_document');
        });

        $this->pinnedDocument('tasks', 'tasks_completion_document_foreign', 'completion_document_id');

        $this->rebuildTaskKinds(Task::KINDS, Task::PLURAL_KINDS);

        $this->check('tasks', 'tasks_some_work_closes_on_evidence', sprintf("
            state <> 'done' OR kind NOT IN (%s)
            OR completion_document_id IS NOT NULL OR btrim(coalesce(completion_note, '')) <> ''
        ", self::quoted(Task::CLOSES_ON_EVIDENCE)));
    }

    /**
     * Read from the model rather than written out again, so that whichever migration adds a kind
     * last leaves all of them allowed.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $plural
     */
    private function rebuildTaskKinds(array $kinds, array $plural): void
    {
        $this->replaceCheck('tasks', 'tasks_kind_known', sprintf('kind IN (%s)', self::quoted($kinds)));

        DB::statement('DROP INDEX IF EXISTS tasks_one_live_per_subject_and_kind');
        DB::statement(sprintf(
            'CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind ON tasks (subject_type, subject_id, kind)
             WHERE subject_type IS NOT NULL AND state IN (%s) AND kind NOT IN (%s)',
            self::quoted(Task::LIVE),
            self::quoted($plural),
        ));
    }

    private function createMailboxes(): void
    {
        Schema::create('company_mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('address', 255);
            $table->string('state', 16)->default(CompanyMailbox::AUTHORISED);

            $table->foreignId('authorised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('authorised_at');
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index('company_id', 'company_mailboxes_by_company');
        });

        DB::statement(sprintf(
            "CREATE UNIQUE INDEX company_mailboxes_one_authorised ON company_mailboxes (company_id) WHERE state = '%s'",
            CompanyMailbox::AUTHORISED,
        ));

        $this->check('company_mailboxes', 'company_mailboxes_state_known', sprintf('state IN (%s)', self::quoted(CompanyMailbox::STATES)));
        $this->check('company_mailboxes', 'company_mailboxes_withdrawal_is_dated', sprintf(
            "(state = '%s') = (withdrawn_at IS NOT NULL)", CompanyMailbox::WITHDRAWN,
        ));
        $this->check('company_mailboxes', 'company_mailboxes_address_is_not_blank', "btrim(address) <> ''");
    }

    private function belongsToALetter(string $table): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_letter_foreign FOREIGN KEY (legal_correspondence_id, legal_entity_id)
             REFERENCES legal_correspondence (id, legal_entity_id) ON DELETE CASCADE',
            $table,
        ));
    }

    /**
     * A document of the same legal person. No action on delete, so that something resting on a
     * document keeps it, while the end of the legal person still takes both.
     */
    private function pinnedDocument(string $table, string $name, string $column): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id)',
            $table,
            $name,
            $column,
        ));
    }

    private function replaceCheck(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $table, $name));
        $this->check($table, $name, $expression);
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

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }
};
