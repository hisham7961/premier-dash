<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Keep;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Covered;
use App\Models\EnterpriseRecoveryPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\KeepWorld;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/** What is down is what a watching that works says is down; what hangs on it is laid out for a person, and a plan is worth what trying it showed. */
final class WhenSomethingIsGoneTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use KeepWorld;
    use RecordsALegalEntity;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheKeep([P::LEGAL_APPROVE_ACTIONS]);
    }

    /** The checks ended three days ago. That is something to look at and no outage, also where it was down when they ended. */
    #[Test]
    public function watching_that_ended_is_no_outage(): void
    {
        $this->isWatched('checkout');
        $this->watching(false, 72);
        $told = $this->seen('continuity');
        $this->assertSame(['checkout' => 'To be looked at'], array_filter(array_map(static fn (array $one): string => $one['state'], array_change_key_case(self::cells($told, 'outages')))));
        $this->assertSame([null, '1'], [self::tiles($told)['down'], self::tiles($told)['unknown']]);
        $this->assertNull(self::block($told, 'at_stake'));

        $this->isReportedDown('checkout');
        $told = $this->seen('continuity');
        $this->assertCount(1, self::block($told, 'outages')['rows']);
        $row = array_first(self::cells($told, 'outages'));
        $this->assertSame('To be looked at', $row['state']);
        $this->assertStringContainsString('was down when its watching stopped', $row['says']);
    }

    /** One list, brought once, with an outage that was open on its last day. */
    #[Test]
    public function a_list_that_was_brought_once_tells_of_its_own_days_and_not_of_today(): void
    {
        $this->isWatched('checkout');
        $this->isReportedDown('checkout');
        $brought = fn (int $ago): array => array_map(fn (string $dataset): Covered => new Covered((int) $this->at['project']->id, $dataset, Covered::WHOLE, now()->toImmutable()->subDays(200), now()->toImmutable()->subDays($ago), lag: $ago * 86400, why: 'brought_by_hand'), ['service_checks', 'incidents']);
        $this->reaches($brought(1));
        $this->assertSame(['1', '0'], [($its = self::tiles($this->seen('continuity')))['down'], $its['unknown']]);

        $this->reaches($brought(150));
        $told = $this->seen('continuity');
        $this->assertSame([null, '1'], [self::tiles($told)['down'], self::tiles($told)['unknown']]);
        $this->assertStringContainsString('was down when its watching stopped', array_first(self::cells($told, 'outages'))['says']);
        $this->assertSame(['stale'], array_values(array_unique(array_column($told['coverage'], 'state'))));

        // Nor does an old list without an outage say that nothing is down.
        DB::table('fabric_incidents')->delete();
        $this->assertNull(self::tiles($this->seen('continuity'))['down']);
    }

    #[Test]
    public function an_outage_is_down_while_its_source_says_it_is_open_and_not_known_where_it_does_not_say(): void
    {
        $this->watching(true);
        $this->isReportedDown('checkout', ['state' => 'closed']);
        $this->isReportedDown('search', ['state' => 'unknown']);
        $this->isReportedDown('sign-in', ['state' => 'watched']);
        $told = $this->seen('continuity');
        $this->assertEqualsCanonicalizing(['sign-in' => 'Down', 'search' => 'To be looked at'], array_map(static fn (array $one): string => $one['state'], self::cells($told, 'outages')));
        $this->assertStringContainsString('does not say whether it goes on', self::cells($told, 'outages')['search']['says']);
    }

    /** The checks arrive and the reports are late: the source is named once, and no service of it as not watched. */
    #[Test]
    public function services_that_are_still_checked_are_not_told_as_not_watched(): void
    {
        $this->isWatched('checkout');
        $this->isWatched('search');
        $source = (int) $this->at['project']->id;
        $now = now()->toImmutable();
        $this->reaches([new Covered($source, 'service_checks', Covered::WHOLE, $now->subDays(30), $now), new Covered($source, 'incidents', Covered::LATE, $now->subDays(30), $now->subDays(3))]);
        $told = $this->seen('continuity');
        $this->assertSame([null, '1'], [self::tiles($told)['down'], self::tiles($told)['unknown']]);
        $this->assertStringContainsString('still checked', array_first(self::cells($told, 'outages'))['says']);
        $this->assertStringNotContainsStringIgnoringCase('checkout', json_encode(self::block($told, 'outages')));

        // Where the checks ended, each of its services is one to look at.
        $this->reaches([new Covered($source, 'service_checks', Covered::LATE, $now->subDays(30), $now->subDays(3)), new Covered($source, 'incidents', Covered::WHOLE, $now->subDays(30), $now)]);
        $this->assertCount(2, self::cells($this->seen('continuity'), 'outages'));
    }

    #[Test]
    public function an_outage_names_what_hangs_on_it_with_its_amounts_and_does_nothing_by_itself(): void
    {
        $at = now()->subDays(3)->toIso8601String();
        $this->takeIn($this->at['gateway'], 'charges', [['key' => 'c-1', 'made_at' => $at, 'seen_at' => $at, 'state' => 'captured', 'amount' => '80', 'captured' => '80', 'currency' => 'KWD']]);
        $this->isWatched('checkout');
        $this->watching(true);
        $this->confirmAll();
        $checkout = $this->known('service:'.$this->at['project']->id.':checkout');
        $gateway = $this->known('source:'.$this->at['gateway']->id);
        $this->tie($gateway, $checkout)->assertCreated();
        $this->assertSame('0', self::tiles($this->seen('continuity'))['down']);

        $this->isReportedDown('checkout');
        $before = [DB::table('approvals')->count(), DB::table('legal_risks')->count(), DB::table('jobs')->count()];
        $told = $this->seen('continuity');
        $row = self::cells($told, 'outages')['Checkout'];
        $this->assertSame('Down', $row['state']);
        $this->assertStringContainsString('Being paid', $row['hangs']);
        $stake = array_first(self::cells($told, 'at_stake'));
        $this->assertSame(['100', 80.0, 'Nothing named'], [$stake['share'], (float) $stake['amount'], $stake['instead']]);
        $this->assertStringContainsString('no plan and nothing named', json_encode(self::block($told, 'options')));
        $this->assertSame($before, [DB::table('approvals')->count(), DB::table('legal_risks')->count(), DB::table('jobs')->count()]);

        // Money has rights of its own, and what is written down with it is shown without it.
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], [$this->books['ours']->id]);
        $stake = array_first(self::cells($this->seen('continuity', $reader), 'at_stake'));
        $this->assertSame([null, null], [$stake['share'], $stake['amount']]);
    }

    #[Test]
    public function a_plan_nobody_tried_is_shown_as_never_tried_until_somebody_writes_down_a_trial(): void
    {
        $plan = $this->planFor($this->thing('Payment gateway', 'payer', ['weight' => 'critical']));
        $told = $this->seen('continuity');
        $row = self::cells($told, 'plans')['Without the gateway'];
        $this->assertSame(['Never tried', '4 hours', 'Not agreed', null], [$row['state'], $row['back_within'], $row['loses_at_most'], $row['last_tried']]);
        $this->assertSame('1', self::tiles($told)['never_tried']);
        $this->assertNull(self::block($told, 'without'));

        $trial = ['kind' => 'tabletop', 'on_day' => self::day(), 'played' => 'The gateway is gone at noon.', 'found' => 'Nobody had the number of the carrier.', 'follows' => 'Write it down.', 'outcome' => 'partly'];
        $this->on('POST', "continuity/plans/{$plan}/exercises", $trial + ['took_minutes' => 90])->assertUnprocessable()->assertJsonPath('problems.0', 'a_table_takes_no_time');
        $this->on('POST', "continuity/plans/{$plan}/exercises", ['on_day' => self::day(-1)] + $trial)->assertUnprocessable();
        $this->on('POST', "continuity/plans/{$plan}/exercises", ['on_day' => self::day(30)] + $trial)->assertUnprocessable()->assertJsonPath('problems.0', 'none_in_force_that_day');
        $trials = $this->on('POST', "continuity/plans/{$plan}/exercises", $trial)->assertCreated()->json('data.exercises');
        $this->assertSame(['It held in part', true], [$trials[0]['outcome_title']['text'], $trials[0]['may_decide']]);
        $this->assertSame('Tried', self::cells($this->seen('continuity'), 'plans')['Without the gateway']['state']);

        // The owner of the plan decides, once, and nobody else.
        $this->on('POST', "continuity/exercises/{$trials[0]['id']}/decision", ['decision' => 'Done.'], $this->ofOne)->assertForbidden();
        $this->on('POST', "continuity/exercises/{$trials[0]['id']}/decision", ['decision' => 'The number is on the wall now.'])->assertOk();
        $this->on('POST', "continuity/exercises/{$trials[0]['id']}/decision", ['decision' => 'Again.'])->assertStatus(409);
    }

    #[Test]
    public function what_somebody_called_critical_and_has_no_plan_is_named(): void
    {
        $this->thing('Sign-in', as: ['weight' => 'critical']);
        $this->thing('Newsletter', as: ['weight' => 'helpful']);
        $this->assertSame(['Sign-in'], array_keys(self::cells($this->seen('continuity'), 'without')));
    }

    #[Test]
    public function a_plan_holds_once_somebody_else_said_yes_and_a_change_is_another_version(): void
    {
        $thing = $this->thing('Payment gateway', 'payer');
        $plan = $this->on('POST', 'continuity/plans', ['name' => 'Without the gateway', 'essential_id' => $thing, 'owner_id' => $this->insider->id] + self::planSays())->assertCreated()->json('data.id');
        $this->on('POST', "continuity/plans/{$plan}/approval", ['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-90)])->assertOk();
        // Whoever wrote it may approve things, and not this.
        $this->approve($this->insider)->assertUnprocessable();
        $this->assertSame('Not approved', self::cells($this->seen('continuity'), 'plans')['Without the gateway']['state']);
        $this->approve($this->owner)->assertOk();
        $this->assertSame('Never tried', self::cells($this->seen('continuity'), 'plans')['Without the gateway']['state']);

        $this->on('PUT', "continuity/plans/{$plan}/draft", ['lock_version' => 1] + self::planSays())->assertStatus(409)->assertJsonPath('problems.0', 'no_draft');
        $its = $this->on('POST', "continuity/plans/{$plan}/versions", self::planSays(['because' => 'The trial showed it.', 'back_within_minutes' => 60]))->assertCreated()->json('data');
        $this->assertSame([[2, 'draft'], [1, 'in_force']], array_map(static fn (array $one): array => [$one['version'], $one['standing']], $its['versions']));
        $this->assertSame(240, $its['back_within_minutes']);

        // Whoever wrote only a part of the draft before does not say yes to it either.
        $draft = $its['versions'][0];
        $this->on('PUT', "continuity/plans/{$plan}/draft", ['lock_version' => $draft['lock_version']] + self::planSays(['because' => 'The owner changed it.']), $this->owner)->assertOk();
        $this->on('POST', "continuity/plans/{$plan}/approval", ['lock_version' => $draft['lock_version'] + 1, 'from' => self::day(-1), 'review_on' => self::day(-90)])->assertOk();
        $this->approve($this->owner)->assertUnprocessable();
    }

    #[Test]
    public function nobody_says_yes_to_a_plan_that_rests_on_a_paper_they_may_not_open(): void
    {
        $paper = $this->unattended($this->ours, fn (): int => (int) $this->paperOf($this->ours, 'contract', 'Invented carrier')->id);
        $plan = $this->on('POST', 'continuity/plans', ['name' => 'Without the carrier', 'essential_id' => $this->thing('Carrier', 'carrier'), 'owner_id' => $this->owner->id] + self::planSays(['papers' => [$paper]]), $this->owner)->assertCreated()->json('data.id');
        $this->on('POST', "continuity/plans/{$plan}/approval", ['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-90)], $this->owner)->assertOk();
        $this->assertFalse($this->on('GET', 'continuity/plans/'.$plan)->json('data.versions.0.approval.may_decide'));
        $this->approve($this->insider)->assertForbidden();
        $this->assertSame('waiting', $this->on('GET', 'continuity/plans/'.$plan)->json('data.versions.0.standing'));
    }

    #[Test]
    public function two_versions_never_hold_on_one_day_whoever_writes_them(): void
    {
        $plan = $this->planFor($this->thing('Payment gateway', 'payer'));
        $held = DB::table('enterprise_recovery_plan_versions')->where('enterprise_recovery_plan_id', $plan)->first();
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('enterprise_recovery_plan_versions')->insert(['version' => 2, 'from_day' => self::day(-10)] + array_diff_key((array) $held, ['id' => true]))));
        $this->assertSame(1, EnterpriseRecoveryPlanVersion::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_plan_of_another_company_is_not_there(): void
    {
        $theirs = $this->on('POST', 'continuity/things', ['kind' => 'payer', 'name' => 'Their gateway'], $this->owner, $this->theirs)->json('data.id');
        $plan = $this->on('POST', 'continuity/plans', ['name' => 'Their plan', 'essential_id' => $theirs, 'owner_id' => $this->owner->id] + self::planSays(), $this->owner, $this->theirs)->assertCreated()->json('data.id');

        foreach ([['GET', ''], ['POST', '/versions'], ['PUT', '/draft'], ['POST', '/approval'], ['PUT', '/owner'], ['POST', '/end'], ['POST', '/exercises']] as [$method, $what]) {
            $this->on($method, "continuity/plans/{$plan}{$what}", self::planSays(['lock_version' => 1, 'from' => self::day(), 'review_on' => self::day(-9), 'owner_id' => $this->insider->id, 'why' => 'x', 'kind' => 'whole', 'on_day' => self::day(), 'played' => 'x', 'found' => 'x', 'outcome' => 'held']))->assertNotFound();
        }

        $this->on('POST', 'continuity/plans', ['name' => 'Ours', 'essential_id' => $theirs, 'owner_id' => $this->insider->id] + self::planSays())->assertNotFound();
        $this->assertStringNotContainsString('Their', json_encode([$this->seen('continuity'), $this->on('GET', 'continuity/plans')->json()]));
        // Somebody who does not see how the company works cannot answer for a plan of it.
        $this->on('POST', 'continuity/plans', ['name' => 'Ours', 'essential_id' => $this->thing('Ours'), 'owner_id' => $this->stranger->id] + self::planSays())->assertUnprocessable()->assertJsonPath('problems.0', 'not_for_this_person');
    }
}
