<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Legal\Worded;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The work about a record, for the page of that record: who was asked, by whom and by when, whether it
 * was done, and what giving it to somebody else takes.
 *
 * Read from the one board. A page that names the work about its record needs no list of its own.
 */
final class WorkAbout
{
    /** What was finished longer ago is on the list of everybody's work. */
    private const FINISHED = 10;

    private const PEOPLE = ['assignee:id,name', 'assigner:id,name', 'creator:id,name', 'completer:id,name'];

    /** @return list<array<string, mixed>> what is still to do first, then what was finished, the latest first */
    public static function of(Model $record, User $reader): array
    {
        $about = Task::query()->forSubject($record)->withSubjectNamed()->with(self::PEOPLE);
        $rows = self::soonest($about->clone()->live())->get()
            ->concat($about->clone()->where('state', Task::DONE)->orderByDesc('completed_at')->limit(self::FINISHED)->get());
        $closed = WorkIsAbout::to($reader)->closedAmong($rows);

        return $rows
            ->map(static fn (Task $task): array => self::row($task, $reader, isset($closed[(int) $task->id])))
            ->values()->all();
    }

    /**
     * Of a list: the piece still to do about each, by the record's number.
     *
     * @param  Collection<int, covariant Model>  $records  of one kind
     * @return array<int, array<string, mixed>>
     */
    public static function openOn(Collection $records, User $reader): array
    {
        $first = $records->first();

        if ($first === null) {
            return [];
        }

        $rows = self::soonest(Task::query()->live()->where('subject_type', $first->getMorphClass())->whereIn('subject_id', $records->modelKeys()))
            ->withSubjectNamed()->with(self::PEOPLE)->get()
            ->unique('subject_id');
        $closed = WorkIsAbout::to($reader)->closedAmong($rows);

        return $rows
            ->mapWithKeys(static fn (Task $task): array => [(int) $task->subject_id => self::row($task, $reader, isset($closed[(int) $task->id]))])
            ->all();
    }

    /**
     * @param  Builder<Task>  $tasks
     * @return Builder<Task>
     */
    private static function soonest(Builder $tasks): Builder
    {
        return $tasks->orderByRaw('target_on asc nulls last')->orderBy('id');
    }

    /**
     * @param  bool  $withheld  this reader is not told its words: {@see WorkIsAbout}
     * @return array<string, mixed>
     */
    private static function row(Task $task, User $reader, bool $withheld): array
    {
        return [
            'id' => (int) $task->id,
            'what' => TaskSubjects::called((string) $task->kind),
            'title' => $withheld ? null : $task->called(),
            'is_title_withheld' => $withheld,
            'detail' => $withheld ? null : $task->detail,
            'state' => Worded::of('work_state', (string) $task->state),
            'stopped_because' => $withheld ? null : $task->blocked_reason,
            'holder' => WhoHasIt::named($task, $reader),
            'who_has_it' => WhoHasIt::of($task, $reader),
            'asked_by' => ($task->assigner ?? $task->creator)?->name,
            'asked_at' => ($task->assigned_at ?? $task->created_at)?->toIso8601String(),
            'target_on' => $task->target_on?->toDateString(),
            'done_by' => WhoHasIt::finishedBy($task, $reader),
            'done_at' => $task->completed_at?->toIso8601String(),
            'done_note' => $withheld ? null : $task->completion_note,
            'hand_on' => WorkHolder::handOn($task, $reader),
        ];
    }
}
