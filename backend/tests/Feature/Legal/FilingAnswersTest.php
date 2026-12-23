<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\AskAboutFiling;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalFiling;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\Support\StandInConnector;
use Tests\TestCase;

/**
 * What became of a filing that was sent from here is asked of the authority's own system.
 *
 * What it answers is written down as the authority's or kept as it came, and nothing is decided here.
 * The authority, its system and every answer are made up, and nothing goes over a network.
 */
final class FilingAnswersTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        StandInConnector::reset();
        Http::preventStrayRequests();
        Http::fake();
    }

    #[Test]
    public function this_platform_asks_by_itself_after_growing_pauses_until_there_is_a_decision(): void
    {
        [$filing, $sent] = $this->sent();
        $pauses = [];

        for ($turn = 1; $turn <= 7; $turn++) {
            $due = $sent->refresh()->ask_again_at;
            $this->travelTo($due->subMinute());
            $this->theHourComes();
            self::assertCount($turn - 1, StandInConnector::$asked, 'it was asked before its turn');

            $this->travelTo($due);
            $this->theHourComes();
            self::assertCount($turn, StandInConnector::$asked);
            $pauses[] = (int) $due->diffInHours($sent->refresh()->ask_again_at);
        }

        self::assertSame([1, 2, 4, 8, 16, 24, 24], $pauses);
        self::assertSame([['standin', 'STANDIN-1']], array_values(array_unique(StandInConnector::$asked, SORT_REGULAR)));

        // Waiting says nothing about the filing, and nobody is named as the one who asked.
        $seen = $this->filingSeenBy($this->owner, $filing);
        self::assertSame(['submitted', 'undecided', null], [$seen['status'], $seen['submissions'][0]['asking']['came_to'], $seen['submissions'][0]['asking']['asked_by']]);

        StandInConnector::$decision = ['outcome' => 'rejected', 'on' => '2026-12-12', 'reason' => 'Box Saffron is empty', 'answer' => ['code' => 'R-1']];
        $this->travelTo($sent->ask_again_at);
        $this->theHourComes();

        $sent->refresh();
        self::assertSame('rejected', $this->statusOf($filing));
        self::assertSame(['rejected', 'authority_evidence', null, null], [$sent->outcome, $sent->outcome_source, $sent->outcome_recorded_by, $sent->ask_again_at]);
        self::assertSame(['code' => 'R-1'], $sent->lastHeard()['answer']);
        $act = AuditLog::query()->where('action', FilingSubmissions::OUTCOME_RECORDED)->sole();
        self::assertSame([null, 'scheduler', (int) $this->company->id], [$act->user_id, $act->actor_type, (int) $act->company_id]);

        // Nothing is left to ask. Whoever reads its filings is told once, and not why.
        $times = count(StandInConnector::$asked);
        $this->travel(3)->days();
        $this->theHourComes();
        self::assertCount($times, StandInConnector::$asked);

        $told = $this->toldTo($this->owner);
        self::assertCount(1, $told);
        self::assertSame('/legal/filings/'.$filing.'?entity='.$this->entity->id, $told[0]['deep_link']);
        self::assertStringNotContainsString('Saffron', (string) json_encode([$told, $act->toArray()]));
        self::assertSame([], $this->toldTo($this->userWithEverything([(int) $this->anotherCompany()->id])));
    }

    /** @return iterable<string, array{0: array{outcome: string, on: string, reason: ?string}, 1: list<string>}> */
    public static function answersThatDecideNothing(): iterable
    {
        yield 'a word nobody here knows' => [['outcome' => 'looks fine', 'on' => '2026-12-10', 'reason' => null], ['answer_not_understood']];
        yield 'a day that does not exist' => [['outcome' => 'accepted', 'on' => '2026-02-31', 'reason' => null], ['answer_not_understood']];
        yield 'a day before it was sent' => [['outcome' => 'accepted', 'on' => '2026-12-09', 'reason' => null], ['outcome_before_submission']];
        yield 'a day that has not come' => [['outcome' => 'accepted', 'on' => '2026-12-11', 'reason' => null], ['outcome_in_the_future']];
        yield 'a rejection that says no reason' => [['outcome' => 'rejected', 'on' => '2026-12-10', 'reason' => null], ['rejection_without_a_reason']];
    }

    /**
     * @param  array{outcome: string, on: string, reason: ?string}  $answer
     * @param  list<string>  $why
     */
    #[Test]
    #[DataProvider('answersThatDecideNothing')]
    public function an_answer_that_is_no_decision_is_kept_as_it_came_and_a_person_reads_it(array $answer, array $why): void
    {
        [$filing, $sent] = $this->sent();
        // Without anything heard, whoever says that they have it from the authority names the paper.
        $record = fn (string $outcome): TestResponse => $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$sent->id.'/outcome', [
            'outcome' => $outcome, 'outcome_on' => '2026-12-10', 'source' => 'authority_evidence', ...($outcome === 'rejected' ? ['outcome_reason' => 'Box one is empty'] : []),
        ]);
        $record('accepted')->assertUnprocessable()->assertJsonPath('problems', ['evidence_not_named']);

        StandInConnector::$decision = [...$answer, 'answer' => ['raw' => 'Saffron']];
        $this->ask($sent)->assertUnprocessable()->assertJsonPath('problems', $why);
        $this->travel(5)->minutes();
        // The same again is one answer.
        $this->ask($sent)->assertUnprocessable();

        $seen = $this->filingSeenBy($this->owner, $filing);
        $asking = $seen['submissions'][0]['asking'];
        self::assertSame(['submitted', null], [$seen['status'], $seen['submissions'][0]['outcome']]);
        self::assertSame(['not_understood', $this->owner->name, $answer['outcome'], $answer['on']], [$asking['came_to'], $asking['asked_by'], $asking['heard']['said'], $asking['heard']['dated']]);
        self::assertSame($why, array_column($asking['heard']['not_recorded_because'], 'code'));
        self::assertStringNotContainsString('Saffron', (string) json_encode($seen), 'what came is kept and not handed out whole');
        self::assertCount(1, $sent->refresh()->heard);
        self::assertSame(['raw' => 'Saffron'], $sent->lastHeard()['answer']);
        self::assertSame([], $this->toldTo($this->owner), 'whoever asked was told where they asked');

        // Whoever read it says what it means, and is named with it. A decision it names is not turned round.
        [$means, $opposite] = $answer['outcome'] === 'rejected' ? ['rejected', 'accepted'] : ['accepted', 'rejected'];

        if ($answer['outcome'] === 'rejected' || $answer['outcome'] === 'accepted') {
            $record($opposite)->assertUnprocessable()->assertJsonPath('problems', ['its_system_said_otherwise']);
        }

        $record($means)->assertOk()->assertJsonPath('data.status', $means)->assertJsonPath('data.submissions.0.outcome_recorded_by', $this->owner->name);
        self::assertNull($sent->refresh()->ask_again_at);
    }

    #[Test]
    public function an_answer_nobody_can_read_is_told_once_to_whoever_can_record_what_it_says(): void
    {
        [, $sent] = $this->sent();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        StandInConnector::$decision = ['outcome' => 'looks fine', 'on' => '2026-12-10', 'reason' => null, 'answer' => ['at' => 'first']];

        foreach (['first', 'second'] as $moment) {
            // Their system may put the moment into every answer. That does not make it another one.
            StandInConnector::$decision['answer'] = ['at' => $moment];
            $this->travelTo($sent->refresh()->ask_again_at);
            $this->theHourComes();
        }

        self::assertCount(2, $sent->refresh()->heard);
        self::assertCount(1, $this->toldTo($this->owner));
        self::assertSame([], $this->toldTo($reader));
    }

    /** Its system can write in letters of its own and call a filing by a number of any length. */
    #[Test]
    public function an_answer_this_database_cannot_take_whole_still_says_that_the_filing_left(): void
    {
        $number = str_repeat('A1-', 100).'Z';
        StandInConnector::$acknowledgement = ['reference' => $number, 'acknowledgement' => ['said' => "\xC7\xE1 received\0"]];

        [$filing, $sent] = $this->sent();

        self::assertSame('submitted', $this->statusOf($filing), 'a filing nobody knows to have left is sent again');
        self::assertSame([$number, ['said' => '?? received']], [$sent->submission_reference, $sent->acknowledgement]);

        StandInConnector::$decision = ['outcome' => 'rejected', 'on' => '2026-12-10', 'reason' => "Box \xC7 is empty", 'answer' => ["\xC7" => "\xE1"]];
        $this->ask($sent)->assertOk();

        self::assertSame([['standin', $number]], StandInConnector::$asked);
        self::assertSame(['Box ? is empty', ['?' => '?']], [$sent->refresh()->outcome_reason, $sent->lastHeard()['answer']]);
    }

    #[Test]
    public function silence_is_told_and_leaves_the_filing_where_it_was(): void
    {
        [$filing, $sent] = $this->sent();
        StandInConnector::$answers = false;

        $this->ask($sent)->assertUnprocessable()->assertJsonPath('problems', ['asked_and_not_answered']);

        self::assertSame('submitted', $this->statusOf($filing));
        self::assertSame(['no_answer', []], [$sent->refresh()->asked_came_to, $sent->heard]);
        self::assertTrue($sent->ask_again_at->isFuture());
        $act = AuditLog::query()->where('action', FilingSubmissions::ASKED)->sole();
        self::assertStringContainsString('RuntimeException', (string) json_encode($act->toArray()));
        self::assertStringNotContainsString('STANDIN-1', (string) json_encode($act->toArray()), 'the message can quote what was asked');
    }

    #[Test]
    public function without_a_connection_nothing_is_offered_and_nothing_is_asked(): void
    {
        [$filing, $sent] = $this->sent();
        $offered = fn (): ?array => $this->filingSeenBy($this->owner, $filing)['submissions'][0]['asking'];
        self::assertTrue($offered()['may_ask']);
        $this->travelTo($sent->ask_again_at);

        $notAsked = function (string $why) use ($sent, $offered): void {
            self::assertNull($offered(), $why);
            $this->ask($sent)->assertUnprocessable()->assertJsonPath('problems', [$why]);
            $this->theHourComes();
            self::assertSame([], StandInConnector::$asked, $why);
        };

        config(['premier.legal.external_submission' => false]);
        $notAsked('sending_is_off');

        config(['premier.legal.external_submission' => true]);
        LegalFilingEndpoint::query()->update(['host_approved_at' => null]);
        $notAsked('host_not_approved');

        LegalFilingEndpoint::query()->update(['host_approved_at' => now()]);
        $this->theHourComes();
        self::assertCount(1, StandInConnector::$asked);
    }

    /** What somebody handed in on the authority's own site was never in a system this platform can ask. */
    #[Test]
    public function one_that_was_handed_in_by_hand_is_not_asked_about(): void
    {
        $filing = $this->approvedFiling();
        $this->connected();
        $this->handedIn($filing)->assertCreated()->assertJsonPath('data.submissions.0.asking', null);
        $row = LegalFilingSubmission::query()->withoutGlobalScopes()->sole();

        $this->ask($row)->assertUnprocessable()->assertJsonPath('problems', ['not_sent_from_here']);
        $this->travel(2)->days();
        $this->theHourComes();
        self::assertSame([], StandInConnector::$asked);
    }

    #[Test]
    public function only_whoever_may_send_a_filing_asks_about_one_and_elsewhere_it_does_not_exist(): void
    {
        [$filing, $sent] = $this->sent();
        $own = [(int) $this->company->id];

        foreach ([[Permissions::LEGAL_VIEW, Permissions::TAX_PREPARE_RETURNS], [Permissions::LEGAL_VIEW, Permissions::TAX_APPROVE_RETURNS]] as $permissions) {
            $person = $this->userWith($permissions, $own);
            $this->ask($sent, $person)->assertForbidden();
            self::assertFalse($this->filingSeenBy($person, $filing)['submissions'][0]['asking']['may_ask']);
        }

        $this->ask($sent, $this->userWithEverything([(int) $this->anotherCompany()->id]))->assertNotFound();
        self::assertSame([], StandInConnector::$asked);
        self::assertSame(0, AuditLog::query()->where('action', FilingSubmissions::ASKED)->count());
    }

    /** Its turn is taken before the question goes out, so however often the work is handed out it is asked once. */
    #[Test]
    public function two_pieces_of_work_ask_once_and_one_for_another_entity_asks_nothing(): void
    {
        [, $sent] = $this->sent();
        $this->travelTo($sent->ask_again_at);

        AskAboutFiling::dispatchSync((int) $sent->id, (int) $this->anotherCompany()->id, (int) $sent->legal_entity_id);
        AskAboutFiling::dispatchSync((int) $sent->id, (int) $sent->company_id, (int) $sent->legal_entity_id + 1);
        self::assertSame([], StandInConnector::$asked);

        foreach ([1, 2] as $again) {
            AskAboutFiling::dispatchSync((int) $sent->id, (int) $sent->company_id, (int) $sent->legal_entity_id);
            self::assertCount(1, StandInConnector::$asked, (string) $again);
        }
    }

    /** An authority can have two addresses. The one a filing never went to knows nothing of it. */
    #[Test]
    public function it_is_asked_only_through_the_connection_it_was_sent_through(): void
    {
        [$filing, $sent] = $this->sent();
        app(FilingConnectors::class)->register('another', StandInConnector::class);
        $used = LegalFilingEndpoint::query()->sole();
        $standing = $used->only(['verified_at', 'verified_from', 'host_approved_at']);
        LegalFilingEndpoint::query()->create([...$used->only(['authority_id', 'url', 'environment']), ...$standing, 'connector' => 'another']);
        $used->forceFill(array_fill_keys(array_keys($standing), null))->save();

        $this->ask($sent)->assertUnprocessable()->assertJsonPath('problems', ['endpoint_not_verified', 'host_not_approved']);
        self::assertNull($this->filingSeenBy($this->owner, $filing)['submissions'][0]['asking']);
        self::assertSame([], StandInConnector::$asked);

        $used->forceFill($standing)->save();
        $this->ask($sent)->assertOk();
        self::assertSame([['standin', 'STANDIN-1']], StandInConnector::$asked);
    }

    /** While its register is off the platform asks nothing by itself. A person can still learn how one ended. */
    #[Test]
    public function a_register_that_is_off_is_not_worked_on_and_still_hears_what_is_asked(): void
    {
        [, $sent] = $this->sent();
        // Somebody else agrees to it. What becomes of the register then is what is asked here.
        $this->callAs($this->owner, 'PUT', '/api/v1/legal/modules/filings', ['on' => false, 'reason' => 'An outside firm keeps it'])->assertAccepted();
        app(CapabilitySwitches::class)->decide(CapabilityRegister::FILINGS, false, $this->owner, null, null, 'An outside firm keeps it');
        $this->travelTo($sent->ask_again_at);
        $this->theHourComes();
        self::assertSame([], StandInConnector::$asked);

        StandInConnector::$decision = ['outcome' => 'accepted', 'on' => '2026-12-10', 'reason' => null, 'answer' => []];
        $this->ask($sent)->assertOk()->assertJsonPath('data.status', 'accepted');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** Approved, let out, and taken in by the stand-in. @return array{0: int, 1: LegalFilingSubmission} */
    private function sent(): array
    {
        $id = $this->approvedFiling();
        $this->connected();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $this->decideWaiting(LegalFiling::class, $id);
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertCreated();

        return [$id, LegalFilingSubmission::query()->withoutGlobalScopes()->where('legal_filing_id', $id)->sole()];
    }

    private function ask(LegalFilingSubmission $about, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', self::FILINGS.'/submissions/'.$about->id.'/check');
    }

    /** What the schedule does every hour, when nobody is there. */
    private function theHourComes(): void
    {
        $this->app->instance('request', Request::create('/'));
        $this->app['auth']->forgetGuards();
        $this->artisan('premier:ask-about-filings')->assertSuccessful();
    }

    /** @return list<array<string, mixed>> what one person was told, after the notices were worked out twice */
    private function toldTo(User $reader): array
    {
        Queue::fake();

        foreach ([1, 2] as $_) {
            $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_FILING_ANSWERED)->assertSuccessful();
        }

        return Notification::query()->where('user_id', $reader->id)->where('type', NotificationTypes::LEGAL_FILING_ANSWERED)->get()->toArray();
    }

    private function anotherCompany(): Company
    {
        return Company::query()->whereKeyNot($this->company->id)->firstOrFail();
    }
}
