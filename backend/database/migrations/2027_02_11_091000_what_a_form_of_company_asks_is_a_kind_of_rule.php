<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three more things a law may say, admitted where a rule is stored: what a form of company asks of
 * its owners, a duty that starts with something happening, and how a licence is renewed.
 *
 * The constraint is rebuilt from the vocabulary the application understands on the day it runs, as
 * `2027_02_10_093000` does and for its reason.
 */
return new class extends Migration
{
    private const ADDED = [RuleOutcome::ENTITY_FORM, RuleOutcome::EVENT_DUTY, RuleOutcome::RENEWAL_CYCLE];

    public function up(): void
    {
        $this->admit(RuleOutcome::KINDS);
    }

    /**
     * A rule of one of these kinds that is on record stays as it was written, and no more are taken.
     *
     * Refusing to go back while there is one left an installation half way between two releases.
     */
    public function down(): void
    {
        $this->admit(array_values(array_diff(RuleOutcome::KINDS, self::ADDED)), 'not valid');
    }

    /** @param  list<string>  $kinds */
    private function admit(array $kinds, string $forWhatIsThere = ''): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('alter table legal_rules drop constraint legal_rules_kind_known');
        DB::statement("alter table legal_rules add constraint legal_rules_kind_known check (kind in ({$quoted})) {$forWhatIsThere}");
    }
};
