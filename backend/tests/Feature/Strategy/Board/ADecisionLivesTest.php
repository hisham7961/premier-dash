<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;
use Throwable;

/** From a question to its outcome: what a yes takes, what takes it back, and what is learned. */
final class ADecisionLivesTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theBoardIsReady();
    }

    #[Test]
    public function a_question_goes_from_the_board_over_the_gate_to_its_outcome_and_its_lesson(): void
    {
        $decision = $this->opened();
        $asked = $this->asked($decision);
        $this->assertSame('awaiting_approval', $this->decision($decision->id)->state);
        $this->act($decision, 'begin')->assertUnprocessable();

        $this->answers($asked)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('approved', $this->decision($decision->id)->state);
        $this->act($decision, 'begin')->assertOk()->assertJsonPath('data.state', 'in_progress');
        $this->assertNotNull(Approval::query()->findOrFail($asked)->consumed_at);
        $this->act($decision, 'begin')->assertUnprocessable()->assertJsonPath('problems', ['not_in_this_state']);

        $this->act($decision, 'close', ['note' => 'Opened its doors'])->assertOk()->assertJsonPath('data.state', 'closed');
        $this->act($decision, 'outcome', ['value' => '110', 'note' => 'Counted at the door'])->assertUnprocessable()->assertJsonPath('problems', ['its_days_are_not_over']);
        $this->travelTo('2027-04-02 09:00:00');
        $this->act($decision, 'outcome')->assertUnprocessable()->assertJsonPath('problems', ['somebody_has_to_tell_it']);
        $this->act($decision, 'outcome', ['value' => '110', 'note' => 'Counted at the door'])->assertOk()->assertJsonPath('data.state', 'outcome_measured');
        // Ten in a hundred over what was expected, and five were allowed for.
        $outcome = StrategyOutcome::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['better', 0, 0], [$outcome->outcome, bccomp('10', (string) $outcome->variance, 4), bccomp('10', (string) $outcome->off_percent, 4)]);
        $this->act($decision, 'outcome', ['value' => '90', 'note' => 'Again'])->assertUnprocessable();

        $this->act($decision, 'lessons', ['text' => 'Count from the first day', 'language' => 'en'])->assertCreated();
        $lesson = StrategyLesson::query()->withoutGlobalScopes()->sole();
        $this->callAs($this->insider, 'PUT', $this->at('lessons/'.$lesson->id), ['state' => 'approved'])->assertForbidden();
        $this->callAs($this->approver, 'PUT', $this->at('lessons/'.$lesson->id), ['state' => 'approved'])->assertOk();

        // The next question of its kind is told of it.
        $facts = $this->heard($this->opened())->packet;
        $this->assertStringContainsString('Count from the first day', (string) json_encode($facts));
        $this->assertSame(['opened', 'board_called', 'board_heard', 'submitted', 'approved', 'begun', 'done', 'measured'],
            array_values(array_diff(DB::table('strategy_decision_steps')->where('decision_id', $decision->id)->orderBy('id')->pluck('step')->all(), ['written'])));
        $this->assertGreaterThan(0, AuditLog::query()->where('action', 'strategy.decision.moved')->count());
    }

    #[Test]
    public function what_is_missing_before_it_can_be_asked_is_named(): void
    {
        $decision = $this->opened();
        $this->act($decision, 'submit', ['revision' => $this->revision($decision)])->assertUnprocessable();
        $this->assertSame([], array_diff(['the_board_was_not_heard', 'nothing_is_chosen', 'nobody_is_responsible', 'nothing_it_is_judged_by'],
            array_column($this->callAs($this->insider, 'GET', $this->at('decisions/'.$decision->id))->json('data.version.lacks_for_approval'), 'key')));
    }

    /** One person decides alone, as an owner does, unless the business asked for two. */
    #[Test]
    public function where_the_business_wants_two_people_whoever_wrote_it_does_not_approve_it_and_a_yes_is_for_what_was_read(): void
    {
        $asked = $this->asked($this->opened());
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::STRATEGY_DECISION_APPROVE], 'legal');
        $this->insider->permissionOverrides()->attach(Permission::query()->where('key', P::STRATEGY_APPROVE)->value('id'));
        $this->answers($asked, by: $this->insider->fresh(['companies', 'permissionOverrides']))->assertUnprocessable();
        $this->callAs($this->approver, 'POST', $this->at("requests/{$asked}/approve"), ['seen_digest' => str_repeat('0', 64)])->assertUnprocessable();
        $this->assertSame('pending', Approval::query()->findOrFail($asked)->status);
    }

    #[Test]
    public function what_changes_after_the_request_or_the_yes_takes_both_away(): void
    {
        $waits = $this->opened();
        $asked = $this->asked($waits);
        $this->law->state = LegalStanding::PARTLY_KNOWN;
        $this->answers($asked)->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
        $this->follow();
        $this->assertSame('reopened', $this->decision($waits->id)->state);
        $this->assertNotSame('pending', Approval::query()->findOrFail($asked)->status);

        $this->law->state = LegalStanding::CLEAR;
        $given = $this->opened();
        $this->answers($this->asked($given))->assertOk();
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [Section::GOALS => [new Statement('goal:1', ['name' => 'Fewer shops'], Standing::OWNER_STATED, isPublic: false)]], $this->owner));
        $this->act($given, 'begin')->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_approved']);
        $told = $this->callAs($this->insider, 'GET', $this->at("decisions/{$given->id}/changes"))->assertOk()->getContent();
        $this->assertStringContainsString('More shops', (string) $told);
    }

    #[Test]
    public function what_cannot_be_read_now_is_no_change_and_lets_nothing_begin(): void
    {
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $this->law->fails = true;
        $this->act($decision, 'begin')->assertUnprocessable()->assertJsonPath('problems', ['cannot_be_checked_now']);
        $this->follow();
        $this->assertSame('approved', $this->decision($decision->id)->state, 'Nobody knows that anything changed.');
        $this->law->fails = false;
        $this->act($decision, 'begin')->assertOk();

        // While it is being carried out a change is said and stops nothing, and what cannot be read takes that word not back.
        $this->law->state = LegalStanding::PARTLY_KNOWN;
        $this->travel(1)->days();
        $this->follow();
        $this->assertNotSame([], $this->decision($decision->id)->look_again);
        $this->law->fails = true;
        $this->travel(1)->days();
        $this->follow();
        $this->assertSame('in_progress', $this->decision($decision->id)->state);
        $this->assertNotSame([], $this->decision($decision->id)->look_again);
        $this->law->fails = false;
        $this->law->state = LegalStanding::CLEAR;
        $this->travel(1)->days();
        $this->follow();
        $this->assertSame([], $this->decision($decision->id)->look_again);
    }

    #[Test]
    public function a_yes_ends_with_the_right_of_whoever_gave_it(): void
    {
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $this->approver->update(['is_active' => false]);
        $this->act($decision, 'begin')->assertUnprocessable();
        $this->assertSame('approved', $this->decision($decision->id)->state);
    }

    /** Three hundred were hoped for, two hundred and eighty came in, and five in a hundred were allowed for. */
    #[Test]
    public function what_the_books_hold_is_read_there_and_only_once_those_days_were_read(): void
    {
        $books = $this->mirror('ours');
        $books->invoice('INV/1', '2027-02-03', ['untaxed' => '50.000']);
        $books->readEverything();
        $decision = $this->opened();
        $this->answers($this->asked($decision, ['measure' => ['metric' => 'net_invoiced_sales', 'expected' => '300', 'higher_is_better' => true, 'tolerance' => '5', 'from' => '2027-03-01', 'to' => '2027-03-31']]))->assertOk();
        $this->act($decision, 'begin')->assertOk();
        $this->act($decision, 'close', ['note' => 'Done'])->assertOk();
        $books->invoice('INV/2', '2027-03-15', ['untaxed' => '280.000']);
        $this->travelTo('2027-04-02 09:00:00');

        $this->act($decision, 'outcome', ['value' => '900', 'note' => 'As I see it'])->assertUnprocessable()->assertJsonPath('problems', ['the_books_tell_it']);
        $this->act($decision, 'outcome')->assertUnprocessable()->assertJsonPath('problems', ['cannot_be_measured_yet']);
        $this->follow();
        $this->assertSame(0, StrategyOutcome::query()->withoutGlobalScopes()->count(), 'Days nobody read are not days without sales.');

        $books->readEverything();
        $this->travelTo('2027-04-03 09:00:00');
        $this->follow();
        $outcome = StrategyOutcome::query()->withoutGlobalScopes()->sole();
        $this->assertSame([0, 'worse'], [bccomp('-20', (string) $outcome->variance, 3), $outcome->outcome]);
        $this->assertSame('outcome_measured', $this->decision($decision->id)->state);
    }

    #[Test]
    public function what_was_handed_in_stays_as_it_was_and_the_next_words_are_another_version(): void
    {
        $decision = $this->opened();
        $asked = $this->asked($decision);
        $this->answers($asked, 'refuse', with: ['note' => 'Too early'])->assertOk();
        $this->assertSame('rejected', $this->decision($decision->id)->state);
        $this->act($decision, 'reopen', ['note' => 'The rent fell'])->assertOk();
        $this->writes($decision, ['scope' => 'Only the first floor'])->assertOk()->assertJsonPath('data.version.version', 2);
        $first = StrategyDecisionVersion::query()->withoutGlobalScopes()->where('version', 1)->sole();
        $this->callAs($this->insider, 'GET', $this->at("decisions/{$decision->id}/differences?from=1&to=2"))->assertOk()->assertSee('Only the first floor');

        $this->expectException(Throwable::class);
        DB::table('strategy_decision_versions')->where('id', $first->id)->update(['question' => 'Another question']);
    }

    #[Test]
    public function two_who_write_at_once_are_told_and_a_day_that_has_gone_is_no_day(): void
    {
        $decision = $this->opened();
        $revision = $this->revision($decision);
        $this->writes($decision, ['scope' => 'One'])->assertOk();
        $this->callAs($this->insider, 'PUT', $this->at("decisions/{$decision->id}/version"), ['revision' => $revision, 'scope' => 'Two'])->assertUnprocessable()->assertJsonPath('problems', ['changed_meanwhile']);
        $this->act($decision, 'defer', ['until' => '2027-02-10', 'note' => 'Later'])->assertUnprocessable();
        $this->act($decision, 'defer', ['until' => '2027-02-12', 'note' => 'Later'])->assertOk()->assertJsonPath('data.state', 'deferred');
        $this->travelTo('2027-02-12 09:00:00');
        $this->follow();
        $this->assertSame('draft', $this->decision($decision->id)->state);
    }

    #[Test]
    public function nobody_reaches_a_decision_of_another_company_or_writes_money_they_may_not_see(): void
    {
        $decision = $this->opened();
        $this->callAs($this->insider, 'GET', $this->at('decisions/'.$decision->id, $this->ownBooks))->assertNotFound();
        $stranger = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['theirs']->id]);
        $this->callAs($stranger, 'GET', $this->at('decisions/'.$decision->id))->assertNotFound();

        $blind = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]);
        $this->callAs($blind, 'POST', $this->at('decisions'), ['kind' => 'investment', 'language' => 'en', 'question' => 'Do we?', 'options' => [self::north()]])
            ->assertUnprocessable()->assertJsonPath('problems', ['money_is_not_open_to_you']);
        $answer = $this->callAs($blind, 'GET', $this->at('decisions/'.$decision->id))->assertOk();
        $north = collect($answer->json('data.version.options'))->firstWhere('key', 'north');
        $this->assertSame([true, false], [$north['money_withheld'], isset($north['project'])]);
        $this->callAs($blind, 'PUT', $this->at("decisions/{$decision->id}/version"), ['revision' => 1, 'options' => [['name' => 'Another']]])->assertUnprocessable()->assertJsonPath('problems', ['part_not_shown']);
        $this->assertSame(1, StrategyDecision::query()->withoutGlobalScopes()->count());
    }
}
