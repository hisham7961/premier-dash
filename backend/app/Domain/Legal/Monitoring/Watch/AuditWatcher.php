<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Legal\Audit\AuditSubject;
use App\Models\LegalAuditRun;

/** Whether the year that ended was audited here, from its first day, or the day the company was formed, to its last. */
final class AuditWatcher implements Watcher
{
    public const NOT_AUDITED = 'last_year_was_not_audited';

    public const UNFINISHED = 'last_years_audit_is_unfinished';

    public function subject(): string
    {
        return MonitoringSubjects::ANNUAL_AUDIT;
    }

    public function look(Look $at): Sightings
    {
        $ownEntries = $at->readsOwnEntries();
        $why = $ownEntries ? null : $at->whyNoDocuments();

        if ($why !== null) {
            return (new Sightings)->couldNotLook($why);
        }

        // Nothing of the year before a company was formed can be audited, so nobody is told that it was not.
        $from = max($at->from, (string) $at->entity->formation_date?->toDateString());
        $covering = LegalAuditRun::query()
            ->where('legal_entity_id', $at->entityId())
            // The one over the books of the year. Another subject over the same days does not stand for it.
            // Entries carry no tax on what was sold, and they do say what the profit was.
            ->where('subject', $ownEntries ? AuditSubject::PROFIT_TAX : AuditSubject::SALES_TAX)
            ->whereDate('scope_from', '<=', $from)
            ->whereDate('scope_to', '>=', $at->to);

        // A company that was left out is named with its reason, and nothing of it can be audited.
        $hasNoBooks = $at->companyIds === [] && ! $ownEntries;

        if ($hasNoBooks || $from > $at->to || $covering->clone()->where('state', LegalAuditRun::COMPLETE)->exists()) {
            return new Sightings;
        }

        $begun = $covering->clone()->where('state', LegalAuditRun::OPEN)->orderByDesc('id')->value('id');

        return (new Sightings)->saw(new Sighting(
            $begun === null ? self::NOT_AUDITED : self::UNFINISHED,
            $begun === null ? Sighting::records('legal_entity', [$at->entityId()]) : Sighting::records('legal_audit_run', [$begun]),
            link: '/legal/audit',
            lasts: false,
        ));
    }
}
