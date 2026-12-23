<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An advisory policy that does not say which advises aloud, and nothing is held or refused without
 * a policy.
 *
 * Watching in silence is now something a policy asks for. The versions already written keep the word
 * they were approved with: only a version that names none is read the new way.
 *
 * The rule about refusals was there before and did not bite. A trace always has the key, holding a
 * null where no policy spoke, and a null inside the document is a value.
 */
return new class extends Migration
{
    private const NAMES_ITS_POLICY = 'legal_guardrail_decisions_a_refusal_names_its_policy';

    public function up(): void
    {
        DB::statement("alter table legal_guardrail_policy_versions alter column advice set default 'warn'");

        DB::statement('alter table legal_guardrail_decisions drop constraint '.self::NAMES_ITS_POLICY);
        DB::statement('alter table legal_guardrail_decisions add constraint '.self::NAMES_ITS_POLICY
            ." check (effect not in ('held', 'blocked') or coalesce(jsonb_typeof(trace -> 'policy'), 'null') = 'object')");
    }

    public function down(): void
    {
        DB::statement('alter table legal_guardrail_decisions drop constraint '.self::NAMES_ITS_POLICY);
        DB::statement('alter table legal_guardrail_decisions add constraint '.self::NAMES_ITS_POLICY
            ." check (effect not in ('held', 'blocked') or (trace -> 'policy') is not null)");

        DB::statement("alter table legal_guardrail_policy_versions alter column advice set default 'observe'");
    }
};
