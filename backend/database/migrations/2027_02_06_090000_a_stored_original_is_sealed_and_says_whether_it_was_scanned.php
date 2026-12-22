<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Three facts about a stored file that nothing recorded.
 *
 * **How it is sealed.** A shareholder register written to a disk in the clear is readable by
 * whoever reads the disk. The marker is per row because files stored before this exist and stay
 * readable: null means "as it arrived", `app_key` means encrypted with the application's key.
 *
 * **Whether anything scanned it.** `not_scanned` is the default and an ordinary answer, because no
 * scanner is connected. It is a state of its own so that no screen can round it up to "safe".
 *
 * **That it is the original.** The hash never changes and a path is only ever cleared. A model hook
 * says so too, but an `UPDATE` written past the model does not run one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->string('encryption', 24)->nullable();
            $table->string('scan_state', 16)->default('not_scanned');
            $table->string('scan_engine', 64)->nullable();
            $table->string('scan_engine_version', 64)->nullable();
            $table->string('scan_finding', 128)->nullable();
            $table->timestampTz('scanned_at')->nullable();

            // Finding the same bytes again within one legal person's cabinet.
            $table->index(['legal_entity_id', 'sha256'], 'ai_attachments_by_entity_hash');
        });

        $this->check('ai_attachments_encryption_known', "encryption IS NULL OR encryption = 'app_key'");

        $this->check('ai_attachments_scan_state_known', "scan_state IN ('not_scanned', 'clean', 'quarantined')");

        // A verdict names who gave it and when. Without both it is not a verdict.
        $this->check('ai_attachments_a_scan_names_its_scanner', "
            (scan_state = 'not_scanned' AND scan_engine IS NULL AND scanned_at IS NULL)
            OR (scan_state <> 'not_scanned' AND scan_engine IS NOT NULL AND scanned_at IS NOT NULL)
        ");

        // Nothing read out of a file that failed its scan is kept.
        $this->check('ai_attachments_quarantine_holds_no_text', "
            scan_state <> 'quarantined' OR (text IS NULL AND state = 'quarantined')
        ");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ai_attachments_original_is_immutable() RETURNS trigger AS $$
            BEGIN
                IF NEW.sha256 IS DISTINCT FROM OLD.sha256 THEN
                    RAISE EXCEPTION 'ai_attachments_original_is_immutable: the recorded hash of a stored file cannot be changed';
                END IF;

                IF NEW.path IS NOT NULL AND NEW.path IS DISTINCT FROM OLD.path THEN
                    RAISE EXCEPTION 'ai_attachments_original_is_immutable: a stored file cannot be repointed at other bytes';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER ai_attachments_original_is_immutable
                BEFORE UPDATE ON ai_attachments
                FOR EACH ROW EXECUTE FUNCTION ai_attachments_original_is_immutable();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ai_attachments_original_is_immutable ON ai_attachments;');
        DB::unprepared('DROP FUNCTION IF EXISTS ai_attachments_original_is_immutable();');

        foreach ([
            'ai_attachments_encryption_known', 'ai_attachments_scan_state_known',
            'ai_attachments_a_scan_names_its_scanner', 'ai_attachments_quarantine_holds_no_text',
        ] as $constraint) {
            DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->dropIndex('ai_attachments_by_entity_hash');
            $table->dropColumn(['encryption', 'scan_state', 'scan_engine', 'scan_engine_version', 'scan_finding', 'scanned_at']);
        });
    }

    private function check(string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE ai_attachments ADD CONSTRAINT %s CHECK (%s)',
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
