<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Life;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Models\ConnectAccount;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One piece of work for a right that ended, however many readings met it. It is done when the account reads again, and not
 * when somebody says so; where the account is over, nothing is left to do.
 */
final readonly class WorkForAnEndedRight implements HearsOfASource
{
    public function __construct(private TaskBoard $board, private TaskTrail $trail) {}

    public function hear(SourceNews $news): void
    {
        if (in_array($news->kind, [SourceNews::AUTHORITY_ENDED, SourceNews::AUTHORITY_GIVEN, SourceNews::ACCOUNT_OVER], true)) {
            // The board not taking it is no reason to lose that the right ended.
            DB::afterCommit(fn () => rescue(fn () => $news->kind === SourceNews::AUTHORITY_ENDED ? $this->open($news) : $this->close($news)));
        }
    }

    private function open(SourceNews $news): void
    {
        $account = ConnectAccount::query()->findOrFail($news->account);
        [$task] = $this->board->openFor($account, RightToRenew::KIND, [
            'title' => (new RightToRenew)->title($account)['en'], 'detail' => (string) __('enterprise_wire.life.task_says', locale: 'en'), 'target_on' => now()->addDay()->toDateString(),
        ]);

        if ($task instanceof Task && $task->wasRecentlyCreated) {
            $this->trail->opened($task, null, ['account' => (int) $account->id]);
        }
    }

    private function close(SourceNews $news): void
    {
        $tasks = Task::query()->withoutGlobalScope(TaskScope::class)->where('subject_type', (new ConnectAccount)->getMorphClass())->where('subject_id', $news->account)->where('kind', RightToRenew::KIND)->whereIn('state', Task::LIVE)->get();

        // Whoever gave the new right, or ended the account, did the work.
        $by = User::query()->find($news->facts['by'] ?? null);

        foreach ($tasks as $task) {
            $before = $this->trail->of($task);
            [$moved] = $this->board->move($task, $news->kind === SourceNews::ACCOUNT_OVER ? Task::CANCELLED : Task::DONE, $by, (string) __('enterprise_wire.life.'.($news->kind === SourceNews::ACCOUNT_OVER ? 'task_over' : 'task_done'), locale: 'en'));
            $moved instanceof Task && $this->trail->changed($moved, $before, $by);
        }
    }
}
