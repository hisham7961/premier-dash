<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\LegalDocument;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Database\Eloquent\Builder;

/** The day a document on file stops being good, as far as somebody has read it. */
final class DocumentDates implements DatedRecords
{
    public function kind(): string
    {
        return 'document';
    }

    public function between(CalendarSpan $span): iterable
    {
        $read = $span->on($this->onFile($span)->withAuthoritativeExpiry(), 'expires_on')
            ->orderBy('expires_on')->orderBy('id')->get();

        foreach ($read as $document) {
            [$standing, $because] = $document->expiry_provenance === LegalDocument::VERIFIED
                ? [DateStanding::CONFIRMED, 'a_person_checked_it']
                : [DateStanding::RECORDED, $document->expiry_provenance === LegalDocument::OBSERVED
                    ? 'read_from_the_document'
                    : 'typed_by_a_person'];

            yield $this->entry($document, $document->expires_on->toDateString(), $standing, $because);
        }
    }

    /** A date an assistant read out of it is a suggestion until somebody has looked, and is not on the calendar. */
    public function withoutADate(CalendarSpan $span): iterable
    {
        $suggested = $this->onFile($span)
            ->whereNotNull('expires_on')
            ->where('expiry_provenance', LegalDocument::AI_PROPOSED)
            ->orderBy('id')->get();

        foreach ($suggested as $document) {
            yield $this->entry($document, null, DateStanding::NOT_WORKED_OUT, 'its_date_is_only_a_suggestion');
        }
    }

    /** @return Builder<LegalDocument> */
    private function onFile(CalendarSpan $span): Builder
    {
        $papers = LegalDocument::query();

        return $span->ofTheEntity($span->withPrivileged ? $papers->withoutGlobalScope(PrivilegeScope::class) : $papers)
            ->with(LegalDocument::FILED_UNDER)
            ->when(! $span->withSettled, fn (Builder $q): Builder => $q->current());
    }

    private function entry(LegalDocument $document, ?string $on, string $standing, string $because): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $document->id,
            moment: 'runs_out',
            on: $on,
            standing: $standing,
            because: $because,
            title: ['en' => $document->title, 'ar' => $document->title_ar],
            legalEntityId: (int) $document->legal_entity_id,
            jurisdictionId: $document->jurisdiction_id === null ? null : (int) $document->jurisdiction_id,
            link: RecordPage::about($document),
            settled: $document->state !== LegalDocument::ACTIVE,
            namesSomebody: $document->namesAParty(),
            needs: $document->privileged_at === null ? null : Permissions::LEGAL_VIEW_PRIVILEGED,
            filedUnder: $document->attachment?->companyIds() ?? [],
        );
    }
}
