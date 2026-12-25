<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Models\LegalCorrespondence;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/** The day the team gave itself for a piece of work. Never the day the law gives. */
final class TaskDates implements DatedRecords
{
    public function kind(): string
    {
        return 'task';
    }

    public function between(CalendarSpan $span): iterable
    {
        $tasks = $span->on(
            $span->ofTheEntity(Task::query())
                ->when(! $span->withSettled, fn (Builder $q): Builder => $q->live()),
            'target_on',
        )->withSubjectNamed()->orderBy('target_on')->orderBy('id')->get()
            ->loadMorph('subject', [LegalCorrespondence::class => ['paperAsFiled']]);

        foreach ($tasks as $task) {
            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $task->id,
                moment: 'aimed_for',
                on: $task->target_on->toDateString(),
                standing: DateStanding::OURS,
                because: 'the_team_chose_it',
                title: $task->called(),
                legalEntityId: $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
                companyId: $task->company_id === null ? null : (int) $task->company_id,
                jurisdictionId: $task->jurisdiction_id === null ? null : (int) $task->jurisdiction_id,
                // Only its holder has it on their list, so a reader is taken to what it is about.
                link: RecordPage::ofWork($task) ?? '/legal/inbox?task='.$task->id,
                holderId: $task->assigned_to === null ? null : (int) $task->assigned_to,
                settled: $task->isSettled(),
                // Nor is what stands in an area that asks for more ever repeated in a notice.
                namesSomebody: in_array($task->kind, Task::NAMES_PARTIES, true) || WorkIsAbout::asksForMore($task->subject),
                withAnEmployee: $task->assigned_deployment_id === null ? null : $task,
                tellsOfHarm: $task->kind === Task::REPORT_ACTION,
                // What there is to do about a letter is for whoever reaches the letter.
                filedUnder: $task->subject instanceof LegalCorrespondence ? $task->subject->filedUnder() : [],
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }
}
