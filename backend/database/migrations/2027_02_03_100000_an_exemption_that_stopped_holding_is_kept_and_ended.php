<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day an exemption stopped holding, and why.
 *
 * An exemption is never deleted, and until now it was never ended either: once recorded it went on
 * excusing the same duty after the activity it rested on had stopped, or after its rule had been
 * replaced. The row stays, says when it stopped, and no longer excuses anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligation_exceptions', function (Blueprint $table): void {
            $table->date('ended_on')->nullable()->after('effective_to');
            $table->string('ended_because', 64)->nullable()->after('ended_on');
        });

        DB::statement('ALTER TABLE legal_obligation_exceptions ADD CONSTRAINT legal_obligation_exceptions_end_says_why '
            .'CHECK ((ended_on IS NULL) = (ended_because IS NULL))');

        $this->exemptRestsOn('is_full AND ended_on IS NULL');
    }

    public function down(): void
    {
        $this->exemptRestsOn('is_full');

        DB::statement('ALTER TABLE legal_obligation_exceptions DROP CONSTRAINT IF EXISTS legal_obligation_exceptions_end_says_why');

        Schema::table('legal_obligation_exceptions', function (Blueprint $table): void {
            $table->dropColumn(['ended_on', 'ended_because']);
        });
    }

    private function exemptRestsOn(string $condition): void
    {
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION premier_obligation_exempt_has_an_exception() RETURNS trigger AS $$
            BEGIN
                IF NEW.applicability = 'exempt' AND NOT EXISTS (
                    SELECT 1 FROM legal_obligation_exceptions
                    WHERE legal_obligation_id = NEW.id AND {$condition}
                ) THEN
                    RAISE EXCEPTION 'an obligation is exempt only where a full exemption is recorded against it';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }
};
