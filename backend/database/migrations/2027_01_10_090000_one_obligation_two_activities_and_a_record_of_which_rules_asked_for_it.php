<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One obligation where several activities require the same thing — V4 §15's R15.9 and R15.10.
 *
 * The owner's own closing sentence in §15 asks for it: "دعم أكثر من نشاط للشركة الواحدة، ودمج
 * الالتزامات الناتجة عنها دون تكرار" — support several activities for one company, and merge the
 * obligations they produce without repeating them.
 *
 * A trading-and-cosmetics business files one monthly VAT return, not two. Before this, the
 * obligation key was the rule's own key, so a jurisdiction whose pack carries a general VAT rule
 * and a cosmetics-sector VAT rule produced two rows for the same return, both due on the same day,
 * both counted by the Control Tower, and filing one left the other overdue forever.
 *
 * ## Why a declared identity and not a similarity test
 *
 * `legal_rules.obligation_identity` is written by the person who curates the rule. §15 is explicit
 * that similar rules must not be treated as identical without review, and §35 that an AI suggestion
 * is not law. Two rules merge because a curator said they are the same filing — never because their
 * titles are close, their topics match or a model scored them alike. A rule that declares nothing
 * is its own identity, which is exactly today's behaviour, so no existing obligation changes key.
 *
 * It lives on the rule rather than on the version deliberately. Which filing a rule is *about* is
 * the rule's identity; what it requires, and of whom, is the version's. Putting it on the version
 * would let an amendment silently split one obligation into two, or merge two that had been filed
 * separately — and an obligation already filed must keep the identity it was filed under.
 *
 * ## What the contributions table is for
 *
 * R15.10: "A merged obligation keeps explicit provenance for every rule that contributed it — rule
 * id and version, legal source and approval status, and the activity that brought it in — exposed
 * on the obligation rather than collapsed into one unattributed row."
 *
 * So the merged row is not a row with the provenance thrown away. Each rule that asked for this
 * filing keeps its own line: which version decided it, what that version answered on its own, and
 * which of the entity's activities the rule read to get there. A reader looking at one obligation
 * can see that the general VAT rule says yes and the cosmetics rule says yes, or that one says yes
 * and the other could not be evaluated — which is the difference between an obligation that two
 * laws agree on and one that rests on a single leg.
 *
 * `activity_code` is NOT NULL with an empty default, for the reason `trigger_key` is: PostgreSQL
 * treats NULLs as distinct in a unique index, so a rule that reads no activity fact would get a new
 * contribution row on every run and the obligation would accumulate duplicates of its own
 * provenance. "No activity" collides with "no activity".
 *
 * ## Nothing here deletes an obligation
 *
 * §9 requires an obligation's status to be reproducible, which a deletion makes impossible. When an
 * activity stops being verified the rule that read it answers `no` or `unknown` and its contribution
 * says so; the obligation stands on whatever still requires it. The only cascade is from the
 * obligation itself: contributions belong to it and go when it does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_rules', function (Blueprint $table): void {
            // Null means "this rule is its own identity", which is what every existing rule means.
            $table->string('obligation_identity', 96)->nullable()->after('key');
        });

        // The same shape `legal_rules.key` is held to, because it ends up in `obligation_key`
        // alongside the topic and is compared as a string. A blank one would merge every rule that
        // forgot to declare one into a single obligation.
        $this->check('legal_rules', 'legal_rules_obligation_identity_is_a_slug', <<<'SQL'
            obligation_identity IS NULL OR obligation_identity ~ '^[a-z0-9]+([._-][a-z0-9]+)*$'
        SQL);

        Schema::create('legal_obligation_contributions', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_obligation_id');

            // Denormalised so `LegalEntityScope` reaches this table directly rather than through a
            // join a forgetful caller can leave out, and made safe by the composite foreign key
            // below exactly as `legal_obligation_evidence` is.
            $table->unsignedBigInteger('legal_entity_id');

            // Restricted, like every other citation: a rule that still contributes to a recorded
            // obligation cannot be deleted out from under it.
            $table->foreignId('legal_rule_id')->constrained('legal_rules')->restrictOnDelete();
            $table->foreignId('legal_rule_version_id')->constrained('legal_rule_versions')->restrictOnDelete();

            // The activity of the entity's that this rule read to reach its answer, by the code on
            // the verified activity fact. Empty where the rule reads no activity fact at all —
            // a general VAT rule applies to the business whatever it does.
            $table->string('activity_code', 64)->default('');

            // What this rule answered on its own, before the merge. The obligation's own
            // `applicability` is the combination; this is each leg of it.
            $table->string('applicability', 8);
            $table->jsonb('applicability_reason')->default(DB::raw("'{}'::jsonb"));

            // The system clock. When this platform last asked this rule about this obligation.
            $table->timestampTz('determined_at');
            $table->timestamps();

            // One line per rule per activity. Re-running the engine refreshes the line rather than
            // adding another.
            $table->unique(
                ['legal_obligation_id', 'legal_rule_id', 'activity_code'],
                'legal_obligation_contributions_identity_unique',
            );

            $table->index('legal_entity_id');
            $table->index('legal_rule_version_id');
        });

        // Written as SQL because Laravel's Blueprint has no two-column foreign key with a cascade,
        // and this is what makes the denormalised scope column safe rather than merely convenient.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligation_contributions
            ADD CONSTRAINT legal_obligation_contributions_obligation_foreign
            FOREIGN KEY (legal_obligation_id, legal_entity_id)
            REFERENCES legal_obligations (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        // §9's vocabulary, the same three the obligation itself is held to. A contribution carries
        // one rule's answer, and a rule has only ever had three answers to give.
        $this->check('legal_obligation_contributions', 'legal_obligation_contributions_applicability_known', <<<'SQL'
            applicability IN ('yes', 'no', 'unknown')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_obligation_contributions');

        DB::statement('ALTER TABLE legal_rules DROP CONSTRAINT IF EXISTS legal_rules_obligation_identity_is_a_slug');

        Schema::table('legal_rules', function (Blueprint $table): void {
            $table->dropColumn('obligation_identity');
        });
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
