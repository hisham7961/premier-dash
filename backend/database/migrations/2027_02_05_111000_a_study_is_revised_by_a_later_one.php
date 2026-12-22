<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A study whose criteria change becomes a new study that names the one it replaces.
 *
 * Somebody may have acted on the earlier question. Editing it in place would leave them unable to
 * say what they had asked, so the earlier row stays as it was and this column is the link back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expansion_studies', function (Blueprint $table): void {
            $table->foreignId('revises_id')->nullable()->constrained('expansion_studies')->nullOnDelete();

            // One successor. Two people revising the same version would leave two studies each
            // calling itself the latest.
            $table->unique('revises_id', 'expansion_studies_one_revision_each');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE expansion_studies
            ADD CONSTRAINT expansion_studies_does_not_revise_itself CHECK (revises_id IS NULL OR revises_id <> id)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE expansion_studies DROP CONSTRAINT IF EXISTS expansion_studies_does_not_revise_itself');

        Schema::table('expansion_studies', function (Blueprint $table): void {
            $table->dropUnique('expansion_studies_one_revision_each');
            $table->dropConstrainedForeignId('revises_id');
        });
    }
};
