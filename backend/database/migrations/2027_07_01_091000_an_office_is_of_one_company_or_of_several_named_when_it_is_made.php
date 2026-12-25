<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The offices of the workforce. Everything an employee does, knows or costs belongs to one of them.
 *
 * An office is of one company, or of a group: several companies that were named when it was made and stay the same.
 * It says how many they are, so that one of which a company could not be found any more is opened by nobody.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_offices', static function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 8);
            $table->foreignId('legal_entity_id')->nullable()->unique()->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedSmallInteger('companies_count')->default(1);
            $table->string('name_en', 120)->nullable();
            $table->string('name_ar', 120)->nullable();
            // Off until somebody turns it on.
            $table->string('state', 8)->default('off');
            $table->string('state_reason', 1000)->nullable();
            $table->foreignId('state_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('state_at')->nullable();
            // The number of the last event. It is counted up in the transaction of the event itself.
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->jsonb('settings')->default('{}');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();
            $table->index('state_by');
            $table->index('created_by');
        });
        DB::statement("ALTER TABLE workforce_offices
            ADD CONSTRAINT workforce_offices_state_known CHECK (state IN ('off', 'on', 'paused', 'stopped')),
            ADD CONSTRAINT workforce_offices_of_one_or_of_several CHECK (
                (kind = 'company' AND legal_entity_id IS NOT NULL AND companies_count = 1)
                OR (kind = 'group' AND legal_entity_id IS NULL AND companies_count > 1 AND btrim(coalesce(name_en, '')) <> '' AND btrim(coalesce(name_ar, '')) <> ''))");

        Schema::create('workforce_office_members', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['office_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_workforce_row_is_kept() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'a row of % is only added', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION premier_workforce_office_is_full() RETURNS trigger AS $$
            DECLARE its workforce_offices%ROWTYPE;
            BEGIN
                SELECT * INTO its FROM workforce_offices WHERE id = NEW.office_id FOR UPDATE;
                IF its.kind = 'company' AND its.legal_entity_id <> NEW.legal_entity_id THEN
                    RAISE EXCEPTION 'the office of a company takes no other company' USING ERRCODE = 'check_violation';
                END IF;
                IF (SELECT count(*) FROM workforce_office_members WHERE office_id = NEW.office_id) >= its.companies_count THEN
                    RAISE EXCEPTION 'the companies of an office are named when it is made' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION premier_workforce_office_stays_of_its_companies() RETURNS trigger AS $$
            BEGIN
                IF (NEW.kind, NEW.legal_entity_id, NEW.companies_count) IS DISTINCT FROM (OLD.kind, OLD.legal_entity_id, OLD.companies_count) THEN
                    RAISE EXCEPTION 'an office stays of the companies it was made for' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.last_seq < OLD.last_seq THEN
                    RAISE EXCEPTION 'the events of an office are not counted back' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER workforce_office_members_are_named_once BEFORE INSERT ON workforce_office_members
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_office_is_full();
            CREATE TRIGGER workforce_office_members_are_kept BEFORE UPDATE OR DELETE ON workforce_office_members
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_row_is_kept();
            CREATE TRIGGER workforce_offices_stay_of_their_companies BEFORE UPDATE ON workforce_offices
                FOR EACH ROW EXECUTE FUNCTION premier_workforce_office_stays_of_its_companies();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_office_members');
        Schema::dropIfExists('workforce_offices');

        foreach (['premier_workforce_office_stays_of_its_companies', 'premier_workforce_office_is_full', 'premier_workforce_row_is_kept'] as $function) {
            DB::unprepared("DROP FUNCTION IF EXISTS {$function}()");
        }
    }
};
