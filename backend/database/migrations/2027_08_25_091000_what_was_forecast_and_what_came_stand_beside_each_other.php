<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What was said of the next week or month before it began, and what it then brought. The first word said of a period is
 * the one that counts: it is never written over, also not by a better one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_forecasts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('figure', 16);
            $table->string('grain', 8);
            $table->char('currency', 3)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampTz('made_at');
            $table->string('method', 40);
            $table->string('version', 80);
            $table->decimal('value', 24, 6);
            $table->decimal('lower', 24, 6)->nullable();
            $table->decimal('upper', 24, 6)->nullable();
            // What "as last time" would have said.
            $table->decimal('simple', 24, 6);
            $table->decimal('came', 24, 6)->nullable();
            $table->timestampTz('came_at')->nullable();
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'figure', 'starts_on']);
        });
        DB::statement('CREATE UNIQUE INDEX enterprise_forecasts_first_word ON enterprise_forecasts (legal_entity_id, figure, grain, starts_on, COALESCE(currency, \'\'))');
        DB::statement("ALTER TABLE enterprise_forecasts
            ADD CONSTRAINT enterprise_forecasts_grain_known CHECK (grain IN ('week', 'month')),
            ADD CONSTRAINT enterprise_forecasts_days CHECK (starts_on < ends_on),
            ADD CONSTRAINT enterprise_forecasts_before_it_began CHECK (made_at < (starts_on + 1)::timestamp AT TIME ZONE 'UTC'),
            ADD CONSTRAINT enterprise_forecasts_range CHECK (lower IS NULL OR upper IS NULL OR lower <= upper),
            ADD CONSTRAINT enterprise_forecasts_came CHECK ((came IS NULL) = (came_at IS NULL))");
        DB::unprepared("
            CREATE OR REPLACE FUNCTION enterprise_forecasts_are_the_first_word() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF ROW(NEW.legal_entity_id, NEW.figure, NEW.grain, NEW.currency, NEW.starts_on, NEW.ends_on, NEW.made_at, NEW.method, NEW.version, NEW.value, NEW.lower, NEW.upper, NEW.simple)
                    IS DISTINCT FROM ROW(OLD.legal_entity_id, OLD.figure, OLD.grain, OLD.currency, OLD.starts_on, OLD.ends_on, OLD.made_at, OLD.method, OLD.version, OLD.value, OLD.lower, OLD.upper, OLD.simple) THEN
                    RAISE EXCEPTION 'What was forecast is never written over.';
                END IF;
                RETURN NEW;
            END \$\$;
            CREATE TRIGGER enterprise_forecasts_stand BEFORE UPDATE ON enterprise_forecasts FOR EACH ROW EXECUTE FUNCTION enterprise_forecasts_are_the_first_word();
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_forecasts');
        DB::unprepared('DROP FUNCTION IF EXISTS enterprise_forecasts_are_the_first_word();');
    }
};
