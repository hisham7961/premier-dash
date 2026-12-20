<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Models\InsightDecision;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What one reader has already decided about the findings they have been shown.
 *
 * V3 §39 asks that an owner be able to dismiss, save or mark a finding for follow-up. Findings are
 * recomputed on every request, so this is the join between a computed list and a stored reading:
 * the fingerprint {@see Insight::fingerprint()} builds is the key, and every query here is narrowed
 * to one `user_id`, because a decision is a reading and not a record.
 *
 * Nothing in this class stores a figure. A saved finding is re-measured when it is read back, so an
 * owner who saved "margin fell 12%" in September and opens the list in October sees September's
 * finding recomputed from September's data - not a copy that has since stopped being true.
 */
final class DecisionBook
{
    /**
     * This reader's decisions about a list of findings, keyed by fingerprint.
     *
     * One query for the whole list rather than one per finding: an insight screen renders a dozen,
     * and a lookup per card is how a screen acquires a dozen queries nobody notices until there are
     * a hundred cards.
     *
     * @param  list<string>  $fingerprints
     * @return array<string, InsightDecision>
     */
    public function forFindings(User $user, array $fingerprints): array
    {
        if ($fingerprints === []) {
            return [];
        }

        return InsightDecision::query()
            ->where('user_id', $user->id)
            ->whereIn('fingerprint', $fingerprints)
            ->get()
            ->keyBy('fingerprint')
            ->all();
    }

    /**
     * Record a decision, replacing this reader's previous one about the same finding.
     *
     * `updateOrCreate` on the composite unique: changing one's mind replaces the row rather than
     * leaving two opinions to be resolved by whichever query sorts first.
     *
     * @param  array{start: string, end: string}  $period
     */
    public function record(
        User $user,
        Insight $insight,
        array $period,
        string $state,
        ?string $note = null,
        ?string $followUpOn = null,
    ): InsightDecision {
        return InsightDecision::query()->updateOrCreate(
            ['user_id' => $user->id, 'fingerprint' => $insight->fingerprint($period)],
            [
                'kind' => $insight->kind,
                'subject' => $insight->subject,
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'company_ids' => $insight->companyIds,
                'state' => $state,
                'note' => $note,
                // Only a follow-up carries a date. A dismissal with a date in it would come back
                // on that date, which is the opposite of what the reader asked for.
                'follow_up_on' => $state === InsightDecision::FOLLOW_UP ? $followUpOn : null,
            ],
        );
    }

    /**
     * Record a decision from its parts rather than from a computed finding.
     *
     * The endpoint's path. A client marks a card it is looking at, and the server must not have to
     * re-run every detector to learn the fingerprint of the one card - the parts the fingerprint is
     * made of are exactly what the client already holds, and they are validated before they get
     * here: the kind against the registered detectors, the companies against the resolved scope.
     *
     * @param  list<int>  $companyIds
     * @param  array{start: string, end: string}  $period
     */
    public function recordParts(
        User $user,
        string $kind,
        ?string $subject,
        array $companyIds,
        array $period,
        string $state,
        ?string $note = null,
        ?string $followUpOn = null,
    ): InsightDecision {
        $insight = new Insight(
            kind: $kind,
            severity: Insight::INFORMATIONAL,
            title: ['en' => '', 'ar' => ''],
            body: ['en' => '', 'ar' => ''],
            companyIds: $companyIds,
            subject: $subject,
        );

        return $this->record($user, $insight, $period, $state, $note, $followUpOn);
    }

    /** Undo a decision, so the finding is shown again. */
    public function forget(User $user, InsightDecision $decision): bool
    {
        if ((int) $decision->user_id !== (int) $user->id) {
            // Belt and braces: the endpoint resolves the row through this reader's own rows, so
            // another reader's decision is already a 404 there. A service that trusted the caller
            // to have checked is a service the next caller forgets to check for.
            return false;
        }

        return (bool) $decision->delete();
    }

    /**
     * This reader's workspace: what they saved and what they marked for follow-up.
     *
     * Dismissals are excluded unless asked for. A dismissal is "I have seen this", and a list of
     * everything a person has ever acknowledged is not a workspace.
     *
     * @return Collection<int, InsightDecision>
     */
    public function workspace(User $user, ?string $state = null): Collection
    {
        $states = $state !== null
            ? [$state]
            : [InsightDecision::SAVED, InsightDecision::FOLLOW_UP];

        return InsightDecision::query()
            ->where('user_id', $user->id)
            ->whereIn('state', $states)
            // Due dates first and soonest, then the newest decisions. A follow-up with no date is
            // not overdue and does not jump the queue.
            ->orderByRaw('follow_up_on is null, follow_up_on asc')
            ->orderByDesc('updated_at')
            ->get();
    }
}
