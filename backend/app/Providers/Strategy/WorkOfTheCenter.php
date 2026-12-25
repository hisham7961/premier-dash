<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Contracts\PutOff;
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

    private const MOST_WAITING = 50;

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

            return [(int) $task->id, []];
        }

        return [(int) $task->id, $this->whatStoodThere($task, $ask, $by, $for)];
    }

    /**
     * One task of the kind is live on this record already. Where nobody does it, it is given to the person who
     * was named; whatever else was asked for and is not so is said, because nothing was written for it.
     *
     * @return list<string>
     */
    private function whatStoodThere(Task $task, TaskAsk $ask, ?User $by, ?User $for): array
    {
        if ($by !== null && $for !== null) {
            $problems = $this->board->together($task, function (Task $held) use ($ask, $by, $for): array {
                if ((int) $held->assigned_to === (int) $for->id || ($held->assigned_to !== null && WorkHolder::leftBehind([$held]) === [])) {
                    return [];
                }

                $before = $this->trail->of($held);
                [, $problems] = $this->board->assign($held, $for, $by);

                if ($problems === [] && $held->target_on === null && $ask->targetOn !== null) {
                    [, $problems] = $this->board->setTarget($held, $ask->targetOn);
                }

                if ($problems === []) {
                    $this->trail->changed($held, $before, $by, 'legal.task.assigned');
                }

                return $problems;
            });

            if ($problems !== []) {
                return $problems;
            }
        }

        $title = mb_substr(trim($ask->title), 0, 255);
        $isAsAsked = ($for === null || (int) $task->assigned_to === (int) $for->id)
            && ($title === '' || $title === (string) $task->title)
            && ($ask->targetOn === null || $ask->targetOn === $task->target_on?->toDateString());

        return $isAsAsked ? [] : ['one_is_open_already'];
    }

    public function about(Model $record, User $reader): array
    {
        return self::readableTo(Task::query(), $reader)->forSubject($record)->with('assignee')
            ->orderByRaw('case when state in (?, ?) then 1 else 0 end', Task::SETTLED)->orderByRaw('target_on nulls last')->orderByDesc('id')->limit(100)->get()
            ->map(static fn (Task $task): array => [
                'id' => (int) $task->id, 'kind' => (string) $task->kind, 'title' => (string) $task->title, 'state' => (string) $task->state,
                'assigned_to' => WhoHasIt::named($task, $reader), 'who_has_it' => WhoHasIt::of($task, $reader), 'target_on' => $task->target_on?->toDateString(),
                'is_mine' => (int) $task->assigned_to === (int) $reader->id,
            ])->values()->all();
    }

    /**
     * What this reader has to do in this company, and the work they may give out that nobody holds or that stands
     * in the name of somebody who can no longer do it.
     */
    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $gives = array_keys(array_filter($this->kinds->all(), static fn (KindOfWork $kind): bool => $reader->hasPermission($kind->givenWith)));

        $ofTheCompany = static fn (): Builder => self::readableTo(Task::query(), $reader)->where('legal_entity_id', $company->id);
        $left = $gives === [] ? [] : self::leftBehind($ofTheCompany()->whereIn('kind', $gives));
        $told = static fn (Builder $of): array => Waiting::atMost(self::MOST_WAITING, $of->whereIn('state', Task::LIVE)->with('subject')
            ->orderByRaw('target_on nulls last')->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (Task $task): Waiting => new Waiting(
                (int) $task->assigned_to === (int) $reader->id ? 'bridges.task' : 'bridges.task_nobody_holds',
                (int) $task->id,
                Said::of(match (true) {
                    $task->assigned_to === null => 'strategy_bridges.work.nobody_holds',
                    (int) $task->assigned_to === (int) $reader->id => 'strategy_bridges.work.yours',
                    default => 'strategy_bridges.work.left_behind',
                }, ['title' => (string) $task->title]),
                $task->state === Task::BLOCKED ? Severity::HIGH : Severity::MEDIUM,
                $task->created_at->toDateString(),
                self::pageOf($task),
                $task->target_on?->toDateString(),
            )), $putOff);

        // Each for itself: many that nobody holds must not push out what is in the reader's own name.
        return [
            ...$told($ofTheCompany()->where('assigned_to', $reader->id)),
            ...$gives === [] ? [] : $told($ofTheCompany()->where(static fn (Builder $either): Builder => $either->where(static fn (Builder $free): Builder => $free->heldByNobody()->whereIn('kind', $gives))
                ->orWhere(static fn (Builder $gone): Builder => $gone->whereIn('id', $left)->where('assigned_to', '!=', $reader->id)))),
        ];
    }

    /**
     * The tasks of the center whose kind this reader may see, about records they may open: a task says in its
     * own words what its record says. The board's own scope still stands under it.
     */
    public static function readableTo(Builder $tasks, User $reader): Builder
    {
        return WorkIsAbout::to($reader)->among($tasks->where('tasks.kind', 'like', self::PREFIX.'%'));
    }

    /**
     * Of these tasks, the live ones that stand in the name of somebody who can no longer do them.
     *
     * @param  Builder<Task>  $tasks
     * @return list<int>
     */
    public static function leftBehind(Builder $tasks): array
    {
        return array_keys(WorkHolder::leftBehind($tasks->whereIn('state', Task::LIVE)->whereNotNull('assigned_to')->with(['assignee', 'subject'])->get()));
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
        // One that asks its reader for more is not named in words that travel further than it does.
        $own = (RequestsWaiting::needsOf($record) ?? []) !== [] ? '' : trim((string) ($record->getAttributes()['title'] ?? $record->getAttributes()['name'] ?? ''));

        return $own !== '' ? ['en' => $own, 'ar' => $own]
            : ['en' => (string) __('strategy_bridges.work.untitled', [], 'en'), 'ar' => (string) __('strategy_bridges.work.untitled', [], 'ar')];
    }
}
