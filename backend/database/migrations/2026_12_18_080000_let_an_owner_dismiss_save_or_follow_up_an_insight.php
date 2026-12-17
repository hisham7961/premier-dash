<?php

declare(strict_types=1);

use App\Domain\Intelligence\Insights\Insight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reader's own decision about one finding.
 *
 * V3 §39: "Allow owners to dismiss, save, or mark insights for follow-up." Insights are computed on
 * every request from figures the registry measured and are deliberately not stored, so a decision
 * cannot be a column on a findings table: there is no findings table. It attaches instead to what
 * recomputation reproduces, which is the fingerprint {@see Insight::fingerprint()}
 * builds from the kind, the subject inside that kind, the companies and the period.
 *
 * ## Why the period is part of the identity
 *
 * A dismissal means "I have seen this", not "never tell me this again". Dismissing September's
 * margin compression must not silence October's, because October's is a different fact about a
 * different month - and an owner who dismissed the first and never heard about the second would
 * have been harmed by the feature. So the period is in the fingerprint, and a finding that recurs
 * in a later period is a new finding with no decision filed against it.
 *
 * ## Why the decision is one reader's
 *
 * `user_id` is the owner of the row, and every read is narrowed to it. One manager dismissing a
 * finding must not hide it from another, who has their own job and their own permissions; §27's
 * "default to deny unless authorized" cuts the other way here, because what is being hidden is a
 * warning rather than a record. An owner who wants a finding gone for everybody turns the check
 * off, which is a different control.
 *
 * ## What is stored, and what deliberately is not
 *
 * The kind, the subject, the period and the companies, which are what the fingerprint is made of
 * and what a person needs to read the row. **No figures.** A decision is a bookmark, not a copy of
 * the evidence: storing the numbers would freeze them, so a saved finding re-read a week later
 * would show last week's figure beside this week's screen. The finding is recomputed and the
 * decision is matched to it.
 *
 * `note` is the reader's own words and `follow_up_on` their own date. Neither is required, because
 * "I have dealt with this" is the common case and asking for a sentence about it is how a feature
 * goes unused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insight_decisions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // The identity, hashed. Short, indexable, and carrying no business data.
            $table->string('fingerprint', 64);

            // The same identity in readable parts, so the row explains itself in a query window.
            $table->string('kind', 64);
            $table->string('subject', 190)->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->jsonb('company_ids');

            // dismissed | saved | follow_up
            $table->string('state', 16);

            $table->text('note')->nullable();
            $table->date('follow_up_on')->nullable();

            $table->timestamps();

            // One decision per reader per finding. Changing one's mind replaces the row rather
            // than adding a second opinion to be resolved later.
            $table->unique(['user_id', 'fingerprint'], 'insight_decisions_unique');

            // The workspace read: this reader's saved and followed-up findings, newest first.
            $table->index(['user_id', 'state']);

            // The index the follow-up list is drawn from - what is due, across kinds.
            $table->index(['user_id', 'follow_up_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insight_decisions');
    }
};
