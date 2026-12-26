<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\CheckList;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** Work goes through the checks as they are, and somebody who neither made nor led it says whether it counts. */
final class ReviewsTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality();
    }

    #[Test]
    public function routine_work_whose_figures_agree_with_the_books_counts_without_anybody_looking(): void
    {
        $order = $this->done(self::found());

        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $said = $this->callAs($this->insider, 'GET', $this->at("orders/{$order->id}/quality"))->assertOk()->json('data');
        self::assertCount(count(CheckList::before()), $said['before']);
        self::assertCount(count(CheckList::after()), $said['results'][0]['checks']);
        $books = collect($said['results'][0]['checks'])->firstWhere('key', 'agrees_with_the_engine');
        self::assertEquals(['passed', ['compared' => 1, 'agreed' => 1, 'moved_on' => 0, 'not_asked' => 0]], [$books['state']['code'], $books['saw']]);
        self::assertSame([], $said['results'][0]['reviews']);
    }

    #[Test]
    public function whoever_was_asked_for_the_look_finds_it_in_their_work_and_the_order_names_them(): void
    {
        // The owner asked, and is named in the order too: somebody else looks at it.
        $order = $this->done(self::found(), ['risk' => 'sensitive', 'reviewer_user_id' => (int) $this->owner->id, 'on_behalf_of' => (int) $this->owner->id, 'asked_by_user_id' => (int) $this->owner->id]);
        $review = $this->reviewsOf($order)->sole();
        $looks = $this->reviewerOf($review);
        self::assertNotSame((int) $this->owner->id, (int) $looks->id);

        $theirs = fn (User $of): array => array_column(collect($this->callAs($of, 'GET', '/api/v1/workforce/mine/orders')->assertOk()->json('data.groups'))->firstWhere('what', 'to_review')['orders'], 'id');
        self::assertSame([[(int) $order->id], []], [$theirs($looks), $theirs($this->owner)]);
        self::assertSame($looks->name, $this->callAs($this->owner, 'GET', $this->at('orders/'.$order->id))->assertOk()->json('data.reviewer.name'));
    }

    #[Test]
    public function a_wrong_figure_goes_back_once_and_then_to_a_person_who_cannot_accept_it(): void
    {
        $asked = 0;
        // It gives one amount, and the books say another whenever they are asked again.
        $order = $this->done(static function () use (&$asked): SkillResult {
            return self::found(++$asked % 2 === 1 ? '120.500' : '99.000');
        });

        self::assertSame(Stage::InReview, $this->stageOf($order), (string) $order->stage_reason);
        self::assertSame(['sent_back', 'in_review'], $this->results($order)->pluck('state')->all());
        $review = $this->reviewsOf($order)->sole();
        self::assertSame(['due', 'person', 'a_check_did_not_hold', 'waiting'], [$review->kind, $review->level, $review->why, $review->state]);

        $reader = $this->reviewerOf($review);
        $this->give($reader, $review, 'accepted')->assertStatus(422)->assertJsonPath('problems.0', 'a_check_still_does_not_hold');
        // Nobody puts a wrong figure aside, whatever they hold.
        $this->callAs($this->owner, 'POST', $this->at("quality/reviews/{$review->id}/set-aside"), ['checks' => ['agrees_with_the_engine'], 'why' => 'It is close enough', 'seen' => 1])->assertStatus(422)->assertJsonPath('problems.0', 'this_is_never_set_aside');

        $this->give($reader, $review, 'returned', [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'The books say another amount']])->assertOk()->assertJsonPath('data.state.code', 'given')->assertJsonPath('data.verdict.code', 'returned');
        self::assertContains($this->stageOf($order), [Stage::Queued, Stage::Running, Stage::Failed]);
        self::assertSame('wrong_figure', $this->reviewsOf($order)->first()->findings[0]['issue']);
        self::assertDatabaseHas('audit_logs', ['action' => 'workforce.review.given', 'user_id' => $reader->id]);
    }

    #[Test]
    public function a_form_that_does_not_fit_is_put_aside_with_a_reason_and_only_then_accepted(): void
    {
        $order = $this->done(self::found(), order: ['expects' => ['result' => 'What was earned', 'form' => 'table']]);
        $review = $this->reviewsOf($order)->sole();
        $address = $this->at("quality/reviews/{$review->id}/set-aside");
        $says = ['checks' => ['is_what_was_asked'], 'why' => 'One figure is enough here', 'seen' => 1];

        $this->callAs($this->insider, 'POST', $address, $says)->assertForbidden();
        $this->callAs($this->owner, 'POST', $address, ['why' => ''] + $says)->assertStatus(422);
        $this->callAs($this->owner, 'POST', $address, ['checks' => ['money_is_named']] + $says)->assertStatus(422)->assertJsonPath('problems.0', 'this_check_holds');
        $this->callAs($this->owner, 'POST', $address, $says)->assertOk()->assertJsonPath('data.set_aside.checks.0.key', 'is_what_was_asked');
        $this->callAs($this->owner, 'POST', $address, $says)->assertStatus(409);

        $this->give($this->reviewerOf($review), $review->refresh(), 'accepted')->assertOk();
        self::assertSame(Stage::Completed, $this->stageOf($order));
        self::assertDatabaseHas('audit_logs', ['action' => 'workforce.review.set_aside', 'user_id' => $this->owner->id]);
    }

    #[Test]
    public function sensitive_work_waits_for_a_person_who_did_not_ask_for_it(): void
    {
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $review = $this->reviewsOf($order)->sole();

        self::assertSame(['person', null], [$review->level, $review->reviewer_deployment_id]);
        self::assertNotSame($this->insider->id, $review->reviewer_user_id);
        $shown = $this->callAs($this->insider, 'GET', $this->at("quality/reviews/{$review->id}"))->assertOk()->json('data');
        self::assertSame([[], 'asked_for_it_themselves'], [$shown['may'], $shown['why_not'][0]['code']]);
        self::assertSame('120.500', $shown['result']['content']['figures'][0]['value'] ?? $shown['result']['content']['figures'][0]['figure']['value'] ?? null);
        // A result is told here as on its own page, so that one part of the screen draws both.
        self::assertSame(
            array_intersect_key($this->callAs($this->insider, 'GET', $this->at("results/{$shown['result']['id']}"))->assertOk()->json('data'), $shown['result']['content']),
            $shown['result']['content'],
        );
        self::assertArrayHasKey('text_ar', $shown['result']['content']['answer'][0]);
        self::assertSame(['note', 'minor', 'material', 'critical'], array_column($shown['choices']['severities'], 'code'));
        $this->give($this->insider, $review, 'accepted')->assertForbidden()->assertJsonPath('problems.0', 'asked_for_it_themselves');

        $reader = $this->reviewerOf($review);
        $this->give($reader, $review, 'accepted', digest: str_repeat('a', 64))->assertStatus(409);
        $this->give($reader, $review, 'accepted', [['issue' => 'old_figure', 'severity' => 'critical']])->assertStatus(422)->assertJsonPath('problems.0', 'accepted_with_a_heavy_fault');
        $this->give($reader, $review, 'returned')->assertStatus(422)->assertJsonPath('problems.0', 'say_what_is_wrong');
        $this->give($reader, $review, 'accepted', [['issue' => 'unclear', 'severity' => 'minor', 'said' => 'Say which months']])->assertOk();
        self::assertSame(Stage::Completed, $this->stageOf($order));
        $this->give($reader, $review, 'accepted')->assertStatus(409);
    }

    #[Test]
    public function who_leads_an_employee_does_not_review_it_and_neither_does_the_employee(): void
    {
        $worker = $this->ready(self::found());
        $this->pastTheDoors(fn () => $worker->forceFill(['manager_user_id' => $this->owner->id])->save());
        $order = $this->done(self::found(), order: ['risk' => 'sensitive'], for: $worker);
        $review = $this->reviewsOf($order)->sole();

        self::assertSame($this->half->id, $review->reviewer_user_id);
        $this->give($this->owner, $review, 'accepted')->assertForbidden()->assertJsonPath('problems.0', 'stands_over_whoever_made_it');
    }

    #[Test]
    public function an_office_of_one_person_may_review_what_that_person_asked_for_and_says_so(): void
    {
        $worker = $this->ready(self::found());
        $this->pastTheDoors(fn () => $worker->forceFill(['responsible_user_id' => $this->insider->id])->save());

        foreach ([$this->half, $this->owner] as $other) {
            $other->forceFill(['is_active' => false])->save();
        }

        $order = $this->done(self::found(), order: ['risk' => 'sensitive'], for: $worker);
        $review = $this->reviewsOf($order)->sole();
        self::assertSame([$this->insider->id, true], [$review->reviewer_user_id, $review->asked_for_it]);
        $this->give($this->insider, $review, 'accepted')->assertOk()->assertJsonPath('data.remarks.0.code', 'asked_for_it');
    }

    #[Test]
    public function a_colleague_that_looks_makes_every_check_again_and_leaves_the_words_to_a_person(): void
    {
        $colleague = $this->colleague('report_reviewer');
        $order = $this->done(self::found(), order: ['risk' => 'moderate', 'reviewer_deployment_id' => $colleague->id]);
        $review = $this->reviewsOf($order)->sole();

        self::assertSame([$colleague->id, 'accepted', 'checked_again_by_an_ai', 'given'], [$review->reviewer_deployment_id, $review->verdict, $review->method, $review->state]);
        self::assertNotNull($review->answers_to);
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $said = $this->callAs($this->insider, 'GET', $this->at("quality/reviews/{$review->id}"))->assertOk()->json('data');
        self::assertSame('an_ai_looked', $said['remarks'][0]['code']);
        self::assertStringContainsString('no certificate', $said['remarks'][0]['en']);

        // Whether the parts it was asked for are answered takes a reader: it says so, and a person is asked.
        $order = $this->done(self::found(), order: ['risk' => 'moderate', 'reviewer_deployment_id' => $colleague->id, 'expects' => ['result' => 'What was earned', 'parts' => ['Each month', 'Why']]]);
        [$first, $second] = $this->reviewsOf($order)->all();
        self::assertSame(['cannot_say', 'waiting', 'person', 'the_one_before_could_not_say'], [$first->verdict, $second->state, $second->level, $second->why]);
        self::assertSame(Stage::InReview, $this->stageOf($order));
        $this->give($this->reviewerOf($second), $second, 'accepted')->assertOk();
        self::assertSame(Stage::Completed, $this->stageOf($order));
    }

    #[Test]
    public function whoever_cannot_say_is_not_asked_again_while_the_same_result_waits(): void
    {
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $asked = [];

        while (($review = $this->reviewsOf($order)->firstWhere('state', 'waiting')) !== null) {
            $asked[] = $review->reviewer_user_id;
            self::assertLessThan(5, count($asked));
            $this->callAs($this->reviewerOf($review), 'POST', $this->at("quality/reviews/{$review->id}/give"), ['verdict' => 'cannot_say', 'note' => 'I do not know these books', 'seen' => 1, 'digest' => $review->digest])->assertOk();
        }

        self::assertGreaterThan(1, count($asked));
        self::assertSame($asked, array_values(array_unique($asked)));
        // Nobody is left: the work says so and does not wait in a review that nobody will give.
        self::assertSame([Stage::Blocked, 'nobody_can_look_at_it'], [$this->stageOf($order), $this->pastTheDoors(fn () => $order->refresh()->stage_reason)]);
    }

    #[Test]
    public function the_overview_counts_no_result_its_reader_may_not_know_of(): void
    {
        $this->done(self::found(restsOn: [P::LEGAL_VIEW]), order: ['asked_by_user_id' => $this->owner->id, 'on_behalf_of' => $this->owner->id]);
        $seen = fn (User $reader): array => [($said = $this->callAs($reader, 'GET', $this->at('quality'))->assertOk()->json('data'))['results'], $said['checks'] === []];

        self::assertSame([[0, true], [1, false]], [$seen($this->half), $seen($this->owner)]);
    }

    #[Test]
    public function a_review_of_an_office_that_is_closed_to_the_reader_is_not_there(): void
    {
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $review = $this->reviewsOf($order)->sole();

        $this->give($this->stranger, $review, 'accepted')->assertNotFound();
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/quality/reviews/{$review->id}")->assertNotFound();
        $this->callAs($this->stranger, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/quality/reviews/{$review->id}/give", ['nonsense' => true])->assertNotFound();
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/orders/{$order->id}/quality")->assertNotFound();
        self::assertSame([], $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/quality/reviews")->assertOk()->json('data'));

        $reader = $this->reviewerOf($review);
        self::assertSame([$review->id], array_column($this->callAs($reader, 'GET', '/api/v1/workforce/mine/reviews')->assertOk()->json('data'), 'id'));
        self::assertSame([], $this->callAs($this->insider, 'GET', '/api/v1/workforce/mine/reviews')->json('data'));
        self::assertSame([$review->id], array_column($this->callAs($reader, 'GET', $this->at('quality/reviews?reviewer=me&state=waiting'))->json('data'), 'id'));
        $meta = $this->callAs($reader, 'GET', $this->at('quality/reviews?per_page=1'))->json('meta');
        self::assertEquals(['total' => 1, 'page' => 1, 'per_page' => 1, 'last_page' => 1], array_diff_key($meta, ['choices' => true]));
        self::assertSame(['waiting', 'given', 'withdrawn'], array_column($meta['choices']['states'], 'code'));
        $this->callAs($reader, 'GET', $this->at('quality'))->assertOk()->assertJsonPath('data.waiting.mine', 1)->assertJsonPath('data.needs_a_look.0.id', $review->id);
    }

    #[Test]
    public function what_waits_for_the_reader_comes_before_what_has_waited_longer_for_somebody_else(): void
    {
        $first = $this->reviewsOf($this->done(self::found(), order: ['risk' => 'sensitive']))->sole();
        $second = $this->reviewsOf($this->done(self::found(), order: ['risk' => 'sensitive']))->sole();
        $reader = $this->reviewerOf($second);
        DB::table('workforce_reviews')->where('id', $first->id)->update(['reviewer_user_id' => $this->insider->id]);

        self::assertNotSame($this->insider->id, $reader->id);
        self::assertSame([$second->id, $first->id], array_column($this->callAs($reader, 'GET', $this->at('quality'))->assertOk()->json('data.needs_a_look'), 'id'));
        self::assertSame([$first->id, $second->id], array_column($this->callAs($this->insider, 'GET', $this->at('quality'))->assertOk()->json('data.needs_a_look'), 'id'));
    }

    #[Test]
    public function a_result_that_was_redirected_meanwhile_is_not_accepted_for_the_old_aim(): void
    {
        $order = $this->done(self::found(), order: ['risk' => 'sensitive']);
        $review = $this->reviewsOf($order)->sole();
        $this->pastTheDoors(static fn () => $order->forceFill(['plan_version' => $order->plan_version + 1])->save());

        $this->give($this->reviewerOf($review), $review, 'accepted')->assertStatus(409)->assertJsonPath('problems.0', 'the_aim_is_another_by_now');
    }
}
