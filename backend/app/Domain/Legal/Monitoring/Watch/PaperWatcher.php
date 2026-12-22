<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Models\ClosingBlocker;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\Scopes\CompanyScope;

/**
 * Papers that ought to be here and are not.
 *
 * Only where the platform holds a record that says so: work reported done with nothing accepted to
 * show it, a paper whose own date has passed with none in its place, and what a close has asked for
 * and not been given. A registration with no certificate on file is not called missing, because
 * nothing on record says one should be there.
 */
final class PaperWatcher implements Watcher
{
    public const NO_PROOF = 'work_was_reported_done_with_nothing_to_show_it';

    public const RAN_OUT = 'a_paper_ran_out_and_none_replaced_it';

    public const CLOSE_WAITS = 'a_close_waits_for_papers';

    public function subject(): string
    {
        return MonitoringSubjects::MISSING_DOCUMENTS;
    }

    public function look(Look $at): Sightings
    {
        $unproved = LegalObligation::query()
            ->where('legal_entity_id', $at->entityId())
            ->where('applicability', 'yes')
            // A return the authority sent back is not done, whoever filed it.
            ->whereIn('lifecycle_state', array_diff(LegalObligation::FILED_STATES, [LegalObligation::REJECTED]))
            ->whereNotIn('id', LegalObligationEvidence::query()
                ->where('review_state', LegalObligationEvidence::ACCEPTED)
                ->select('legal_obligation_id'))
            ->orderBy('id')
            ->pluck('id');

        $ranOut = LegalDocument::query()
            ->where('legal_entity_id', $at->entityId())
            ->current()
            ->withAuthoritativeExpiry()
            ->whereDate('expires_on', '<', $at->today)
            ->orderBy('id')
            ->pluck('id');

        $seen = (new Sightings)
            ->saw(new Sighting(self::NO_PROOF, Sighting::records('legal_obligation', $unproved), link: $at->page('/legal/status')))
            ->saw(new Sighting(self::RAN_OUT, Sighting::records('legal_document', $ranOut), link: '/legal/documents'));

        foreach ($at->companyIds as $company) {
            $asked = ClosingBlocker::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company)
                ->outstanding()
                ->orderBy('id')
                ->pluck('id');

            $seen->saw(new Sighting(
                self::CLOSE_WAITS,
                Sighting::records('closing_blocker', $asked),
                $company,
                [Permissions::FINANCE_VIEW],
                '/legal/closing',
            ));
        }

        return $seen;
    }
}
