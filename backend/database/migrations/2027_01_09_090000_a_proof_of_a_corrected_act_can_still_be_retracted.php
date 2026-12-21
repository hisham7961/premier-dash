<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A mistranscribed certificate does not become true because the decision behind it was corrected.
 *
 * `premier_act_registration_attests_a_recorded_act` fired `before insert OR UPDATE` and demanded
 * that the act be `recorded`. The only UPDATE the proof's own freeze permits is a withdrawal — so
 * once a correction superseded the act, or the act was withdrawn, **its proofs could never be
 * retracted at all**. On an incorporation act that is the worst case available: the one row that
 * lets this platform's record say a company legally exists, standing for ever, because somebody
 * corrected the minute it hangs on.
 *
 * Proven before it was fixed: `GovernanceSpineTest::a_proof_of_a_superseded_act_can_still_be_withdrawn`
 * met `SQLSTATE[23514] … an authority cannot have registered an act this platform has not recorded`
 * on a perfectly ordinary correction.
 *
 * The insert still demands a recorded act, and nothing else is sensible: an authority cannot have
 * registered a decision this platform has not recorded, which is the whole point of the separation
 * §18 asks for. What changes is that the check is no longer re-run on the way out. An act
 * superseded afterwards says nothing about whether the registrar acted at the time, and the proof's
 * own freeze already restricts an UPDATE to the three withdrawal columns, so there is nothing else
 * an UPDATE could be doing.
 *
 * Nothing else about the trigger moves: `pg_trigger_depth() = 0` stays, so a cascade from another
 * trigger is still exempt, for the reason M5d gave.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Narrowed to the insert. The function itself is unchanged and still raises the same
        // sentence; it is simply not asked on an update any more.
        DB::unprepared('drop trigger if exists legal_governance_act_registrations_attest_a_recorded_act on legal_governance_act_registrations');

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_attest_a_recorded_act
            before insert on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_attests_a_recorded_act();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop trigger if exists legal_governance_act_registrations_attest_a_recorded_act on legal_governance_act_registrations');

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_attest_a_recorded_act
            before insert or update on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_attests_a_recorded_act();
        SQL);
    }
};
