<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Domain\Legal\Officer\OfficerRuns;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\RunExecutiveReview;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalExecutiveRun;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\LegalRule;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * What the legal officer does while nobody is looking.
 *
 * It works on leave a person gave for one entity, for operations that need nobody, with the rights that
 * person has at that moment and no longer than the leave stands. What it makes is a draft, a suggestion or
 * a piece of work, and what happened outside is for a person to report.
 */
final class OfficerAutonomyTest extends TestCase
{
    use GuardrailWorld, RefreshDatabase, SignsInAfresh;

    private string $address;

    protected function setUp(): void
    {
        parent::setUp();
        // Two that are asked for in one minute are one turn, so the minute does not go by.
        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:10', 'Asia/Kuwait'));
        $this->buildGuardrailWorld();
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake([RunExecutiveReview::class]);
        $this->address = '/api/v1/legal/entities/'.$this->entity->id.'/officer';
    }

    #[Test]
    public function leave_is_given_for_what_it_may_do_by_itself_and_for_nothing_else(): void
    {
        foreach (AutonomyCatalogue::approvalRequired() as $operation) {
            // Not even beside something it may do.
            $this->leave([AutonomyCatalogue::FOLLOW_DUTIES, $operation])->assertUnprocessable()->assertJsonPath('problems', ['a_person_has_to_allow_this']);
        }

        $this->leave(['sell_the_building'])->assertUnprocessable()->assertJsonPath('problems', ['operation_not_listed']);

        // Giving it takes the right to the settings and the password, for an entity its giver reaches.
        $keeper = $this->keeper();
        $this->leave([AutonomyCatalogue::FOLLOW_DUTIES], $this->staff([Permissions::LEGAL_APPROVE_ACTIONS]))->assertForbidden();
        $this->leave([AutonomyCatalogue::FOLLOW_DUTIES], $keeper, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($keeper, 'PUT', '/api/v1/legal/entities/'.$this->otherEntity->id.'/officer/leave', self::asked([AutonomyCatalogue::FOLLOW_DUTIES]))->assertNotFound();

        self::assertSame(0, LegalOfficerMandate::query()->withoutGlobalScopes()->count());
        $this->runNow()->assertUnprocessable()->assertJsonPath('problems', ['no_leave_to_run']);
        self::assertSame(0, LegalOfficerRun::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_run_takes_the_steps_its_leave_names_and_reaches_nobody_outside(): void
    {
        $keeper = $this->keeper([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->leave([AutonomyCatalogue::RESEARCH_THE_LAW, AutonomyCatalogue::FOLLOW_DUTIES], $keeper)->assertOk();
        $this->runNow()->assertAccepted();
        $this->runNow()->assertAccepted();

        $run = LegalOfficerRun::query()->withoutGlobalScopes()->sole();
        self::assertSame([(int) $keeper->id, (int) $this->owner->id, LegalOfficerRun::ASKED], [(int) $run->granted_by, (int) $run->asked_by, $run->cause]);
        self::assertSame(
            [['law_coverage', 'research_the_law', 'autonomous'], ['stages', 'follow_duties', 'autonomous']],
            $this->stepsOf($run)->map(static fn (LegalOfficerStep $step): array => [$step->step, $step->operation, $step->autonomy])->all(),
        );

        // It neither tried anything outside nor asked for somebody to be allowed to.
        self::assertSame([0, 0, 0], [
            LegalOutwardAttempt::query()->withoutGlobalScopes()->count(),
            LegalOutwardOutcome::query()->withoutGlobalScopes()->count(),
            Approval::query()->withoutGlobalScopes()->count(),
        ]);
        Http::assertNothingSent();

        $entry = AuditLog::query()->where('action', OfficerRuns::ENDED)->sole();
        self::assertSame([(int) $keeper->id, (int) $this->owner->id, (int) $this->entity->id], [$entry->context['granted_by'], $entry->context['asked_by'], (int) $entry->legal_entity_id]);
    }

    #[Test]
    public function a_run_on_its_way_stops_where_its_leave_was_taken_back(): void
    {
        $this->leave([AutonomyCatalogue::RESEARCH_THE_LAW, AutonomyCatalogue::FOLLOW_DUTIES])->assertOk();
        // What a worker has in hand while somebody thinks again.
        $inHand = LegalOfficerMandate::query()->withoutGlobalScopes()->sole();

        $this->leave([AutonomyCatalogue::RESEARCH_THE_LAW])->assertOk();
        $run = $this->turned($inHand, 'asked:one');
        self::assertSame(['law_coverage' => null, 'stages' => OfficerCycle::LEAVE_TAKEN_BACK], $this->stepsOf($run)->pluck('why', 'step')->all());
        self::assertSame(LegalOfficerRun::INCOMPLETE, $run->state);

        $this->callAs($this->owner, 'DELETE', $this->address.'/leave')->assertOk();
        $run = $this->turned($inHand, 'asked:two');
        self::assertSame([LegalOfficerRun::REFUSED, OfficerCycle::LEAVE_TAKEN_BACK], [$run->state, $run->why]);
        self::assertSame([LegalOfficerStep::REFUSED], $this->stepsOf($run)->pluck('state')->unique()->values()->all());
        self::assertSame(0, LegalOfficerItem::query()->withoutGlobalScopes()->where('legal_officer_run_id', $run->id)->count());

        $this->runNow()->assertUnprocessable()->assertJsonPath('problems', ['no_leave_to_run']);
    }

    #[Test]
    public function a_run_works_with_the_rights_whoever_gave_leave_has_now(): void
    {
        $keeper = $this->keeper([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->leave([AutonomyCatalogue::RESEARCH_THE_LAW, AutonomyCatalogue::FOLLOW_DUTIES], $keeper)->assertOk();
        $leave = LegalOfficerMandate::query()->withoutGlobalScopes()->sole();

        // Without the right to work on duties the step about them is not taken, whoever asks for the run.
        $this->holds($keeper, [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS]);
        self::assertSame(['law_coverage' => null, 'stages' => OnBehalfOf::NOT_PERMITTED], $this->stepsOf($this->turned($leave, 'asked:one'))->pluck('why', 'step')->all());

        // Without the right to give leave, none of it is.
        $this->holds($keeper, [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        self::assertSame(OnBehalfOf::NOT_PERMITTED, $this->turnedAway($leave, 'asked:two'));
        $this->holds($keeper, [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_SETTINGS]);

        $keeper->companies()->sync([$this->otherCompany->id]);
        self::assertSame(OnBehalfOf::OUT_OF_REACH, $this->turnedAway($leave, 'asked:three'));
        $keeper->companies()->sync([$this->company->id]);

        $keeper->forceFill(['is_active' => false])->save();
        self::assertSame(OnBehalfOf::GONE, $this->turnedAway($leave, 'asked:four'));
        $keeper->forceFill(['is_active' => true])->save();

        self::assertSame(['law_coverage' => null, 'stages' => null], $this->stepsOf($this->turned($leave, 'asked:five'))->pluck('why', 'step')->all());
    }

    #[Test]
    public function no_run_says_that_somebody_outside_was_given_something_or_said_something(): void
    {
        $this->leave([AutonomyCatalogue::FOLLOW_DUTIES])->assertOk();
        $run = $this->turned(LegalOfficerMandate::query()->withoutGlobalScopes()->sole(), 'asked:one');
        $step = $this->stepsOf($run)->sole();
        $turn = new OfficerTurn($run, $step, $this->owner, $this->entity, CarbonImmutable::today(), [], null);

        foreach (AutonomyCatalogue::STAGES_ONLY_A_PERSON_REPORTS as $stage) {
            self::assertFalse($turn->move('duty', 1, $stage, 'task', 1, static fn (): array => self::fail('It was asked to move.')), $stage);
            self::assertSame('legal_officer_items_no_stage_a_person_reports', $this->refusedBy('legal_officer_items', [
                'legal_officer_run_id' => $run->id, 'legal_officer_step_id' => $step->id, 'legal_entity_id' => $this->entity->id,
                'part' => LegalOfficerItem::MOVED, 'kind' => 'duty', 'record_id' => 1, 'stands_as' => $stage,
                'rests_on_kind' => 'task', 'rests_on_id' => 1, 'created_at' => now(),
            ]), $stage);
        }

        self::assertSame([['code' => 'a_person_reports_that_stage', 'count' => count(AutonomyCatalogue::STAGES_ONLY_A_PERSON_REPORTS)]], $turn->undone());

        // Nor does the table take a step that needs somebody each time, whoever writes it.
        self::assertSame('legal_officer_steps_only_what_it_may_do_alone', $this->refusedBy('legal_officer_steps', [
            'legal_officer_run_id' => $run->id, 'legal_entity_id' => $this->entity->id, 'step' => 'payments', 'position' => 20,
            'operation' => AutonomyCatalogue::PAY, 'autonomy' => AutonomyCatalogue::APPROVAL_REQUIRED, 'state' => LegalOfficerStep::RUNNING, 'started_at' => now(),
        ]));
    }

    #[Test]
    public function what_it_suggests_waits_for_somebody_who_may_decide_on_it(): void
    {
        $this->leave([AutonomyCatalogue::PROPOSE_REMEDIES])->assertOk();
        $this->runNow()->assertAccepted();

        // Nobody has researched the law of this place. It says so, and writes none.
        $suggestion = LegalOfficerProposal::query()->withoutGlobalScopes()->sole();
        self::assertSame(['no_legal_coverage', Permissions::LEGAL_APPROVE_RULES, LegalOfficerProposal::PROPOSED], [$suggestion->gap, $suggestion->needs_permission, $suggestion->state]);
        self::assertSame([0, 0], [LegalRule::query()->count(), Task::query()->withoutGlobalScopes()->count()]);

        $accept = '/api/v1/legal/officer/suggestions/'.$suggestion->id.'/accept';
        $this->callAs($this->staff(), 'POST', $accept)->assertForbidden();
        // To see to duties is not to decide about the law.
        $this->callAs($this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS]), 'POST', $accept)->assertForbidden()->assertJsonPath('problems', ['needs_somebody_else']);
        $this->callAs($this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_APPROVE_RULES], [$this->otherCompany->id]), 'POST', $accept)->assertNotFound();
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $decides = $this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_APPROVE_RULES]);
        $this->callAs($decides, 'POST', $accept)->assertOk();
        self::assertSame([1, (int) $decides->id], [Task::query()->withoutGlobalScopes()->count(), (int) $suggestion->fresh()?->decided_by]);
        $this->callAs($decides, 'POST', $accept)->assertConflict()->assertJsonPath('problems', ['suggestion_is_settled']);

        // It finds the same gap again and does not ask again.
        $this->travel(2)->minutes();
        $this->runNow()->assertAccepted();
        self::assertSame(1, LegalOfficerProposal::query()->withoutGlobalScopes()->count());
        self::assertSame(0, LegalRule::query()->count());
    }

    /** Its Monday passed with nobody there. It works on Wednesday for that Monday, once, and the page says so. */
    #[Test]
    public function a_week_that_was_missed_is_worked_through_late_once_and_said_to_be(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-20 10:00', 'Asia/Kuwait'));
        $this->callAs($this->owner, 'PUT', $this->address.'/leave', [
            'operations' => [AutonomyCatalogue::PROPOSE_REMEDIES], 'cadence' => 'weekly', 'weekday' => 1, 'hour' => 6,
        ])->assertOk();

        foreach (['2026-06-21', '2026-06-24', '2026-06-25'] as $day) {
            $this->travelTo(CarbonImmutable::parse($day.' 09:08', 'Asia/Kuwait'));
            $this->artisan('premier:run-legal-officer')->assertSuccessful();
        }

        self::assertSame(['2026-W26'], LegalOfficerRun::query()->withoutGlobalScopes()->pluck('slot')->all());
        self::assertSame('2026-06-22', $this->callAs($this->owner, 'GET', $this->address)->assertOk()->json('data.last_run.late_since'));
    }

    /** By the clock and not because somebody asked, with the month's review of the executives in it. */
    #[Test]
    public function a_second_firing_for_the_same_turn_does_nothing_twice_and_tells_nobody_twice(): void
    {
        $entry = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'premier:run-legal-officer'))->sole();
        self::assertNotEmpty($entry->description);
        self::assertSame([config('premier.business_timezone'), true, true], [$entry->timezone, $entry->withoutOverlapping, $entry->onOneServer]);

        $this->leave([AutonomyCatalogue::PROPOSE_REMEDIES])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-06-16 06:08', 'Asia/Kuwait'));
        $fire = function (): array {
            $this->artisan('premier:run-legal-officer')->assertSuccessful();
            $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_OFFICER)->assertSuccessful();

            return [
                LegalOfficerRun::query()->withoutGlobalScopes()->orderBy('id')->pluck('slot')->all(),
                LegalOfficerProposal::query()->withoutGlobalScopes()->count(),
                LegalExecutiveRun::query()->withoutGlobalScopes()->pluck('slot')->all(),
                Notification::query()->withoutGlobalScopes()->where('type', NotificationTypes::LEGAL_OFFICER)->where('user_id', $this->owner->id)->count(),
            ];
        };

        self::assertSame([['2026-06-16'], 1, ['month:2026-06'], 1], $fire());
        self::assertSame([['2026-06-16'], 1, ['month:2026-06'], 1], $fire(), 'the second firing did something again');
        Queue::assertPushed(RunExecutiveReview::class, 1);

        // The queue may hand the same review out twice. It is carried out once.
        $review = LegalExecutiveRun::query()->withoutGlobalScopes()->sole();

        foreach ([1, 2] as $time) {
            $this->app->forgetScopedInstances();
            $this->app->call([new RunExecutiveReview((int) $review->legal_entity_id, (int) $review->id), 'handle']);
            self::assertSame(1, AuditLog::query()->where('action', ExecutiveReview::THROUGH)->count(), 'handed out '.$time.' times');
        }

        // The next day is a turn of its own, in the same month.
        $this->travelTo(CarbonImmutable::parse('2026-06-17 06:08', 'Asia/Kuwait'));
        self::assertSame([['2026-06-16', '2026-06-17'], 1, ['month:2026-06'], 1], $fire());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @param  list<string>  $more */
    private function keeper(array $more = []): User
    {
        return $this->staff([Permissions::LEGAL_MANAGE_SETTINGS, ...$more]);
    }

    /** @param  list<string>  $operations */
    private function leave(array $operations, ?User $by = null, bool $freshPassword = true): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'PUT', $this->address.'/leave', self::asked($operations), $freshPassword);
    }

    /**
     * @param  list<string>  $operations
     * @return array<string, mixed>
     */
    private static function asked(array $operations): array
    {
        return ['operations' => $operations, 'cadence' => 'daily', 'hour' => 6];
    }

    private function runNow(): TestResponse
    {
        return $this->callAs($this->owner, 'POST', $this->address.'/runs');
    }

    /** One turn on the leave a worker has in hand, as the job takes it. */
    private function turned(LegalOfficerMandate $leave, string $slot): LegalOfficerRun
    {
        // A worker begins with nobody in scope.
        $this->app->forgetScopedInstances();
        $run = $this->app->make(OfficerCycle::class)->turn($leave, $slot, LegalOfficerRun::ASKED, (int) $this->owner->id);
        self::assertInstanceOf(LegalOfficerRun::class, $run);

        return $run;
    }

    /** Why nothing at all was done. */
    private function turnedAway(LegalOfficerMandate $leave, string $slot): ?string
    {
        $run = $this->turned($leave, $slot);
        self::assertSame(LegalOfficerRun::REFUSED, $run->state);
        self::assertCount(0, $this->stepsOf($run));

        return $run->why;
    }

    /** @return Collection<int, LegalOfficerStep> */
    private function stepsOf(LegalOfficerRun $run): Collection
    {
        return LegalOfficerStep::query()->withoutGlobalScopes()->where('legal_officer_run_id', $run->id)->orderBy('position')->get();
    }

    /** @param  list<string>  $permissions */
    private function holds(User $user, array $permissions): void
    {
        $user->permissionOverrides()->sync(Permission::query()->whereIn('key', $permissions)->pluck('id')->all());
    }

    /**
     * The rule of the database that turned a row away.
     *
     * @param  array<string, mixed>  $row
     */
    private function refusedBy(string $table, array $row): ?string
    {
        try {
            DB::transaction(static fn () => DB::table($table)->insert($row));
        } catch (QueryException $e) {
            return preg_match('/constraint "(\w+)"/', $e->getMessage(), $found) === 1 ? $found[1] : $e->getMessage();
        }

        return null;
    }
}
