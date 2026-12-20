<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\RuleResolver;
use App\Jobs\SendPushNotification;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Notification;
use App\Models\NotificationRule;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who hears about what, and who never does.
 *
 * A notification is a copy of a figure leaving the application — out of the session, past the
 * dashboard, onto a lock screen. Everything the dashboard refuses to show somebody, this
 * must refuse to tell them, and these tests are what holds that true as detectors are added.
 *
 * The candidates below are built by hand rather than detected, so each test states exactly
 * the one thing it is about. The detectors have their own tests.
 */
final class NotificationEngineTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private Company $first;

    private Company $second;

    private NotificationDispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->first = $first;
        $this->second = $second;

        $this->dispatcher = app(NotificationDispatcher::class);

        Queue::fake();
    }

    #[Test]
    public function a_person_without_the_permission_is_never_told(): void
    {
        $permitted = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $unpermitted = $this->userWith([Permissions::INVENTORY_VIEW], [$this->first->id]);

        $this->dispatcher->dispatch($this->orderCandidate(), $this->window());

        self::assertSame(1, Notification::query()->where('user_id', $permitted->id)->count());
        self::assertSame(
            0,
            Notification::query()->where('user_id', $unpermitted->id)->count(),
            'An alert carries a figure. Whoever may not see the figure may not see the alert.',
        );
    }

    #[Test]
    public function a_person_without_access_to_the_company_is_never_told(): void
    {
        $inFirst = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $inSecond = $this->userWith([Permissions::SALES_VIEW], [$this->second->id]);

        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->first->id), $this->window());

        self::assertSame(1, Notification::query()->where('user_id', $inFirst->id)->count());
        self::assertSame(0, Notification::query()->where('user_id', $inSecond->id)->count());
    }

    #[Test]
    public function the_owner_hears_about_every_company(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->first->id), $this->window());
        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->second->id, id: 2), $this->window());

        self::assertSame(2, Notification::query()->where('user_id', $owner->id)->count());
    }

    #[Test]
    public function the_same_event_seen_twice_produces_one_notification(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);

        $this->dispatcher->dispatch($this->orderCandidate(), $this->window());
        $this->dispatcher->dispatch($this->orderCandidate(), $this->window());

        self::assertSame(1, Notification::query()->where('user_id', $user->id)->count());
        self::assertSame(1, $this->dispatcher->outcomes()['duplicate']);
    }

    #[Test]
    public function an_amount_below_the_threshold_is_not_raised(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['threshold_amount' => '5000', 'threshold_currency' => 'KWD']);

        $this->dispatcher->dispatch($this->orderCandidate(amount: '1200.000'), $this->window());

        self::assertSame(0, Notification::query()->count());
        self::assertSame(1, $this->dispatcher->outcomes()['below_threshold']);
    }

    #[Test]
    public function an_amount_is_compared_in_the_rules_currency_at_the_events_own_date(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['threshold_amount' => '1000', 'threshold_currency' => 'KWD']);

        $orderDate = CarbonImmutable::parse('2026-06-15');

        // 8 SAR to the dinar on the day of the order. 8,800 SAR is 1,100 KWD, which clears a
        // 1,000 KWD threshold — and would not clear it if the comparison ignored the rate.
        $this->rate('SAR', 'KWD', '8', $orderDate);

        $this->dispatcher->dispatch(
            $this->orderCandidate(amount: '8800.00', currency: 'SAR', date: $orderDate),
            $this->window(),
        );

        self::assertSame(1, Notification::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function a_converted_amount_below_the_threshold_is_still_not_raised(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['threshold_amount' => '1000', 'threshold_currency' => 'KWD']);

        $orderDate = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8', $orderDate);

        // 4,000 SAR is 500 KWD.
        $this->dispatcher->dispatch(
            $this->orderCandidate(amount: '4000.00', currency: 'SAR', date: $orderDate),
            $this->window(),
        );

        self::assertSame(0, Notification::query()->count());
    }

    #[Test]
    public function a_missing_rate_raises_the_alert_and_says_the_filter_did_not_run(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['threshold_amount' => '1000', 'threshold_currency' => 'KWD']);

        // No rate for EUR on this date, so whether the order clears the threshold is unknown.
        $this->dispatcher->dispatch(
            $this->orderCandidate(amount: '5000.00', currency: 'EUR', date: CarbonImmutable::parse('2026-06-15')),
            $this->window(),
        );

        $notification = Notification::query()->where('user_id', $user->id)->first();

        self::assertNotNull(
            $notification,
            'Silence would read as "nothing happened". An unknown comparison is not a no.',
        );
        self::assertFalse($notification->data['threshold_applied']);
        self::assertStringContainsString('EUR', (string) $notification->data['threshold_note']);
    }

    #[Test]
    public function a_days_threshold_counts_in_the_direction_the_detector_names(): void
    {
        $user = $this->userWith([Permissions::FINANCE_VIEW_RECEIVABLES], [$this->first->id]);
        $this->rule($user, NotificationTypes::OVERDUE_INVOICE, ['threshold_days' => 30]);

        // 'at_least': 14 days overdue does not clear "tell me at 30 days".
        $this->dispatcher->dispatch($this->invoiceCandidate(days: 14), $this->window());
        self::assertSame(0, Notification::query()->count());

        $this->dispatcher->dispatch($this->invoiceCandidate(days: 45, id: 2), $this->window());
        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function an_expiry_threshold_counts_down_rather_than_up(): void
    {
        $user = $this->userWith([Permissions::INVENTORY_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::EXPIRING_STOCK, ['threshold_days' => 14]);

        // 'at_most': 40 days of shelf life left is not yet worth saying.
        $this->dispatcher->dispatch($this->expiryCandidate(days: 40), $this->window());
        self::assertSame(0, Notification::query()->count());

        $this->dispatcher->dispatch($this->expiryCandidate(days: 5, id: 2), $this->window());
        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function quiet_hours_hold_the_push_and_keep_the_record(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, [
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '07:00',
        ]);

        // 02:30 in Asia/Kuwait.
        $night = CarbonImmutable::parse('2026-06-15 23:30', 'UTC');

        $this->dispatcher->dispatch($this->orderCandidate(), $this->window($night));

        $notification = Notification::query()->where('user_id', $user->id)->first();

        self::assertNotNull($notification, 'The alert is still readable in the morning.');
        self::assertSame('quiet_hours', $notification->push_result);
        self::assertNull($notification->push_sent_at);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function outside_quiet_hours_a_push_is_queued(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, [
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '07:00',
        ]);

        // 13:00 in Asia/Kuwait.
        $this->dispatcher->dispatch(
            $this->orderCandidate(),
            $this->window(CarbonImmutable::parse('2026-06-15 10:00', 'UTC')),
        );

        Queue::assertPushed(SendPushNotification::class, 1);
    }

    #[Test]
    public function a_daily_cap_stops_one_detector_burying_the_rest(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['max_per_day' => 2]);

        foreach (range(1, 5) as $id) {
            $this->dispatcher->dispatch($this->orderCandidate(id: $id), $this->window());
        }

        self::assertSame(2, Notification::query()->where('user_id', $user->id)->count());
        self::assertSame(3, $this->dispatcher->outcomes()['capped']);
    }

    #[Test]
    public function a_configurable_alert_can_be_switched_off(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['enabled' => false]);

        $this->dispatcher->dispatch($this->orderCandidate(), $this->window());

        self::assertSame(0, Notification::query()->count());
        self::assertSame(1, $this->dispatcher->outcomes()['disabled']);
    }

    #[Test]
    public function an_alert_about_the_platform_itself_cannot_be_switched_off(): void
    {
        $user = $this->userWith([Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]);
        $this->rule($user, NotificationTypes::SYNC_FAILING, ['enabled' => false]);

        $this->dispatcher->dispatch(
            new Candidate(
                type: NotificationTypes::SYNC_FAILING,
                companyId: null,
                dedupeKey: 'sync_failing:1:2026-06-15',
                severity: 'danger',
                title: 'Data has stopped arriving from Odoo',
                titleAr: 'توقف وصول البيانات من أودو',
                ageExempt: true,
                announceOnFirstRun: true,
            ),
            $this->window(),
        );

        self::assertSame(
            1,
            Notification::query()->where('user_id', $user->id)->count(),
            'A dashboard that has stopped updating must not also be able to stop saying so.',
        );
    }

    #[Test]
    public function the_first_run_announces_positions_and_holds_back_the_backlog(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW, Permissions::INVENTORY_VIEW], [$this->first->id]);

        $firstRun = DetectionWindow::firstRun(CarbonImmutable::parse('2026-06-15 10:00', 'UTC'));

        $this->dispatcher->dispatch($this->orderCandidate(), $firstRun);
        $this->dispatcher->dispatch($this->expiryCandidate(days: 5), $firstRun);

        self::assertSame(
            [NotificationTypes::EXPIRING_STOCK],
            Notification::query()->pluck('type')->all(),
            'Install day announces what is true now, not every order the business ever took.',
        );
        self::assertSame(1, $this->dispatcher->outcomes()['backlog']);
    }

    #[Test]
    public function an_event_older_than_the_age_limit_is_not_announced(): void
    {
        $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);

        $now = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');

        $this->dispatcher->dispatch(
            $this->orderCandidate(date: $now->subDays(10)),
            $this->window($now),
        );

        self::assertSame(0, Notification::query()->count());
        self::assertSame(1, $this->dispatcher->outcomes()['too_old']);
    }

    #[Test]
    public function a_rule_for_one_company_does_not_govern_another(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id, $this->second->id]);

        // Silenced for the first company only.
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['enabled' => false], $this->first->id);

        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->first->id), $this->window());
        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->second->id, id: 2), $this->window());

        $types = Notification::query()->pluck('company_id')->all();

        self::assertSame([$this->second->id], $types);
    }

    #[Test]
    public function a_more_specific_rule_wins_over_a_general_one(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);

        // Everyone, every company: silenced. This person, this company: on.
        NotificationRule::query()->create([
            'user_id' => null,
            'company_id' => null,
            'type' => NotificationTypes::LARGE_ORDER,
            'enabled' => false,
        ]);
        $this->rule($user, NotificationTypes::LARGE_ORDER, ['enabled' => true], $this->first->id);

        app(RuleResolver::class)->preload();

        $this->dispatcher->dispatch($this->orderCandidate(companyId: $this->first->id), $this->window());

        self::assertSame(1, Notification::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function a_notification_only_goes_to_the_person_a_per_recipient_alert_names(): void
    {
        $one = $this->userWith([Permissions::TARGETS_VIEW], [$this->first->id]);
        $two = $this->userWith([Permissions::TARGETS_VIEW], [$this->first->id]);

        $this->dispatcher->dispatch(
            new Candidate(
                type: NotificationTypes::TARGET_REACHED,
                companyId: null,
                dedupeKey: 'target_reached:2026-06-01:month',
                severity: 'success',
                title: 'Target reached',
                titleAr: 'تحقق الهدف',
                onlyForUserId: (int) $one->id,
                ageExempt: true,
                announceOnFirstRun: true,
            ),
            $this->window(),
        );

        self::assertSame(1, Notification::query()->where('user_id', $one->id)->count());
        self::assertSame(
            0,
            Notification::query()->where('user_id', $two->id)->count(),
            'A target in one person\'s own currency is not a figure to hand to somebody else.',
        );
    }

    #[Test]
    public function a_deactivated_account_is_not_notified(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->first->id]);
        $user->forceFill(['is_active' => false])->save();

        $this->dispatcher->dispatch($this->orderCandidate(), $this->window());

        self::assertSame(0, Notification::query()->count());
    }

    // ── Builders ─────────────────────────────────────────────────────────────────

    private function window(?CarbonImmutable $now = null): DetectionWindow
    {
        $now ??= CarbonImmutable::parse('2026-06-15 10:00', 'UTC');

        return new DetectionWindow($now->subMinutes(10), $now, isFirstRun: false);
    }

    private function orderCandidate(
        ?int $companyId = null,
        string $amount = '12000.000',
        string $currency = 'KWD',
        ?CarbonImmutable $date = null,
        int $id = 1,
    ): Candidate {
        $date ??= CarbonImmutable::parse('2026-06-15 09:00', 'UTC');

        return new Candidate(
            type: NotificationTypes::LARGE_ORDER,
            companyId: $companyId ?? $this->first->id,
            dedupeKey: "sales_order:{$id}:confirmed",
            severity: 'success',
            title: "Order SO{$id} confirmed",
            titleAr: "تم تأكيد الطلب SO{$id}",
            body: 'A customer ordered something.',
            bodyAr: 'طلب عميل شيئاً ما.',
            amount: $amount,
            amountCurrency: $currency,
            amountDate: $date,
            occurredAt: $date,
        );
    }

    private function invoiceCandidate(int $days, int $id = 1): Candidate
    {
        return new Candidate(
            type: NotificationTypes::OVERDUE_INVOICE,
            companyId: $this->first->id,
            dedupeKey: "invoice:{$id}:overdue:{$days}",
            severity: 'warning',
            title: "Invoice is {$days} days overdue",
            titleAr: "الفاتورة متأخرة {$days} يوماً",
            days: $days,
            daysComparison: 'at_least',
            ageExempt: true,
            announceOnFirstRun: true,
        );
    }

    private function expiryCandidate(int $days, int $id = 1): Candidate
    {
        return new Candidate(
            type: NotificationTypes::EXPIRING_STOCK,
            companyId: $this->first->id,
            dedupeKey: "expiring_stock:{$id}:2026-06-15",
            severity: 'warning',
            title: "Stock expiring in {$days} days",
            titleAr: "مخزون ينتهي خلال {$days} يوماً",
            days: $days,
            daysComparison: 'at_most',
            ageExempt: true,
            announceOnFirstRun: true,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rule(User $user, string $type, array $attributes, ?int $companyId = null): void
    {
        NotificationRule::query()->create([
            'user_id' => $user->id,
            'company_id' => $companyId,
            'type' => $type,
            'enabled' => $attributes['enabled'] ?? true,
            ...$attributes,
        ]);

        // The resolver reads the rules once per pass; a test that writes one afterwards has
        // to say so, exactly as a new pass would.
        app(RuleResolver::class)->preload();
    }

    private function rate(string $currency, string $base, string $rate, CarbonImmutable $date): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'rate_date' => $date->toDateString(),
            'rate' => $rate,
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }
}
