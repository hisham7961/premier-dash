<?php

declare(strict_types=1);

namespace App\Jobs\Workforce;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\AiLook;
use App\Domain\Workforce\Quality\HeldMeanwhile;
use App\Domain\Workforce\Quality\WhoMayReview;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** An employee looks at a result it was asked about, in the name of the person it reports to. */
final class LookAsAReviewer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 30, 120, 600];

    public int $timeout = 300;

    public function __construct(public readonly int $review)
    {
        $this->onQueue('workforce');
    }

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, AiLook $look, WhoMayReview $who): void
    {
        $asked = $offices->upkeep(fn (): ?WorkforceReview => WorkforceReview::query()->whateverItNeeds()->where('state', WorkforceReview::WAITING)->whereNotNull('reviewer_deployment_id')->find($this->review));

        if ($asked === null) {
            return;
        }

        try {
            $offices->within($asked->office_id, (int) $asked->answers_to, function (WorkforceOffice $office, User $person) use ($switch, $look, $who): void {
                $review = WorkforceReview::query()->with('reviewingEmployee.version')->find($this->review);
                $employee = $review?->reviewingEmployee;
                $order = $review === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($review->order_id);

                // While the office rests nobody begins anything. The look of the day calls again.
                if ($review === null || $employee === null || ! $switch->worksFor($office)) {
                    return;
                }

                // Nor does it go on while somebody holds it, its department or the work.
                if ($order !== null && $who->isHeld($employee, $order, $office)) {
                    return;
                }

                // The result is still on its way out of the run that made it.
                if ($review->kind === WorkforceReview::DUE && $order?->stage === Stage::Running) {
                    $this->release(5);

                    return;
                }

                $problems = $look->over($review, ActingFor::employee($employee, $person, $office, $employee->version->terms['permissions'] ?? []));
                $problems === [] || Log::info('workforce.review.not_given', ['review' => $this->review, 'why' => $problems[0]]);
            });
        } catch (HeldMeanwhile) {
            // Somebody stopped it while it was looked at: nothing was said. The look of the hour calls again.
        } catch (OfficeIsClosed) {
            // Whoever it reports to reaches the office no more. The look of the day asks somebody else.
        }
    }

    public function failed(?Throwable $why): void
    {
        Log::warning('workforce.review.look_failed', ['review' => $this->review, 'why' => $why === null ? null : $why::class]);
    }
}
