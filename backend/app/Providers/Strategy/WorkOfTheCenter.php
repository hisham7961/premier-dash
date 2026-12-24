<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The work of the center on the one task board, where it stands beside all other work of a person.
 *
 * The board keeps its rules: whose the work is comes from the record, one live task of a kind on a record
 * unless the kind allows several, and whoever holds one reaches the company and may see its kind. A task
 * approves nothing.
 */
final readonly class WorkOfTheCenter implements SaysWhatWaits, StrategyTasks, TaskSubject
{
    /** Every kind of the center begins like this, which is how its tasks are found among the others. */
    public const PREFIX = 'strategy.';

    /** Where a task is reached whose record has no page of its own. */
    private const CENTER = '/strategy';

    public function __construct(private KindsOfWork $kinds, private TaskBoard $board, private TaskTrail $trail) {}

    /** Make the kinds of the center known to the board. */
    public static function tellTheBoard(TaskSubjects $board, KindsOfWork $kinds): void
    {
        foreach ($kinds->all() as $kind) {
            if (! str_starts_with($kind->kind, self::PREFIX)) {
                throw new LogicException("'{$kind->kind}' is no kind of work of the strategic center.");
            }

            $board->register($kind->record, self::class, new TaskKind(
                $kind->kind, $kind->name, $kind->nameAr, permission: $kind->permission, givenWith: $kind->givenWith,
                severalAtOnce: $kind->severalAtOnce, namesSomebody: $kind->namesSomebody, closesOnEvidence: $kind->closesOnEvidence,
            ));
        }
    }

    public function open(Model $record, string $kind, TaskAsk $ask, ?User $by, ?User $for = null): array
    {
        $known = $this->kinds->all()[$kind] ?? null;

        if (! $known instanceof KindOfWork) {
            return [null, ['unknown_kind:'.$kind]];
        }

        if ($by !== null && ! $by->hasPermission($known->givenWith)) {
            return [null, ['this_work_is_not_yours_to_give']];
        }

        // An assignment names who made it. Work nobody gives waits unassigned, or is given in the name of
        // whoever told the center to do so.
        if ($by === null && $for !== null) {
            return [null, ['somebody_has_to_give_it']];
        }

        if ($ask->targetOn !== null && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ask->targetOn, $day) !== 1 || ! checkdate((int) $day[2], (int) $day[3], (int) $day[1]))) {
            return [null, ['target_on_is_no_day']];
        }

        [$task, $problems] = $this->board->openFor(
            $record, $kind, ['title' => $ask->title, 'detail' => $ask->detail, 'target_on' => $ask->targetOn], $by, $for,
        );

        if ($task === null) {
            return [null, $problems];
        }

        // One that stood there already was written down when it was opened.
        if ($task->wasRecentlyCreated) {
            $this->trail->opened($task, $by);
        }

        return [(int) $task->id, []];
    }

    public function about(Model $record, User $reader): array
    {
        return self::readableTo(Task::query(), $reader)->forSubject($record)->with('assignee')
            ->orderByRaw('case when state in (?, ?) then 1 else 0 end', Task::SETTLED)->orderByRaw('target_on nulls last')->orderByDesc('id')->limit(100)->get()
            ->map(static fn (Task $task): array => [
                'id' => (int) $task->id, 'kind' => (string) $task->kind, 'title' => (string) $task->title, 'state' => (string) $task->state,
                'assigned_to' => $task->assignee?->name, 'target_on' => $task->target_on?->toDateString(),
                'is_mine' => (int) $task->assigned_to === (int) $reader->id,
            ])->values()->all();
    }

    /** What this reader has to do in this company, and the work nobody holds that they may give out. */
    public function waiting(LegalEntity $company, User $reader): array
    {
        $gives = array_keys(array_filter($this->kinds->all(), static fn (KindOfWork $kind): bool => $reader->hasPermission($kind->givenWith)));

        return self::readableTo(Task::query(), $reader)->where('legal_entity_id', $company->id)->whereIn('state', Task::LIVE)->with('subject')
            ->where(static fn (Builder $either): Builder => $either->where('assigned_to', $reader->id)
                ->orWhere(static fn (Builder $free): Builder => $free->whereNull('assigned_to')->whereIn('kind', $gives)))
            ->orderByRaw('target_on nulls last')->orderBy('id')->limit(50)->get()
            ->map(static fn (Task $task): Waiting => new Waiting(
                $task->assigned_to === null ? 'bridges.task_nobody_holds' : 'bridges.task',
                (int) $task->id,
                Said::of($task->assigned_to === null ? 'strategy_bridges.work.nobody_holds' : 'strategy_bridges.work.yours', ['title' => (string) $task->title]),
                $task->state === Task::BLOCKED ? Severity::HIGH : Severity::MEDIUM,
                $task->created_at->toDateString(),
                self::pageOf($task),
                $task->target_on?->toDateString(),
            ))->values()->all();
    }

    /** The tasks of the center whose kind this reader may see. The board's own scope still stands under it. */
    public static function readableTo(Builder $tasks, User $reader): Builder
    {
        return $tasks->where('kind', 'like', self::PREFIX.'%')->whereNotIn('kind', app(TaskSubjects::class)->closedTo($reader));
    }

    /** The page of what the work is about. */
    public static function pageOf(Task $task): string
    {
        return RecordPage::ofWork($task) ?? self::CENTER;
    }

    public function scope(Model $record): array
    {
        return ['legal_entity_id' => (int) $record->getAttribute('legal_entity_id')];
    }

    public function title(Model $record): array
    {
        $own = trim((string) ($record->getAttributes()['title'] ?? $record->getAttributes()['name'] ?? ''));

        return $own !== '' ? ['en' => $own, 'ar' => $own]
            : ['en' => (string) __('strategy_bridges.work.untitled', [], 'en'), 'ar' => (string) __('strategy_bridges.work.untitled', [], 'ar')];
    }
}
