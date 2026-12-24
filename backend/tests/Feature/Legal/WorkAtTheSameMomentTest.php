<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Work\TaskBoard;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\TestCase;

final class WorkAtTheSameMomentTest extends TestCase
{
    use AtTheSameMoment;
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], isOwner: true);
        // A Monday.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 06:30:00', 'Asia/Kuwait'));
    }

    /** One finishes it and says with what, while the other cancels it. */
    #[Test]
    public function work_that_was_finished_is_not_cancelled_by_somebody_who_still_saw_it_open(): void
    {
        $board = app(TaskBoard::class);
        [$task] = $board->openFor($this->company, Task::GENERAL, ['title' => 'Ask the bank'], $this->owner, $this->owner);
        $id = (int) $task->id;
        $seen = self::task($id);
        $other = $this->userWith([], [], isOwner: true);
        $this->meanwhile(fn (): array => $board->move(self::task($id), Task::DONE, $this->owner, null, ['note' => 'The bank answered.']));

        [, $problems] = $board->move($seen, Task::CANCELLED, $other);

        self::assertSame(['already_done'], $problems);

        self::assertSame([Task::DONE, 'The bank answered.'], [self::task($id)->state, self::task($id)->completion_note]);
    }

    #[Test]
    public function work_that_was_finished_is_given_to_nobody_and_keeps_its_day_and_its_progress(): void
    {
        $board = app(TaskBoard::class);
        $other = $this->userWith([], [], isOwner: true);

        foreach ([
            'given to somebody' => static fn (Task $task): array => $board->assign($task, $other, $other),
            'given another day' => static fn (Task $task): array => $board->setTarget($task, '2027-01-31'),
            'said to be half done' => static fn (Task $task): array => $board->recordProgress($task, 50, 'Half of it.'),
        ] as $what => $change) {
            [$task] = $board->openFor($this->company, Task::GENERAL, ['title' => 'Ask the bank', 'target_on' => '2026-12-20'], $this->owner, $this->owner);
            $id = (int) $task->id;
            $seen = self::task($id);
            $this->meanwhile(fn (): array => $board->move(self::task($id), Task::DONE, $this->owner));

            self::assertSame(['already_done'], $change($seen)[1], $what);
            $now = self::task($id);
            self::assertSame([(int) $this->owner->id, '2026-12-20', 100], [(int) $now->assigned_to, $now->target_on->toDateString(), $now->progress_percent], $what);
        }
    }

    /** A schedule and a person open the same work. There is one piece of it, and both are told which. */
    #[Test]
    public function work_opened_twice_at_once_is_one_piece_of_work(): void
    {
        $board = app(TaskBoard::class);
        $open = fn (): array => $board->openFor($this->company, Task::GENERAL, ['title' => 'Ask the bank'], $this->owner, $this->owner);
        $first = null;
        $this->meanwhile(static function () use ($open, &$first): void {
            [$first] = $open();
        });

        [$second, $problems] = $open();

        self::assertSame([[], (int) $first?->id], [$problems, (int) $second?->id]);
    }

    /** After the look and before the writing, where only the index stands between them. */
    #[Test]
    public function work_that_the_index_turns_away_is_looked_for_again_and_no_fault(): void
    {
        $open = fn (): array => app(TaskBoard::class)->openFor($this->company, Task::GENERAL, ['title' => 'Ask the bank'], $this->owner, $this->owner);
        $this->asItIsWritten(Task::class, static fn (): array => $open());

        [$task, $problems] = $open();

        self::assertSame([[], (int) $task?->id], [$problems, (int) Task::query()->withoutGlobalScopes()->sole()->id]);
    }

    private static function task(int $id): Task
    {
        return Task::query()->withoutGlobalScopes()->findOrFail($id);
    }
}
