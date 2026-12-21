<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three constraints that made a person undeletable, corrected the way the fourth already was.
 *
 * M5d found this shape once and fixed it once. `..._recorded_names_its_decider` demanded
 * `recorded_by`, and `recorded_by` is `on delete set null` — so deleting a user who had ever
 * recorded a governance act made PostgreSQL set the column null, re-evaluate the CHECK, find it
 * violated and **abort the delete of the user**. A CHECK has no `pg_trigger_depth()` escape to make
 * an exception with, which is why the freeze triggers survive a cascade and these do not. That one
 * was corrected to ask for the organ — `decided_by_body` — which is a fact about the decision and
 * not a row that can go away.
 *
 * Three columns of the same shape were left behind, and they are precisely the three the governance
 * registry is about to start writing:
 *
 *  - `legal_governance_acts.settled_by` on a withdrawn or superseded act;
 *  - `legal_governance_act_registrations.verified_by` on a proof whose provenance is `verified`;
 *  - `legal_governance_act_registrations.withdrawn_by` on a proof somebody took back.
 *
 * Each one turns a person into a row nobody can remove, and the failure arrives at the person's
 * delete rather than at the governance write, so nothing about the message says governance.
 *
 * ## What is kept and what is let go
 *
 * The constraint's purpose is that **the record says what happened**: a settlement states its
 * reason and its moment; a verification states its moment; a withdrawal states its reason and its
 * moment. All of that stays, and every one of those columns is ordinary data that no cascade
 * touches. What is let go is the *attribution*, which is a foreign key to a person — and an
 * attribution that outlives the person it attributes to is exactly what `on delete set null` is for.
 *
 * The one real invariant in the pair `(withdrawn_at is null) = (withdrawn_by is null)` is kept in
 * the direction that still means something: **naming a withdrawer implies there was a withdrawal.**
 * The other direction — a withdrawal must name somebody — is what the cascade breaks, and the
 * reason is required by `..._withdrawal_states_its_reason` either way.
 *
 * Two are renamed, because after this they no longer say what they do: a constraint called
 * `..._is_attributed` that does not require an attribution is a worse lie than no name at all.
 * `legal_governance_acts_settlement_states_its_reason` keeps its name, which was already true of
 * what remains.
 *
 * Nothing here loosens what a *writer* must supply. The registry sets the person on every one of
 * these, and `GovernanceSpineTest` holds the rest of the shape. This is about what survives when a
 * person leaves the business.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A settlement states its reason and its moment. Who settled it detaches with the person.
        DB::statement('alter table legal_governance_acts drop constraint legal_governance_acts_settlement_states_its_reason');
        DB::statement(<<<'SQL'
            alter table legal_governance_acts
                add constraint legal_governance_acts_settlement_states_its_reason check (
                    record_state not in ('withdrawn', 'superseded')
                    or (btrim(coalesce(settled_reason, '')) <> '' and settled_at is not null)
                )
        SQL);

        // A verification states its moment. Who verified it detaches with the person.
        DB::statement('alter table legal_governance_act_registrations drop constraint legal_governance_act_registrations_verified_is_attributed');
        DB::statement(<<<'SQL'
            alter table legal_governance_act_registrations
                add constraint legal_governance_act_registrations_verified_states_its_moment check (
                    provenance <> 'verified' or verified_at is not null
                )
        SQL);

        // Naming a withdrawer implies a withdrawal. The converse is what the cascade breaks.
        DB::statement('alter table legal_governance_act_registrations drop constraint legal_governance_act_registrations_withdrawal_is_attributed');
        DB::statement(<<<'SQL'
            alter table legal_governance_act_registrations
                add constraint legal_governance_act_registrations_withdrawn_by_has_a_moment check (
                    withdrawn_by is null or withdrawn_at is not null
                )
        SQL);
    }

    public function down(): void
    {
        DB::statement('alter table legal_governance_acts drop constraint legal_governance_acts_settlement_states_its_reason');
        DB::statement(<<<'SQL'
            alter table legal_governance_acts
                add constraint legal_governance_acts_settlement_states_its_reason check (
                    record_state not in ('withdrawn', 'superseded')
                    or (btrim(coalesce(settled_reason, '')) <> '' and settled_by is not null and settled_at is not null)
                )
        SQL);

        DB::statement('alter table legal_governance_act_registrations drop constraint legal_governance_act_registrations_verified_states_its_moment');
        DB::statement(<<<'SQL'
            alter table legal_governance_act_registrations
                add constraint legal_governance_act_registrations_verified_is_attributed check (
                    provenance <> 'verified' or (verified_by is not null and verified_at is not null)
                )
        SQL);

        DB::statement('alter table legal_governance_act_registrations drop constraint legal_governance_act_registrations_withdrawn_by_has_a_moment');
        DB::statement(<<<'SQL'
            alter table legal_governance_act_registrations
                add constraint legal_governance_act_registrations_withdrawal_is_attributed check (
                    (withdrawn_at is null) = (withdrawn_by is null)
                )
        SQL);
    }
};
