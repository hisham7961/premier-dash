<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;

/** The day accepted evidence stops proving the duty it was accepted for. */
final class EvidenceDates implements DatedRecords
{
    public function kind(): string
    {
        return 'evidence';
    }

    public function between(CalendarSpan $span): iterable
    {
        $accepted = $span->on(
            $span->ofTheEntity(LegalObligationEvidence::query()->with('obligation.rule'))
                ->where('review_state', LegalObligationEvidence::ACCEPTED)
                ->where('shows', LegalObligationEvidence::FULFILMENT),
            'valid_until',
        )->orderBy('valid_until')->orderBy('id')->get();

        foreach ($accepted as $evidence) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $evidence->id,
                moment: 'runs_out',
                on: $evidence->valid_until->toDateString(),
                standing: $evidence->reviewed_at === null ? DateStanding::RECORDED : DateStanding::CONFIRMED,
                because: 'the_evidence_says_so',
                // Called by the duty it proves: its own reference can hold anybody's name.
                title: $evidence->obligation?->called() ?? ['en' => null, 'ar' => null],
                legalEntityId: (int) $evidence->legal_entity_id,
                jurisdictionId: $evidence->obligation?->jurisdiction_id === null ? null : (int) $evidence->obligation->jurisdiction_id,
                link: RecordPage::PAGES[LegalObligation::class].$evidence->legal_obligation_id,
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
