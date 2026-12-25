<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Auditing;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\Task;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceQualityRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** Finished work is drawn and looked at again, contradictions are laid side by side, and what is found becomes work. */
final class AuditingTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality();
    }

    #[Test]
    public function what_is_drawn_goes_to_the_auditor_who_answers_to_a_person_that_neither_asked_nor_leads(): void
    {
        $this->everythingIsDrawn();
        $order = $this->done(self::found());
        $auditor = $this->colleague('chief_auditor');
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        $this->artisan('premier:workforce-quality')->assertSuccessful();

        $review = $this->reviewsOf($order)->sole();
        self::assertSame(['sample', 'it_was_drawn', $auditor->id, 'waiting'], [$review->kind, $review->why, $review->reviewer_deployment_id, $review->state]);
        self::assertNotContains($review->answers_to, [null, $this->insider->id]);

        $this->app->call([new LookAsAReviewer((int) $review->id), 'handle']);
        $review = $this->reviewsOf($order)->sole();
        self::assertSame(['given', 'accepted', 'checked_again_by_an_ai'], [$review->state, $review->verdict, $review->method]);
        self::assertSame(Stage::Completed, $this->stageOf($order));
    }

    #[Test]
    public function an_auditor_that_manages_the_worker_is_passed_over(): void
    {
        $this->everythingIsDrawn();
        $worker = $this->ready(self::found());
        $auditor = $this->colleague('chief_auditor');
        $this->pastTheDoors(static fn () => $worker->forceFill(['manager_deployment_id' => $auditor->id])->save());
        $order = $this->done(self::found(), for: $worker);
        $this->artisan('premier:workforce-quality');

        $review = $this->reviewsOf($order)->sole();
        self::assertNull($review->reviewer_deployment_id);
        self::assertNotNull($review->reviewer_user_id);
    }

    #[Test]
    public function a_wrong_figure_an_auditor_finds_later_becomes_work_on_the_one_board_once(): void
    {
        $this->everythingIsDrawn();
        $said = '120.500';
        $order = $this->done(static function () use (&$said) {
            return self::found($said);
        });
        $this->colleague('chief_auditor');
        $this->artisan('premier:workforce-quality');
        // The books are corrected afterwards for the same day.
        $said = '118.250';
        $review = $this->reviewsOf($order)->sole();
        $this->app->call([new LookAsAReviewer((int) $review->id), 'handle']);

        $review = $this->reviewsOf($order)->sole();
        self::assertSame(['returned', 'critical', 'wrong_figure'], [$review->verdict, $review->severity, $review->findings[0]['issue']], json_encode($review->findings));
        $work = $this->pastTheDoors(static fn (): WorkforceOrder => WorkforceOrder::query()->findOrFail($review->findings[0]['order']));
        self::assertSame(['follow_up', $order->deployment_id, $review->answers_to], [$work->kind, $work->deployment_id, $work->asked_by_user_id]);
        self::assertStringContainsString('Look at the margin', $this->pastTheDoors(static fn () => Task::query()->withoutGlobalScopes()->find($work->task_id)->title));
        // The finished work stays what it was, and what it says is not written anywhere else.
        self::assertSame(Stage::Completed, $this->stageOf($order));
        self::assertStringNotContainsString('118.250', json_encode($review->findings, JSON_THROW_ON_ERROR));
        self::assertDatabaseMissing('audit_logs', ['action' => 'workforce.review.given', 'user_id' => $order->on_behalf_of]);
    }

    #[Test]
    public function two_results_that_contradict_are_laid_side_by_side_and_the_disagreement_is_kept(): void
    {
        $said = '120.500';
        $worker = $this->ready(static function () use (&$said) {
            return self::found($said);
        });
        $first = $this->again($worker);
        $said = '131.000';
        $second = $this->again($worker);
        $this->artisan('premier:workforce-quality');
        $this->artisan('premier:workforce-quality');

        self::assertCount(0, $this->reviewsOf($first)->where('kind', 'third_look'));
        $review = $this->reviewsOf($second)->where('kind', 'third_look')->sole();
        self::assertSame('person', $review->level);
        $reader = $this->reviewerOf($review);
        $shown = $this->callAs($reader, 'GET', $this->at("quality/reviews/{$review->id}"))->assertOk()->json('data');
        self::assertSame([['131.000', '120.500']], array_map(static fn (array $one): array => [$one['this'], $one['other']], $shown['differences']));
        self::assertSame(['this_one_holds', 'the_other_holds', 'both_stand', 'cannot_say'], array_column($shown['verdicts'], 'code'));

        $this->give($reader, $review, 'accepted')->assertStatus(422)->assertJsonPath('problems.0', 'verdict_not_known');
        $this->give($reader, $review, 'both_stand')->assertStatus(422)->assertJsonPath('problems.0', 'say_why');
        $this->callAs($reader, 'POST', $this->at("quality/reviews/{$review->id}/give"), ['verdict' => 'both_stand', 'note' => 'Two ways to count returns', 'seen' => 1, 'digest' => $review->digest])->assertOk()->assertJsonPath('data.note', 'Two ways to count returns');
        self::assertSame(['passed', 'passed'], [$this->results($first)->sole()->state, $this->results($second)->sole()->state]);
    }

    #[Test]
    public function what_came_of_it_is_said_by_whoever_asked_for_it_and_never_proves_the_reason(): void
    {
        $order = $this->done(self::found());
        $address = $this->at("orders/{$order->id}/outcome");
        $this->callAs($this->insider, 'POST', $address, ['verdict' => 'came_true'])->assertStatus(422);
        $said = $this->callAs($this->insider, 'POST', $address, ['verdict' => 'came_true', 'note' => 'The margin rose'])->assertCreated()->json('data.results.0.reviews.0');
        self::assertSame(['came_true', 'outcome'], [$said['verdict']['code'], $said['remarks'][0]['code']]);
        self::assertStringContainsString('does not prove', $said['remarks'][0]['en']);

        // Work that waits for a review has no outcome yet, and a refused word leaves nothing behind.
        $waits = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $this->callAs($this->insider, 'POST', $this->at("orders/{$waits->id}/outcome"), ['verdict' => 'partly', 'note' => 'Some'])->assertStatus(422)->assertJsonPath('problems.0', 'no_result_counts_yet');
        self::assertCount(0, $this->reviewsOf($waits)->where('kind', 'outcome'));
        $this->callAs($this->stranger, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/orders/{$order->id}/outcome", [])->assertNotFound();
    }

    #[Test]
    public function a_person_asks_for_a_second_look_and_somebody_else_is_asked(): void
    {
        $order = $this->done(self::found());
        $made = $this->results($order)->sole();
        $said = $this->callAs($this->insider, 'POST', $this->at("quality/results/{$made->id}/look"))->assertCreated()->json('data');
        self::assertSame(['sample', 'asked_by_hand', 'waiting'], [$said['kind']['code'], $said['why']['code'], $said['state']['code']]);
        self::assertNotSame('u'.$this->insider->id, $said['reviewer']['id']);
    }

    #[Test]
    public function what_waits_for_a_result_that_was_replaced_is_taken_back_and_a_resting_office_asks_nobody(): void
    {
        $this->everythingIsDrawn();
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $this->pastTheDoors(static fn () => DB::table('workforce_deliverables')->where('order_id', $order->id)->update(['state' => 'kept_back', 'why' => 'another_aim', 'settled_at' => now()]));
        $this->artisan('premier:workforce-quality');
        self::assertSame('withdrawn', $this->reviewsOf($order)->sole()->state);

        $finished = $this->done(self::found());
        $this->turnTheWorkforce(false);
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        self::assertCount(0, $this->reviewsOf($finished));
    }

    #[Test]
    public function a_look_that_waits_for_somebody_who_is_gone_is_asked_of_somebody_else(): void
    {
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $review = $this->reviewsOf($order)->sole();
        $first = $this->reviewerOf($review);
        $first->forceFill(['is_active' => false])->save();
        $this->travel(20)->minutes();
        $this->artisan('premier:workforce-quality')->assertSuccessful();
        $next = $this->reviewsOf($order)->sole();
        self::assertNotContains($next->reviewer_user_id, [null, $first->id, $this->insider->id]);

        $first->forceFill(['is_active' => true])->save();

        // An auditor that never came to it: after a day a person is asked.
        $this->everythingIsDrawn();
        $finished = $this->done(self::found());
        $auditor = $this->colleague('chief_auditor');
        $this->artisan('premier:workforce-quality');
        self::assertSame($auditor->id, $this->reviewsOf($finished)->sole()->reviewer_deployment_id);
        $this->travel(25)->hours();
        $this->artisan('premier:workforce-quality');
        $waits = $this->reviewsOf($finished)->sole();
        self::assertNull($waits->reviewer_deployment_id);
        self::assertNotNull($waits->reviewer_user_id);
    }

    #[Test]
    public function the_draw_is_the_same_every_time_and_about_as_many_as_the_rule_says(): void
    {
        $drawn = array_filter(range(1, 5000), static fn (int $one): bool => Auditing::isDrawn($one, 15));
        self::assertSame($drawn, array_filter(range(1, 5000), static fn (int $one): bool => Auditing::isDrawn($one, 15)));
        self::assertEqualsWithDelta(750, count($drawn), 75);
        // Whoever is drawn at five of a hundred is drawn at fifteen as well.
        self::assertSame([], array_filter(range(1, 5000), static fn (int $one): bool => Auditing::isDrawn($one, 5) && ! Auditing::isDrawn($one, 15)));
        self::assertSame([], array_filter(range(1, 200), static fn (int $one): bool => Auditing::isDrawn($one, 0)));
    }

    #[Test]
    public function an_office_asks_for_more_than_the_platform_and_never_for_less(): void
    {
        $change = fn (array $rules, int $seen = 0, string $why = 'After what was found in June') => $this->callAs($this->owner, 'PUT', $this->at('quality/rules'), ['rules' => $rules, 'why' => $why, 'seen' => $seen]);

        $this->callAs($this->insider, 'PUT', $this->at('quality/rules'), ['rules' => ['least_sample' => 30], 'why' => 'So', 'seen' => 0])->assertForbidden();
        $change(['look' => ['sensitive' => 'checks']])->assertStatus(422)->assertJsonPath('problems.0', 'less_than_the_least');
        $change(['kinds' => ['law' => ['look' => ['routine' => 'checks']]]])->assertStatus(422);
        $change(['kinds' => ['cooking' => []]])->assertStatus(422)->assertJsonPath('problems.0', 'rule_has_an_unknown_part');
        $change(['kinds' => ['finance' => ['look' => ['sensitive' => 'checks']]]])->assertStatus(422);
        $change(['sample' => ['routine' => 0]])->assertStatus(422);
        $change(['look' => ['routine' => 'person']], why: '')->assertStatus(422);
        $said = $change(['look' => ['routine' => 'person']])->assertOk()->json('data');
        self::assertSame([1, 'person', 'After what was found in June'], [$said['number'], $said['rules']['look']['routine'], $said['versions'][0]['why']]);
        $change(['look' => ['routine' => 'reviewer']])->assertStatus(409);
        self::assertDatabaseHas('audit_logs', ['action' => 'workforce.quality_rules.changed', 'user_id' => $this->owner->id]);

        // From now on routine work waits for a person as well.
        self::assertSame(Stage::InReview, $this->stageOf($this->done(self::found())));
    }

    private function everythingIsDrawn(): void
    {
        $this->pastTheDoors(fn () => WorkforceQualityRule::query()->create(['office_id' => $this->oursOffice->id, 'number' => 1, 'why' => 'Invented', 'made_by' => $this->owner->id,
            'body' => ['sample' => ['routine' => 100, 'moderate' => 100, 'sensitive' => 100]]]));
    }

    private function again(WorkforceDeployment $worker): WorkforceOrder
    {
        return $this->done(self::found(), for: $worker);
    }
}
