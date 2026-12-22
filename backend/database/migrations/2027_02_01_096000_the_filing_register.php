<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What is filed with an authority: the forms and taxonomies it publishes, one row for each filing,
 * the documents made for it, and what was heard back.
 *
 * A form and a taxonomy are public legal knowledge and belong to a jurisdiction. Everything from
 * `legal_filings` down belongs to one legal entity and to one of its books, and names both on every
 * row, so a document of one company can never be attached to the filing of another.
 *
 * `report_exports` stays the only place a file and its life are kept. A filing's document points at
 * one of those rows and holds it past the retention window.
 *
 * Within one entity a key says "no action" and not "restrict": both refuse to orphan a row, and only
 * the first waits until the whole entity has gone before it looks.
 */
return new class extends Migration
{
    private const LOWERCASE_HEX = "~ '^[0-9a-f]{64}$'";

    public function up(): void
    {
        $this->references();
        $this->filings();
        $this->guards();
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists report_exports_accepted_names_an_acceptance on report_exports');
        DB::unprepared('drop function if exists report_exports_accepted_names_an_acceptance()');

        foreach ([
            'legal_filing_submissions', 'legal_filing_artifacts', 'legal_filings', 'legal_filing_endpoints',
            'legal_taxonomy_mappings', 'legal_taxonomy_files', 'legal_taxonomies', 'legal_form_definitions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function references(): void
    {
        Schema::create('legal_form_definitions', function (Blueprint $table): void {
            $this->published($table);
            // [{key, label, label_ar, section, section_ar, type, source, from, required}]
            $table->jsonb('fields');
            $table->unique(['authority_id', 'code', 'version'], 'legal_form_definitions_one_row_per_version');
        });

        Schema::create('legal_taxonomies', function (Blueprint $table): void {
            $this->published($table);
            // The schema a document points at, by its published address.
            $table->string('entry_point', 255);
            $table->unique(['authority_id', 'code', 'version'], 'legal_taxonomies_one_row_per_version');
        });

        Schema::create('legal_taxonomy_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('taxonomy_id')->constrained('legal_taxonomies')->cascadeOnDelete();
            $table->string('path', 255);
            // schema | calculation | presentation | label | definition | reference
            $table->string('role', 16);
            $table->text('contents');
            $table->char('sha256', 64);
            $table->timestampTz('created_at')->nullable();
            $table->unique(['taxonomy_id', 'path']);
        });

        Schema::create('legal_taxonomy_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('taxonomy_id')->constrained('legal_taxonomies')->cascadeOnDelete();
            $table->string('figure', 128);
            $table->string('concept_namespace', 255);
            $table->string('concept_name', 160);
            // instant | duration
            $table->string('period_type', 8);
            // currency | pure | none
            $table->string('unit', 8);
            // A whole number of decimal places, or INF. Text has none.
            $table->string('decimals', 4)->nullable();
            // The figure as it is here, or turned round.
            $table->smallInteger('sign')->default(1);
            $table->string('entity_scheme', 255);
            // Which of the entity's numbers identifies it: registration_number,
            // tax_identification_number, or the kind of one of its registrations.
            $table->string('entity_identifier', 48);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['taxonomy_id', 'figure']);
        });

        Schema::create('legal_filing_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('authority_id')->constrained('legal_authorities')->restrictOnDelete();
            $table->string('connector', 64);
            $table->string('url', 255);
            // test | live
            $table->string('environment', 8);
            // Somebody checked that this address is the authority's own.
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('verified_from')->nullable();
            // Somebody allowed this platform to talk to it.
            $table->timestampTz('host_approved_at')->nullable();
            $table->foreignId('host_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['authority_id', 'connector', 'environment']);
        });

        foreach (['legal_form_definitions', 'legal_taxonomies'] as $table) {
            DB::statement(<<<SQL
                alter table {$table}
                    add constraint {$table}_status_known
                        check (status in ('draft', 'approved', 'retired')),
                    add constraint {$table}_runs_forwards
                        check (effective_to is null or effective_to >= effective_from),
                    add constraint {$table}_approved_names_its_approval
                        check ((status = 'draft') = (approval_id is null))
            SQL);
        }

        DB::statement(<<<'SQL'
            alter table legal_taxonomy_files
                add constraint legal_taxonomy_files_role_known
                    check (role in ('schema', 'calculation', 'presentation', 'label', 'definition', 'reference'))
        SQL);
        DB::statement(<<<'SQL'
            alter table legal_taxonomy_mappings
                add constraint legal_taxonomy_mappings_period_type_known check (period_type in ('instant', 'duration')),
                add constraint legal_taxonomy_mappings_unit_known check (unit in ('currency', 'pure', 'none')),
                add constraint legal_taxonomy_mappings_a_number_states_its_decimals check ((unit = 'none') = (decimals is null)),
                add constraint legal_taxonomy_mappings_decimals_readable check (decimals is null or decimals ~ '^(INF|-?[0-9]{1,2})$'),
                add constraint legal_taxonomy_mappings_sign_known check (sign in (1, -1))
        SQL);
        DB::statement(<<<'SQL'
            alter table legal_filing_endpoints
                add constraint legal_filing_endpoints_environment_known check (environment in ('test', 'live')),
                add constraint legal_filing_endpoints_verified_from_something
                    check ((verified_at is null) = (verified_from is null)),
                add constraint legal_filing_endpoints_only_a_verified_host_is_approved
                    check (host_approved_at is null or verified_at is not null)
        SQL);
    }

    private function filings(): void
    {
        Schema::create('legal_filings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('authority_id')->constrained('legal_authorities')->restrictOnDelete();
            // The duty it discharges, which is also where the due date is read.
            $table->unsignedBigInteger('legal_obligation_id');
            $table->foreignId('form_definition_id')->nullable()->constrained('legal_form_definitions')->restrictOnDelete();
            // What the authority calls the form, where no definition of it is on record.
            $table->string('form_code', 64)->nullable();
            $table->date('period_from');
            $table->date('period_to');

            $table->string('status', 16);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->text('amendment_reason')->nullable();
            // What a person typed into the fields nothing here can work out.
            $table->jsonb('answers')->default('{}');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['legal_obligation_id', 'legal_entity_id'], 'legal_filings_obligation_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_obligations')->noActionOnDelete();
            $table->foreign('supersedes_id')->references('id')->on('legal_filings')->noActionOnDelete();
            $table->unique(['id', 'company_id', 'legal_entity_id'], 'legal_filings_id_scope_unique');
            $table->unique('supersedes_id', 'legal_filings_one_successor');
            $table->unique(['legal_obligation_id', 'company_id', 'period_from', 'period_to', 'version'], 'legal_filings_one_row_per_version');
            $table->index(['company_id', 'status']);
            $table->index(['legal_entity_id', 'period_to']);
        });

        DB::statement(<<<'SQL'
            alter table legal_filings
                add constraint legal_filings_status_known
                    check (status in ('draft', 'in_review', 'approved', 'submitted', 'accepted', 'rejected')),
                add constraint legal_filings_period_runs_forwards check (period_to >= period_from),
                add constraint legal_filings_an_amendment_says_what_and_why
                    check (
                        (version = 1 and supersedes_id is null and amendment_reason is null)
                        or (version > 1 and supersedes_id is not null and btrim(amendment_reason) <> '')
                    )
        SQL);

        Schema::create('legal_filing_artifacts', function (Blueprint $table): void {
            $table->id();
            $this->ofAFiling($table, 'legal_filing_artifacts');
            $table->foreignId('report_export_id')->constrained('report_exports')->restrictOnDelete();
            // statement | form | instance
            $table->string('kind', 16);
            $table->string('format', 8);
            $table->string('language', 2);
            $table->foreignId('taxonomy_id')->nullable()->constrained('legal_taxonomies')->restrictOnDelete();
            // Every line as it was when this was made, and the digest of them, so a later look can
            // show them and tell whether they moved.
            $table->foreignId('calculation_artifact_id')->constrained('calculation_artifacts')->restrictOnDelete();
            $table->char('figures_digest', 64);
            // Of the bytes.
            $table->char('content_sha256', 64);
            // Who checked it, with which version, and what they found.
            $table->jsonb('validation');
            // The rule versions, the form version and the taxonomy version behind it.
            $table->jsonb('made_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique('report_export_id', 'legal_filing_artifacts_one_row_per_file');
            $table->unique(['id', 'legal_filing_id'], 'legal_filing_artifacts_id_filing_unique');
        });

        DB::statement('alter table legal_filing_artifacts
            add constraint legal_filing_artifacts_kind_known check (kind in (\'statement\', \'form\', \'instance\')),
            add constraint legal_filing_artifacts_language_known check (language in (\'en\', \'ar\')),
            add constraint legal_filing_artifacts_an_instance_names_its_taxonomy check ((kind = \'instance\') = (taxonomy_id is not null)),
            add constraint legal_filing_artifacts_figures_hex check (figures_digest '.self::LOWERCASE_HEX.'),
            add constraint legal_filing_artifacts_content_hex check (content_sha256 '.self::LOWERCASE_HEX.')');

        Schema::create('legal_filing_submissions', function (Blueprint $table): void {
            $table->id();
            $this->ofAFiling($table, 'legal_filing_submissions');
            $table->unsignedBigInteger('artifact_id');
            // manual: a person did it somewhere else and wrote it down here. connector: this platform did.
            $table->string('channel', 12);
            $table->string('connector', 64)->nullable();
            $table->timestampTz('submitted_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            // The authority's own number for it.
            $table->string('submission_reference', 160)->nullable();
            $table->unsignedBigInteger('receipt_document_id')->nullable();
            // What the authority's system answered, as it answered it.
            $table->jsonb('acknowledgement')->nullable();
            $table->text('note')->nullable();

            // accepted | rejected. Null is not heard yet, and is never read as accepted.
            $table->string('outcome', 12)->nullable();
            // The authority's own words.
            $table->text('outcome_reason')->nullable();
            $table->date('outcome_on')->nullable();
            // authority_evidence | manual_entry
            $table->string('outcome_source', 20)->nullable();
            $table->unsignedBigInteger('outcome_document_id')->nullable();
            $table->foreignId('outcome_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('outcome_recorded_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['artifact_id', 'legal_filing_id'], 'legal_filing_submissions_artifact_foreign')
                ->references(['id', 'legal_filing_id'])->on('legal_filing_artifacts')->noActionOnDelete();

            foreach (['receipt_document_id', 'outcome_document_id'] as $paper) {
                $table->foreign([$paper, 'legal_entity_id'], 'legal_filing_submissions_'.$paper.'_foreign')
                    ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
            }
        });

        DB::statement(<<<'SQL'
            alter table legal_filing_submissions
                add constraint legal_filing_submissions_channel_known
                    check (channel in ('manual', 'connector') and (channel = 'connector') = (connector is not null)),
                add constraint legal_filing_submissions_outcome_known
                    check (outcome is null or outcome in ('accepted', 'rejected')),
                add constraint legal_filing_submissions_outcome_says_who_said_so
                    check (
                        (outcome is null) = (outcome_source is null)
                        and (outcome is null) = (outcome_recorded_at is null)
                        and (outcome is null) = (outcome_on is null)
                    ),
                add constraint legal_filing_submissions_rejection_gives_its_reason
                    check (outcome is distinct from 'rejected' or btrim(coalesce(outcome_reason, '')) <> ''),
                add constraint legal_filing_submissions_evidence_is_on_record
                    check (
                        outcome_source is null or outcome_source = 'manual_entry'
                        or (outcome_source = 'authority_evidence' and (outcome_document_id is not null or acknowledgement is not null))
                    )
        SQL);
    }

    /**
     * A file is an accepted submission only where an authority's acceptance of it is on record.
     *
     * Checked by the database, because the class is what tells a reader that a figure was filed and
     * a line of code that set it by mistake would be believed.
     */
    private function guards(): void
    {
        // `migrate:fresh` drops the tables and leaves the function behind.
        DB::unprepared(<<<'SQL'
            create or replace function report_exports_accepted_names_an_acceptance() returns trigger as $$
            begin
                if not exists (
                    select 1
                    from legal_filing_artifacts a
                    join legal_filing_submissions s on s.artifact_id = a.id and s.legal_filing_id = a.legal_filing_id
                    where a.report_export_id = new.id and s.outcome = 'accepted'
                ) then
                    raise exception 'an export is an official accepted submission only once its acceptance is recorded'
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared(<<<'SQL'
            create trigger report_exports_accepted_names_an_acceptance
                before insert or update of artifact_class on report_exports
                for each row when (new.artifact_class = 'official_accepted_submission')
                execute function report_exports_accepted_names_an_acceptance()
        SQL);
    }

    /** What a form and a taxonomy have in common: whose it is, which version, and since when. */
    private function published(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
        $table->foreignId('authority_id')->constrained('legal_authorities')->restrictOnDelete();
        $table->string('code', 64);
        $table->string('version', 32);
        $table->string('title', 255);
        $table->string('title_ar', 255);
        // Where the authority published it.
        $table->text('published_at');
        // The periods it is for, by the day a period ends.
        $table->date('effective_from');
        $table->date('effective_to')->nullable();
        $table->string('status', 16);
        $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampsTz();
    }

    /** The filing, its book and its entity, held to one another. */
    private function ofAFiling(Blueprint $table, string $name): void
    {
        $table->unsignedBigInteger('legal_filing_id');
        $table->unsignedBigInteger('company_id');
        $table->unsignedBigInteger('legal_entity_id');
        $table->foreign(['legal_filing_id', 'company_id', 'legal_entity_id'], $name.'_filing_foreign')
            ->references(['id', 'company_id', 'legal_entity_id'])->on('legal_filings')->cascadeOnDelete();
        $table->index(['company_id', 'legal_filing_id', 'id']);
    }
};
