<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Domain\Legal\Documents\Correspondence\ReplyDrafts;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Domain\Legal\Officer\OfficerRuns;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\Steps\Letters;
use App\Domain\Legal\Officer\Steps\OfficerStep;
use App\Domain\Legal\Officer\Steps\Stages;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\RunLegalOfficer;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntityCompany;
use App\Models\LegalExecutiveRun;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\LegalRisk;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What the legal officer writes into the records of an entity, and where it writes nothing.
 *
 * A record it made says so itself, and in which run. A person is named for what they did, and to let the officer
 * work is not to do what it did. Where something would have to be guessed it makes nothing and says why. A run
 * that breaks or is cut off keeps what it had made, and makes none of it twice.
 */
final class WhatTheOfficerMakesTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private const INBOX = '/api/v1/legal/inbox';

    private string $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->address = '/api/v1/legal/entities/'.$this->entity->id;
        // Each turn in here is taken as a worker takes it, and nothing else is waited for.
        Queue::fake();
    }

    #[Test]
    public function what_it_made_says_so_on_the_record_and_names_nobody_for_it(): void
    {
        $this->dueOnTheForm($this->duty);
        $this->duty->forceFill(['owner_id' => $this->owner->id])->save();
        $this->adoptedForm();
        $asked = $this->letterArrived('Records of the quarter');
        $own = (int) $this->opening(['legal_obligation_id' => $this->dutyIn($this->jurisdiction, from: '2026-10-01', to: '2026-10-31')->id])->assertCreated()->json('data.id');
        $untouched = $this->dutyIn($this->jurisdiction, from: '2026-12-01', to: '2026-12-31');
        $this->leave([AutonomyCatalogue::PREPARE_FILINGS, AutonomyCatalogue::DRAFT_TEXTS, AutonomyCatalogue::OPEN_WORK, AutonomyCatalogue::FOLLOW_DUTIES]);
        $run = $this->turned('asked:one');

        // A filing, beside one a person opened. The list names the same as the page.
        $its = (int) self::all(LegalFiling::class)->where('legal_obligation_id', $this->duty->id)->sole()->id;
        $filing = $this->filingSeenBy($this->owner, $its);
        self::assertSame(['made', 'draft', 'prepare_filings', 'filings'], $this->markOn($filing));
        self::assertSame([null, $this->owner->name], [$filing['opened_by'], $this->filingSeenBy($this->owner, $own)['opened_by']]);
        self::assertNull($this->filingSeenBy($this->owner, $own)['from_the_officer']);
        self::assertEquals([$its => null, $own => $this->owner->name], array_column($this->callAs($this->owner, 'GET', self::FILINGS)->assertOk()->json('data'), 'opened_by', 'id'));

        // An answer to a letter, until a person writes on it.
        $reply = $this->letter((int) self::repliesTo($asked)->sole()->id);
        self::assertSame(['made', 'draft', 'draft_texts', 'letters'], $this->markOn($reply));
        self::assertSame([[null, true]], self::writersOf($reply));
        self::assertSame([['moved', null], ['draft_saved', null]], self::doneTo($reply));
        self::assertNull($this->letter($asked)['from_the_officer'], 'the letter it answers came from outside');

        $this->travel(1)->minutes();
        $this->callAs($this->owner, 'POST', $this->address.'/correspondence/'.$reply['id'].'/drafts', [
            'based_on_version' => 1, 'paragraphs' => [['kind' => 'wording', 'text' => 'We write about your letter.', 'text_ar' => 'نكتب بشأن خطابكم.']],
        ])->assertCreated();
        $reply = $this->letter($reply['id']);
        self::assertSame([[$this->owner->name, false], [null, true]], self::writersOf($reply));
        self::assertSame([['moved', null], ['draft_saved', null], ['draft_saved', $this->owner->name]], self::doneTo($reply));

        // A duty it moved on, and what it went by.
        $duty = $this->callAs($this->owner, 'GET', '/api/v1/legal/obligations/'.$this->duty->id)->assertOk()->json('data');
        self::assertSame(['moved', 'in_progress', 'follow_duties', 'stages'], $this->markOn($duty));
        self::assertSame('Filing', $duty['from_the_officer']['rests_on']['en']);
        self::assertNull($this->callAs($this->owner, 'GET', '/api/v1/legal/obligations/'.$untouched->id)->assertOk()->json('data.from_the_officer'));

        // What the entity remembers of it names who did it, and that was nobody here.
        $remembered = collect($this->callAs($this->owner, 'GET', $this->address.'/memory')->assertOk()->json('data'))->pluck('by', 'key');
        self::assertSame(
            [null, $this->owner->name, null, $this->owner->name],
            [$remembered['filing_prepared-'.$its], $remembered['filing_prepared-'.$own], $remembered['letter_drafted-'.$reply['id']], $remembered['letter_received-'.$asked]],
        );

        // The trail holds each of them under the run, and beside it whoever let it work.
        $entries = AuditLog::query()->whereNotNull('context->legal_officer_run_id')->orderBy('id')->get();
        self::assertSame(
            ['legal.filing_opened', 'legal.correspondence.opened', 'legal.correspondence.draft_saved', 'legal.task.opened', 'legal.obligation_progressed', 'legal.obligation_progressed'],
            $entries->pluck('action')->all(),
        );
        self::assertSame([[$run?->id, $this->owner->id]], $entries->map(static fn (AuditLog $entry): array => [$entry->context['legal_officer_run_id'], (int) $entry->user_id])->unique()->values()->all());
    }

    #[Test]
    public function work_it_put_on_a_list_comes_from_the_officer_until_somebody_hands_it_on(): void
    {
        $clerk = $this->clerk();
        $this->dueOnTheForm($this->duty);
        $this->duty->forceFill(['owner_id' => $clerk->id])->save();
        $this->leave([AutonomyCatalogue::OPEN_WORK]);
        $this->turned('asked:one');
        $task = (int) self::all(Task::class)->sole()->id;

        foreach ([[$clerk, self::INBOX], [$this->owner, self::INBOX.'/everybody']] as [$reader, $list]) {
            $row = $this->listed($reader, $list, $task);
            self::assertSame(['made', 'open', 'open_work', 'work'], $this->markOn($row), $list);
            self::assertNull($row['from'], $list);
        }

        $onTheBoard = fn (): array => $this->callAs($this->owner, 'GET', '/api/v1/legal/tasks')->assertOk()->json('data.0');
        self::assertSame([$task, $clerk->id, null], [$onTheBoard()['id'], $onTheBoard()['assigned_to'], $onTheBoard()['assigned_by']]);

        $said = $this->toldTo($clerk);
        self::assertStringContainsString('Given by the legal officer on 10 December 2026.', $said->body);
        self::assertStringContainsString('الإسناد من المسؤول القانوني بتاريخ', $said->body_ar);
        self::assertStringNotContainsString($this->owner->name, $said->body.$said->body_ar);

        // The work is still the officer's. Whoever holds it now had it from this person.
        $next = $this->clerk();
        $this->travel(5)->minutes();
        $this->callAs($this->owner, 'POST', '/api/v1/legal/tasks/'.$task.'/assignment', ['assigned_to' => $next->id])->assertOk();
        $row = $this->listed($next, self::INBOX, $task);
        self::assertSame(['made', 'open', 'open_work', 'work'], $this->markOn($row));
        self::assertSame($this->owner->name, $row['from']['name']);
        self::assertSame([$next->id, $this->owner->id], [$onTheBoard()['assigned_to'], $onTheBoard()['assigned_by']]);
        self::assertStringContainsString($this->owner->name, $this->toldTo($next)->body);
    }

    /** The review goes on after the run that began it has ended. One that a person asks for opens work in their name. */
    #[Test]
    public function work_the_months_review_opens_is_the_officers_where_the_officer_began_the_review(): void
    {
        $clerk = $this->clerk();
        $this->dueOnTheForm($this->duty);
        $this->duty->forceFill(['owner_id' => $clerk->id])->save();
        $this->leave([AutonomyCatalogue::PROPOSE_REMEDIES]);
        $this->turned('asked:one');
        $workOf = function (LegalExecutiveRun $review, LegalObligation $duty) use ($clerk): array {
            $this->app->forgetScopedInstances();
            $this->app->make(ExecutiveReview::class)->carryOut((int) $this->entity->id, (int) $review->id);

            return $this->listed($clerk, self::INBOX, (int) self::all(Task::class)->where('subject_id', $duty->id)->sole()->id);
        };

        $row = $workOf(self::all(LegalExecutiveRun::class)->sole(), $this->duty);
        self::assertSame(['made', 'open', 'propose_remedies', 'review'], $this->markOn($row));
        self::assertNull($row['from']);

        $next = $this->dutyIn($this->jurisdiction, from: '2026-09-01', to: '2026-09-30');
        $next->forceFill($this->duty->only(['owner_id', 'determined_rule_version_id', 'due_rule_version_id', 'due_on', 'due_timezone']))->save();
        $row = $workOf($this->app->make(ExecutiveReview::class)->ask($this->entity, $this->owner), $next);
        self::assertSame([null, $this->owner->name], [$row['from_the_officer'], $row['from']['name']]);
    }

    /** How far a duty has got is what the work on it shows. That it was handed in, and all that follows, a person says. */
    #[Test]
    public function it_moves_a_duty_no_further_than_the_work_on_it_shows(): void
    {
        $clerk = $this->clerk();
        $duties = [];

        foreach (['nothing', 'its_holder', 'somebody_else', 'begun', 'done', 'a_filing', 'does_not_apply', 'handed_in'] as $at => $case) {
            $month = sprintf('2026-%02d-', $at + 1);
            $duties[$case] = $this->dutyIn($this->jurisdiction, from: $month.'01', to: $month.'28', applies: $case === 'does_not_apply' ? 'no' : 'yes');
        }

        $duties['its_holder']->forceFill(['owner_id' => $clerk->id])->save();
        $duties['somebody_else']->forceFill(['owner_id' => $this->owner->id])->save();
        $duties['handed_in']->forceFill(['lifecycle_state' => LegalObligation::SUBMITTED])->save();
        $given = $this->given($duties['its_holder'], $clerk);
        $this->given($duties['somebody_else'], $clerk);
        $this->given($duties['begun'], $clerk, Task::IN_PROGRESS);
        $this->given($duties['done'], $clerk, Task::DONE);
        $this->given($duties['does_not_apply'], $clerk, Task::IN_PROGRESS);
        $this->given($duties['handed_in'], $clerk, Task::IN_PROGRESS);
        $this->opening(['legal_obligation_id' => $duties['a_filing']->id])->assertCreated();
        $this->leave([AutonomyCatalogue::FOLLOW_DUTIES]);

        // Where each stands, and what it was moved there by.
        $moved = static fn (): array => array_map(static fn (LegalObligation $duty): array => [
            (string) self::all(LegalObligation::class)->findOrFail($duty->id)->lifecycle_state,
            self::made()->where('kind', 'duty')->where('record_id', $duty->id)->pluck('rests_on_kind')->all(),
        ], $duties);
        $expected = [
            'nothing' => [LegalObligation::DRAFT, []],
            'its_holder' => [LegalObligation::ASSIGNED, ['task']],
            'somebody_else' => [LegalObligation::DRAFT, []],
            'begun' => [LegalObligation::IN_PROGRESS, ['task']],
            'done' => [LegalObligation::DRAFT, []],
            'a_filing' => [LegalObligation::IN_PROGRESS, ['filing']],
            'does_not_apply' => [LegalObligation::DRAFT, []],
            'handed_in' => [LegalObligation::SUBMITTED, []],
        ];

        self::assertSame(LegalOfficerRun::FINISHED, $this->turned('asked:one')?->state);
        self::assertSame($expected, $moved());

        // Whoever holds the first begins. The next run sees that, and has nothing to say about the others.
        $this->progressed($given, Task::IN_PROGRESS, $clerk);
        $this->turned('asked:two');
        self::assertSame(array_replace($expected, ['its_holder' => [LegalObligation::IN_PROGRESS, ['task', 'task']]]), $moved());
    }

    #[Test]
    public function a_filing_is_opened_only_where_nothing_about_it_has_to_be_guessed(): void
    {
        $this->leave([AutonomyCatalogue::PREPARE_FILINGS]);
        $turn = function (string $slot): array {
            $run = $this->turned('asked:'.$slot);
            $step = self::steps()->where('legal_officer_run_id', $run?->id)->sole();

            return [$run?->state, $step->state, array_column($step->left_undone, 'code'), self::all(LegalFiling::class)->count()];
        };
        $nothingFor = static fn (string $why): array => [LegalOfficerRun::INCOMPLETE, LegalOfficerStep::PARTLY, [$why], 0];

        // It falls due by a rule that names no form.
        $day = $this->approvedRule($this->jurisdiction, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28], key: 'fixture.due', packCode: 'FIX.dates', topic: 'licensing');
        $this->duty->forceFill(['due_rule_version_id' => $day->id, 'due_on' => '2026-12-28', 'due_timezone' => 'Asia/Kuwait'])->save();
        self::assertSame($nothingFor('its_rule_names_no_form'), $turn('no_form'));

        // A rule names one, and nobody has approved it here.
        $this->dueOnTheForm($this->duty);
        self::assertSame($nothingFor('the_form_is_not_approved_here'), $turn('not_approved'));
        $form = $this->adoptedForm();

        // The entity has the books of two companies, and nothing says whose this one is made from.
        $other = Company::query()->where('odoo_connection_id', $this->company->odoo_connection_id)->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $other);
        self::assertSame($nothingFor('name_the_books'), $turn('two_companies'));
        self::all(LegalEntityCompany::class)->where('company_id', $other->id)->update(['link_state' => 'rejected']);

        // Another authority of the place has a form under the same number.
        $second = $this->authorityIn($this->jurisdiction, 'FCA', 'Fixture Customs Authority');
        $same = $this->adoptedForm(with: ['authority_id' => $second->id]);
        self::assertSame($nothingFor('more_than_one_authority_takes_it'), $turn('two_authorities'));

        $this->callAs($this->colleague(), 'POST', '/api/v1/legal/filing-forms/'.$same.'/retirement')->assertOk();
        self::assertSame([LegalOfficerRun::FINISHED, LegalOfficerStep::DONE, [], 1], $turn('one_of_each'));
        $filing = self::all(LegalFiling::class)->sole();
        self::assertSame(
            [$this->duty->id, $form, $this->authority->id, $this->company->id],
            [(int) $filing->legal_obligation_id, (int) $filing->form_definition_id, (int) $filing->authority_id, (int) $filing->company_id],
        );
    }

    /** A letter that cannot be answered says nothing about the filings. The queue hands the turn out again for what broke. */
    #[Test]
    public function a_step_that_breaks_stops_no_other_and_only_that_one_is_taken_again(): void
    {
        $this->dueOnTheForm($this->duty);
        $this->adoptedForm();
        [$first, $second] = [$this->letterArrived('Records of the quarter'), $this->letterArrived('Records of the year')];
        $this->leave([AutonomyCatalogue::PREPARE_FILINGS, AutonomyCatalogue::DRAFT_TEXTS, AutonomyCatalogue::OPEN_WORK, AutonomyCatalogue::FOLLOW_DUTIES]);
        $answer = fn (OfficerTurn $turn, int $letter): int => (int) $this->app->make(ReplyDrafts::class)->prepare(LegalCorrespondence::query()->findOrFail($letter), $turn->by)[0]?->id;

        $this->takenAnotherWay(Letters::class, static function (OfficerTurn $turn) use ($answer, $first, $second): void {
            $turn->make('letter', LegalOfficerItem::AS_A_DRAFT, static fn (): int => $answer($turn, $first));
            $turn->make('letter', LegalOfficerItem::AS_A_DRAFT, static fn (): int => throw new RuntimeException('It broke with answer '.$answer($turn, $second).' written.'));
        });
        // The queue hears of it, or it would not hand the turn out again.
        self::assertStringStartsWith('It broke with answer', $this->broken('asked:one'));

        $run = self::all(LegalOfficerRun::class)->sole();
        self::assertSame([LegalOfficerRun::FAILED, 'a_step_broke'], [$run->state, $run->why]);
        self::assertSame(
            ['filings' => LegalOfficerStep::DONE, 'letters' => LegalOfficerStep::FAILED, 'contracts' => LegalOfficerStep::NOTHING, 'work' => LegalOfficerStep::DONE, 'stages' => LegalOfficerStep::DONE],
            self::steps()->pluck('state', 'step')->all(),
        );
        // The first answer stands, and so does its line in the run. Of the second nothing is left, and no line.
        self::assertSame(['filing', 'letter', 'task', 'duty'], self::made()->pluck('kind')->all());
        self::assertSame([1, 1, 0], [self::all(LegalFiling::class)->count(), self::repliesTo($first)->count(), self::repliesTo($second)->count()]);

        $page = $this->callAs($this->owner, 'GET', '/api/v1/legal/officer/runs/'.$run->id)->assertOk();
        self::assertSame(['Did not finish', 'At least one step broke.'], [$page->json('data.state.en'), $page->json('data.why.en')]);
        self::assertStringNotContainsString('It broke with answer', (string) $page->getContent());

        // The next try begins with the letters. What the other steps had done is done, since the minute it was.
        $settled = self::steps()->where('state', '!=', LegalOfficerStep::FAILED)->get()->map->only(['step', 'state', 'finished_at'])->all();
        $this->app->offsetUnset(Letters::class);
        $this->travel(1)->minutes();
        $run = $this->turned('asked:one');
        self::assertSame([LegalOfficerRun::FINISHED, null, 2], [$run?->state, $run?->why, (int) $run?->taken_up]);
        self::assertEquals($settled, self::steps()->where('step', '!=', 'letters')->get()->map->only(['step', 'state', 'finished_at'])->all());
        self::assertSame(['filing', 'letter', 'task', 'duty', 'letter'], self::made()->pluck('kind')->all());
        self::assertSame([1, 1, 1, 1], [self::all(LegalFiling::class)->count(), self::repliesTo($first)->count(), self::repliesTo($second)->count(), self::all(Task::class)->count()]);

        self::assertNull($this->turned('asked:one'), 'a turn that has ended is not taken again');
    }

    #[Test]
    public function a_run_that_was_cut_off_is_taken_up_where_it_stood_once_it_has_gone_quiet(): void
    {
        $this->dueOnTheForm($this->duty);
        $this->adoptedForm();
        $this->leave([AutonomyCatalogue::PREPARE_FILINGS, AutonomyCatalogue::OPEN_WORK, AutonomyCatalogue::FOLLOW_DUTIES]);
        $this->takenAnotherWay(Stages::class, static fn (): never => throw new RuntimeException('The worker is gone.'));
        $this->broken('asked:one');
        $this->app->offsetUnset(Stages::class);
        // A worker that is gone writes no end, neither of the step it was in nor of the run.
        $noEnd = ['state' => 'running', 'why' => null, 'finished_at' => null];
        self::steps()->where('step', 'stages')->update($noEnd);
        self::all(LegalOfficerRun::class)->update($noEnd);

        $this->travel(OfficerRuns::GONE_QUIET_AFTER_SECONDS - 1)->seconds();
        self::assertNull($this->turned('asked:one'), 'another worker may still have it in hand');
        $this->callAs($this->owner, 'POST', $this->address.'/officer/runs')->assertConflict();

        $this->travel(2)->seconds();
        $run = $this->turned('asked:one');
        self::assertSame([LegalOfficerRun::FINISHED, 2], [$run?->state, (int) $run?->taken_up]);
        self::assertSame(['filing', 'task', 'duty'], self::made()->pluck('kind')->all());
        self::assertSame([1, 1], [self::all(LegalFiling::class)->count(), self::all(Task::class)->count()]);

        // Once the queue has given up nobody takes it up again, and it does not go on saying that it works.
        self::all(LegalOfficerRun::class)->update($noEnd);
        (new RunLegalOfficer((int) $this->entity->id, 'asked:one'))->failed(null);
        self::assertSame([LegalOfficerRun::FAILED, 'it_was_cut_off'], array_values(self::all(LegalOfficerRun::class)->sole()->only(['state', 'why'])));
    }

    /** That a day has gone by is a gap in the records. Whether it is a risk of this business, and how grave, a person says. */
    #[Test]
    public function a_gap_is_put_forward_as_a_risk_and_only_a_person_enters_it(): void
    {
        $this->dueOnTheForm($this->duty, '2026-12-01');
        $this->duty->forceFill(['compliance_status' => LegalObligation::PENDING])->save();
        $this->leave([AutonomyCatalogue::FIND_DUTIES_AND_RISKS]);
        $this->turned('asked:one');

        $late = self::all(LegalOfficerProposal::class)->where('gap', 'obligation_overdue')->sole();
        self::assertSame([LegalOfficerProposal::RISK, $this->duty->id, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$late->kind, (int) $late->legal_obligation_id, $late->needs_permission]);
        $put = self::all(LegalOfficerProposal::class)->count();
        self::assertSame(0, self::all(LegalRisk::class)->count());

        // It proposes no weight, and none is taken from it.
        $accept = '/api/v1/legal/officer/suggestions/'.$late->id.'/accept';
        $this->callAs($this->owner, 'POST', $accept)->assertUnprocessable()->assertJsonPath('problems', ['unknown:severity', 'unknown:likelihood']);
        self::assertSame(0, self::all(LegalRisk::class)->count());
        $this->callAs($this->owner, 'POST', $accept, ['severity' => 'high', 'likelihood' => 'likely'])->assertOk();
        $risk = self::all(LegalRisk::class)->sole();
        self::assertSame(['high', 'likely', $this->duty->id], [$risk->severity, $risk->likelihood, (int) $risk->legal_obligation_id]);

        // The day is as far gone in the next run. What was decided about it stands.
        $this->travel(2)->minutes();
        $this->turned('asked:two');
        self::assertSame([$put, 1], [self::all(LegalOfficerProposal::class)->count(), self::all(LegalRisk::class)->count()]);
    }

    // ── Runs ──────────────────────────────────────────────────────────────────────────

    /** @param  list<string>  $operations */
    private function leave(array $operations): void
    {
        $this->callAs($this->owner, 'PUT', $this->address.'/officer/leave', ['operations' => $operations, 'cadence' => 'daily', 'hour' => 6])->assertOk();
    }

    /** One turn as a worker takes it. Null where it was not there to be taken. */
    private function turned(string $slot): ?LegalOfficerRun
    {
        // A worker begins with nobody in scope.
        $this->app->forgetScopedInstances();

        return $this->app->make(OfficerCycle::class)->turn(self::all(LegalOfficerMandate::class)->sole(), $slot, LegalOfficerRun::ASKED, (int) $this->owner->id);
    }

    /** What the queue is told of a turn that breaks. */
    private function broken(string $slot): string
    {
        $said = null;

        try {
            $this->turned($slot);
        } catch (RuntimeException $broken) {
            $said = $broken->getMessage();
        }

        self::assertNotNull($said, 'nobody was told that it broke');

        return $said;
    }

    /**
     * One step with another way to take it. It is still asked for, permitted and turned off as the real one is.
     *
     * @param  class-string<OfficerStep>  $step
     * @param  Closure(OfficerTurn): void  $way
     */
    private function takenAnotherWay(string $step, Closure $way): void
    {
        $this->app->bind($step, fn (): OfficerStep => new readonly class($this->app->build($step), $way) implements OfficerStep
        {
            /** @param  Closure(OfficerTurn): void  $way */
            public function __construct(private OfficerStep $real, private Closure $way) {}

            public function key(): string
            {
                return $this->real->key();
            }

            public function operation(): string
            {
                return $this->real->operation();
            }

            public function part(): ?string
            {
                return $this->real->part();
            }

            public function permissions(): array
            {
                return $this->real->permissions();
            }

            public function take(OfficerTurn $turn): void
            {
                ($this->way)($turn);
            }
        });
    }

    // ── Records ───────────────────────────────────────────────────────────────────────

    /**
     * Every row there is, whoever is in scope.
     *
     * @param  class-string<Model>  $of
     */
    private static function all(string $of): Builder
    {
        return $of::query()->withoutGlobalScopes();
    }

    private static function steps(): Builder
    {
        return self::all(LegalOfficerStep::class)->orderBy('id');
    }

    /** What the runs made or moved on, in the order they did. */
    private static function made(): Builder
    {
        return self::all(LegalOfficerItem::class)->whereIn('part', [LegalOfficerItem::MADE, LegalOfficerItem::MOVED])->orderBy('id');
    }

    private static function repliesTo(int $letter): Builder
    {
        return self::all(LegalCorrespondence::class)->where('replies_to_id', $letter);
    }

    /** The day it falls due and the form it is made on, by a rule somebody approved. */
    private function dueOnTheForm(LegalObligation $duty, string $on = '2026-12-28'): void
    {
        $rule = $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, ['form' => 'FX-1', 'frequency' => 'month'], key: 'fixture.filing', packCode: 'FIX.filings', topic: 'governance_and_filings');
        $duty->forceFill(['determined_rule_version_id' => $rule->id, 'due_rule_version_id' => $rule->id, 'due_on' => $on, 'due_timezone' => 'Asia/Kuwait'])->save();
    }

    private function clerk(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
    }

    /** Work on a duty that the owner gives somebody, and how far they have come with it. */
    private function given(LegalObligation $duty, User $holder, string $state = Task::OPEN): int
    {
        $task = (int) $this->callAs($this->owner, 'POST', '/api/v1/legal/obligations/'.$duty->id.'/tasks', [
            'kind' => Task::OBLIGATION_FILING, 'title' => 'Prepare it', 'assign_to' => $holder->id,
        ])->assertCreated()->json('data.id');

        if ($state !== Task::OPEN) {
            $this->progressed($task, $state, $holder);
        }

        return $task;
    }

    private function progressed(int $task, string $state, User $holder): void
    {
        $this->callAs($holder, 'POST', self::INBOX.'/tasks/'.$task.'/progress', ['state' => $state])->assertOk();
    }

    /** @return array<string, mixed> one piece of work as this list gives it to this reader */
    private function listed(User $reader, string $list, int $task): array
    {
        return collect($this->callAs($reader, 'GET', $list)->assertOk()->json('data'))
            ->sole(static fn (array $row): bool => $row['kind']['code'] === 'task' && $row['id'] === $task);
    }

    /** The one notice of given work that somebody has. */
    private function toldTo(User $user): Notification
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_WORK_GIVEN)->assertSuccessful();

        return Notification::query()->where('user_id', $user->id)->sole();
    }

    private function letterArrived(string $about): int
    {
        return (int) $this->callAs($this->owner, 'POST', $this->address.'/correspondence', [
            'direction' => 'incoming', 'classification' => 'information_request', 'subject' => $about, 'subject_ar' => 'خطاب تجريبي',
            'received_on' => '2026-12-08', 'proof_reference' => 'FX/IN/1', 'proof_party' => 'Front desk', 'proof_received_on' => '2026-12-08',
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function letter(int $id): array
    {
        return $this->callAs($this->owner, 'GET', $this->address.'/correspondence/'.$id)->assertOk()->json('data');
    }

    /**
     * What a record says of the officer: its part, how far the record stood then, what allowed it and in which step.
     * It leads to the run it was made in, and each of these tests looks at one while it is the only one.
     *
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    private function markOn(array $record): array
    {
        $mark = $record['from_the_officer'];
        $run = (int) self::all(LegalOfficerRun::class)->sole()->id;
        self::assertSame(['id' => $run, 'to' => '/legal/officer/runs/'.$run.'?entity='.$this->entity->id], $mark['run']);

        return array_map(static fn (string $of): string => $mark[$of]['code'], ['part', 'stands_as', 'operation', 'because']);
    }

    /**
     * Who saved each version of an answer, the latest first, and whether that was the officer. The page leads with the latest.
     *
     * @param  array<string, mixed>  $letter
     * @return list<array{?string, bool}>
     */
    private static function writersOf(array $letter): array
    {
        $writer = static fn (array $version): array => [$version['author'], $version['by_the_officer']];
        $versions = array_map($writer, $letter['draft']['versions']);
        self::assertSame($versions[0], $writer($letter['draft']));

        return $versions;
    }

    /**
     * What happened to this letter from its beginning, and who did it.
     *
     * @param  array<string, mixed>  $letter
     * @return list<array{string, ?string}>
     */
    private static function doneTo(array $letter): array
    {
        return array_map(static fn (array $entry): array => [$entry['kind'], $entry['by']], array_values(array_filter(
            $letter['timeline'], static fn (array $entry): bool => $entry['correspondence_id'] === $letter['id'],
        )));
    }
}
