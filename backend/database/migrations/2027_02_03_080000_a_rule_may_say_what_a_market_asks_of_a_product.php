<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two more things an approved rule may say: what a market asks of a product, and what a country
 * makes of a supply, a presence or a transfer that crosses its border.
 *
 * The list is read from the validator rather than written out again, so that the database and
 * `RuleOutcome` cannot come to name different kinds when a third migration does the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow(RuleOutcome::KINDS);
    }

    public function down(): void
    {
        $added = [RuleOutcome::PRODUCT_REQUIREMENT, RuleOutcome::CROSS_BORDER_TREATMENT];

        // A rule of either kind has nowhere to go back to, and leaving it behind the narrower
        // constraint would make the rollback fail half way.
        DB::table('legal_rules')->whereIn('kind', $added)->delete();

        $this->allow(array_values(array_diff(RuleOutcome::KINDS, $added)));
    }

    /** @param  list<string>  $kinds */
    private function allow(array $kinds): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('ALTER TABLE legal_rules DROP CONSTRAINT IF EXISTS legal_rules_kind_known');
        DB::statement("ALTER TABLE legal_rules ADD CONSTRAINT legal_rules_kind_known CHECK (kind IN ({$quoted}))");
    }
};
