<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two rules that look alike and may not be — V4 §15's R15.12.
 *
 * §15 verbatim: "do not treat similar rules as identical without review". R15.12 spells out the
 * shape — two near-identical rules "produces two obligations plus one pending review item;
 * approving the review collapses them into one carrying both provenances, rejecting it leaves two",
 * and no path may merge "on a similarity score alone".
 *
 * That last clause is the whole design. Merging is already possible and already safe: two rules
 * carry the same `legal_rules.obligation_identity` because a curator wrote it there. What this table
 * adds is the only other way an identity may be written — a reviewer approving a proposal — and
 * nothing else, from anywhere, writes it on a resemblance.
 *
 * ## Why a resemblance is not enough
 *
 * The two mistakes are symmetrical and both are expensive. Merging two rules that are not the same
 * filing hides one of them: an entity owes two returns and the Control Tower shows one, which is
 * §4's false clean bill. Leaving two that are the same filing duplicates it: the same return counted
 * twice, both due the same day, and filing one leaves the other overdue for ever. A model can tell
 * which is more likely and cannot tell which is true — §35: "an AI suggestion is not law". So a
 * proposal is recorded with who or what raised it, and a holder of `legal.approve_rules` decides.
 *
 * ## The canonical rule is named, not computed
 *
 * A review names which of the two rules' identity wins. That keeps the merge cheap for the
 * obligations already recorded: the canonical rule's obligations keep the key they have, and only
 * the other rule's are superseded. Choosing by id, or by age, would make the answer depend on the
 * order a curator happened to write them in.
 *
 * ## Nothing is deleted when a merge is approved
 *
 * The obligations recorded under the superseded identity are **closed with a reason naming the
 * merge**, which §9 provides for and which leaves them readable; a filed one is left exactly as it
 * is, because it was owed when it was filed. Deleting them would make the merge unauditable, and
 * re-keying them would rewrite history: an obligation already filed must keep the identity it was
 * filed under.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_rule_merge_reviews', function (Blueprint $table): void {
            $table->id();

            // The pack both rules live in. One pack per (jurisdiction, topic), and an obligation's
            // key is `topic:identity`, so two rules in different packs could not produce the same
            // obligation however alike they looked.
            $table->foreignId('country_pack_id')->constrained('country_packs')->cascadeOnDelete();

            // The rule whose identity wins, and the one that would be merged into it. Restricted:
            // a rule named by a decided review cannot be deleted out from under the record of it.
            $table->foreignId('canonical_rule_id')->constrained('legal_rules')->restrictOnDelete();
            $table->foreignId('candidate_rule_id')->constrained('legal_rules')->restrictOnDelete();

            // The identity both rules would carry. Stored rather than derived from the canonical
            // rule, because that rule's own key may be renamed while the review is pending and the
            // reviewer is approving the identity they were shown.
            $table->string('obligation_identity', 96);

            // Why they look alike, in the words of whoever or whatever raised it. Required: a
            // proposal with no basis is a reviewer being asked to guess.
            $table->text('basis');

            // §7's line, on the table. A model may propose the pair; only a person may approve it.
            $table->string('raised_by_kind', 16);
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status', 16);

            // The approval that authorised the decision. Null while pending.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            $table->timestamps();

            /*
             * One live review per pair. A partial index rather than a plain unique, so a pair that
             * was rejected can be raised again when the law changes — and cannot be raised twice at
             * once, which would let two reviewers reach opposite decisions about the same pair.
             */
            $table->index(['country_pack_id', 'status']);
            $table->index('candidate_rule_id');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legal_rule_merge_reviews_one_pending_per_pair
            ON legal_rule_merge_reviews (canonical_rule_id, candidate_rule_id)
            WHERE status = 'pending'
        SQL);

        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_status_known', <<<'SQL'
            status IN ('pending', 'approved', 'rejected', 'withdrawn')
        SQL);

        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_raised_by_kind_known', <<<'SQL'
            raised_by_kind IN ('person', 'ai_proposed')
        SQL);

        // A rule is not alike itself. Without this, a review could be raised that merged a rule
        // into itself and "approving" it would look like a decision while changing nothing.
        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_two_rules_differ', <<<'SQL'
            canonical_rule_id <> candidate_rule_id
        SQL);

        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_basis_is_not_blank', <<<'SQL'
            btrim(basis) <> ''
        SQL);

        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_identity_is_a_slug', <<<'SQL'
            obligation_identity ~ '^[a-z0-9]+([._-][a-z0-9]+)*$'
        SQL);

        // A decided review names the person who decided it and when. §7: a decision with nobody
        // against it is the thing provenance exists to stop — and an approved merge is the only
        // other way `legal_rules.obligation_identity` is ever written.
        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_a_decision_is_attributed', <<<'SQL'
            status = 'pending'
            OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)
            OR status = 'withdrawn'
        SQL);

        // And an approval, specifically. A rejection is a reviewer declining to change anything and
        // costs no dual control; an approval changes what entities owe and does.
        $this->check('legal_rule_merge_reviews', 'legal_rule_merge_reviews_an_approval_rests_on_one', <<<'SQL'
            status <> 'approved' OR approval_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_rule_merge_reviews');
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
