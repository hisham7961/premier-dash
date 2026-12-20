<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The reminder that has to arrive before a deadline.
 *
 * Odoo caps an API key's life at three months, so an unattended platform stops
 * synchronising every quarter unless somebody replaces the key in time. The command wrote
 * Notification rows straight to the table, which put the warning in the in-app list and
 * nowhere else: no push was ever queued, so the one alert whose entire purpose is to beat a
 * date only showed up if the owner happened to open the app. It goes through the dispatcher
 * now, like everything else.
 */
final class OdooKeyReminderTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-morning in Kuwait, and pinned. A push is suppressed during a reader's quiet
        // hours, so without a fixed clock this suite passed by day and failed every evening
        // — a test that reports the hour it was run at rather than whether the code works.
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 10, 0, 0, 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection] = $this->seedCompanies();
        $this->connection = $connection;

        Queue::fake();
    }

    #[Test]
    public function a_key_about_to_expire_queues_a_push_as_well_as_a_notification(): void
    {
        $admin = $this->admin();
        $this->registerDevice($admin);
        $this->keyExpiringIn(7);

        $this->artisan('odoo:key-reminders')->assertSuccessful();

        $notification = Notification::query()->sole();

        self::assertSame($admin->id, $notification->user_id);
        self::assertSame('odoo_key_expiring', $notification->type);
        self::assertStringContainsString('7 day', (string) $notification->title);

        Queue::assertPushed(SendPushNotification::class);
    }

    #[Test]
    public function an_expired_key_is_a_danger_alert(): void
    {
        $this->registerDevice($this->admin());
        $this->keyExpiringIn(-2);

        $this->artisan('odoo:key-reminders')->assertSuccessful();

        $notification = Notification::query()->sole();

        self::assertSame('odoo_key_expired', $notification->type);
        self::assertSame('danger', $notification->severity);
    }

    #[Test]
    public function the_reminder_says_whose_key_it_is_and_opens_that_account(): void
    {
        // With one connected account "Odoo API key expires in 9 day(s)" was enough, and the
        // deep link had only one place it could go. The owner connects several accounts now,
        // so a reminder that names neither is a reminder nobody can act on: it does not say
        // which key to replace, and it opens whichever account sorts first.
        //
        // The account's name is the owner's own label for it, not a hostname and not a
        // credential, so it is safe in a push title; the body still identifies the key by its
        // last four characters only.
        $this->admin();
        $this->connection->forceFill(['name' => 'Second'])->save();
        $this->keyExpiringIn(9);

        $this->artisan('odoo:key-reminders')->assertSuccessful();

        $notification = Notification::query()->sole();

        self::assertStringContainsString('Second', (string) $notification->title);
        self::assertStringContainsString('Second', (string) $notification->title_ar);
        self::assertSame("/admin/odoo?connection={$this->connection->id}", $notification->deep_link);
        self::assertStringNotContainsString('Second', (string) $notification->body);
    }

    #[Test]
    public function the_reminder_reaches_whoever_administers_the_connection(): void
    {
        // Not "whoever is flagged an owner": the person who installs a replacement key is
        // the person who holds admin.manage_odoo.
        $admin = $this->admin();
        $salesperson = $this->userWith([Permissions::SALES_VIEW]);

        $this->keyExpiringIn(1);
        $this->artisan('odoo:key-reminders')->assertSuccessful();

        self::assertSame([$admin->id], Notification::query()->pluck('user_id')->all());
        self::assertSame(0, Notification::query()->where('user_id', $salesperson->id)->count());
    }

    #[Test]
    public function running_twice_in_a_day_does_not_nag(): void
    {
        $this->admin();
        $this->keyExpiringIn(7);

        $this->artisan('odoo:key-reminders')->assertSuccessful();
        $this->artisan('odoo:key-reminders')->assertSuccessful();

        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function a_replacement_key_starts_a_fresh_series(): void
    {
        $this->admin();

        $this->keyExpiringIn(7);
        $this->artisan('odoo:key-reminders')->assertSuccessful();

        // The owner installed a new key, which expires on a different date.
        $this->keyExpiringIn(1);
        $this->artisan('odoo:key-reminders')->assertSuccessful();

        self::assertSame(2, Notification::query()->count());
    }

    #[Test]
    public function a_dry_run_writes_nothing_and_sends_nothing(): void
    {
        $this->admin();
        $this->keyExpiringIn(7);

        $this->artisan('odoo:key-reminders --dry-run')->assertSuccessful();

        self::assertSame(0, Notification::query()->count());
        Queue::assertNothingPushed();
    }

    private function admin(): User
    {
        return $this->userWith([Permissions::ADMIN_MANAGE_ODOO]);
    }

    private function registerDevice(User $user): void
    {
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'device-'.$user->id),
            'token' => 'device-'.$user->id,
            'platform' => 'ios',
            'device_name' => 'Admin iPhone',
        ]);
    }

    private function keyExpiringIn(int $days): void
    {
        $this->connection->forceFill([
            'api_key_encrypted' => encrypt('not-a-real-key'),
            'api_key_last_four' => 'abcd',
            'api_key_expires_at' => CarbonImmutable::now()->addDays($days),
            'api_key_reminder_sent_at' => null,
        ])->save();
    }
}
