<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Which costs a tax on profit may be reduced by, admitted where a rule is stored.
 *
 * The constraint is rebuilt from the vocabulary the application understands on the day it runs, as
 * `2027_01_31_093000` does and for its reason: several branches add a kind at once, and a list
 * restated in each would leave whichever ran last as the only one admitted.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->admit(RuleOutcome::KINDS);
    }

    /**
     * A rule of this kind that is on record stays as it was written, and no more are taken.
     *
     * Refusing to go back while there is one left an installation half way between two releases.
     */
    public function down(): void
    {
        $this->admit(array_values(array_diff(RuleOutcome::KINDS, [RuleOutcome::DEDUCTIBLE_COST])), 'not valid');
    }

    /** @param  list<string>  $kinds */
    private function admit(array $kinds, string $forWhatIsThere = ''): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('alter table legal_rules drop constraint legal_rules_kind_known');
        DB::statement("alter table legal_rules add constraint legal_rules_kind_known check (kind in ({$quoted})) {$forWhatIsThere}");
    }
};
