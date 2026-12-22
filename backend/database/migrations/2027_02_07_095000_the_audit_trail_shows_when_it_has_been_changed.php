<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * V4 §32. A trail that is append-only because nobody has written the code to edit it is a promise.
 * Three things make it something that can be checked:
 *
 *  - the database refuses an edit or a deletion, whichever code asks for it;
 *  - each entry carries a keyed mark made when it was written (`AuditSeal`), so an entry changed by
 *    somebody who went round the database's refusal no longer matches it;
 *  - the entries are sealed in numbered batches, each naming the one before (`AuditTrail`), so an
 *    entry that has gone leaves a batch that no longer adds up.
 *
 * And an act on a legal person's record says whose record it was in a column of its own, so the
 * trail can be read under the same grants as the records it is about.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- No foreign key: the number stays true after the entity it names is gone.
            ALTER TABLE audit_logs ADD COLUMN legal_entity_id bigint;
            ALTER TABLE audit_logs ADD COLUMN seal varchar(160);

            UPDATE audit_logs
               SET legal_entity_id = (context->>'legal_entity_id')::bigint
             WHERE context->>'legal_entity_id' ~ '^[0-9]{1,18}$';

            CREATE INDEX audit_logs_legal_entity_id_index ON audit_logs (legal_entity_id, id) WHERE legal_entity_id IS NOT NULL;
            CREATE INDEX audit_logs_company_id_index ON audit_logs (company_id, id) WHERE company_id IS NOT NULL;

            CREATE TABLE audit_seals (
                id bigserial PRIMARY KEY,
                number integer NOT NULL UNIQUE,
                -- Which entries it covers, by number. An entry numbered inside the range and not in
                -- it was never written, or was still being written: numbers are lost to a rollback.
                entries int8multirange NOT NULL,
                entry_count integer NOT NULL,
                entries_digest char(64) NOT NULL,
                previous_seal varchar(160),
                seal varchar(160) NOT NULL,
                sealed_at timestamptz NOT NULL,
                CONSTRAINT audit_seals_number_from_one CHECK (number >= 1),
                CONSTRAINT audit_seals_only_the_first_has_none_before_it CHECK ((number = 1) = (previous_seal IS NULL)),
                CONSTRAINT audit_seals_cover_something CHECK (entry_count > 0 AND NOT isempty(entries))
            );

            CREATE INDEX audit_seals_entries_index ON audit_seals USING gist (entries);

            CREATE OR REPLACE FUNCTION premier_audit_is_only_added_to() RETURNS trigger AS $$
            BEGIN
                -- An account or a company that is removed takes its key off the entry and nothing
                -- else. What the key was stays in the seal.
                IF TG_OP = 'UPDATE' AND TG_TABLE_NAME = 'audit_logs' THEN
                    IF (to_jsonb(NEW) - 'user_id' - 'company_id') = (to_jsonb(OLD) - 'user_id' - 'company_id')
                       AND (NEW.user_id IS NULL OR NEW.user_id IS NOT DISTINCT FROM OLD.user_id)
                       AND (NEW.company_id IS NULL OR NEW.company_id IS NOT DISTINCT FROM OLD.company_id) THEN
                        RETURN NEW;
                    END IF;
                END IF;

                RAISE EXCEPTION 'the audit trail is only added to' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_are_only_added_to BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION premier_audit_is_only_added_to();
            CREATE TRIGGER audit_logs_are_never_emptied BEFORE TRUNCATE ON audit_logs
                FOR EACH STATEMENT EXECUTE FUNCTION premier_audit_is_only_added_to();
            CREATE TRIGGER audit_seals_are_only_added_to BEFORE UPDATE OR DELETE ON audit_seals
                FOR EACH ROW EXECUTE FUNCTION premier_audit_is_only_added_to();
            CREATE TRIGGER audit_seals_are_never_emptied BEFORE TRUNCATE ON audit_seals
                FOR EACH STATEMENT EXECUTE FUNCTION premier_audit_is_only_added_to();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_logs_are_never_emptied ON audit_logs;
            DROP TRIGGER IF EXISTS audit_logs_are_only_added_to ON audit_logs;
            DROP TABLE IF EXISTS audit_seals;
            DROP FUNCTION IF EXISTS premier_audit_is_only_added_to();
            DROP INDEX IF EXISTS audit_logs_legal_entity_id_index;
            DROP INDEX IF EXISTS audit_logs_company_id_index;
            ALTER TABLE audit_logs DROP COLUMN IF EXISTS seal;
            ALTER TABLE audit_logs DROP COLUMN IF EXISTS legal_entity_id;
        SQL);
    }
};
