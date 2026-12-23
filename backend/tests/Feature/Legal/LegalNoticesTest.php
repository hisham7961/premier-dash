<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\LeadTime;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\RenewLicences;
use App\Jobs\WatchLegalEntity;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\Notification;
use App\Models\NotificationRule;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Providers\Legal\DatedNotices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WatchesALegalSource;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What the compliance centre tells people, when, in whose words, and what happens when nobody answers.
 */
final class LegalNoticesTest extends TestCase
{
    use BuildsAnApprovedRule;
    use BuildsASale;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WatchesALegalSource;
    use WritesDatedLegalRecords;

    private Company $first;

    private Company $second;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->entity = $this->legalEntity($this->first, [
            'name' => 'Fixture Trading Co', 'name_ar' => 'شركة اختبارية للتجارة', 'jurisdiction_id' => $this->place->id,
            'country_code' => 'KW', 'functional_currency' => 'KWD',
        ]);
        $this->owner = $this->userWith([], [], isOwner: true);
        Queue::fake();
        Storage::fake('local');
    }

    /** What the scheduler runs, at the hour it runs it. */
    private function tell(string $day, string ...$types): void
    {
        $this->travelTo(CarbonImmutable::parse($day.' 07:05:00', 'Asia/Kuwait'));
        $this->artisan('notifications:evaluate '.implode(' ', array_map(
            static fn (string $type): string => '--type='.$type,
            $types === [] ? array_filter(NotificationTypes::keys(), static fn (string $t): bool => str_starts_with($t, 'legal_')) : $types,
        )))->assertSuccessful();
    }

    /** @return list<string> */
    private function toldTo(User $person): array
    {
        return Notification::query()->where('user_id', $person->id)->where('level', 1)->orderBy('id')->pluck('title')->all();
    }

    private function dated(): LegalRuleVersion
    {
        return $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_months' => 2], key: 'vat.due', packCode: 'KW.vat');
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions = [], ?Company $company = null): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, ...$permissions], [(int) ($company ?? $this->first)->id]);
    }

    private function look(string $cadence): void
    {
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);
        app()->call([new WatchLegalEntity((int) $this->entity->id, $cadence, CarbonImmutable::now()->toIso8601String()), 'handle']);
    }

    // ── a day on the calendar ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_day_is_told_of_as_it_comes_closer_and_not_every_morning(): void
    {
        $duty = $this->duty($this->entity, $this->place, $this->dated(), '2027-02-28');
        $said = [];

        for ($day = CarbonImmutable::parse('2026-12-20'); $day->lessThanOrEqualTo('2027-03-05'); $day = $day->addDay()) {
            $before = Notification::query()->count();
            $this->tell($day->toDateString(), NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_OBLIGATION_OVERDUE);

            if (Notification::query()->count() > $before) {
                $said[$day->toDateString()] = Notification::query()->orderByDesc('id')->value('title');
            }
        }

        self::assertSame([
            '2026-12-20' => 'A duty falls due in 70 days',
            '2026-12-30' => 'A duty falls due in 60 days',
            '2027-01-29' => 'A duty falls due in 30 days',
            '2027-02-14' => 'A duty falls due in 14 days',
            '2027-02-21' => 'A duty falls due in 7 days',
            '2027-02-25' => 'A duty falls due in 3 days',
            '2027-02-27' => 'A duty falls due tomorrow',
            '2027-02-28' => 'A duty falls due today',
            '2027-03-01' => 'A duty passed its due date with no filing on record',
        ], $said);

        $last = Notification::query()->orderByDesc('id')->firstOrFail();
        self::assertSame(NotificationTypes::LEGAL_OBLIGATION_OVERDUE, $last->type);
        self::assertSame('/legal/status/'.$duty->id.'?entity='.$duty->legal_entity_id, $last->deep_link);
        self::assertStringContainsString('Fixture Trading Co', (string) $last->body);
        self::assertStringContainsString('شركة اختبارية للتجارة', (string) $last->body_ar);
    }

    #[Test]
    public function a_licence_on_record_is_told_of_before_it_ends_and_its_name_is_not_in_the_notice(): void
    {
        $licence = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::LICENCE,
            'value' => ['label' => 'Example licence Zephyr', 'expires_on' => '2027-02-18'],
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-02-19', 'recorded_at' => now(),
        ]);

        foreach (['2026-12-20', '2026-12-21'] as $morning) {
            app()->call([new RenewLicences((int) $this->entity->id), 'handle']);
            $this->tell($morning);
        }

        $duty = LegalObligation::query()->withoutLegalEntityScope()->sole();
        self::assertSame([(int) $licence->id, '2027-02-18'], [(int) $duty->due_fact_id, $duty->due_on->toDateString()]);

        $told = Notification::query()->where('user_id', $this->owner->id)->where('level', 1)->sole();
        self::assertSame('A duty falls due in 60 days', $told->title);
        self::assertStringContainsString('Renew a licence or a certificate before it ends', $told->body);
        self::assertStringNotContainsString('Zephyr', (string) json_encode($told->getAttributes()));
    }

    #[Test]
    public function a_day_that_moved_is_told_of_again_and_a_matter_that_was_dealt_with_is_not(): void
    {
        $licence = $this->registration($this->entity, '2027-01-15');
        $this->tell('2026-12-20');
        self::assertSame(['A licence or registration runs out in 26 days'], $this->toldTo($this->owner));

        $licence->forceFill(['effective_to' => '2027-01-10'])->save();
        $this->tell('2026-12-21');
        self::assertCount(2, $this->toldTo($this->owner));
        self::assertSame('A licence or registration runs out in 20 days', $this->toldTo($this->owner)[1]);

        $licence->forceFill(['status' => 'deregistered'])->save();
        // Handed in on time, and then one that nobody ever dealt with.
        $rule = $this->dated();
        $this->duty($this->entity, $this->place, $rule, '2026-12-24', ['lifecycle_state' => LegalObligation::SUBMITTED]);
        $this->tell('2026-12-28');
        self::assertCount(2, $this->toldTo($this->owner));

        $this->duty($this->entity, $this->place, $rule, '2026-12-25');
        $this->tell('2026-12-29');
        self::assertSame('A duty passed its due date with no filing on record', $this->toldTo($this->owner)[2] ?? null);
    }

    /** One notice goes to everybody who may read the legal centre, and which tax it is takes more than that. */
    #[Test]
    public function a_notice_says_that_a_tax_registration_ends_and_not_for_which_tax(): void
    {
        $this->registration($this->entity, '2026-12-27', ['kind' => 'vat', 'number' => 'VAT-555000']);
        $this->tell('2026-12-20');

        $told = Notification::query()->where('user_id', $this->owner->id)->sole();
        self::assertStringContainsString('Tax registration', $told->body);
        self::assertStringContainsString('تسجيل ضريبي', $told->body_ar);
        self::assertStringNotContainsString('VAT', (string) json_encode($told->getAttributes()));
    }

    #[Test]
    public function a_title_that_can_name_somebody_is_in_no_notice(): void
    {
        $this->risk($this->entity, '2026-12-27', ['penalty_amount' => '5000.000000', 'penalty_currency' => 'KWD', 'penalty_basis' => 'expected']);
        $this->matter($this->entity, ['action_deadline' => '2026-12-27', 'hearing_on' => '2026-12-28']);
        $this->letter($this->entity, [
            'response_due_state' => 'stated', 'response_due_at' => '2026-12-27 09:00:00', 'response_due_zone' => 'Asia/Kuwait',
        ]);
        $this->paper($this->entity, '2026-12-27');

        $this->tell('2026-12-20');

        self::assertEqualsCanonicalizing([
            'A compliance deadline falls in 7 days',
            'The last day to act in a case falls in 7 days',
            'The last day to answer a letter falls in 7 days',
            'A hearing takes place in 8 days',
            'A document on file runs out in 7 days',
        ], $this->toldTo($this->owner));

        foreach (Notification::query()->get() as $notice) {
            $everything = (string) json_encode($notice->only(['title', 'title_ar', 'body', 'body_ar', 'data', 'deep_link']), JSON_UNESCAPED_UNICODE);

            foreach (['Saffron', 'الزعفران', '5000', '5,000', 'KWD'] as $secret) {
                self::assertStringNotContainsString($secret, $everything);
            }
        }

        // A paper of a kind that names nobody is called by its name, so the reader knows which one.
        self::assertStringContainsString('Fixture licence', (string) Notification::query()->where('data->kind', 'document')->value('body'));
    }

    /** Its holder may not be allowed to read who it is about, and a notice is read wherever it arrives. */
    #[Test]
    public function work_that_can_name_somebody_is_told_of_without_its_words(): void
    {
        $holder = $this->reader();

        foreach ([Task::GENERAL, ...Task::NAMES_PARTIES] as $kind) {
            Task::query()->withoutGlobalScopes()->create([
                'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id, 'kind' => $kind,
                'title' => 'Write to Saffron', 'state' => Task::OPEN, 'target_on' => '2026-12-27',
                'created_by' => $this->owner->id, 'assigned_to' => $holder->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now(),
            ]);
        }

        $this->tell('2026-12-20');

        // Told that each was given to them, and that its day is near. The words stand only in what can name nobody.
        $kinds = Task::query()->withoutGlobalScopes()->pluck('kind', 'id');
        $said = Notification::query()->where('user_id', $holder->id)->orderBy('id')->get();
        $about = static fn (Notification $notice): string => $kinds[$notice->data['record_id']];
        self::assertSame([Task::GENERAL], $said->filter(static fn (Notification $notice): bool => str_contains((string) json_encode($notice->toArray()), 'Saffron'))->map($about)->unique()->values()->all());
        self::assertEqualsCanonicalizing([Task::GENERAL, ...Task::NAMES_PARTIES], $said->where('type', NotificationTypes::LEGAL_DEADLINE_APPROACHING)->map($about)->all());
    }

    #[Test]
    public function every_day_that_is_told_of_has_its_words_in_both_languages(): void
    {
        foreach (DatedNotices::TOLD as $day => [, $passed]) {
            [$kind, $moment] = explode(':', $day);

            foreach (['en', 'ar'] as $locale) {
                foreach ($passed === null ? ['ahead'] : ['ahead', 'passed'] as $when) {
                    $key = "monitoring.notice.{$kind}.{$moment}.{$when}";
                    $words = __($key, ['when' => '…'], $locale);
                    self::assertNotSame($key, $words, "{$key} in {$locale}");
                    self::assertSame($locale === 'ar' ? 1 : 0, preg_match('/\p{Arabic}/u', (string) $words), $key);
                }
            }
        }

        self::assertSame(
            ['اليوم', 'غدًا', 'بعد يومين', 'بعد 3 أيام', 'بعد 10 أيام', 'بعد 11 يومًا', 'بعد 90 يومًا'],
            array_map(static fn (int $days): string => LeadTime::inWords($days, 'ar'), [0, 1, 2, 3, 10, 11, 90]),
        );
        self::assertSame(['today', 'tomorrow', 'in 2 days'], array_map(static fn (int $days): string => LeadTime::inWords($days, 'en'), [0, 1, 2]));
    }

    #[Test]
    public function a_day_nobody_is_certain_of_is_not_passed_on_as_certain(): void
    {
        $this->duty($this->entity, $this->place, $this->dated(), '2026-12-27', ['applicability' => 'unknown']);
        $this->tell('2026-12-20');

        $notice = Notification::query()->where('user_id', $this->owner->id)->sole();
        self::assertStringContainsString('Nobody knows yet whether this duty applies.', (string) $notice->body);
        self::assertStringContainsString((string) __('monitoring.date_because.nobody_knows_if_it_applies', [], 'ar'), (string) $notice->body_ar);
    }

    #[Test]
    public function work_is_told_to_whoever_holds_it_and_once_late_and_unanswered_to_those_who_give_it_out(): void
    {
        $holder = $this->reader();
        $manager = $this->reader([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        Task::query()->withoutGlobalScopes()->create([
            'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id, 'kind' => Task::GENERAL,
            'title' => 'Collect the signed minutes', 'state' => Task::OPEN, 'target_on' => '2026-12-27',
            'created_by' => $this->owner->id, 'assigned_to' => $holder->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now(),
        ]);

        $this->tell('2026-12-20');
        self::assertEqualsCanonicalizing(['A task to take on', 'A task reaches its target date in 7 days'], $this->toldTo($holder));
        self::assertSame([], $this->toldTo($manager));

        $this->tell('2026-12-28');
        self::assertSame('A task has passed its target date', $this->toldTo($holder)[2]);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 08:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:escalate')->assertSuccessful();

        $second = Notification::query()->where('level', 2)->get();
        self::assertEqualsCanonicalizing([$manager->id, $this->owner->id], $second->pluck('user_id')->all());
        self::assertStringContainsString('A task has passed its target date', (string) $second[0]->title);
    }

    #[Test]
    public function somebody_who_asked_to_hear_ten_days_ahead_hears_ten_days_ahead(): void
    {
        $reader = $this->reader();
        NotificationRule::query()->create([
            'user_id' => $reader->id, 'type' => NotificationTypes::LEGAL_RENEWAL_DUE, 'enabled' => true, 'threshold_days' => 10,
        ]);
        $this->registration($this->entity, '2027-01-03');

        foreach (['2026-12-20', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-27'] as $day) {
            $this->tell($day, NotificationTypes::LEGAL_RENEWAL_DUE);
        }

        self::assertSame([
            'A licence or registration runs out in 10 days', 'A licence or registration runs out in 7 days',
        ], $this->toldTo($reader));
        self::assertSame([
            'A licence or registration runs out in 14 days', 'A licence or registration runs out in 7 days',
        ], $this->toldTo($this->owner));
    }

    // ── when nobody answers ───────────────────────────────────────────────────────────────────

    #[Test]
    public function silence_is_raised_only_once_the_day_is_near_and_only_for_the_latest_reminder(): void
    {
        $this->registration($this->entity, '2027-02-10');
        $raised = [];

        for ($day = CarbonImmutable::parse('2026-12-20'); $day->lessThanOrEqualTo('2027-02-14'); $day = $day->addDay()) {
            $this->tell($day->toDateString(), NotificationTypes::LEGAL_RENEWAL_DUE);
            $before = Notification::query()->where('level', 2)->count();
            $this->artisan('notifications:escalate')->assertSuccessful();

            if (Notification::query()->where('level', 2)->count() > $before) {
                $raised[] = $day->toDateString();
            }
        }

        // Two days after the 14 day reminder, after the 7 day one, and after it ran out.
        self::assertSame(['2027-01-29', '2027-02-05', '2027-02-13'], $raised);
    }

    #[Test]
    public function whoever_takes_a_matter_on_has_answered_the_reminders_to_come_and_not_the_day_passing_unmet(): void
    {
        $manager = $this->reader([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->registration($this->entity, '2027-01-03');

        $this->tell('2026-12-20');
        $mine = Notification::query()->where('user_id', $manager->id)->sole();
        $this->actingAs($manager)->postJson("/api/v1/notifications/{$mine->id}/acknowledge")->assertOk();

        // The next reminder still comes, and says who has it.
        $this->tell('2026-12-27');
        $next = collect($this->actingAs($this->owner)->getJson('/api/v1/notifications')->assertOk()->json('data'));
        self::assertSame([$manager->name, $manager->name], $next->pluck('acknowledged_by')->all());
        self::assertSame([false, false], $next->pluck('needs_answer')->all());

        $this->travelTo(CarbonImmutable::parse('2026-12-30 08:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(0, Notification::query()->where('level', 2)->count());

        // It ran out all the same, and that is a new question.
        $this->tell('2027-01-04');
        $this->travelTo(CarbonImmutable::parse('2027-01-06 08:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(2, Notification::query()->where('level', 2)->count());
    }

    /** Taking it on is a promise and not the end of it: the question comes back until the duty is closed. */
    #[Test]
    public function what_is_still_open_is_asked_about_again_first_of_whoever_has_it_until_it_is_closed(): void
    {
        $holder = $this->reader();
        $duty = $this->duty($this->entity, $this->place, $this->dated(), '2026-12-19', ['owner_id' => $holder->id]);
        $overdue = NotificationTypes::LEGAL_OBLIGATION_OVERDUE;
        $asked = static fn (User $person): array => Notification::query()->where('user_id', $person->id)->where('level', 1)
            ->orderBy('id')->get()->map(static fn (Notification $n): int => -$n->data['days_remaining'])->all();

        $this->tell('2026-12-20', $overdue);
        $mine = Notification::query()->where('user_id', $holder->id)->sole();
        $this->actingAs($holder)->postJson("/api/v1/notifications/{$mine->id}/acknowledge")->assertOk();

        for ($day = CarbonImmutable::parse('2026-12-21'); $day->lessThanOrEqualTo('2027-02-20'); $day = $day->addDay()) {
            $this->tell($day->toDateString(), $overdue);
        }

        // The morning after, once a week for a month, then every thirty days. Everybody only the first time.
        self::assertSame([1, 8, 15, 22, 29, 59], $asked($holder));
        self::assertSame([1], $asked($this->owner));
        $last = Notification::query()->where('user_id', $holder->id)->orderByDesc('id')->firstOrFail();
        self::assertSame([true, null], [$last->data['asked_first'], $last->acknowledged_at]);
        self::assertStringEndsWith('It is still open.', (string) $last->body);

        // Not answered this time, so it goes to those who can act on it.
        $this->travel(49)->hours();
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertContains($this->owner->id, Notification::query()->where('level', 2)->pluck('user_id')->all());

        // Whoever turned it off is not told, and then it is everybody's question again.
        NotificationRule::query()->create(['user_id' => $holder->id, 'type' => $overdue, 'enabled' => false]);
        $this->tell('2027-03-19', $overdue);
        self::assertSame([1, 90], $asked($this->owner));

        $duty->forceFill(['lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'Fixture.'])->save();
        $before = Notification::query()->count();
        $this->tell('2027-04-18', $overdue);
        self::assertSame($before, Notification::query()->count());
    }

    // ── what a look found ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function what_a_look_found_is_told_once_to_each_reader_in_the_part_they_may_read(): void
    {
        $this->linkCompany($this->entity, $this->second);

        foreach (['sales_orders', 'purchase_orders'] as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->first->odoo_connection_id, 'model' => 'fixture', 'step_key' => $step,
                'backfill_complete' => true, 'interval_seconds' => 900, 'last_success_at' => now(),
            ]);
        }

        $order = [
            'odoo_connection_id' => $this->first->odoo_connection_id, 'company_id' => $this->first->id, 'invoice_status' => 'to invoice',
            'date_order' => '2026-12-01 09:00:00', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
        ];
        SalesOrder::query()->withoutGlobalScopes()->create($order + ['odoo_id' => 501, 'name' => 'SO-501', 'state' => 'sale']);
        SalesOrder::query()->withoutGlobalScopes()->create($order + ['odoo_id' => 502, 'name' => 'SO-502', 'state' => 'sale']);
        PurchaseOrder::query()->withoutGlobalScopes()->create($order + ['odoo_id' => 503, 'name' => 'PO-503', 'state' => 'purchase', 'receipt_status' => 'full']);

        $sales = $this->reader([Permissions::SALES_VIEW]);
        $neither = $this->reader();
        // The same entity, reached through its other company.
        $elsewhere = $this->reader([Permissions::SALES_VIEW, Permissions::PURCHASES_VIEW], $this->second);

        $this->look(Recurrence::WEEKLY);
        $this->tell('2026-12-20', NotificationTypes::LEGAL_MONITORING);

        $of = static fn (User $person): array => Notification::query()->where('user_id', $person->id)->where('data->subject', 'missing_invoices')->pluck('body')->all();
        self::assertCount(1, $of($this->owner));
        self::assertStringContainsString('Confirmed orders with no invoice: 2', $of($this->owner)[0]);
        self::assertStringContainsString('Goods received with no bill', $of($this->owner)[0]);
        self::assertStringContainsString('First Company', $of($this->owner)[0]);
        self::assertCount(1, $of($sales));
        self::assertStringNotContainsString('Goods received', $of($sales)[0]);
        self::assertSame([], $of($neither));
        self::assertSame([], $of($elsewhere));

        // What it cost is asked again when it is opened.
        $this->actingAs($sales)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 1);
        $sales->permissionOverrides()->syncWithoutDetaching([
            Permission::query()->where('key', Permissions::SALES_VIEW)->value('id') => ['granted' => false],
        ]);
        $this->actingAs(User::query()->findOrFail($sales->id))->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('meta.total', 0)->assertJsonPath('meta.unread', 0);

        // Still uninvoiced a week later, which is found again and told to nobody.
        $this->travelTo('2026-12-27 06:00:00');
        $this->look(Recurrence::WEEKLY);
        $this->tell('2026-12-27', NotificationTypes::LEGAL_MONITORING);
        self::assertCount(1, $of($this->owner));
    }

    #[Test]
    public function what_was_found_who_was_told_and_what_arrived_are_counted_apart(): void
    {
        $this->risk($this->entity, null);
        $this->reader();
        $this->look(Recurrence::QUARTERLY);

        // At eleven at night the inbox takes it, and a telephone is left alone.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 23:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:evaluate --type=legal_monitoring')->assertSuccessful();

        $run = collect($this->actingAs($this->owner)->getJson('/api/v1/legal/monitoring/runs?subject=risk&entity='.$this->entity->id)->assertOk()->json('data'))->sole();
        self::assertSame(1, $run['found']);
        self::assertSame(['notices' => 2, 'people' => 2, 'attempts' => 4, 'receipts' => 2, 'by_channel' => [
            'in_app' => ['accepted' => 2], 'push' => ['quiet_hours' => 2],
        ]], $run['told']);

        $subjects = collect($this->actingAs($this->owner)->getJson('/api/v1/legal/monitoring/subjects?entity='.$this->entity->id)->assertOk()->json('data'));
        self::assertSame($run['told'], $subjects->firstWhere('subject.code', 'risk')['last']['told']);
        // A look nobody was told of says none, and not nothing.
        self::assertSame(0, $subjects->firstWhere('subject.code', 'international_transactions')['last']['told']['notices']);
        // Tax that could not be worked out reached only the one who may read tax.
        self::assertSame(1, $subjects->firstWhere('subject.code', 'tax')['last']['told']['people']);
    }

    #[Test]
    public function losing_the_company_a_finding_came_from_takes_the_notice_away_and_leaves_the_entitys_own(): void
    {
        $reader = $this->reader([Permissions::SALES_VIEW]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->entity->id]);
        $row = ['user_id' => $reader->id, 'legal_entity_id' => $this->entity->id, 'company_id' => $this->first->id, 'type' => NotificationTypes::LEGAL_MONITORING, 'title' => 'x'];
        Notification::query()->create($row + ['dedupe_key' => 'of-the-company', 'company_decides' => true, 'also_requires' => [Permissions::SALES_VIEW]]);
        Notification::query()->create($row + ['dedupe_key' => 'of-the-entity']);
        $this->actingAs($reader)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 2);

        $reader->companyAccess()->delete();

        $this->actingAs(User::query()->findOrFail($reader->id))->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function what_all_the_companies_come_to_together_is_told_to_whoever_holds_them_all_and_for_as_long(): void
    {
        $this->linkCompany($this->entity, $this->second);
        $this->approvedRule(
            $this->place, RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => '100000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER],
            key: 'vat.registration', packCode: 'KW.vat',
        );

        foreach (['invoices', 'invoice_items', 'invoice_taxes'] as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->first->odoo_connection_id, 'model' => 'fixture', 'step_key' => $step,
                'backfill_complete' => true, 'interval_seconds' => 900, 'last_success_at' => now(),
            ]);
        }

        $this->second->forceFill(['currency_code' => 'KWD'])->save();
        $this->aSale((int) $this->first->odoo_connection_id, (int) $this->first->id, 'out_invoice', '85000.000', '0', date: '2026-12-10');
        $this->aSale((int) $this->second->odoo_connection_id, (int) $this->second->id, 'out_invoice', '15000.000', '0', date: '2026-12-10');

        $one = $this->reader([Permissions::FINANCE_VIEW]);
        $both = $this->reader([Permissions::FINANCE_VIEW]);
        $both->companies()->attach($this->second->id);

        $this->look(Recurrence::DAILY);
        $this->tell('2026-12-20', NotificationTypes::LEGAL_MONITORING);

        $of = static fn (User $person): int => Notification::query()->where('user_id', $person->id)->where('data->subject', 'tax_thresholds')->count();
        self::assertSame([0, 1, 1], [$of($one), $of($both), $of($this->owner)]);
        $this->actingAs($both)->getJson('/api/v1/notifications?type=legal_monitoring')->assertOk()->assertJsonPath('meta.total', 1);

        // What was told yesterday is not read by somebody who has lost one of the companies since.
        $both->companyAccess()->where('company_id', $this->second->id)->delete();
        $this->actingAs(User::query()->findOrFail($both->id))->getJson('/api/v1/notifications?type=legal_monitoring')->assertOk()->assertJsonPath('meta.total', 0);

        // A company the owner took out of view is still the owner's.
        $this->second->forceFill(['is_selected' => false, 'is_active' => false])->save();
        $this->actingAs($this->owner)->getJson('/api/v1/notifications?type=legal_monitoring')->assertOk()->assertJsonPath('meta.total', 1);
    }

    /** The text a watched source gave changed, and the daily look told people of it. */
    private function toldOfAChange(): LegalSourceChange
    {
        $this->allowTheNetwork();
        $source = $this->watchedSource(['country_code' => 'KW', 'jurisdiction_id' => $this->place->id]);
        $this->lookAt($source, self::page('Article 1', 'The rate is 5 per cent.'));
        $this->lookAt($source, self::page('Article 1', 'The rate is 9 per cent.'));
        $this->look(Recurrence::DAILY);
        $this->tell('2026-12-20', NotificationTypes::LEGAL_REGULATION_CHANGED);

        return LegalSourceChange::query()->sole();
    }

    #[Test]
    public function a_change_in_the_law_nobody_took_on_is_raised_to_whoever_decides_it(): void
    {
        $decider = $this->reader([Permissions::LEGAL_APPROVE_RULES]);
        $reader = $this->reader();
        $change = $this->toldOfAChange();

        $notice = Notification::query()->where('user_id', $reader->id)->sole();
        self::assertSame('/legal/sources/changes/'.$change->id, $notice->deep_link);
        self::assertStringNotContainsString('9', $notice->title.$notice->body);

        $this->travelTo(CarbonImmutable::parse('2026-12-22 08:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:escalate')->assertSuccessful();
        // Not to the one who reads sources for a living and holds no part of this entity.
        self::assertTrue($this->watcher()->hasPermission(Permissions::LEGAL_APPROVE_RULES));
        self::assertEqualsCanonicalizing(
            [$decider->id, $this->owner->id],
            Notification::query()->where('level', 2)->pluck('user_id')->all(),
        );
    }

    #[Test]
    public function a_change_that_was_decided_meanwhile_is_raised_to_nobody_though_no_button_was_pressed(): void
    {
        $change = $this->toldOfAChange();
        self::assertGreaterThan(0, Notification::query()->count());

        $this->actingAs($this->owner)->patchJson("/api/v1/legal/changes/{$change->id}", ['change_kind' => 'reissue'])->assertOk();
        $plain = $this->owner->createToken('Test device', ['*'])->plainTextToken;
        PersonalAccessToken::findToken($plain)?->forceFill(['reauth_confirmed_at' => now()])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->postJson("/api/v1/legal/changes/{$change->id}/refuse", ['note' => 'Only the page moved.'])
            ->assertOk()->assertJsonPath('data.state.code', 'refused');

        $this->travelTo(CarbonImmutable::parse('2026-12-22 08:00:00', 'Asia/Kuwait'));
        $this->artisan('notifications:escalate')->assertSuccessful();
        self::assertSame(0, Notification::query()->where('level', 2)->count());
    }

    // ── what waits ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_decision_is_told_to_whoever_can_give_it_and_not_to_the_one_who_asked_where_two_are_needed(): void
    {
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::STATUS_OVERRIDE], 'legal');
        $asked = $this->reader([Permissions::LEGAL_APPROVE_ACTIONS]);
        $other = $this->reader([Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->reader();
        $elsewhere = $this->reader([Permissions::LEGAL_APPROVE_ACTIONS], $this->second);

        app(CompanyContext::class)->resolve($asked);
        app(LegalEntityContext::class)->resolve($asked);
        [, $problems] = app(ApprovalGate::class)->request(
            ApprovalOperation::STATUS_OVERRIDE, $asked, ['fixture' => 1], legalEntityId: (int) $this->entity->id,
        );
        self::assertSame([], $problems);

        $this->tell('2026-12-21', NotificationTypes::LEGAL_APPROVAL_PENDING);
        $this->tell('2026-12-22', NotificationTypes::LEGAL_APPROVAL_PENDING);

        self::assertEqualsCanonicalizing([$other->id, $this->owner->id], Notification::query()->pluck('user_id')->all());
        self::assertNotContains($elsewhere->id, Notification::query()->pluck('user_id')->all());
        self::assertStringContainsString('Fixture Trading Co', (string) Notification::query()->value('body'));
    }

    /** A professional who stands behind a text says so themselves. Whoever approves rules cannot do it for them. */
    #[Test]
    public function what_only_the_person_it_names_can_answer_is_told_to_nobody_else(): void
    {
        $asks = $this->reader([Permissions::LEGAL_MANAGE_ADVISORS]);
        $this->reader([Permissions::LEGAL_APPROVE_RULES]);
        $named = $this->reader([Permissions::LEGAL_APPROVE_RULES]);

        app(CompanyContext::class)->resolve($asks);
        app(LegalEntityContext::class)->resolve($asks);
        [, $problems] = app(ApprovalGate::class)->request(
            ApprovalOperation::ADVISER_RULE_SIGN_OFF, $asks, ['adviser_id' => (int) $named->id], legalEntityId: (int) $this->entity->id,
        );
        self::assertSame([], $problems);

        $this->tell('2026-12-21', NotificationTypes::LEGAL_APPROVAL_PENDING);

        self::assertSame([$named->id], Notification::query()->pluck('user_id')->all());
    }

    #[Test]
    public function a_source_nobody_can_read_is_told_once_to_those_who_look_after_sources_and_again_when_it_is_lost_again(): void
    {
        $this->allowTheNetwork();
        $keeper = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $reader = $this->reader();
        $source = $this->watchedSource();
        $this->lookAt($source, self::page('Article 1', 'The rate is 5 per cent.'));
        $this->tell('2026-12-20', NotificationTypes::LEGAL_SOURCE_UNREACHABLE);
        self::assertSame([], $this->toldTo($keeper));

        $lose = function (string $day) use ($source): void {
            for ($i = 0; $i < 6; $i++) {
                $this->travelTo($day.' 0'.$i.':00:00');
                $this->lookAt($source->refresh(), 'gone', 500);
            }
        };

        $lose('2026-12-21');
        $this->tell('2026-12-21', NotificationTypes::LEGAL_SOURCE_UNREACHABLE);
        $this->tell('2026-12-22', NotificationTypes::LEGAL_SOURCE_UNREACHABLE);
        self::assertSame(['An official source cannot be read'], $this->toldTo($keeper));
        self::assertSame([], $this->toldTo($reader));

        $this->travelTo('2026-12-23 05:00:00');
        $this->lookAt($source->refresh(), self::page('Article 1', 'The rate is 5 per cent.'));
        $lose('2026-12-24');
        $this->tell('2026-12-24', NotificationTypes::LEGAL_SOURCE_UNREACHABLE);
        self::assertCount(2, $this->toldTo($keeper));
    }
}
