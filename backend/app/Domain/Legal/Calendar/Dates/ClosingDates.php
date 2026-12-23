<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Models\ClosingPeriod;
use Illuminate\Database\Eloquent\Builder;

/** The day a period somebody opened for closing ends, and its books can be settled. */
final class ClosingDates implements DatedRecords
{
    public function kind(): string
    {
        return 'closing';
    }

    public function between(CalendarSpan $span): iterable
    {
        $periods = $span->on(
            $span->ofItsBooks(ClosingPeriod::query())
                ->when(! $span->withSettled, fn (Builder $q): Builder => $q->unapproved()),
            'period_end',
        )->orderBy('period_end')->orderBy('id')->get();

        foreach ($periods as $period) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $period->id,
                moment: 'period_ends',
                on: $period->period_end->toDateString(),
                standing: DateStanding::OURS,
                because: 'the_books_own_calendar',
                title: ['en' => $period->label, 'ar' => $period->label],
                legalEntityId: $span->entityId ?? ($period->book()->isOwn() ? (int) $period->legal_entity_id : null),
                companyId: $period->book()->companyId,
                link: RecordPage::about($period),
                settled: $period->isApproved(),
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
