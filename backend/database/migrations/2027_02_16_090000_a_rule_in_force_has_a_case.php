<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A rule is not put in force before somebody has written what it should answer.
 *
 * The registry runs the cases. This is for whatever does not come through the registry: a row set to
 * active by hand names an approval, cites a text, and has a case it can be held to.
 *
 * What was already in force is left as it stands, because taking a rule away from the periods it
 * decided would do more harm than a case it never had. The next version of it needs one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_active_has_a_case
            check (status <> 'active' or cases <> '[]'::jsonb) not valid");
    }

    public function down(): void
    {
        DB::statement('alter table legal_rule_versions drop constraint if exists legal_rule_versions_active_has_a_case');
    }
};
