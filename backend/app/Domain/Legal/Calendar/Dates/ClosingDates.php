<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Closing\InformationAsked;
use App\Domain\Legal\RecordPage;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * The day a period somebody opened for closing ends, and its books can be settled, and the day by
 * which it needs what somebody was asked for.
 */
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

        yield from $this->needed($span);
    }

    /**
     * What a colleague was asked for is a task with this same day, and stands in the calendar as that. Here
     * is what a bank or a supplier was asked for, whose day whoever asked has to watch, and what was asked
     * before the books were known to be this entity's.
     *
     * @return iterable<CalendarEntry>
     */
    private function needed(CalendarSpan $span): iterable
    {
        $entries = $span->on(
            $span->ofItsBooks(ClosingBlocker::query())
                ->when(! $span->withSettled, fn (Builder $q): Builder => $q->outstanding()),
            'due_on',
        )->orderBy('due_on')->orderBy('id')->get();
        $work = InformationAsked::workOf($entries->modelKeys());

        foreach ($entries as $entry) {
            $task = $work->get($entry->id);

            if ($task !== null && ($span->entityId === null || (int) $task->legal_entity_id === $span->entityId)) {
                continue;
            }

            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $entry->id,
                moment: 'needed_by',
                on: $entry->due_on->toDateString(),
                standing: DateStanding::OURS,
                because: 'the_closing_waits_for_it',
                title: ['en' => $entry->subject, 'ar' => $entry->subject_ar],
                legalEntityId: $span->entityId ?? ($entry->book()->isOwn() ? (int) $entry->legal_entity_id : null),
                companyId: $entry->book()->companyId,
                link: RecordPage::about($entry),
                holderId: (int) ($task->assigned_to ?? $entry->raised_by),
                settled: ! $entry->isOpen(),
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
