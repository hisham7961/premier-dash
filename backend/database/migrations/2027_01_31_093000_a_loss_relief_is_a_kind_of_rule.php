<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R10.17's rule kind, admitted where a rule is stored.
 *
 * `legal_rules_kind_known` was written from a list frozen inside `2026_12_30_100000`, which is right
 * for a migration and means a kind added to {@see RuleOutcome} afterwards cannot be stored at all:
 * the outcome validates, the reviewer approves it, and the insert fails on a constraint.
 *
 * Rebuilt from `RuleOutcome::KINDS` rather than from a second frozen list, and deliberately so.
 * Several branches of this milestone are written at once; two of them each adding a kind and each
 * restating the list would leave whichever ran last as the only one admitted, with nothing failing
 * until a curator tried the other. Reading the vocabulary means the constraint is whatever the
 * application understands on the day it runs, and `CountryPackSchemaTest` holds the direction that
 * matters: a kind the application does not know is still refused.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->admit(RuleOutcome::KINDS);
    }

    /** Fails, as it should, while a rule of the kind is on record: the rule would have no kind to be. */
    public function down(): void
    {
        $this->admit(array_values(array_diff(RuleOutcome::KINDS, [RuleOutcome::LOSS_RELIEF])));
    }

    /** @param  list<string>  $kinds */
    private function admit(array $kinds): void
    {
        $quoted = implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds));

        DB::statement('alter table legal_rules drop constraint legal_rules_kind_known');
        DB::statement("alter table legal_rules add constraint legal_rules_kind_known check (kind in ({$quoted}))");
    }
};
