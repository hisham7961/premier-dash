<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The expansion advisor holds no tax rate and no relief of its own.
 *
 * Both are read from the approved rules in force. A row here would be a second place a rate is
 * written down, and the day the two disagreed the comparison would quote the one nobody reviewed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE expansion_facts
            ADD CONSTRAINT expansion_facts_tax_is_read_from_the_rules
            CHECK (dimension NOT IN ('taxes', 'reliefs'))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE expansion_facts DROP CONSTRAINT IF EXISTS expansion_facts_tax_is_read_from_the_rules');
    }
};
