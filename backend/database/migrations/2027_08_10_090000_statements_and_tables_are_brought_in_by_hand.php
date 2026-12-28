<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Files a person brings in: what the columns of a table mean, each file that was looked at and what came of it, and
 * which rows it brought. The file itself lies sealed on the disk until it is taken or let go, and nothing that stands
 * in it is repeated here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_mappings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // The same for every version of one shape.
            $table->ulid('shape');
            $table->unsignedInteger('version');
            $table->string('name', 160);
            // Which kind of table it is, by the key of the ones that come with the platform or of a dataset.
            $table->string('kind', 40);
            $table->string('dataset', 40);
            // The names of the columns, however they are ordered: by it the next file is known again.
            $table->char('headings_digest', 64);
            $table->jsonb('body');
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at');
            // From then on another version stands, or none.
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'shape', 'version']);
            $table->index(['legal_entity_id', 'headings_digest']);
            $table->index('confirmed_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE connect_mappings
            ADD CONSTRAINT connect_mappings_body_named CHECK (jsonb_typeof(body) = 'object'),
            ADD CONSTRAINT connect_mappings_ended_by_whom CHECK ((ended_at IS NULL) = (ended_by IS NULL))");
        DB::statement('CREATE UNIQUE INDEX connect_mappings_one_stands ON connect_mappings (legal_entity_id, shape) WHERE ended_at IS NULL');

        Schema::create('connect_imports', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_source_id');
            $table->string('file_name', 255);
            $table->char('file_sha256', 64);
            $table->unsignedInteger('file_bytes');
            $table->string('format', 8);
            $table->string('letters', 16)->nullable();
            // Where the sealed file lies. Empty once it was taken or let go.
            $table->string('file_path', 191)->nullable();
            $table->timestampTz('kept_until')->nullable();
            $table->string('kind', 40)->nullable();
            $table->string('dataset', 40)->nullable();
            $table->unsignedBigInteger('connect_mapping_id')->nullable();
            // What a person said of this file alone, and the shape it was read by.
            $table->jsonb('told')->default('{}');
            // What was found in it: numbers, days, balances and words of a closed list.
            $table->jsonb('found')->default('{}');
            // Of the file, the shape and what was said. Only what was looked at is taken.
            $table->char('looked_digest', 64)->nullable();
            $table->string('state', 8);
            $table->string('state_why', 64)->nullable();
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_fresh')->default(0);
            $table->unsignedInteger('rows_changed')->default(0);
            $table->unsignedInteger('rows_same')->default(0);
            $table->unsignedInteger('rows_older')->default(0);
            $table->unsignedInteger('rows_refused')->default(0);
            $table->unsignedInteger('rows_gone')->default(0);
            $table->date('covers_from')->nullable();
            $table->date('covers_to')->nullable();
            // Which account a statement is of: a digest made for the company, and its last digits.
            $table->char('account_digest', 64)->nullable();
            $table->string('account_hint', 8)->nullable();
            // Who brought it, and who asked last for it to be looked at.
            $table->foreignId('brought_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('looked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('looked_at');
            $table->foreignId('taken_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('taken_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->string('undone_because', 500)->nullable();
            $table->timestampsTz();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->foreign(['connect_mapping_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_mappings')->restrictOnDelete();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'looked_at']);
            $table->index(['connect_source_id', 'legal_entity_id', 'state']);
            $table->index(['connect_mapping_id', 'legal_entity_id']);
            $table->index('brought_by');
            $table->index('looked_by');
            $table->index('taken_by');
            $table->index('undone_by');
        });
        DB::statement("ALTER TABLE connect_imports
            ADD CONSTRAINT connect_imports_format_known CHECK (format IN ('csv', 'xlsx', 'ofx', 'mt940', 'camt', 'json')),
            ADD CONSTRAINT connect_imports_state_known CHECK (state IN ('looking', 'looked', 'taking', 'taken', 'stopped', 'undoing', 'undone', 'let_go')),
            ADD CONSTRAINT connect_imports_told_named CHECK ((told = '[]' OR jsonb_typeof(told) = 'object') AND (found = '[]' OR jsonb_typeof(found) = 'object')),
            ADD CONSTRAINT connect_imports_file_until CHECK ((file_path IS NULL) = (kept_until IS NULL)),
            ADD CONSTRAINT connect_imports_no_file_after CHECK (state NOT IN ('taken', 'undoing', 'undone', 'let_go') OR file_path IS NULL),
            ADD CONSTRAINT connect_imports_taken_by_whom CHECK ((taken_at IS NULL) = (taken_by IS NULL)),
            ADD CONSTRAINT connect_imports_undone_by_whom CHECK ((undone_at IS NULL) = (undone_by IS NULL)),
            ADD CONSTRAINT connect_imports_state_says_who CHECK (state <> 'taken' OR taken_at IS NOT NULL),
            ADD CONSTRAINT connect_imports_undone_says_who CHECK (state <> 'undone' OR undone_at IS NOT NULL)");
        DB::statement('CREATE INDEX connect_imports_kept ON connect_imports (kept_until) WHERE file_path IS NOT NULL');
        // The same file once for the same things of one source, however many people take it at the same moment.
        DB::statement("CREATE UNIQUE INDEX connect_imports_once ON connect_imports (connect_source_id, dataset, file_sha256) WHERE state IN ('taking', 'taken', 'undoing')");

        Schema::create('connect_import_rows', static function (Blueprint $table): void {
            $table->id();
            // Held to its company by the file it belongs to.
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_import_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('dataset', 40);
            // The number of the thing at its source. Empty for a line that could not be read as far as that.
            $table->string('key', 191)->nullable();
            $table->unsignedInteger('line');
            // Whether this file was the first to bring it, met it there, or was turned down with it.
            $table->string('was', 8);
            $table->string('why', 40)->nullable();
            $table->string('field', 80)->nullable();

            $table->foreign(['connect_import_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_imports')->cascadeOnDelete();
            $table->index(['connect_source_id', 'dataset', 'key']);
        });
        DB::statement("ALTER TABLE connect_import_rows
            ADD CONSTRAINT connect_import_rows_was_known CHECK (was IN ('fresh', 'known', 'refused')),
            ADD CONSTRAINT connect_import_rows_refused_says_why CHECK ((was = 'refused') = (why IS NOT NULL)),
            ADD CONSTRAINT connect_import_rows_taken_has_a_key CHECK (was = 'refused' OR key IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX connect_import_rows_once ON connect_import_rows (connect_import_id, dataset, key) WHERE was <> 'refused'");
        DB::statement("CREATE INDEX connect_import_rows_refused ON connect_import_rows (connect_import_id, line) WHERE was = 'refused'");
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_import_rows');
        Schema::dropIfExists('connect_imports');
        Schema::dropIfExists('connect_mappings');
    }
};
