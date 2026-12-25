<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\DecisionApproval;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Http\Support\Requests\RequestInWords;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyScoreModel;
use App\Models\User;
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
    public function a_decision_names_the_profile_it_rests_on_and_a_newer_one_has_it_opened_again(): void
    {
        $by = $this->known()->versionId;
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $named = fn (): array => $this->unattended($this->ours, static fn (): array => StrategyDecisionVersion::query()->whateverItNeeds()->where('decision_id', $decision->id)->whereNotNull('session_id')->pluck('profile_version_id')->all());
        $this->assertSame([$by], $named());

        $this->unattended($this->ours, function (): void {
            StrategyProfileVersion::make($this->ours, [Section::GOALS => [new Statement('goal:1', ['name' => 'Fewer shops'], Standing::OWNER_STATED, isPublic: false)]], $this->owner);
            app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', 1, [Section::GOALS]));
        });

        $this->assertSame('reopened', $this->decision($decision->id)->state);
        $this->assertSame([$by], $named(), 'What was agreed keeps the number it was agreed by.');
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

    /** It loses in the likely case, nobody can do it, and the market and the risks speak against it as well. */
    #[Test]
    public function whoever_is_asked_is_told_what_the_board_said_of_the_choice(): void
    {
        $this->approver = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::WRITES, P::STRATEGY_APPROVE, P::FINANCE_VIEW_BANK_BALANCES], [$this->books['ours']->id]), $this->ownBooks);
        $poor = self::north(['ability' => ['state' => 'not_enough', 'because' => 'Nobody is there']]);
        $poor['project']['lines'][0]['amount'] = '50';
        $said = static function (array $asked): array {
            $line = collect($asked)->firstWhere('label.en', 'What the board said');

            return array_column($line['items'] ?? [], 'en');
        };
        $request = $this->asked($this->opened(['options' => [$poor]]));
        $told = $said($this->callAs($this->approver, 'GET', $this->at('requests/'.$request))->assertOk()->json('data.asked'));
        $this->assertContains('The board did not recommend this option. It recommended: Leave things as they are', $told);
        $this->assertContains('Speaks against it: Operations', $told);
        $this->assertContains('Speaks against it: Finance', $told);

        // Whoever may not see what it rests on is told that there is something, wherever the request is read.
        $approval = Approval::query()->findOrFail($request);
        $blind = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->assertStringNotContainsString('Finance', (string) json_encode(WhatIsApproved::shownTo($blind, (int) $this->ours->id, $approval->payload)['to_know']));
        $this->assertSame(['Not shown to you'], array_slice($said(app(RequestInWords::class)->of($approval, $approval->payload, $blind)), -1));
        $this->answers($request)->assertOk();

        $good = $said($this->callAs($this->approver, 'GET', $this->at('requests/'.$this->asked($this->opened())))->json('data.asked'));
        $this->assertSame(['The board recommended this option.'], $good);
    }

    #[Test]
    public function nobody_says_yes_to_what_the_law_stands_in_the_way_of(): void
    {
        $chosen = ['chosen' => 'north', 'because' => 'We want it', 'responsible_id' => $this->insider->id, 'holds_until' => '2027-04-30', 'measure' => ['metric' => 'own', 'name' => 'Visitors', 'expected' => '100', 'higher_is_better' => true, 'from' => '2027-03-01', 'to' => '2027-03-31']];
        $this->law->state = LegalStanding::BLOCKED;
        $decision = $this->opened();
        $this->heard($decision);
        $this->writes($decision, $chosen)->assertOk();
        $this->act($decision, 'submit', ['revision' => $this->revision($decision)])->assertUnprocessable()->assertJsonPath('problems', ['law_stands_in_the_way']);
        $this->writes($decision, ['chosen' => 'nothing'])->assertOk();
        $this->act($decision, 'submit', ['revision' => $this->revision($decision)])->assertOk();

        // Whoever wrote it may not read the law, and whoever decides may.
        $this->insider = $this->letInto($this->userWith(array_values(array_diff([P::STRATEGY_VIEW, ...self::WRITES], [P::LEGAL_VIEW])), [$this->books['ours']->id]), $this->ownBooks);
        $this->answers($this->asked($this->opened()))->assertUnprocessable()->assertJsonPath('problems', ['law_stands_in_the_way']);
    }

    #[Test]
    public function a_decision_is_judged_by_days_that_come_after_it(): void
    {
        $days = static fn (string $from, string $to): array => ['measure' => ['metric' => 'own', 'name' => 'Visitors', 'expected' => '100', 'higher_is_better' => true, 'tolerance' => '5', 'from' => $from, 'to' => $to]];
        $decision = $this->opened();
        $this->heard($decision);
        $this->writes($decision, ['chosen' => 'north', 'because' => 'It earns', 'responsible_id' => $this->insider->id, 'holds_until' => '2027-04-30', ...$days('2026-12-01', '2026-12-31')])->assertOk();
        $this->act($decision, 'submit', ['revision' => $this->revision($decision)])->assertUnprocessable()->assertJsonPath('problems', ['its_days_have_gone']);

        [$waits, $given, $begun] = [$this->opened(), $this->opened(), $this->opened()];
        $request = $this->asked($waits, $days('2027-02-11', '2027-02-12'));
        $this->answers($this->asked($given, $days('2027-02-11', '2027-02-12')))->assertOk();
        $this->answers($this->asked($begun, $days('2027-02-01', '2027-02-12')))->assertOk();
        $this->act($begun, 'begin')->assertOk();
        $this->travelTo('2027-02-14 09:00:00');
        $this->answers($request)->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
        $this->act($given, 'begin')->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_approved']);

        // What was begun in time goes on, and that part of its days passed before it is said beside the outcome.
        $this->follow();
        $this->assertSame([], $this->decision($begun->id)->look_again);
        $this->act($begun, 'close', ['note' => 'Done'])->assertOk();
        $told = $this->act($begun, 'outcome', ['value' => '150', 'note' => 'Counted'])->assertOk()->json('data.outcomes.0');
        $this->assertSame(['better', ['strategy_board.outcome.began_inside_its_days']], [$told['outcome'], array_column($told['could_not_say'], 'key')]);
    }

    #[Test]
    public function an_outcome_is_that_of_the_version_that_was_begun(): void
    {
        $ends = fn (): array => array_column($this->callAs($this->insider, 'GET', $this->at('accountability'))->json('data.decisions.carried_out'), 'count', 'key');
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $this->act($decision, 'begin')->assertOk();
        $this->act($decision, 'reopen', ['note' => 'Think again'])->assertOk();
        $this->writes($decision, ['question' => 'Do we open two shops in the north?'])->assertOk();
        $this->answers($this->asked($decision))->assertOk();
        $this->act($decision, 'close', ['note' => 'Nobody wants it any more'])->assertOk();
        $this->travelTo('2027-04-02 09:00:00');
        $this->act($decision, 'outcome', ['value' => '250', 'note' => 'Counted'])->assertUnprocessable();
        $this->assertSame([0, 1], [$ends()['done'], $ends()['dropped']]);

        // One that was measured, opened again and closed was carried out, once, and has the one outcome.
        $this->travelTo('2027-02-10 09:00:00');
        $done = $this->opened();
        $this->answers($this->asked($done))->assertOk();
        $this->act($done, 'begin')->assertOk();
        $this->act($done, 'close', ['note' => 'Done'])->assertOk();
        $this->travelTo('2027-04-02 09:00:00');
        $this->act($done, 'outcome', ['value' => '100', 'note' => 'Counted'])->assertOk();
        $this->act($done, 'reopen', ['note' => 'Is there more to it?'])->assertOk();
        $this->act($done, 'close', ['note' => 'There is not'])->assertOk();
        $this->act($done, 'outcome', ['value' => '900', 'note' => 'Counted again'])->assertUnprocessable();
        $this->assertSame([1, 1], [$ends()['done'], $ends()['dropped']]);
        $this->assertSame(1, StrategyOutcome::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function whoever_may_not_read_what_it_rests_on_is_not_told_that_it_has_changed(): void
    {
        [$waits, $given] = [$this->opened(), $this->opened()];
        $asked = $this->asked($waits);
        $this->answers($this->asked($given))->assertOk();
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, P::STRATEGY_APPROVE], [$this->books['ours']->id]), $this->ownBooks);
        $seen = fn (User $reader): array => [
            $this->callAs($reader, 'GET', $this->at('requests/'.$asked))->assertOk()->json('data.changed_since'),
            array_diff_key($this->callAs($reader, 'GET', $this->at("decisions/{$given->id}/changes"))->assertOk()->json('data'), ['version' => 1]),
            // What the gate would hold against their yes.
            $this->unattended($this->ours, fn (): array => app(DecisionApproval::class)->objections($this->decision($waits->id)->versions()->whateverItNeeds()->sole(), $reader)),
        ];
        $before = $seen($blind);
        $unknown = ['is_the_same' => null, 'changed' => [], 'cannot_be_checked' => [], 'withheld' => true];
        // Whoever may not read what is asked is not told of the request whether something moved, in no word at all.
        $this->assertSame([null, $unknown, ['part_not_shown']], $before);

        $this->law->state = LegalStanding::PARTLY_KNOWN;
        $this->assertSame($before, $seen($blind), 'The answer tells that something moved which they may not read.');
        $this->act($given, 'begin', by: $blind)->assertUnprocessable()->assertJsonPath('problems', ['has_to_be_looked_at_first']);

        // What anybody may read is told to them too, and the rest stays what it was: not shown.
        $this->travelTo('2027-05-03 09:00:00');
        $told = $this->callAs($blind, 'GET', $this->at("decisions/{$given->id}/changes"))->assertOk()->json('data');
        $this->assertSame([false, ['strategy_board.changed.its_day_has_gone', 'strategy_board.changed.its_days_have_gone'], true], [$told['is_the_same'], array_column($told['changed'], 'key'), $told['withheld']]);

        $whole = $this->callAs($this->approver, 'GET', $this->at("decisions/{$given->id}/changes"))->json('data');
        $this->assertSame([false, false], [$whole['is_the_same'], $whole['withheld']]);
        $this->assertGreaterThan(count($told['changed']), count($whole['changed']));
    }

    #[Test]
    public function other_weights_than_the_board_weighed_by_take_the_request_away(): void
    {
        $company = $this->opened();
        $own = $this->opened(['weights' => array_fill_keys(Criteria::ALL, '10'), 'weights_because' => 'All alike here']);
        [$first, $second] = [$this->asked($company), $this->asked($own)];
        $this->unattended($this->ours, fn () => StrategyScoreModel::query()->create([
            'legal_entity_id' => $this->ours->id, 'model' => Criteria::MODEL, 'version' => 2, 'weights' => [...array_fill_keys(Criteria::ALL, '1'), 'reaction' => '50', 'risk' => '50'], 'least_coverage' => '60', 'because' => 'The market is nervous', 'changed_by' => $this->owner->id,
        ]));

        $told = $this->callAs($this->approver, 'GET', $this->at('requests/'.$first))->json('data.changed_since');
        $this->assertSame([false, ['strategy_board.changed.weights']], [$told['is_the_same'], array_column($told['changed'], 'key')]);
        $this->answers($first)->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
        $this->answers($second)->assertOk();
    }

    #[Test]
    public function whoever_answers_for_it_can_open_it_or_it_does_not_go_on(): void
    {
        $gone = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::WRITES], [$this->books['ours']->id]), $this->ownBooks);
        [$draft, $waits, $given] = [$this->opened(), $this->opened(), $this->opened()];
        $request = $this->asked($waits, ['responsible_id' => $gone->id]);
        $this->answers($this->asked($given, ['responsible_id' => $gone->id]))->assertOk();
        $this->heard($draft);
        $this->writes($draft, ['responsible_id' => $gone->id])->assertOk();
        $gone->companies()->detach($this->books['ours']->id);

        $this->answers($request)->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_asked']);
        $this->act($given, 'begin')->assertUnprocessable()->assertJsonPath('problems', ['changed_since_it_was_approved']);
        $this->assertContains('responsible_may_not_see_it', $this->act($draft, 'submit', ['revision' => $this->revision($draft)])->assertUnprocessable()->json('problems'));
    }

    #[Test]
    public function what_is_expected_of_money_is_told_in_the_currency_of_the_books(): void
    {
        $answer = $this->writes($this->opened(), ['measure' => ['metric' => 'net_invoiced_sales', 'expected' => '100', 'higher_is_better' => true, 'from' => '2027-03-01', 'to' => '2027-03-31']]);
        $answer->assertOk()->assertJsonPath('data.version.measure.currency', 'KWD');
        $this->assertNull($answer->json('data.version.measure.before.value'), 'Its days before have not been read.');
    }
}
