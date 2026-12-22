<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How long it takes to close a company in a place, and what could go wrong there entry by entry.
 *
 * Both belong to one subject each, and the table says which: a length on a tax cell or a risk on a
 * formation cost would be read by nobody and corrected by nobody.
 */
return new class extends Migration
{
    private const CHECKS = [
        'a_length_has_two_ends_in_order' => '(days_low IS NULL) = (days_high IS NULL) AND (days_low IS NULL OR (days_low > 0 AND days_low <= days_high))',
        'only_an_exit_has_a_length' => "days_low IS NULL OR dimension = 'dissolution'",
        'risks_are_on_the_risk_cell' => "risks = '[]'::jsonb OR dimension = 'risks'",

        // An entry nobody can look up is a rumour. An amount beside one would look like the law's,
        // and the law's is read from the rule the entry names.
        'a_risk_names_its_source_and_no_amount' => <<<'SQL'
            jsonb_typeof(risks) = 'array'
            AND NOT jsonb_path_exists(risks, '$[*] ? (!exists(@.source_locator ? (@.type() == "string" && @ <> "")) || exists(@.amount))')
        SQL,
    ];

    public function up(): void
    {
        Schema::table('expansion_facts', function (Blueprint $table): void {
            // As the source gives it for the whole. Never added up from the steps, two of which can
            // run side by side.
            $table->unsignedInteger('days_low')->nullable();
            $table->unsignedInteger('days_high')->nullable();

            $table->jsonb('risks')->default(DB::raw("'[]'::jsonb"));
        });

        foreach (self::CHECKS as $name => $rule) {
            DB::unprepared('ALTER TABLE expansion_facts ADD CONSTRAINT expansion_facts_'.$name.' CHECK ('.$rule.')');
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement('ALTER TABLE expansion_facts DROP CONSTRAINT IF EXISTS expansion_facts_'.$name);
        }

        Schema::table('expansion_facts', function (Blueprint $table): void {
            $table->dropColumn(['days_low', 'days_high', 'risks']);
        });
    }
};
