<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\SendPushNotification;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\Notification;
use App\Models\NotificationRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * Somebody who runs the closing hears, in time, that a filing is due and the books are not closed.
 *
 * And nobody else does. The alert carries counts and a date: what is missing can name a customer.
 */
final class ClosingUnfinishedTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private User $runsTheClosing;

    private ?LegalRuleVersion $dueRule = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        Queue::fake();
        // 10 December, mid-morning in Kuwait. November's return is due on the 24th.
        $this->dueOn($this->duty, '2026-12-24');
        $this->runsTheClosing = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $this->company->id]);
    }

    #[Test]
    public function whoever_runs_the_closing_is_told_how_much_is_open_and_by_when(): void
    {
        $period = $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $this->callAs($this->owner, 'POST', '/api/v1/legal/closing/periods/'.$period.'/missing-data', [
            'subject' => 'Statement of Fixture Bank', 'subject_ar' => 'كشف بنك التجربة',
            'affects' => 'The balance of the bank account', 'affects_ar' => 'رصيد الحساب المصرفي', 'blocking' => true,
        ])->assertCreated();

        $this->looked();
        $told = $this->toldTo($this->runsTheClosing);
        self::assertCount(1, $told);
        $open = $this->openWorkOf($period);
        self::assertSame(1, $open['missing']);

        self::assertSame(['warning', '/legal/closing/'.$period, (int) $this->company->id], [$told[0]->severity, $told[0]->deep_link, (int) $told[0]->company_id]);
        self::assertStringContainsString('24 December 2026', $told[0]->title);
        self::assertStringContainsString("Steps still open: {$open['steps']}. Missing information: 1.", (string) $told[0]->body);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $told[0]->title_ar.$told[0]->body_ar);
        self::assertSame([14, 1], [$told[0]->data['days_remaining'], $told[0]->data['missing_open']]);

        // What is missing is behind the sign-in, and so is every word of it on a locked phone.
        self::assertStringNotContainsString('Fixture Bank', json_encode($told[0]->getAttributes(), JSON_THROW_ON_ERROR));
        $type = NotificationTypes::catalogue()[NotificationTypes::LEGAL_CLOSING_UNFINISHED];
        self::assertDoesNotMatchRegularExpression('/\d/', $type['push_body'].$type['push_body_ar']);
        Queue::assertPushed(SendPushNotification::class);
    }

    /** Neither the key without the books, nor the books without the key. */
    #[Test]
    public function nobody_else_is_told(): void
    {
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $other->id]);
        $reads = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        $this->looked();
        self::assertCount(1, $this->toldTo($this->runsTheClosing));
        self::assertCount(0, $this->toldTo($elsewhere));
        self::assertCount(0, $this->toldTo($reads));
    }

    /** One set of books hears about its own periods, whoever else is late that day. */
    #[Test]
    public function each_set_of_books_is_spoken_of_on_its_own(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $theirs = $this->anEntityOwning($other, 'Another business');
        $their = $this->dutyIn($this->jurisdiction, $theirs);
        $this->dueOn($their, '2026-12-24');
        $chief = $this->userWithEverything([(int) $this->company->id, (int) $other->id]);
        $this->openedPeriod($chief, $this->company, 'month', '2026-11-30');
        $this->openedPeriod($chief, $other, 'month', '2026-11-30');

        $this->looked();
        self::assertSame([[(int) $this->company->id, 1], [(int) $other->id, 1]], array_map(
            static fn (Notification $told): array => [(int) $told->company_id, count($told->data['closing_period_ids'])],
            $this->toldTo($chief),
        ));
        self::assertCount(1, $this->toldTo($this->runsTheClosing));

        // On one list, each beside the duty of the business it belongs to.
        $rows = $this->actingAs($chief)->getJson($this->acrossCompanies('/api/v1/legal/closing/periods'))->assertOk()->json('data.periods');
        self::assertEquals(
            [(int) $this->company->id => (int) $this->duty->id, (int) $other->id => (int) $their->id],
            array_column(array_map(static fn (array $row): array => [$row['company_id'], $row['next_filing']['obligation_id']], $rows), 1, 0),
        );
    }

    /** Given for one of the two companies they may open: told of that one, whichever they are looking at. */
    #[Test]
    public function whoever_was_given_it_for_one_company_is_told_of_that_one(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->dueOn($this->dutyIn($this->jurisdiction, $this->anEntityOwning($other, 'Another business')), '2026-12-24');
        $both = [(int) $this->company->id, (int) $other->id];
        $chief = $this->userWithEverything($both);
        $this->openedPeriod($chief, $this->company, 'month', '2026-11-30');
        $this->openedPeriod($chief, $other, 'month', '2026-11-30');

        $helper = $this->userWith([Permissions::LEGAL_VIEW], $both);
        $this->callAs($this->userWith([], isOwner: true), 'POST', '/api/v1/admin/users/'.$helper->id.'/company-permissions', [
            'permission' => Permissions::LEGAL_PREPARE_CLOSING, 'company_ids' => [(int) $this->company->id],
            'purpose' => 'Closes the books while a colleague is away', 'from' => '2026-12-10', 'until' => '2027-01-31',
        ])->assertCreated();

        $this->looked();
        self::assertSame([(int) $this->company->id], array_map(static fn (Notification $told): int => (int) $told->company_id, $this->toldTo($helper)));

        foreach ($both as $inView) {
            $this->callAs($helper->fresh(), 'GET', '/api/v1/notifications?type='.NotificationTypes::LEGAL_CLOSING_UNFINISHED.'&companies='.$inView)
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.company_id', (int) $this->company->id);
        }
    }

    /** A quarter's return waits for all of its months, and says so once. */
    #[Test]
    public function a_longer_filing_names_each_period_it_waits_for(): void
    {
        $this->duty->delete();
        $this->dueOn($this->dutyIn($this->jurisdiction, from: '2026-10-01', to: '2026-12-31'), '2026-12-28');
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-10-31');
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');

        $this->looked();
        $told = $this->toldTo($this->runsTheClosing);
        self::assertCount(1, $told);
        self::assertCount(2, $told[0]->data['closing_period_ids']);
        self::assertSame('/legal/closing', $told[0]->deep_link);
    }

    #[Test]
    public function nothing_is_said_where_there_is_nothing_to_hurry_for(): void
    {
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $silent = function (string $why): void {
            $this->looked();
            self::assertCount(0, $this->toldTo($this->runsTheClosing), $why);
        };

        $this->dueOn($this->duty, '2027-01-20');
        $silent('further away than it looks ahead');
        $this->duty->forceFill(['due_on' => null, 'due_timezone' => null, 'due_rule_version_id' => null])->save();
        $silent('no rule gives a day');
        $this->dueOn($this->duty, '2026-12-24');
        $this->duty->forceFill(['applicability' => 'no'])->save();
        $silent('it does not apply');
        $this->duty->forceFill(['applicability' => 'yes', 'lifecycle_state' => LegalObligation::SUBMITTED])->save();
        $silent('somebody recorded the duty as filed');

        // Handed in from here, whatever the duty says.
        $this->duty->forceFill(['lifecycle_state' => LegalObligation::DRAFT])->save();
        $filing = (int) $this->opening()->assertCreated()->json('data.id');
        LegalFiling::query()->withoutGlobalScopes()->whereKey($filing)->update(['status' => LegalFiling::SUBMITTED]);
        $silent('it was handed in');
        LegalFiling::query()->withoutGlobalScopes()->whereKey($filing)->update(['status' => LegalFiling::DRAFT]);

        $this->looked();
        self::assertCount(1, $this->toldTo($this->runsTheClosing), 'and it is said once there is');
    }

    /** Whose books they are has to be settled before their duties are anybody's business here. */
    #[Test]
    public function a_link_nobody_verified_brings_no_deadline(): void
    {
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', '=', $this->company->id)
            ->update(['link_state' => LegalEntityCompany::PROPOSED, 'verified_by' => null, 'verified_at' => null]);

        $this->looked();
        self::assertCount(0, $this->toldTo($this->runsTheClosing));
        $this->callAs($this->runsTheClosing, 'GET', '/api/v1/legal/closing/periods')->assertOk()->assertJsonPath('data.periods.0.next_filing', null);
    }

    #[Test]
    public function a_closing_that_is_finished_is_left_alone(): void
    {
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $this->looked();
        self::assertCount(0, $this->toldTo($this->runsTheClosing));
    }

    /** Once on each mark and not every morning, and later still for somebody who asked for that. */
    #[Test]
    public function it_is_said_on_the_way_to_the_day_and_not_every_morning(): void
    {
        $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $patient = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $this->company->id]);
        NotificationRule::query()->create([
            'user_id' => $patient->id, 'type' => NotificationTypes::LEGAL_CLOSING_UNFINISHED,
            'enabled' => true, 'threshold_days' => 3, 'channels' => ['in_app'],
        ]);

        $heard = [];

        // From the 10th to the 24th.
        for ($day = 0; $day <= 14; $day++) {
            $this->looked();
            $heard[14 - $day] = [count($this->toldTo($this->runsTheClosing)), count($this->toldTo($patient))];
            $this->travel(1)->days();
        }

        self::assertSame([1, 0], $heard[14]);
        self::assertSame([1, 0], $heard[8]);
        self::assertSame([2, 0], $heard[7]);
        self::assertSame([3, 1], $heard[3]);
        self::assertSame([5, 3], $heard[0]);
        self::assertSame('danger', $this->toldTo($patient)[0]->severity);
    }

    /** The list of periods says it too, for whoever opens the page and has heard nothing. */
    #[Test]
    public function the_list_of_periods_shows_the_day_and_what_is_open(): void
    {
        $period = $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        $row = $this->callAs($this->owner, 'GET', '/api/v1/legal/closing/periods')->assertOk()->json('data.periods.0');

        self::assertSame('2026-12-24', $row['next_filing']['due_on']);
        self::assertSame($this->openWorkOf($period), $row['open_work']);

        // The two counts are the holds the period itself reports, counted another way.
        $holds = array_count_values(array_column(
            $this->callAs($this->owner, 'GET', '/api/v1/legal/closing/periods/'.$period)->json('data.readiness.holding_the_close'),
            'reason',
        ));
        self::assertSame($holds['checklist_item_outstanding'], $row['open_work']['steps']);

        $this->callAs($this->owner, 'GET', '/api/v1/legal/closing/periods/'.$period)
            ->assertJsonPath('data.next_filing.due_on', '2026-12-24')
            ->assertJsonPath('data.next_filing.obligation_id', (int) $this->duty->id);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function dueOn(LegalObligation $duty, string $day): void
    {
        $this->dueRule ??= $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::DUE_DATE,
            ['anchor' => 'period_end', 'offset_days' => 24, 'recurs' => 'month'],
            key: 'fixture.due_on',
            packCode: 'FIX.due',
            topic: 'governance_and_filings',
        );
        $duty->forceFill(['due_on' => $day, 'due_timezone' => 'Asia/Kuwait', 'due_rule_version_id' => $this->dueRule->id])->save();
    }

    /** What the morning's schedule does, as nobody. */
    private function looked(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_CLOSING_UNFINISHED)->assertSuccessful();
    }

    /** @return list<Notification> */
    private function toldTo(User $user): array
    {
        return array_values(Notification::query()
            ->where('user_id', '=', $user->id)
            ->where('type', '=', NotificationTypes::LEGAL_CLOSING_UNFINISHED)
            ->orderBy('company_id')->orderBy('id')
            ->get()->all());
    }

    /** @return array{steps: int, missing: int} */
    private function openWorkOf(int $period): array
    {
        $this->contextFor($this->owner);

        return app(ClosingReadiness::class)->openWork([ClosingPeriod::query()->findOrFail($period)])[$period];
    }
}
