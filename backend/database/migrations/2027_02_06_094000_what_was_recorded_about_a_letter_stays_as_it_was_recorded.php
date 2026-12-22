<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A step in a letter's history, and the receipt that proves it, cannot be written over.
 *
 * The table already refused a letter called sent without a receipt. It did not refuse another
 * receipt put in the place of the first one afterwards, which is the same claim with the proof
 * exchanged. The two accounts it names may still be deleted from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_correspondence_events_stay_as_recorded() RETURNS trigger AS $$
            BEGIN
                IF ROW(NEW.legal_correspondence_id, NEW.legal_entity_id, NEW.from_state, NEW.to_state, NEW.acted_at, NEW.note,
                       NEW.proof_document_id, NEW.proof_reference, NEW.proof_party, NEW.proof_received_on)
                   IS DISTINCT FROM
                   ROW(OLD.legal_correspondence_id, OLD.legal_entity_id, OLD.from_state, OLD.to_state, OLD.acted_at, OLD.note,
                       OLD.proof_document_id, OLD.proof_reference, OLD.proof_party, OLD.proof_received_on)
                   OR (NEW.acted_by IS NOT NULL AND NEW.acted_by IS DISTINCT FROM OLD.acted_by)
                   OR (NEW.approval_id IS NOT NULL AND NEW.approval_id IS DISTINCT FROM OLD.approval_id)
                THEN
                    RAISE EXCEPTION 'a step recorded about a letter stays as it was recorded; a correction is a new step'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_correspondence_events_stay_as_recorded
                BEFORE UPDATE ON legal_correspondence_events
                FOR EACH ROW EXECUTE FUNCTION legal_correspondence_events_stay_as_recorded();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_correspondence_events_stay_as_recorded ON legal_correspondence_events;');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_correspondence_events_stay_as_recorded();');
    }
};
