<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where one activity's rule exempts what another's requires — V4 §15's R15.11.
 *
 * §15 names exceptions in the same breath as provenance: "Deduplicate overlapping obligations with
 * explicit rule provenance and exceptions". R15.11 is specific about the shape — the obligation is
 * "present with an `exempt` applicability and a linked exception record naming the exempting rule
 * version and its effective period", and "no code path deletes the obligation row".
 *
 * The deletion is the thing being ruled out. A cosmetics trader whose sector rule exempts them from
 * a return the general rule requires could be handled by not writing the obligation at all, and
 * every screen would then be right about what is owed and unable to say why. §9 requires an
 * obligation's status to be reproducible; a row that was never written reproduces nothing, and a
 * reader asking "do we file a VAT return?" gets silence rather than "no, and here is the article
 * that says so".
 *
 * ## `exempt` is a fourth applicability, not a status
 *
 * The three §9 names — yes, no, unknown — are what a *rule* can answer. `exempt` is what an
 * *obligation* reads when an approved exemption removes a duty that otherwise applies, and it is
 * deliberately not the same as `no`: `no` means the law does not reach this entity, `exempt` means
 * it does and then lets it go. A reader who sees `no` has learnt that the question was never theirs;
 * one who sees `exempt` has learnt that it was, and that something answered it for them — which is
 * a thing an auditor will ask about and a thing that stops being true when the exemption lapses.
 *
 * So `legal_obligations_not_applicable_rests_on_a_no` becomes "rests on a no or an exemption". It is
 * still the same guarantee: an `unknown` may never be filed as a clean answer.
 *
 * ## What an exception row says
 *
 * The exempting rule, its exact version, the scope the rule itself states, whether it is full, and
 * the dates that version is in force between. Not a boolean on the obligation: an exemption has a
 * period and an author, and both are what makes it checkable later.
 *
 * A **partial** exemption is recorded and does not remove the duty. An exemption that lowers a rate
 * still leaves a return to file, and letting `full = false` suppress the filing would be the one
 * mistake this table exists to make impossible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_obligation_exceptions', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_obligation_id');

            // Denormalised for `LegalEntityScope`, made safe by the composite foreign key below —
            // the same pattern as the evidence and contribution tables.
            $table->unsignedBigInteger('legal_entity_id');

            // Restricted, like every citation: a rule that exempts a recorded obligation cannot be
            // deleted out from under it.
            $table->foreignId('legal_rule_id')->constrained('legal_rules')->restrictOnDelete();
            $table->foreignId('legal_rule_version_id')->constrained('legal_rule_versions')->restrictOnDelete();

            // What the rule itself says the exemption covers. Stored rather than joined, because
            // the version's outcome may be amended and this is what was read at the time.
            $table->text('scope');

            // Whether the duty goes away entirely. A partial exemption lowers a rate and leaves the
            // filing in place, and nothing here lets `false` suppress an obligation.
            $table->boolean('is_full');

            // The period the exempting version is in force between — R15.11's "effective period".
            // `effective_to` is null for one with no stated end, as everywhere else in this module.
            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            // The activity of the entity's that the exempting rule read, by the same rule as a
            // contribution: empty where it read none.
            $table->string('activity_code', 64)->default('');

            $table->timestampTz('determined_at');
            $table->timestamps();

            // One line per rule per activity, refreshed rather than repeated on every scan.
            $table->unique(
                ['legal_obligation_id', 'legal_rule_id', 'activity_code'],
                'legal_obligation_exceptions_identity_unique',
            );

            $table->index('legal_entity_id');
            $table->index('legal_rule_version_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligation_exceptions
            ADD CONSTRAINT legal_obligation_exceptions_obligation_foreign
            FOREIGN KEY (legal_obligation_id, legal_entity_id)
            REFERENCES legal_obligations (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_obligation_exceptions', 'legal_obligation_exceptions_scope_is_not_blank', <<<'SQL'
            btrim(scope) <> ''
        SQL);

        $this->check('legal_obligation_exceptions', 'legal_obligation_exceptions_period_is_ordered', <<<'SQL'
            effective_to IS NULL OR effective_to >= effective_from
        SQL);

        // ── The fourth applicability ──
        //
        // Replaced rather than dropped: between the two statements the column would accept
        // anything, and a migration is the one moment a table has no guard at all.
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT legal_obligations_applicability_known');
        $this->check('legal_obligations', 'legal_obligations_applicability_known', <<<'SQL'
            applicability IN ('yes', 'no', 'unknown', 'exempt')
        SQL);

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT legal_obligations_not_applicable_rests_on_a_no');
        $this->check('legal_obligations', 'legal_obligations_not_applicable_rests_on_a_no', <<<'SQL'
            compliance_status <> 'not_applicable' OR applicability IN ('no', 'exempt')
        SQL);

        // An obligation reading `exempt` has an exemption behind it or it is reading a word nobody
        // earned. The count is a trigger rather than a CHECK because a CHECK cannot see another
        // table, and it fires on the transition into `exempt` — the moment the claim starts
        // carrying weight — exactly as `premier_obligation_compliant_has_evidence` does.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_obligation_exempt_has_an_exception() RETURNS trigger AS $$
            BEGIN
                IF NEW.applicability = 'exempt' AND NOT EXISTS (
                    SELECT 1 FROM legal_obligation_exceptions
                    WHERE legal_obligation_id = NEW.id AND is_full
                ) THEN
                    RAISE EXCEPTION 'an obligation is exempt only where a full exemption is recorded against it';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_obligations_exempt_rests_on_an_exception
            AFTER INSERT OR UPDATE OF applicability ON legal_obligations
            FOR EACH ROW
            WHEN (NEW.applicability = 'exempt')
            EXECUTE FUNCTION premier_obligation_exempt_has_an_exception();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS legal_obligations_exempt_rests_on_an_exception ON legal_obligations;
            DROP FUNCTION IF EXISTS premier_obligation_exempt_has_an_exception();
        SQL);

        Schema::dropIfExists('legal_obligation_exceptions');

        // What was exempt is one nobody can say anything about once the exemption is gone. The next
        // evaluation says again what it is.
        DB::statement("UPDATE legal_obligations SET applicability = 'unknown', compliance_status = 'unknown' WHERE applicability = 'exempt'");

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT legal_obligations_applicability_known');
        $this->check('legal_obligations', 'legal_obligations_applicability_known', <<<'SQL'
            applicability IN ('yes', 'no', 'unknown')
        SQL);

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT legal_obligations_not_applicable_rests_on_a_no');
        $this->check('legal_obligations', 'legal_obligations_not_applicable_rests_on_a_no', <<<'SQL'
            compliance_status <> 'not_applicable' OR applicability = 'no'
        SQL);
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
