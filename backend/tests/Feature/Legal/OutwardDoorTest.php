<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardActs;
use App\Domain\Legal\Outward\OutwardCaller;
use App\Domain\Legal\Outward\OutwardCarriers;
use App\Domain\Legal\Outward\OutwardDoor;
use App\Domain\Legal\Outward\OutwardOutcomes;
use App\Jobs\CarryOutwardAct;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\Support\StandInCarrier;
use Tests\TestCase;

/**
 * The one door through which anything of the legal centre could leave the platform.
 *
 * As it is shipped it opens for nothing. Where these tests put a connection behind it, that stands in for
 * one somebody may build one day, and what is held is that it then opens once, for a person, for exactly
 * what was approved, and that nothing is ever called done or accepted because the other side answered.
 */
final class OutwardDoorTest extends TestCase
{
    use KeepsLegalDocuments, RefreshDatabase, SignsInAfresh;

    private const PAYMENT = ['operation' => 'pay', 'amount' => '1250.500', 'currency' => 'KWD', 'pay_to' => 'Example registry', 'reference' => 'FIX-77', 'due_on' => '2026-06-30'];

    /** Works on the file and asks. */
    private User $asks;

    /** May allow it and try it. */
    private User $allows;

    private string $outside;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00', 'Asia/Kuwait'));
        $this->keepLegalDocuments();
        StandInCarrier::reset();
        // Any request to anywhere fails the test it happens in.
        Http::preventStrayRequests();
        Http::fake();

