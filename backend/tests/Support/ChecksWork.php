<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/** Work of an invented office that goes through the checks and the reviews as they are. */
trait ChecksWork
{
    use SignsInAfresh;
    use WorkforceWorld;

    /** @param  list<string>  $permissions */
    private function openTheQuality(array $permissions = []): void
    {
        $this->itIsNoonInTheOffices();
        $this->openTheOffices([P::WORKFORCE_REVIEW, P::WORKFORCE_ASSIGN, ...$permissions]);
        Queue::fake([CarryARun::class, LookAsAReviewer::class]);
    }

    private function at(string $path): string
    {
        return '/api/v1/workforce/offices/'.$this->oursOffice->id.'/'.$path;
    }

    private function ready(SkillResult|Closure $does): WorkforceDeployment
    {
        $this->skillsDo(['sales' => $does]);

        return $this->employ($this->oursOffice, ['skills' => [['key' => 'sales', 'version' => 1]], 'permissions' => []]);
    }

    /** @param  array<string, mixed>  $order */
    private function done(SkillResult|Closure $does, array $order = [], ?WorkforceDeployment $for = null): WorkforceOrder
    {
        $for ??= $this->ready($does);
        $made = $this->queued($this->oursOffice, order: $order, for: $for);
        $this->begin($made);

        $this->aWorkerComes();

        // Work that was sent back once is taken up again after its pause.
        if ($this->stageOf($made) === Stage::RetryScheduled) {
            $this->travelTo($made->retry_at->addSecond());
            $this->artisan('premier:workforce-turns');
            $this->aWorkerComes();
        }

        // The queue hands out what a colleague was asked to look at once the work is out of the hands of its run.
        foreach ($this->reviewsOf($made)->whereNotNull('reviewer_deployment_id') as $review) {
            $this->app->call([new LookAsAReviewer((int) $review->id), 'handle']);
        }

        return $made;
    }

    private function begin(WorkforceOrder $order): void
    {
        $this->pastTheDoors(function () use ($order): void {
            $order->refresh()->load(['deployment.version', 'behalf', 'office']);
            self::assertNotNull(app(Runner::class)->begin($order, ActingFor::employee($order->deployment, $order->behalf, $order->office, [], $order))->run);
        });
    }

    private function colleague(string $role): WorkforceDeployment
    {
        return $this->employ($this->oursOffice, ['skills' => [], 'permissions' => []], ['name_en' => 'Salem', 'name_ar' => 'سالم', 'template_key' => $role, 'template_version' => 1]);
    }

    /** @return Collection<int, WorkforceReview> */
    private function reviewsOf(WorkforceOrder $order): Collection
    {
        return $this->pastTheDoors(static fn () => WorkforceReview::query()->whateverItNeeds()->where('order_id', $order->id)->orderBy('id')->get()->toBase());
    }

    private function reviewerOf(WorkforceReview $review): User
    {
        return User::query()->findOrFail($review->reviewer_user_id);
    }

    private function give(User $by, WorkforceReview $review, string $verdict, array $findings = [], ?string $digest = null): TestResponse
    {
        $seen = $this->pastTheDoors(static fn () => WorkforceReview::query()->whateverItNeeds()->find($review->id)->lock_version);

        return $this->callAs($by, 'POST', $this->at("quality/reviews/{$review->id}/give"), ['verdict' => $verdict, 'findings' => $findings, 'seen' => $seen, 'digest' => $digest ?? $review->digest]);
    }
}
