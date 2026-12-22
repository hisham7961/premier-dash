<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\Task;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Carry one run of the checks on a company's books to its end, a couple of minutes at a time.
 *
 * It works for a while, puts itself back on the queue and goes on, so a run over ten years does not
 * hold a worker from everybody else. Each check is settled for good as it is reached: a worker that
 * dies loses the one it was on, and the next one starts there.
 *
 * Unique until it starts and not while it runs, because it queues its own successor. Two of them at
 * once are harmless: the run is held for each check and they take turns.
 */
class RunBooksAudit implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Far above what one check may take, so none is cut off half-way through its own time limit. */
    public int $timeout = 900;

    private const WORK_SECONDS = 120;

    public function __construct(public readonly int $sweepId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'books-audit:'.$this->sweepId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(BooksSweep $sweeps, TaskBoard $tasks): void
    {
        // Remembered for as long as the process lives, and a worker lives for days: an Odoo account
        // that began to record subscriptions yesterday would go on being reported as one without.
        SubscriptionSources::forget();

        // A queue runs as nobody, so the one run this job was given is read by its id alone.
        $sweep = BooksAuditSweep::query()->withoutCompanyScope()->find($this->sweepId);

        if (! $sweep instanceof BooksAuditSweep || ! $sweep->isOpen()) {
            return;
        }

        $until = now()->addSeconds(self::WORK_SECONDS);

        do {
            $sweep = $sweeps->advance($sweep, 1);
        } while ($sweep->isOpen() && now()->lessThan($until));

        if ($sweep->isOpen()) {
            self::dispatch($this->sweepId);

            return;
        }

        $this->askForAReview($sweep, $tasks);

        Log::info('audit.books_swept', [
            'sweep_id' => (int) $sweep->id,
            'company_id' => (int) $sweep->company_id,
            'span' => (string) $sweep->span,
            'state' => (string) $sweep->state,
        ]);
    }

    /**
     * Put what should not wait on the board, once.
     *
     * A task for the company and not for each finding: the first run over a set of books may find
     * hundreds, and hundreds of tasks are a list nobody opens. The board returns the one that is
     * already open, so a morning with something new adds nothing until somebody has finished it.
     */
    private function askForAReview(BooksAuditSweep $sweep, TaskBoard $tasks): void
    {
        $company = $sweep->company;

        if ((string) $sweep->span !== BooksAuditSweep::RECENT || $company === null) {
            return;
        }

        $urgent = BooksAuditFinding::query()->withoutCompanyScope()
            ->newIn($sweep)
            ->whereHas('how', static fn ($method) => $method->where('severity', Insight::URGENT))
            ->exists();

        if ($urgent) {
            $tasks->openFor($company, Task::AUDIT_REVIEW, [
                'title' => (string) __('legal.audit_review_task_title', ['company' => $company->displayName()]),
                'detail' => (string) __('legal.audit_review_task_detail'),
            ]);
        }
    }
}
