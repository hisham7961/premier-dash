<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The amounts of a budget that was asked for or approved are not changed, and now none is added to them or taken away.
 * They go with the version as a whole, where a company goes, and then it is no longer there to ask.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION budget_version_periods_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM budget_versions v WHERE v.state <> 'draft' AND (TG_OP <> 'INSERT' AND v.id = OLD.budget_version_id OR TG_OP <> 'DELETE' AND v.id = NEW.budget_version_id)) THEN
                    RAISE EXCEPTION 'the amounts of a budget that was asked for or approved are not changed';
                END IF;
                RETURN CASE TG_OP WHEN 'DELETE' THEN OLD ELSE NEW END;
            END $$;
            DROP TRIGGER budget_version_periods_stay ON budget_version_periods;
            CREATE TRIGGER budget_version_periods_stay BEFORE INSERT OR UPDATE OR DELETE ON budget_version_periods FOR EACH ROW EXECUTE FUNCTION budget_version_periods_stay();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION budget_version_periods_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM budget_versions v WHERE v.id = OLD.budget_version_id AND v.state <> 'draft') THEN
                    RAISE EXCEPTION 'the amounts of a budget that was asked for or approved are not changed';
                END IF;
                RETURN NEW;
            END $$;
            DROP TRIGGER budget_version_periods_stay ON budget_version_periods;
            CREATE TRIGGER budget_version_periods_stay BEFORE UPDATE ON budget_version_periods FOR EACH ROW EXECUTE FUNCTION budget_version_periods_stay();
            SQL);
    }
};
