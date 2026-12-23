<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\Due\DueNotices;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\SendPushNotification;
use App\Models\Company;
use App\Models\DeviceToken;
use App\Models\LegalEntityCompany;
use App\Models\Notification;
use App\Models\NotificationRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** A permit, a visa or a trademark running out reaches somebody through the one alert path. */
final class DueAlertsTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    private Company $company;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-morning, because a push waits out a reader's quiet hours.
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 10, 0, 0, 'Asia/Kuwait'));
        $this->entity();
        $this->manager();
        [, $this->company] = $this->seedCompanies();

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'company_id' => $this->company->id, 'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->manager()->id, 'verified_at' => now(),
        ]);
        // Whoever keeps the registers holds the company too, or its entity is not on their list.
        $this->manager()->companies()->attach($this->company->id);
        $this->officer = $this->userWith([Permissions::LEGAL_VIEW], [$this->company->id]);
        DeviceToken::query()->create([
            'user_id' => $this->officer->id, 'token_hash' => hash('sha256', 'd'), 'token' => 'd', 'platform' => 'ios', 'device_name' => 'Fixture phone',
        ]);
        Queue::fake();
    }

    private function morning(int $daysOn = 0): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 10, 0, 0, 'Asia/Kuwait')->addDays($daysOn));
        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();
    }

    /** @return list<string> */
    private function heard(): array
    {
        return Notification::query()->where('user_id', $this->officer->id)->orderBy('id')->get()
            ->map(static fn (Notification $n): string => str_replace(["\u{2066}", "\u{2069}"], '', (string) $n->title))->all();
    }

    #[Test]
    public function what_runs_out_is_said_through_the_shared_path_and_names_nobody(): void
    {
        $id = $this->record('permit', 'Permit for Secret Partner Trading', ['permit_type' => 'import_permit', 'permit_number' => 'P-991', 'covers' => 'x', 'ends_on' => '2026-06-29']);
        $this->morning();

        $said = Notification::query()->where('user_id', $this->officer->id)->sole();
        self::assertSame(['Licence or permit: 14 days left'], $this->heard());
        self::assertStringContainsString('29 June 2026', (string) $said->body);
        self::assertStringContainsString('14', (string) $said->title_ar);
        self::assertStringContainsString('يوماً', (string) $said->title_ar);
        self::assertSame("/legal/controls/licences_permits/records/{$id}?entity={$this->entity()->id}", $said->deep_link);

        $everything = json_encode($said->only(['title', 'title_ar', 'body', 'body_ar', 'data', 'deep_link']), JSON_UNESCAPED_UNICODE);
        foreach (['Secret Partner', 'P-991'] as $private) {
            self::assertStringNotContainsString($private, $everything);
        }
        Queue::assertPushed(SendPushNotification::class);
    }

    #[Test]
    public function it_is_said_as_each_step_is_reached_and_not_every_day(): void
    {
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-06-30']);

        foreach (range(0, 48) as $day) {
            $this->morning($day);
        }

        // 15 days off, then at 14, 7, 3, 1 and nought. After that once a week for four weeks, and every thirty days from then on.
        self::assertSame([
            '15 days left', '14 days left', '7 days left', '3 days left', 'tomorrow', 'today', '1 day late', '8 days late', '15 days late', '22 days late', '29 days late',
        ], array_map(static fn (string $title): string => explode(': ', $title)[1], $this->heard()));
    }

    #[Test]
    public function a_visa_and_a_trademark_and_a_breach_each_say_which_register_it_is(): void
    {
        $this->record('workforce_document', '', ['document_type' => 'work_permit', 'person_name' => 'Fixture Worker', 'ends_on' => '2026-06-18'], ['retain_until' => '2026-06-20']);
        $this->record('ip_asset', 'Fixture mark', ['asset_type' => 'trademark', 'registration_state' => 'registered', 'held_as' => 'owner', 'due_on' => '2026-06-22']);
        $this->clock('privacy.breach_notice', 3);
        $this->record('breach', 'Fixture incident', ['detected_at' => '2026-06-14T05:00:00+00:00', 'aware_at' => '2026-06-14T06:00:00+00:00']);
        $this->morning();

        $said = Notification::query()->where('user_id', $this->officer->id)->orderBy('id')->get();
        self::assertCount(3, $said, 'one for each date, and none for the day its personal data ends');
        self::assertStringNotContainsString('Fixture Worker', $said->toJson());
        self::assertSame(['danger'], $said->pluck('severity')->unique()->values()->all());
        self::assertEqualsCanonicalizing(['employment_labour', 'intellectual_property', 'privacy'], $said->map(static fn (Notification $n) => $n->data['module'])->all());
    }

    #[Test]
    public function a_register_only_some_may_open_is_not_announced_and_the_notice_says_what_it_needs(): void
    {
        $this->record('kyc_party', '', ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'Fixture Director', 'ends_on' => '2026-06-20'], ['retain_until' => '2030-01-01']);
        $this->morning();
        self::assertSame([], $this->heard());

        $notice = $this->app->make(DueNotices::class)->worthSaying(CarbonImmutable::now());
        self::assertSame([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], array_map(static fn ($n): ?string => $n->requires, $notice));
        self::assertStringNotContainsString('Fixture Director', json_encode($notice));
    }

    #[Test]
    public function it_reaches_those_who_hold_the_entity_who_asked_to_hear_and_nobody_else(): void
    {
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW], [(int) Company::query()->where('id', '!=', $this->company->id)->value('id')]);
        $sales = $this->userWith([Permissions::SALES_VIEW], [$this->company->id]);
        $late = $this->userWith([Permissions::LEGAL_VIEW], [$this->company->id]);
        NotificationRule::query()->create(['user_id' => $late->id, 'type' => NotificationTypes::LEGAL_DEADLINE_APPROACHING, 'enabled' => true, 'threshold_days' => 7]);
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-06-29']);

        $this->morning();
        self::assertEqualsCanonicalizing([$this->officer->id, $this->manager()->id], Notification::query()->pluck('user_id')->all());

        $this->morning(7);
        self::assertSame(1, Notification::query()->where('user_id', $late->id)->count());
        self::assertSame(0, Notification::query()->whereIn('user_id', [$elsewhere->id, $sales->id])->count());
    }

    /** A notice about a register shows “Take it on” like every other deadline, so its silence is heard like every other's. */
    #[Test]
    public function a_date_nobody_answers_climbs_to_those_who_can_act_and_one_that_was_settled_does_not(): void
    {
        $open = $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-06-29']);
        $renewed = $this->record('permit', 'Fixture second', ['permit_type' => 'signage', 'ends_on' => '2026-06-29']);
        $this->record('permit', 'Fixture third', ['permit_type' => 'signage', 'ends_on' => '2026-08-01']);
        $this->morning();
        $this->patchJson($this->url("compliance-records/{$renewed}"), ['fields' => ['ends_on' => '2027-06-20']])->assertOk();

        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();

        // Not the officer, who may read it and do nothing about it. And nobody has failed to act on August yet.
        $second = Notification::query()->where('level', 2)->sole();
        self::assertSame([$this->manager()->id, $open], [(int) $second->user_id, (int) $second->data['subject_id']]);
    }

    #[Test]
    public function whoever_takes_a_register_date_on_has_answered_its_reminders_and_not_the_day_passing(): void
    {
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-06-29']);
        $this->morning();
        $mine = Notification::query()->where('user_id', $this->manager()->id)->sole();
        $this->actingAs($this->manager())->postJson("/api/v1/notifications/{$mine->id}/acknowledge")->assertOk();

        $this->morning(7);
        $this->morning(9);
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(0, Notification::query()->where('level', 2)->count());

        $this->morning(15);
        $this->morning(17);
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(1, Notification::query()->where('level', 2)->count());

        // Taken on once more. A week later it is asked about again, and only of whoever has it.
        $this->postJson("/api/v1/notifications/{$mine->newQuery()->where('user_id', $this->manager()->id)->where('level', 1)->latest('id')->value('id')}/acknowledge")->assertOk();
        $this->morning(22);
        $again = Notification::query()->where('data->asked_again', true)->sole();
        self::assertSame([$this->manager()->id, true, null], [(int) $again->user_id, $again->data['asked_first'], $again->acknowledged_at]);
    }

    #[Test]
    public function a_renewed_permit_raises_nothing(): void
    {
        $id = $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'ends_on' => '2026-06-20']);
        $this->patchJson($this->url("compliance-records/{$id}"), ['fields' => ['ends_on' => '2027-06-20']])->assertOk();
        $this->morning();
        self::assertSame(0, Notification::query()->count());
    }

    /**
     * A business need not be on Odoo to have a permit that runs out. A link nobody confirmed still gives
     * nobody anything, so whoever reached the entity through that company alone is not told.
     */
    #[Test]
    public function the_dates_of_an_entity_without_a_confirmed_company_reach_whoever_was_let_into_it(): void
    {
        $this->record('permit', 'Fixture other', ['permit_type' => 'signage', 'ends_on' => '2026-06-20']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->update(['link_state' => LegalEntityCompany::PROPOSED]);
        $this->morning();

        self::assertSame([], $this->heard());
        $told = Notification::query()->sole();
        self::assertSame(
            [$this->manager()->id, (int) $this->entity()->id, null],
            [(int) $told->user_id, (int) $told->legal_entity_id, $told->company_id],
        );
    }
}
