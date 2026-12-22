<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Records\RecordVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The records behind every compliance module: one table, and a declaration per kind.
 *
 * A trademark, an insurance policy, a processing activity and a work permit share almost
 * everything that matters here: they belong to one legal entity, they have a status, a few dates
 * that run out, a source document and an owner. What differs is a handful of fields, and those are
 * declared in `RecordKindRegistry`. A table per kind would be thirty tables with thirty scopes,
 * thirty retention rules and thirty places to forget one of them.
 *
 * What the database can hold, it holds:
 *
 * - The dates every reader sorts by are columns, not JSON. A deadline inside a document is a
 *   deadline no index and no calendar can find.
 * - Money is `compliance_record_amounts`, one row per figure with its own currency, because a
 *   policy has a limit and a premium and they are not the same money.
 * - Names and contact details of people are in `personal_data`, encrypted by the application, apart
 *   from `data`. A record that holds any must say until when, and erasing them leaves the row and
 *   the moment they went.
 * - A link between two records is a row with both ends in the same legal entity, so an agreement of
 *   one company can never be cited by another's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            $table->string('module_key', 48);
            $table->string('kind', 48);
            $table->unsignedBigInteger('parent_record_id')->nullable();

            $table->string('label', 255);
            $table->string('label_ar', 255)->nullable();
            $table->string('reference', 128)->nullable();

            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();
            $table->string('activity_code', 64)->nullable();

            $table->string('status', 16)->default(RecordVocabulary::ACTIVE);

            // The declared fields that describe the thing, never a person.
            $table->jsonb('data')->default('{}');

            // The declared fields that describe a person. Ciphertext: a query, a dump or a log line
            // that reaches this column reaches nothing readable.
            $table->text('personal_data')->nullable();
            $table->timestampTz('personal_data_erased_at')->nullable();
            $table->date('retain_until')->nullable();

            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('due_on')->nullable();
            $table->date('review_on')->nullable();

            // Two moments, never one. When a thing happened and when somebody learnt of it are
            // different clocks, and the statutory one usually runs from the second.
            $table->timestampTz('occurred_at')->nullable();
            $table->timestampTz('known_at')->nullable();

            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Whether a person has confirmed a record a machine read out of a document.
            $table->string('provenance', 16)->default(RecordVocabulary::ENTERED);
            $table->string('citation', 255)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();

            // The decision asked for on this record. Who decided, when and why is the approval's own,
            // read from it each time: a copy here would go on saying "approved" after it stopped.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->timestampTz('superseded_at')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_records_id_entity_unique');
            $table->index(['legal_entity_id', 'module_key', 'kind', 'status'], 'compliance_records_by_kind');
            $table->index(['legal_entity_id', 'ends_on'], 'compliance_records_by_end');
            $table->index(['legal_entity_id', 'due_on'], 'compliance_records_by_due');
            $table->index(['legal_entity_id', 'review_on'], 'compliance_records_by_review');
            $table->index('parent_record_id', 'compliance_records_by_parent');
        });

        DB::statement('ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_parent_foreign '
            .'FOREIGN KEY (parent_record_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id)');
        DB::statement('ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_supersedes_foreign '
            .'FOREIGN KEY (supersedes_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id)');
        DB::statement('ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_superseded_by_foreign '
            .'FOREIGN KEY (superseded_by_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id)');
        DB::statement('ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_document_foreign '
            .'FOREIGN KEY (legal_document_id, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id) ON DELETE RESTRICT');

        // Erasing what has outlived its retention looks for exactly these rows, across entities.
        DB::statement('CREATE INDEX compliance_records_to_erase ON compliance_records (retain_until) WHERE personal_data IS NOT NULL');

        // A version chain is a line: two successors of one row would leave two current versions.
        DB::statement('CREATE UNIQUE INDEX compliance_records_one_successor ON compliance_records (supersedes_id) WHERE supersedes_id IS NOT NULL');

        $this->check('compliance_records', 'compliance_records_status_known',
            'status IN ('.self::quoted(RecordVocabulary::STATUSES).')');
        $this->check('compliance_records', 'compliance_records_provenance_known',
            'provenance IN ('.self::quoted(RecordVocabulary::PROVENANCES).')');
        $this->check('compliance_records', 'compliance_records_is_named', "btrim(label) <> '' AND (label_ar IS NULL OR btrim(label_ar) <> '')");
        $this->check('compliance_records', 'compliance_records_data_is_an_object', "jsonb_typeof(data) = 'object'");

        $this->check('compliance_records', 'compliance_records_period_ordered',
            'ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on');
        $this->check('compliance_records', 'compliance_records_known_after_it_happened',
            'known_at IS NULL OR occurred_at IS NULL OR known_at >= occurred_at');

        // Personal data states how long it may be kept, or it is not kept at all.
        $this->check('compliance_records', 'compliance_records_personal_data_has_an_end',
            'personal_data IS NULL OR retain_until IS NOT NULL');
        $this->check('compliance_records', 'compliance_records_erased_means_gone',
            'personal_data_erased_at IS NULL OR personal_data IS NULL');

        // What a machine read from a document says where it read it, and how sure it was.
        $this->check('compliance_records', 'compliance_records_an_extract_cites_its_passage', "
            provenance <> 'extracted' OR (citation IS NOT NULL AND btrim(citation) <> '' AND confidence IS NOT NULL)
        ");
        $this->check('compliance_records', 'compliance_records_confidence_is_a_share',
            'confidence IS NULL OR (confidence >= 0 AND confidence <= 1)');
        $this->check('compliance_records', 'compliance_records_confirmation_is_dated',
            'confirmed_by IS NULL OR confirmed_at IS NOT NULL');

        $this->check('compliance_records', 'compliance_records_version_starts_at_one', 'version >= 1');
        $this->check('compliance_records', 'compliance_records_not_its_own_relative', '
            (supersedes_id IS NULL OR supersedes_id <> id)
            AND (superseded_by_id IS NULL OR superseded_by_id <> id)
            AND (parent_record_id IS NULL OR parent_record_id <> id)
        ');
        $this->check('compliance_records', 'compliance_records_superseded_agrees',
            "(status = 'superseded') = (superseded_by_id IS NOT NULL)");

        Schema::create('compliance_record_amounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('compliance_record_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('field_key', 48);
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->timestamps();

            $table->unique(['compliance_record_id', 'field_key'], 'compliance_record_amounts_one_per_field');
        });

        DB::statement('ALTER TABLE compliance_record_amounts ADD CONSTRAINT compliance_record_amounts_record_foreign '
            .'FOREIGN KEY (compliance_record_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id) ON DELETE CASCADE');
        $this->check('compliance_record_amounts', 'compliance_record_amounts_currency_shape', "currency ~ '^[A-Z]{3}$'");

        Schema::create('compliance_record_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_record_id');
            $table->string('relation', 48);
            $table->unsignedBigInteger('linked_record_id');
            $table->timestamps();

            $table->unique(['compliance_record_id', 'relation', 'linked_record_id'], 'compliance_record_links_once');
            $table->index(['linked_record_id', 'relation'], 'compliance_record_links_reverse');
        });

        foreach (['compliance_record_id' => 'from', 'linked_record_id' => 'to'] as $column => $name) {
            DB::statement(sprintf(
                'ALTER TABLE compliance_record_links ADD CONSTRAINT compliance_record_links_%s_foreign '
                .'FOREIGN KEY (%s, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id) ON DELETE CASCADE',
                $name,
                $column,
            ));
        }

        $this->check('compliance_record_links', 'compliance_record_links_two_records', 'compliance_record_id <> linked_record_id');

        /*
         * The statutory clock on an event, per country. One row for each jurisdiction asked, dated
         * or not: a country whose packs state no clock is a line saying so, never a missing line.
         */
        Schema::create('compliance_record_deadlines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_record_id');
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('clock_key', 96);
            $table->string('state', 16);
            $table->timestampTz('counted_from')->nullable();
            $table->date('due_on')->nullable();
            $table->string('due_timezone', 64)->nullable();
            $table->text('basis')->nullable();
            $table->string('absent_because', 160)->nullable();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->timestampTz('computed_at');
            $table->timestamps();

            $table->unique(['compliance_record_id', 'jurisdiction_id', 'clock_key'], 'compliance_record_deadlines_one_per_country');
            $table->index(['legal_entity_id', 'due_on'], 'compliance_record_deadlines_by_due');
        });

        DB::statement('ALTER TABLE compliance_record_deadlines ADD CONSTRAINT compliance_record_deadlines_record_foreign '
            .'FOREIGN KEY (compliance_record_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id) ON DELETE CASCADE');
        $this->check('compliance_record_deadlines', 'compliance_record_deadlines_state_known',
            'state IN ('.self::quoted(RecordVocabulary::CLOCK_STATES).')');

        // A date names the rule version, the zone and the moment it was counted from; no date names why.
        $this->check('compliance_record_deadlines', 'compliance_record_deadlines_date_is_explained', "
            (state = 'dated') = (due_on IS NOT NULL AND legal_rule_version_id IS NOT NULL AND due_timezone IS NOT NULL
                AND counted_from IS NOT NULL AND basis IS NOT NULL)
            AND (state = 'dated') = (absent_because IS NULL)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_record_deadlines');
        Schema::dropIfExists('compliance_record_links');
        Schema::dropIfExists('compliance_record_amounts');
        Schema::dropIfExists('compliance_records');
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)', $table, $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression)));
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }
};
