<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How often an authority asks a registration for a return, and the day one of its periods begins.
 *
 * A number of days could say neither. Ninety days are a quarter in one country and a cycle of ninety
 * days in another, and no number says that a company's quarters begin in February.
 *
 * Nothing is filled in for the rows there are. What somebody recorded as days stays as they wrote it.
 */
return new class extends Migration
{
    private const FREQUENCIES = ['month', 'two_months', 'quarter', 'four_months', 'half_year', 'year'];

    public function up(): void
    {
        Schema::table('legal_entity_registrations', function (Blueprint $table) {
            $table->string('filing_frequency', 16)->nullable()->after('filing_period_days');
            $table->date('filing_periods_from')->nullable()->after('filing_frequency');
        });

        $words = "'".implode("', '", self::FREQUENCIES)."'";

        DB::statement(<<<SQL
            ALTER TABLE legal_entity_registrations
            ADD CONSTRAINT legal_entity_registrations_filing_frequency_known
                CHECK (filing_frequency IS NULL OR filing_frequency IN ({$words})),
            ADD CONSTRAINT legal_entity_registrations_filing_cycle_said_once
                CHECK (filing_frequency IS NULL OR filing_period_days IS NULL)
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legal_entity_registrations
            DROP CONSTRAINT IF EXISTS legal_entity_registrations_filing_frequency_known,
            DROP CONSTRAINT IF EXISTS legal_entity_registrations_filing_cycle_said_once
        SQL);

        Schema::table('legal_entity_registrations', function (Blueprint $table) {
            $table->dropColumn(['filing_frequency', 'filing_periods_from']);
        });
    }
};
