<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a due date came from, as a foreign key rather than a sentence.
 *
 * M3a left `due_on` null on purpose: a filing requirement states a form and a frequency, never a
 * date, and §9 forbids inventing one. M3b derives the date from a reviewed `due_date` rule — and the
 * guarantee that matters is not that the arithmetic is right but that **no date exists without a
 * rule behind it**. A missed statutory deadline is the most expensive thing this platform can get
 * wrong, and the second most expensive is a confident date nobody approved.
 *
 * `due_basis` already carries the human sentence. It is text, so it can say anything, including
 * something true when it was written and false afterwards. This column is the machine-checkable half:
 * the exact rule version the date was computed from, with a CHECK that refuses a date without one and
 * `ON DELETE RESTRICT` so the version cannot leave while a live deadline still rests on it.
 *
 * It also answers the question a reviewer asks after a correction: *which deadlines did this rule
 * date?* With only a sentence in a text column, that is a `LIKE` query over prose.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            // Not the same as `determined_rule_version_id`, which is the rule that decided whether the
            // obligation applies at all. One rule says an entity must file; another says when. They
            // are separately reviewed, separately superseded, and a deadline moving must not force a
            // new version of the filing requirement.
            $table->foreignId('due_rule_version_id')
                ->nullable()
                ->after('due_basis')
                ->constrained('legal_rule_versions')
                ->restrictOnDelete();

            $table->index('due_rule_version_id', 'legal_obligations_by_due_rule_version');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligations ADD CONSTRAINT legal_obligations_due_date_names_its_rule
            CHECK (due_on IS NULL OR due_rule_version_id IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_due_date_names_its_rule');

        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropForeign(['due_rule_version_id']);
            $table->dropIndex('legal_obligations_by_due_rule_version');
            $table->dropColumn('due_rule_version_id');
        });
    }
};
