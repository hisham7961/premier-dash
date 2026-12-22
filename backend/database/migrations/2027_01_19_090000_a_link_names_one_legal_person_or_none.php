<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three links in §21 named one entity and two did not — V4 §21 R21.2, R21.18.
 *
 * `legal_case_risks` carries two composite foreign keys, each pinning its row to a single legal
 * person, and the reasoning is written out in the migration that made them: without it a case of one
 * entity could cite a risk of another, and a reader of the first would read the second's penalty
 * through the chain. Two links written in the same fortnight did not follow it.
 *
 * ## `legal_cases.contests_case_id`
 *
 * An appeal names the decision it contests, and the key was `(contests_case_id) → legal_cases (id)`
 * — any case, of any entity. A review of M6b reproduced it: a reader holding two entities could open
 * an appeal under one naming a case of the other, and the row was accepted.
 *
 * It discloses nothing, and that is worth saying plainly rather than overstating the fix. Every step
 * of the chain is resolved through the scoped model, so a reader of only the second entity never
 * learns the appeal exists, and a reader of only the first gets a chain that stops with the response
 * saying it stopped. What it leaves is a row that claims one legal person's matter contests
 * another's — a false fact in a register whose whole purpose is to say whose matter is whose, and
 * one that will be read by the exports, the reports and the AI tools that come after this.
 *
 * ## `legal_risks.legal_obligation_id`
 *
 * The same shape one table over: R4.13's "naming the triggering obligation" pointed at
 * `legal_obligations (id)` alone, although that table carries `legal_obligations_id_entity_unique`
 * for exactly this purpose. A risk of one entity could name the duty of another, and a penalty
 * exposure figure would then cite an obligation belonging to somebody else.
 *
 * Both become composite here. Nothing in the application wrote such a row — both ids go through the
 * scoped models — so there is nothing to clean up, and the constraint is a floor under code that was
 * already right rather than a repair of data that was wrong.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE legal_cases DROP CONSTRAINT legal_cases_contests_case_foreign');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_cases
            ADD CONSTRAINT legal_cases_contests_case_foreign
            FOREIGN KEY (contests_case_id, legal_entity_id)
            REFERENCES legal_cases (id, legal_entity_id)
            ON DELETE RESTRICT
        SQL);

        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT legal_risks_legal_obligation_id_foreign');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_risks
            ADD CONSTRAINT legal_risks_legal_obligation_id_foreign
            FOREIGN KEY (legal_obligation_id, legal_entity_id)
            REFERENCES legal_obligations (id, legal_entity_id)
            ON DELETE RESTRICT
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS legal_risks_legal_obligation_id_foreign');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_risks
            ADD CONSTRAINT legal_risks_legal_obligation_id_foreign
            FOREIGN KEY (legal_obligation_id) REFERENCES legal_obligations (id)
            ON DELETE RESTRICT
        SQL);

        DB::statement('ALTER TABLE legal_cases DROP CONSTRAINT IF EXISTS legal_cases_contests_case_foreign');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_cases
            ADD CONSTRAINT legal_cases_contests_case_foreign
            FOREIGN KEY (contests_case_id) REFERENCES legal_cases (id)
            ON DELETE RESTRICT
        SQL);
    }
};
