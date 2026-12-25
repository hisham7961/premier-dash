<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BEFORE = "'question', 'answer', 'handover', 'reason', 'done'";

    public function up(): void
    {
        Schema::table('workforce_order_notes', static function (Blueprint $table): void {
            $table->foreignId('document_id')->nullable()->constrained('legal_documents')->restrictOnDelete();
            // The number or place something outside is known by: an entry, a receipt, a letter.
            $table->string('reference', 200)->nullable();
            $table->date('happened_on')->nullable();
            $table->index('document_id');
        });
        DB::statement('ALTER TABLE workforce_order_notes DROP CONSTRAINT workforce_order_notes_kind_known, DROP CONSTRAINT workforce_order_notes_said');
        DB::statement('ALTER TABLE workforce_order_notes
            ADD CONSTRAINT workforce_order_notes_kind_known CHECK (kind IN ('.self::BEFORE.", 'accepted', 'declined', 'evidence', 'outside')),
            ADD CONSTRAINT workforce_order_notes_said CHECK (kind = 'accepted' OR btrim(said) <> ''),
            ADD CONSTRAINT workforce_order_notes_said_by_a_person CHECK (kind NOT IN ('accepted', 'declined', 'outside') OR by_user_id IS NOT NULL),
            ADD CONSTRAINT workforce_order_notes_outside_is_shown CHECK (kind <> 'outside' OR (happened_on IS NOT NULL AND num_nonnulls(document_id, reference) > 0))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE workforce_order_notes DISABLE TRIGGER workforce_order_notes_are_kept');
        DB::statement('ALTER TABLE workforce_order_notes DROP CONSTRAINT workforce_order_notes_kind_known, DROP CONSTRAINT workforce_order_notes_said,
            DROP CONSTRAINT workforce_order_notes_said_by_a_person, DROP CONSTRAINT workforce_order_notes_outside_is_shown');
        // The release before knows what was said and done, and not that it was accepted.
        DB::statement("DELETE FROM workforce_order_notes WHERE kind = 'accepted'");
        DB::statement("UPDATE workforce_order_notes SET said = concat_ws(' / ', said, reference, happened_on::text), kind = CASE kind WHEN 'declined' THEN 'reason' ELSE 'done' END WHERE kind IN ('declined', 'evidence', 'outside')");
        DB::statement('ALTER TABLE workforce_order_notes
            ADD CONSTRAINT workforce_order_notes_kind_known CHECK (kind IN ('.self::BEFORE.")),
            ADD CONSTRAINT workforce_order_notes_said CHECK (btrim(said) <> '')");
        DB::statement('ALTER TABLE workforce_order_notes ENABLE TRIGGER workforce_order_notes_are_kept');
        Schema::table('workforce_order_notes', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('document_id');
            $table->dropColumn(['reference', 'happened_on']);
        });
    }
};
