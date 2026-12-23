<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\RecordPage;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** The day an authority wants its answer, on the calendar of the place that wrote. */
final class LetterDates implements DatedRecords
{
    public function kind(): string
    {
        return 'letter';
    }

    public function between(CalendarSpan $span): iterable
    {
        $letters = $this->live($span)
            ->whereIn('response_due_state', CorrespondenceVocabulary::DEADLINE_DATED)
            ->whereNotNull('response_due_at')
            // A day wider on each side: the instant is stored, and which day it is depends on where.
            ->whereBetween('response_due_at', [
                CarbonImmutable::parse($span->from, 'UTC')->subDay(),
                CarbonImmutable::parse($span->to, 'UTC')->addDays(2),
            ])
            ->orderBy('response_due_at')->orderBy('id')->get();

        foreach ($letters as $letter) {
            $on = BusinessTime::dayOf(CarbonImmutable::instance($letter->response_due_at), $letter->response_due_zone);

            if (! $span->holds($on)) {
                continue;
            }

            [$standing, $because] = $letter->response_due_reviewed_at === null
                ? [DateStanding::UNCERTAIN, 'nobody_checked_the_date_in_the_letter']
                : [DateStanding::CONFIRMED, 'a_person_checked_it'];

            yield $this->entry($letter, $on, $standing, $because);
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        $letters = $this->live($span)
            ->whereIn('response_due_state', [CorrespondenceVocabulary::DEADLINE_UNKNOWN, CorrespondenceVocabulary::DEADLINE_NOT_READ])
            ->orderBy('id')->get();

        foreach ($letters as $letter) {
            yield $this->entry($letter, null, DateStanding::NOT_WORKED_OUT,
                $letter->response_due_state === CorrespondenceVocabulary::DEADLINE_NOT_READ
                    ? 'nobody_read_the_letter_for_a_date'
                    : 'the_letter_states_no_date');
        }
    }

    /**
     * Letters to us. One that an answer was sent to is settled, and one of ours has no day to be
     * answered by.
     *
     * @return Builder<LegalCorrespondence>
     */
    private function live(CalendarSpan $span): Builder
    {
        return $span->ofTheEntity(LegalCorrespondence::query())
            ->where('direction', CorrespondenceVocabulary::INCOMING)
            ->with('document.'.LegalDocument::FILED_UNDER)
            ->withAnswered()
            ->when(! $span->withSettled, fn (Builder $q): Builder => $q->unanswered());
    }

    private function entry(LegalCorrespondence $letter, ?string $on, string $standing, string $because): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $letter->id,
            moment: 'answer_by',
            on: $on,
            standing: $standing,
            because: $because,
            title: ['en' => $letter->subject, 'ar' => $letter->subject_ar],
            legalEntityId: (int) $letter->legal_entity_id,
            companyId: $letter->company_id === null ? null : (int) $letter->company_id,
            jurisdictionId: $letter->jurisdiction_id === null ? null : (int) $letter->jurisdiction_id,
            zone: $letter->response_due_zone,
            link: RecordPage::about($letter),
            settled: $letter->isTerminal() || $letter->isAnswered(),
            namesSomebody: true,
            filedUnder: array_values(array_unique([
                ...($letter->company_id === null ? [] : [(int) $letter->company_id]),
                ...($letter->document?->attachment?->companyIds() ?? []),
            ])),
        );
    }
}
