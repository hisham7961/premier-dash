<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Missing\EmptyPurse;
use App\Domain\Workforce\Missing\NoPulse;
use App\Domain\Workforce\Quality\KindOfWork;
use App\Domain\Workforce\Quality\ReadsAColleaguesWork;
use App\Domain\Workforce\Quality\ReviewDesk;
use App\Domain\Workforce\Quality\WhoMayReview;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceReview;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** Every way in which somebody could look at their own work, or at the work of whoever they answer for. */
final class IndependenceTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    private WorkforceDeployment $worker;

    private WorkforceOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality();
        $this->worker = $this->ready(self::found());
        $this->order = $this->done(self::found(), order: ['risk' => 'sensitive'], for: $this->worker);
    }

    #[Test]
    public function no_employee_reviews_itself_its_manager_its_team_or_whoever_reviews_it(): void
    {
        self::assertContains('made_it_themselves', $this->keeps($this->worker));

        foreach (['manager_deployment_id' => 'stands_over_whoever_made_it', 'reviewer_deployment_id' => null] as $as => $why) {
            $one = $this->colleague('report_reviewer');
            $this->pastTheDoors(fn () => $this->worker->forceFill([$as => $one->id])->save());
            self::assertSame($why === null ? [] : [$why], $this->keeps($one), $as);
            $this->pastTheDoors(fn () => $this->worker->forceFill([$as => null])->save());
        }

        $under = $this->colleague('report_reviewer');
        $this->pastTheDoors(fn () => $under->forceFill(['manager_deployment_id' => $this->worker->id])->save());
        self::assertSame(['works_for_whoever_made_it'], $this->keeps($under));

        $each = $this->colleague('report_reviewer');
        $this->pastTheDoors(fn () => $each->forceFill(['reviewer_deployment_id' => $this->worker->id])->save());
        $this->pastTheDoors(fn () => $this->worker->forceFill(['reviewer_deployment_id' => $each->id])->save());
        self::assertSame(['they_review_each_other'], $this->keeps($each));
    }

    #[Test]
    public function no_employee_reviews_a_whole_it_made_a_part_of_or_what_it_asked_for_or_sensitive_work(): void
    {
        $one = $this->colleague('report_reviewer');
        $this->order($this->oursOffice, $one, ['parent_id' => $this->order->id, 'depth' => 1, 'stage' => 'completed']);
        self::assertSame(['made_a_part_of_it'], $this->keeps($one));

        $asked = $this->colleague('report_reviewer');
        $this->order->asked_by_deployment_id = $asked->id;
        self::assertSame(['asked_for_it_themselves'], $this->keeps($asked));
        $this->order->asked_by_deployment_id = null;

        $free = $this->colleague('report_reviewer');
        self::assertSame([[], ['only_a_person_may'], ['only_a_person_may']], [$this->keeps($free), $this->keeps($free, 'person'), $this->keeps($free, 'qualified')]);
        self::assertContains('works_in_another_office', $this->keeps($this->employ($this->plannedOffice, ['permissions' => []])));
        self::assertContains('is_not_at_work', $this->keeps($this->employ($this->oursOffice, ['permissions' => []], state: WorkforceDeployment::SUSPENDED)));
    }

    #[Test]
    public function an_employee_cannot_give_the_word_a_person_was_asked_for(): void
    {
        $review = $this->reviewsOf($this->order)->sole();
        $colleague = $this->colleague('report_reviewer');
        $problems = $this->inOffice($this->oursOffice, $this->half, fn (): array => app(ReviewDesk::class)->give($review, ActingFor::employee($colleague, $this->half, $this->oursOffice, [P::WORKFORCE_REVIEW]), 'accepted', [], 1, ReviewDesk::BY_CHECKS));

        self::assertContains('only_a_person_may', $problems);
        self::assertSame('waiting', $this->reviewsOf($this->order)->sole()->state);
    }

    #[Test]
    public function a_person_reviews_neither_what_they_did_themselves_nor_what_they_may_not_see(): void
    {
        $made = $this->results($this->order)->sole();
        $keeps = fn (User $one, string $level = 'person', string $kind = KindOfWork::OTHER): array => $this->inOffice($this->oursOffice, $one, fn (): array => app(WhoMayReview::class)->keepsPerson($one, $made, $this->order, $this->oursOffice, $level, $kind));

        self::assertSame([], $keeps($this->half));
        self::assertSame(['is_not_qualified_for_it'], $keeps($this->half, 'qualified', KindOfWork::LAW));
        $made->needs = [P::LEGAL_VIEW];
        self::assertSame(['may_not_see_it'], $keeps($this->half));
        foreach ([[[P::LEGAL_VIEW], []], [[], ['may_not_see_it']]] as [$permissions, $why]) {
            $one = $this->employ($this->oursOffice, ['permissions' => $permissions]);
            self::assertSame($why, $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(WhoMayReview::class)->keepsEmployee($one, $made, $this->order, $this->oursOffice)));
        }

        // And it is not told that there is such a review.
        $guarded = $this->done(self::found(restsOn: [P::LEGAL_VIEW]), order: ['risk' => 'sensitive', 'asked_by_user_id' => $this->owner->id, 'on_behalf_of' => $this->owner->id]);
        $review = $this->reviewsOf($guarded)->sole();
        self::assertSame([$this->owner->id, true], [$review->reviewer_user_id, $review->asked_for_it]);
        $this->callAs($this->half, 'GET', $this->at('quality/reviews/'.$review->id))->assertNotFound();
        self::assertNotContains($review->id, array_column($this->callAs($this->half, 'GET', $this->at('quality/reviews'))->assertOk()->json('data'), 'id'));

        // Work a person handed in has no employee behind it.
        $by = (new WorkforceDeliverable)->forceFill(['id' => 0, 'needs' => []] + $made->getAttributes());
        $by->forceFill(['needs' => [], 'deployment_id' => null, 'version_id' => null]);
        $this->pastTheDoors(fn () => DB::table('tasks')->where('id', $this->order->task_id)->update(['assigned_deployment_id' => null, 'assigned_to' => $this->half->id]));
        self::assertSame(['made_it_themselves'], $this->inOffice($this->oursOffice, $this->half, fn (): array => app(WhoMayReview::class)->keepsPerson($this->half, $by, $this->order->refresh(), $this->oursOffice)));
    }

    #[Test]
    public function a_person_reviews_no_whole_they_made_a_part_of_and_no_work_of_whom_they_lead_through_another(): void
    {
        $keeps = fn (bool $evenIfAlone = false): array => $this->inOffice($this->oursOffice, $this->half, fn (): array => app(WhoMayReview::class)->keepsPerson(
            $this->half, WorkforceDeliverable::query()->where('order_id', $this->order->id)->sole(), WorkforceOrder::query()->findOrFail($this->order->id), $this->oursOffice, evenIfAlone: $evenIfAlone,
        ));
        self::assertSame([], $keeps());

        $chief = $this->colleague('chief_of_staff');
        $this->pastTheDoors(fn () => $chief->forceFill(['manager_user_id' => $this->half->id])->save());
        $this->pastTheDoors(fn () => $this->worker->forceFill(['manager_deployment_id' => $chief->id])->save());
        self::assertSame(['stands_over_whoever_made_it'], $keeps());
        $this->pastTheDoors(fn () => $this->worker->forceFill(['manager_deployment_id' => null])->save());

        $part = $this->order($this->oursOffice, null, ['parent_id' => $this->order->id, 'depth' => 1]);
        $this->pastTheDoors(fn () => DB::table('tasks')->where('id', $part->task_id)->update(['assigned_to' => $this->half->id, 'assigned_deployment_id' => null, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]));
        self::assertSame(['made_a_part_of_it'], $keeps());

        // While somebody else could look, being near to it is not excused. Where nobody could, it is, and is said.
        self::assertSame(['made_a_part_of_it'], $keeps(true));
        $this->pastTheDoors(fn () => $this->worker->forceFill(['responsible_user_id' => $this->half->id])->save());
        $this->owner->forceFill(['is_active' => false])->save();
        self::assertSame([], $keeps(true));
        $this->pastTheDoors(fn () => DB::table('tasks')->where('id', $part->task_id)->update(['state' => 'done', 'completed_by' => $this->half->id, 'completed_at' => now(), 'blocked_reason' => null]));
        $this->pastTheDoors(fn () => DB::table('workforce_orders')->where('id', $part->id)->update(['stage' => 'completed', 'stage_reason' => null, 'awaits' => null]));
        $review = $this->reviewsOf($this->order)->sole();
        $this->pastTheDoors(fn () => DB::table('workforce_reviews')->where('id', $review->id)->update(['reviewer_user_id' => $this->half->id]));
        $this->give($this->half, $review, 'accepted')->assertOk()->assertJsonPath('data.remarks.0.code', 'asked_for_it');
    }

    #[Test]
    public function who_leads_a_colleague_is_too_near_to_what_that_colleague_did_by_hand_while_another_could_look(): void
    {
        $byHand = $this->order($this->oursOffice, null);
        $writer = $this->userWith([]);
        $between = $this->userWith([]);
        $this->pastTheDoors(function () use ($byHand, $writer, $between): void {
            DB::table('tasks')->where('id', $byHand->task_id)->update(['assigned_to' => $writer->id, 'assigned_deployment_id' => null, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);

            foreach ([[$writer, $between], [$between, $this->half]] as [$one, $over]) {
                WorkforcePerson::query()->updateOrCreate(['office_id' => $this->oursOffice->id, 'user_id' => $one->id], ['part' => 'employee', 'manager_user_id' => $over->id]);
            }
        });
        $keeps = fn (User $who): array => $this->inOffice($this->oursOffice, $who, function () use ($who, $byHand): array {
            $made = WorkforceDeliverable::query()->where('order_id', $this->order->id)->sole()->setRelation('deployment', null);

            return app(WhoMayReview::class)->keepsPerson($who, $made, WorkforceOrder::query()->findOrFail($byHand->id), $this->oursOffice, evenIfAlone: true);
        });

        // Over them through another colleague, while the owner could look.
        self::assertSame(['stands_over_whoever_made_it'], $keeps($this->half));
        $this->pastTheDoors(static fn () => WorkforcePerson::query()->where('user_id', $between->id)->update(['manager_user_id' => null]));
        self::assertSame([], $keeps($this->half));
    }

    #[Test]
    public function the_database_itself_keeps_a_given_review_and_refuses_a_review_of_ones_own_work(): void
    {
        $review = $this->reviewsOf($this->order)->sole();
        $this->give($this->reviewerOf($review), $review, 'accepted')->assertOk();

        foreach ([['verdict' => 'refused'], ['said' => 'Something else'], ['reviewer_user_id' => $this->insider->id]] as $change) {
            $this->refusedByTheDatabase(static fn () => DB::table('workforce_reviews')->where('id', $review->id)->update($change));
        }

        $this->refusedByTheDatabase(static fn () => DB::table('workforce_checks')->update(['state' => 'passed', 'why' => null]));
        $this->refusedByTheDatabase(static fn () => DB::table('workforce_checks')->delete());
        $this->refusedByTheDatabase(fn () => $this->pastTheDoors(fn () => WorkforceReview::query()->create(['kind' => 'sample', 'level' => 'reviewer', 'reviewer_user_id' => null, 'reviewer_deployment_id' => $this->worker->id, 'answers_to' => $this->owner->id]
            + array_intersect_key($review->getAttributes(), array_flip(['office_id', 'order_id', 'deliverable_id', 'why', 'digest', 'plan_version', 'worker_id', 'worker_version_id'])))));
    }

    #[Test]
    public function an_employee_reads_the_work_of_a_colleague_and_gives_no_verdict_by_it(): void
    {
        $colleague = $this->colleague('data_analyst');
        $read = $this->reads($colleague, $this->order->id);
        self::assertSame([SkillResult::DONE, null, []], [$read->state, $read->why, $read->made], json_encode($read->findings));
        self::assertSame(['checks', 'workforce_deliverable'], [$read->coverage['what'], $read->sources[0]['kind']]);
        self::assertGreaterThan(3, $read->coverage['covered']);
        self::assertSame(['waiting'], $this->reviewsOf($this->order)->pluck('state')->all());

        $own = $this->reads($this->worker, $this->order->id);
        self::assertSame([SkillResult::REFUSED, 'the_desk_refused', ['made_it_themselves']], [$own->state, $own->why, array_column($own->findings, 'key')]);
        self::assertSame('Nobody reviews their own work.', $own->findings[0]['words']['en']);
        self::assertSame([SkillResult::REFUSED, 'not_there'], [$this->reads($colleague, 999999)->state, $this->reads($colleague, 999999)->why]);
    }

    private function reads(WorkforceDeployment $one, int $work): SkillResult
    {
        return $this->inOffice($this->oursOffice, $this->insider, fn (): SkillResult => app(ReadsAColleaguesWork::class)->run(new SkillCall(
            ActingFor::employee(WorkforceDeployment::query()->with('version')->findOrFail($one->id), $this->insider, $this->oursOffice, []), ['work' => $work], new NoPulse, new EmptyPurse,
        )));
    }

    /** @return list<string> */
    private function keeps(WorkforceDeployment $one, string $level = 'reviewer'): array
    {
        return $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(WhoMayReview::class)->keepsEmployee(
            WorkforceDeployment::query()->withoutGlobalScopes()->findOrFail($one->id), WorkforceDeliverable::query()->where('order_id', $this->order->id)->sole(), $this->order, $this->oursOffice, $level,
        ));
    }

    private function refusedByTheDatabase(\Closure $does): void
    {
        try {
            DB::transaction($does);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('The database let it happen.');
    }
}