        $this->asks = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $this->allows = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->outside = '/api/v1/legal/entities/'.$this->cedar->id.'/outward';
    }

    #[Test]
    public function as_shipped_nothing_goes_out_and_every_attempt_is_on_record(): void
    {
        Queue::fake([CarryOutwardAct::class]);
        $paper = $this->file($this->licencePaper(), 'licence.pdf', by: $this->asks);
        $owner = $this->userWith([], isOwner: true);

        $tried = [
            ['pay', self::PAYMENT, ['no_connector', 'approval_missing']],
            ['act_for_the_company', ['what' => 'Renew the example licence', 'with_whom' => 'Example registry'], ['no_connector', 'approval_missing']],
            ['share_a_document', ['subject_kind' => 'document', 'subject_id' => $paper['id'], 'recipient' => 'Example adviser', 'purpose' => 'A second opinion', 'until' => '2026-07-31'], ['no_connector', 'approval_missing']],
            ['submit_a_filing', [], ['no_connector', 'approval_missing']],
            // Neither can be tried without saying which one.
            ['send_a_letter', [], ['name_what_it_is_about']],
            ['sign_a_contract', [], ['name_what_it_is_about']],
            // No approval makes this platform write in the books.
            ['change_the_books', [], ['never_done_from_here']],
            // What nobody has thought of is refused by the name it was tried under.
            ['sell_the_building', [], ['operation_not_listed']],
        ];

        foreach ($tried as [$operation, $body, $why]) {
            $this->tried($owner, ['operation' => $operation] + $body)->assertUnprocessable()->assertJsonPath('problems', $why);

            $row = LegalOutwardAttempt::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
            self::assertSame([$operation, LegalOutwardAttempt::BLOCKED, $why, (int) $owner->id], [$row->operation, $row->state, $row->reasons, (int) $row->actor_id]);
            self::assertSame($why, AuditLog::query()->where('action', OutwardDoor::BLOCKED)->latest('id')->firstOrFail()->context['reasons']);
        }

        self::assertEqualsCanonicalizing([...AutonomyCatalogue::approvalRequired(), 'sell_the_building'], array_column($tried, 0), 'each of them is tried here');
        // Each reason is said in words of its own, and nothing waits anywhere to be tried again.
        self::assertCount(2, $this->tried($owner, self::PAYMENT)->json('details'));
        Queue::assertNotPushed(CarryOutwardAct::class);
        Http::assertNothingSent();
    }

    #[Test]
    public function trying_takes_the_right_to_allow_and_looking_does_not_give_it(): void
    {
        $this->tried($this->asks, self::PAYMENT)->assertForbidden();
        self::assertSame(0, LegalOutwardAttempt::query()->withoutGlobalScopes()->count());

        // Whoever may only look sees that something was tried, and what stopped it.
        $this->tried($this->allows, self::PAYMENT)->assertUnprocessable();
        $seen = $this->callAs($this->onlooker(), 'GET', $this->outside)->assertOk()->assertJsonPath('meta.may_try', false)->json('data');
        self::assertSame(['blocked'], array_column(array_column($seen['tried'], 'state'), 'code'));
        self::assertSame(['no_connector', 'approval_missing'], array_column($seen['tried'][0]['reasons'], 'code'));
        self::assertSame([false], array_values(array_unique(array_column($this->callAs($this->onlooker(), 'GET', $this->outside)->json('meta.operations'), 'connected'))));
    }

    #[Test]
    public function nothing_goes_out_but_exactly_what_somebody_approved_and_that_once(): void
    {
        $this->connect();
        $this->tried($this->allows, self::PAYMENT)->assertUnprocessable()->assertJsonPath('problems', ['approval_missing']);

        $approval = $this->askedFor(self::PAYMENT);
        self::assertSame($approval, $this->askedFor(self::PAYMENT), 'pressed twice, it is one request');
        $this->tried($this->allows, self::PAYMENT)->assertUnprocessable()->assertJsonPath('problems', ['approval_waiting']);
        $this->decided($approval);

        // A thousandth more is another payment, and so is one to somebody else. Naming the approval does not make it the same.
        foreach ([['amount' => '1250.501'], ['pay_to' => 'Example registry 2'], ['currency' => 'USD'], ['due_on' => '2026-07-01']] as $change) {
            $this->tried($this->allows, $change + ['subject_kind' => 'entity', 'approval_id' => $approval] + self::PAYMENT)
                ->assertUnprocessable()->assertJsonPath('problems', ['approval_of_something_else']);
            $this->tried($this->allows, $change + self::PAYMENT)->assertUnprocessable()->assertJsonPath('problems', ['approval_of_something_else']);
        }

        // Nor is it one for another act, or for another entity of the same people.
        $owner = $this->userWith([], isOwner: true);
        $this->tried($owner, ['operation' => 'act_for_the_company', 'what' => 'Pay', 'with_whom' => 'Example registry', 'approval_id' => $approval, 'subject_kind' => 'entity'])
            ->assertUnprocessable()->assertJsonPath('problems', ['no_connector', 'approval_missing']);
        $this->callAs($owner, 'POST', $this->acrossCompanies('/api/v1/legal/entities/'.$this->harbour->id.'/outward/attempts'), ['approval_id' => $approval] + self::PAYMENT)
            ->assertUnprocessable()->assertJsonPath('problems', ['approval_missing']);
        self::assertSame(0, StandInCarrier::$times);

        // Only when nothing is missing does it ask for the password.
        $this->tried($this->allows, self::PAYMENT, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame(0, StandInCarrier::$times);

        $this->tried($this->allows, self::PAYMENT)->assertAccepted();
        self::assertSame(1, StandInCarrier::$times);
        self::assertSame(['1250.5', 'KWD', 'Example registry'], array_values(array_intersect_key(StandInCarrier::$received[0]->payload, array_flip(['amount', 'currency', 'pay_to']))));

        // It is good once, whoever tries and whichever way it is named.
        foreach ([[$this->allows, []], [$owner, []], [$owner, ['approval_id' => $approval]]] as [$who, $more]) {
            $this->tried($who, $more + self::PAYMENT)->assertUnprocessable()->assertJsonPath('problems', ['approval_spent']);
        }

        self::assertSame(1, StandInCarrier::$times);
        self::assertSame(1, LegalOutwardAttempt::query()->withoutGlobalScopes()->where('state', '<>', LegalOutwardAttempt::BLOCKED)->count());
    }

    #[Test]
    public function an_answer_from_the_other_side_is_not_called_an_acceptance_or_a_payment(): void
    {
        $this->connect();
        $this->decided($this->askedFor(self::PAYMENT));
        // It answers "accepted", as a server does that has taken a request in.
        $this->tried($this->allows, self::PAYMENT)->assertAccepted()->assertJsonPath('data', ['queued' => true]);

        $row = LegalOutwardAttempt::query()->withoutGlobalScopes()->sole();
        self::assertSame(LegalOutwardAttempt::HANDED_OVER, $row->state);
        self::assertSame(['blocked', 'handed_over', 'unknown'], LegalOutwardAttempt::STATES, 'there is no word here for having been accepted');

        $seen = $this->callAs($this->allows, 'GET', $this->outside)->assertOk()->json('data');
        self::assertSame(['Handed over. No answer from the other side yet'], array_column(array_column($seen['tried'], 'state'), 'en'));
        self::assertSame([], $seen['done']);
        self::assertSame(0, LegalOutwardOutcome::query()->withoutGlobalScopes()->count());
        self::assertSame(1, AuditLog::query()->where('action', OutwardDoor::HANDED_OVER)->count());
    }

    #[Test]
    public function where_no_answer_comes_somebody_finds_out_before_anybody_tries_again(): void
    {
        $this->connect();
        $approval = $this->askedFor(self::PAYMENT);
        $this->decided($approval);
        StandInCarrier::$answers = false;

        $this->tried($this->allows, self::PAYMENT)->assertAccepted();
        $row = LegalOutwardAttempt::query()->withoutGlobalScopes()->sole();
        self::assertSame(LegalOutwardAttempt::UNKNOWN, $row->state);

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame([Task::OUTWARD_ANSWER, (int) $row->id, (int) $this->cedar->id, (int) $this->allows->id], [$task->kind, (int) $task->subject_id, (int) $task->legal_entity_id, (int) $task->assigned_to]);

        // What was being sent may be quoted in the fault, so only its kind is kept.
        $entry = AuditLog::query()->where('action', OutwardDoor::NO_ANSWER)->sole();
        self::assertSame(RuntimeException::class, $entry->context['error_class']);
        self::assertStringNotContainsString('Example registry', (string) json_encode([$entry->changes, $entry->context]));

        // It may have arrived. The approval is spent, and the other side coming back changes nothing.
        StandInCarrier::$answers = true;
        $this->tried($this->allows, self::PAYMENT)->assertUnprocessable()->assertJsonPath('problems', ['approval_spent']);
        self::assertSame(1, StandInCarrier::$times);
        self::assertNotNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);
    }

    #[Test]
    public function one_that_was_cut_off_is_looked_into_by_whoever_can(): void
    {
        $approval = $this->askedFor(self::PAYMENT);
        $this->decided($approval);
        $job = new CarryOutwardAct(AutonomyCatalogue::PAY, (int) $this->cedar->id, (int) $this->allows->id, $approval);

        // Before anything went: it is over, and says so.
        $job->failed(null);
        self::assertSame([['cut_off_before_it_went'], LegalOutwardAttempt::BLOCKED], array_values(LegalOutwardAttempt::query()->withoutGlobalScopes()->sole()->only(['reasons', 'state'])));
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());

        // On its way: it may have arrived. Whoever sent it has left since, so it stands on the list for the others.
        (new LegalOutwardAttempt)->forceFill([
            'legal_entity_id' => $this->cedar->id, 'operation' => AutonomyCatalogue::PAY, 'made_by' => LegalOutwardAttempt::BY_A_PERSON,
            'actor_id' => $this->allows->id, 'approval_id' => $approval, 'payload_digest' => str_repeat('a', 64),
            'state' => LegalOutwardAttempt::UNKNOWN, 'reasons' => [], 'attempted_at' => now(),
        ])->save();
        $this->allows->forceFill(['is_active' => false])->save();
        $job->failed(new RuntimeException('The worker was stopped.'));

        self::assertSame([Task::OUTWARD_ANSWER, null, Task::OPEN], array_values(Task::query()->withoutGlobalScopes()->sole()->only(['kind', 'assigned_to', 'state'])));
        self::assertSame(1, $job->tries, 'a second attempt could do the same thing twice');
    }

    #[Test]
    public function neither_a_schedule_nor_the_assistant_is_ever_let_through(): void
    {
        $this->connect();
        $approval = $this->askedFor(self::PAYMENT);
        $this->decided($approval);
        $act = $this->composed($this->allows);

        foreach ([[OutwardCaller::schedule(), 'schedule'], [OutwardCaller::assistant($this->allows), 'assistant'], [OutwardCaller::assistant(null), 'assistant']] as [$caller, $as]) {
            $answer = app(OutwardDoor::class)->attempt($act, $caller, null, $approval);

            self::assertContains('a_person_has_to_do_this', $answer->reasons, $as);
            self::assertFalse($answer->wentOut());
            self::assertSame([$as, LegalOutwardAttempt::BLOCKED], [$answer->attempt->made_by, $answer->attempt->state]);
        }

        self::assertSame(0, StandInCarrier::$times);
        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at, 'nothing was used up by those who may not');
        // The person themselves needs nothing more.
        self::assertSame([], app(OutwardDoor::class)->whyNot($act, OutwardCaller::person($this->allows), null, $approval));
    }

    #[Test]
    public function what_was_good_when_the_button_was_pressed_is_asked_again_before_it_goes(): void
    {
        Queue::fake([CarryOutwardAct::class]);
        $this->connect();
        $approval = $this->askedFor(self::PAYMENT);
        $this->decided($approval);
        $this->tried($this->allows, self::PAYMENT)->assertAccepted();

        /** @var CarryOutwardAct $job */
        $job = Queue::pushed(CarryOutwardAct::class)->sole();
        $rights = $this->allows->permissionOverrides()->pluck('permissions.id')->all();
        $entered = ['user_id' => $this->allows->id, 'legal_entity_id' => $this->cedar->id];

        $this->allows->permissionOverrides()->sync([]);
        self::assertSame(['not_permitted'], $this->worked($job));
        $this->allows->permissionOverrides()->sync($rights);

        UserLegalEntityAccess::query()->withoutGlobalScopes()->where($entered)->delete();
        $this->allows->companies()->sync([]);
        self::assertSame(['out_of_reach'], $this->worked($job));
        UserLegalEntityAccess::query()->create($entered);
        $this->allows->companies()->sync([$this->cedarBooks->id]);

        $this->allows->forceFill(['is_active' => false])->save();
        self::assertSame(['not_permitted'], $this->worked($job));
        $this->allows->forceFill(['is_active' => true])->save();

        // An approval to pay is good for a day.
        $this->travel(25)->hours();
        self::assertSame(['approval_expired'], $this->worked($job));
        self::assertSame(0, StandInCarrier::$times);
        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);
    }

    #[Test]
    public function something_done_outside_counts_with_the_paper_that_shows_it_and_the_approval_it_was_done_on(): void
    {
        $shared = $this->file($this->licencePaper(), 'licence.pdf', by: $this->asks);
        $receipt = $this->file($this->pdf(["RECEIPT\nHanded over on 15/06/2026"]), 'receipt.pdf', by: $this->asks);
        $theirs = $this->actingAs($this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->harbour, $this->harbourBooks))
            ->postJson($this->documentsUrl($this->harbour), ['file' => $this->paper($this->pdf(["RECEIPT\nOf the other business"]), 'theirs.pdf')])->assertCreated()->json('data');
        $act = ['operation' => 'share_a_document', 'subject_kind' => 'document', 'subject_id' => $shared['id'], 'recipient' => 'Example adviser', 'purpose' => 'A second opinion', 'until' => '2026-07-31'];
        $approval = $this->askedFor($act);
        $done = ['approval_id' => $approval, 'evidence_document_id' => $receipt['id'], 'done_on' => '2026-06-15'];

        $this->recorded($done)->assertUnprocessable()->assertJsonPath('problems', ['approval_waiting']);
        $this->decided($approval);
        $this->recorded(['done_on' => '2026-06-14'] + $done)->assertUnprocessable()->assertJsonPath('problems', ['done_before_it_was_approved']);
        $this->recorded(['done_on' => '2026-06-16'] + $done)->assertUnprocessable()->assertJsonPath('problems', ['done_in_the_future']);
        // The paper that was put up shows what was agreed to, and one of another business shows nothing here.
        $this->recorded(['evidence_document_id' => $shared['id']] + $done)->assertUnprocessable()->assertJsonPath('problems', ['evidence_is_the_paper_itself']);
        $this->recorded(['evidence_document_id' => $theirs['id']] + $done)->assertUnprocessable()->assertJsonPath('problems', ['unknown:document']);
        // Nor is an approval of this entity's one of the other's.
        $owner = $this->userWith([], isOwner: true);
        $this->callAs($owner, 'POST', $this->acrossCompanies('/api/v1/legal/entities/'.$this->harbour->id.'/outward/outcomes'), ['evidence_document_id' => $theirs['id']] + $done)
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:approval']);
        self::assertSame(0, LegalOutwardOutcome::query()->withoutGlobalScopes()->count());

        $this->recorded($done)->assertCreated();
        $row = LegalOutwardOutcome::query()->withoutGlobalScopes()->sole();
        self::assertSame([$approval, $receipt['id'], '2026-06-15', (int) $this->asks->id], [(int) $row->approval_id, (int) $row->evidence_document_id, $row->done_on->toDateString(), (int) $row->recorded_by]);
        self::assertSame($row->payload_digest, Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest);
        self::assertSame(1, AuditLog::query()->where('action', OutwardOutcomes::RECORDED)->count());

        // Once done it is done, and is not written down a second time on the same approval.
        $this->recorded($done)->assertUnprocessable()->assertJsonPath('problems', ['approval_spent']);
        self::assertSame(1, LegalOutwardOutcome::query()->withoutGlobalScopes()->count());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** As if somebody had built a connection for payments and an installation had it. */
    private function connect(): void
    {
        $this->app->make(OutwardCarriers::class)->register(AutonomyCatalogue::PAY, StandInCarrier::class);
    }

    /** @param  array<string, mixed>  $act */
    private function tried(User $by, array $act, bool $freshPassword = true): TestResponse
    {
        return $this->callAs($by, 'POST', $this->outside.'/attempts', $act, $freshPassword);
    }

    /** @param  array<string, mixed>  $act */
    private function askedFor(array $act): int
    {
        return (int) $this->callAs($this->asks, 'POST', $this->outside.'/approvals', $act)->assertCreated()->json('data.approval_id');
    }

    private function decided(int $approval): void
    {
        $this->callAs($this->allows, 'POST', '/api/v1/legal/approvals/'.$approval.'/approval', [
            'seen_digest' => Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest,
        ])->assertOk();
    }

    /** @param  array<string, mixed>  $done */
    private function recorded(array $done): TestResponse
    {
        return $this->callAs($this->asks, 'POST', $this->outside.'/outcomes', $done);
    }

    private function composed(User $as): OutwardAct
    {
        $this->contextFor($as);
        app(LegalEntityContext::class)->resolve($as);
        [$act, $problems] = app(OutwardActs::class)->compose(AutonomyCatalogue::PAY, $this->cedar, self::PAYMENT);
        self::assertSame([], $problems);

        return $act;
    }

    /** @return list<string> why the job did nothing, as it is on record */
    private function worked(CarryOutwardAct $job): array
    {
        $before = (int) LegalOutwardAttempt::query()->withoutGlobalScopes()->max('id');
        $this->app->call([$job, 'handle']);
        $row = LegalOutwardAttempt::query()->withoutGlobalScopes()->where('id', '>', $before)->sole();
        self::assertSame(LegalOutwardAttempt::BLOCKED, $row->state);

        return $row->reasons;
    }
}
