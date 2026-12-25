<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\ReviewDesk;
use App\Domain\Workforce\Quality\WhoMayReview;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** What somebody holds goes no further by the word of an employee that looks at it, and goes on when it is lifted. */
final class HeldReviewsTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    private WorkforceDeployment $auditor;

    private WorkforceDeployment $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality();
        $this->auditor = $this->colleague('report_reviewer');
        $this->worker = $this->ready(self::found());
        $this->puts($this->auditor, 'audit');
        $this->puts($this->worker, 'finance');
    }

    #[Test]
    public function an_employee_that_looks_waits_while_the_work_its_department_or_that_of_the_worker_is_held(): void
    {
        foreach (['run', 'audit', 'finance', 'office'] as $what) {
            [$order, $review] = $this->waiting();
            $hold = match ($what) {
                'run' => $this->hold('run', (int) $order->id),
                'office' => $this->hold('office', null),
                default => $this->hold('department', $this->department($what)),
            };

            $this->looks($review);
            self::assertSame(['waiting', Stage::InReview], [$this->reviewsOf($order)->sole()->state, $this->stageOf($order)], $what);

            $this->lift($hold);
            $this->looks($review);
            self::assertSame(['accepted', Stage::Completed], [$this->reviewsOf($order)->sole()->verdict, $this->stageOf($order)], $what);
        }
    }

    #[Test]
    public function a_verdict_that_comes_while_the_work_is_held_is_not_taken_and_the_look_of_the_hour_asks_nobody(): void
    {
        [$order, $review] = $this->waiting();
        $hold = $this->hold('run', (int) $order->id);
        $give = fn (): array => $this->inOffice($this->oursOffice, $this->half, fn (): array => app(ReviewDesk::class)->give(WorkforceReview::query()->findOrFail($review->id), ActingFor::employee($this->auditor->refresh(), $this->half, $this->oursOffice, [P::WORKFORCE_REVIEW]), 'accepted', [], 1, ReviewDesk::BY_CHECKS));
        self::assertSame(['is_held'], $give());

        $this->travel(20)->minutes();
        Queue::fake([LookAsAReviewer::class]);
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->lift($hold);
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        Queue::assertPushed(LookAsAReviewer::class, static fn (LookAsAReviewer $one): bool => $one->review === (int) $review->id);
    }

    #[Test]
    public function an_auditor_whose_department_is_held_is_passed_over_and_finished_work_of_a_held_worker_may_be_looked_at(): void
    {
        [$order, $review] = $this->waiting();
        $this->looks($review);
        $keeps = fn (): array => $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(WhoMayReview::class)->keepsEmployee($this->auditor->refresh(), WorkforceDeliverable::query()->where('order_id', $order->id)->sole(), WorkforceOrder::query()->findOrFail($order->id), $this->oursOffice));

        $hold = $this->hold('department', $this->department('finance'));
        self::assertSame([], $keeps());
        $this->lift($hold);
        $this->hold('department', $this->department('audit'));
        self::assertSame(['is_held'], $keeps());
    }

    /** @return array{0: WorkforceOrder, 1: WorkforceReview} */
    private function waiting(): array
    {
        $order = $this->queued($this->oursOffice, order: ['risk' => 'moderate', 'reviewer_deployment_id' => $this->auditor->id], for: $this->worker);
        $this->begin($order);
        $this->aWorkerComes();
        $review = $this->reviewsOf($order)->sole();
        self::assertSame(['waiting', $this->auditor->id], [$review->state, $review->reviewer_deployment_id]);

        return [$order, $review];
    }

    private function looks(WorkforceReview $review): void
    {
        $this->app->call([new LookAsAReviewer((int) $review->id), 'handle']);
    }

    private function hold(string $scope, ?int $target): WorkforceHold
    {
        return $this->pastTheDoors(function () use ($scope, $target): WorkforceHold {
            $desk = app(HoldDesk::class);
            [$hold, $problems] = $desk->place($this->oursOffice, $scope, $target, 'Wait for the owner', $this->owner, null, $this->codes($desk, $scope, $target));
            self::assertSame([], $problems);

            return $hold;
        });
    }

    /** @return list<string> */
    private function codes(HoldDesk $desk, string $scope, ?int $target): array
    {
        $warnings = (array) $desk->foresee($this->oursOffice, $scope, $target, $this->owner)->warnings;

        return array_column($warnings, 'code') ?: $warnings;
    }

    private function lift(WorkforceHold $hold): void
    {
        self::assertNotNull($this->pastTheDoors(fn () => app(HoldDesk::class)->lift($hold, $this->oursOffice, $this->owner, 'On again')));
    }

    private function puts(WorkforceDeployment $one, string $department): void
    {
        $this->pastTheDoors(fn () => $one->forceFill(['department_id' => WorkforceDepartment::query()->firstOrCreate(['office_id' => $this->oursOffice->id, 'key' => $department], ['name_en' => $department, 'name_ar' => 'قسم'])->id])->save());
    }

    private function department(string $key): int
    {
        return (int) $this->pastTheDoors(fn () => WorkforceDepartment::query()->where('office_id', $this->oursOffice->id)->where('key', $key)->value('id'));
    }
}
