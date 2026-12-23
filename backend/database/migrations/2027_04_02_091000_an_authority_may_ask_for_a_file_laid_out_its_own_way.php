<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the file has to be laid out that an authority takes a form in, as data somebody described and
 * somebody else approved: the elements of an XML file, the positions of a file of fixed width, the
 * columns of a sheet.
 *
 * Public knowledge, like the form it belongs to. None is shipped. It goes with a form that is thrown
 * away as a draft, and a form that was ever used is never thrown away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_form_layouts', static function (Blueprint $table): void {
            $table->id();
            // One version of a form. Its next version is laid out in a layout of its own.
            $table->foreignId('form_definition_id')->constrained('legal_form_definitions')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('authority_id')->constrained('legal_authorities')->restrictOnDelete();
            $table->string('code', 64);
            $table->string('version', 32);
            $table->string('title', 255);
            $table->string('title_ar', 255);
            $table->text('published_at');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            // xml | fixed | sheet
            $table->string('kind', 8);
            // What is true of the whole file: its namespaces, its records, its characters.
            $table->jsonb('settings')->default('{}');
            // Every place in it, in order: where it stands, what goes into it and how that is written.
            $table->jsonb('places')->default('[]');
            $table->string('status', 16);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('writers')->default('[]');
            $table->boolean('test_only')->default(false);
            $table->date('proven_on')->nullable();
            $table->timestampsTz();
            $table->unique(['form_definition_id', 'code', 'version', 'test_only'], 'legal_form_layouts_one_row_per_version');
            $table->index('authority_id');
        });

        DB::statement(<<<'SQL'
            alter table legal_form_layouts
                add constraint legal_form_layouts_kind_known check (kind in ('xml', 'fixed', 'sheet')),
                add constraint legal_form_layouts_status_known check (status in ('draft', 'approved', 'retired')),
                add constraint legal_form_layouts_runs_forwards check (effective_to is null or effective_to >= effective_from),
                add constraint legal_form_layouts_approved_names_its_approval check ((status = 'draft') = (approval_id is null)),
                add constraint legal_form_layouts_settings_are_named check (jsonb_typeof(settings) = 'object'),
                add constraint legal_form_layouts_places_is_a_list check (jsonb_typeof(places) = 'array'),
                add constraint legal_form_layouts_writers_is_a_list check (jsonb_typeof(writers) = 'array'),
                add constraint legal_form_layouts_a_draft_is_not_proven check (proven_on is null or status <> 'draft'),
                add constraint legal_form_layouts_an_invented_one_proves_nothing check (proven_on is null or not test_only)
        SQL);

        // The schema the authority published for it, in as many files as it did.
        Schema::create('legal_form_layout_files', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('layout_id')->constrained('legal_form_layouts')->cascadeOnDelete();
            $table->string('path', 255);
            $table->text('contents');
            $table->char('sha256', 64);
            $table->timestampTz('created_at')->nullable();
            $table->unique(['layout_id', 'path']);
        });

        Schema::table('legal_filing_artifacts', static function (Blueprint $table): void {
            $table->foreignId('layout_id')->nullable()->constrained('legal_form_layouts')->restrictOnDelete();
        });

        DB::statement("alter table legal_filing_artifacts
            add constraint legal_filing_artifacts_a_layout_is_of_the_form check (layout_id is null or kind = 'form')");
    }

    public function down(): void
    {
        DB::statement('alter table legal_filing_artifacts drop constraint if exists legal_filing_artifacts_a_layout_is_of_the_form');
        Schema::table('legal_filing_artifacts', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('layout_id');
        });
        Schema::dropIfExists('legal_form_layout_files');
        Schema::dropIfExists('legal_form_layouts');
    }
};
