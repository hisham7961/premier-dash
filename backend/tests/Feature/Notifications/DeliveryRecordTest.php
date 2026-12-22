<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\Channels\DeliveryAttempt;
use App\Domain\Notifications\Channels\DeliveryLog;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushResult;
use App\Domain\Notifications\Push\PushTransport;
use App\Jobs\SendNoticeByChannel;
use App\Jobs\SendPushNotification;
use App\Models\Company;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What became of a notice on each channel, kept apart from the fact that it was raised.
 */
final class DeliveryRecordTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->reader = $this->userWith([Permissions::SALES_VIEW], [$this->company->id]);
    }

    /**
     * Three things that used to be one word on the notice, overwritten by whichever came last.
     */
    #[Test]
    public function quiet_hours_a_dead_address_and_a_success_are_three_outcomes_of_one_alert(): void
    {
        $this->device('uninstalled');
        $this->device('in-the-pocket');
        $this->transportAnswering([
            'uninstalled' => PushResult::deadToken('UNREGISTERED'),
            'in-the-pocket' => PushResult::sent('projects/invented/messages/0:17'),
        ]);

        // At ten in the evening, inside the default quiet hours; then again by day.
        $this->travelTo(CarbonImmutable::parse('2027-03-01 22:30:00', 'Asia/Kuwait'));
        $this->raise('evening');
        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00:00', 'Asia/Kuwait'));
        $this->raise('morning');

        self::assertSame(
            [DeliveryAttempt::QUIET_HOURS],
            $this->outcomes('evening', Channels::PUSH),
        );
        self::assertEqualsCanonicalizing(
            [DeliveryAttempt::DEAD_ADDRESS, DeliveryAttempt::ACCEPTED],
            $this->outcomes('morning', Channels::PUSH),
        );

        $accepted = NotificationDelivery::query()->where('channel', Channels::PUSH)
            ->where('outcome', DeliveryAttempt::ACCEPTED)->sole();
        self::assertSame('projects/invented/messages/0:17', $accepted->receipt);
        self::assertSame('test', $accepted->driver);
    }

    #[Test]
    public function an_attempt_and_a_receipt_are_counted_apart(): void
    {
        $this->device('one');
        $this->transportAnswering(['one' => PushResult::failed('HTTP 503')]);

        $from = CarbonImmutable::now()->subMinute();
        $this->raise('a');
        $counts = app(DeliveryLog::class)->since($from, [NotificationTypes::LARGE_ORDER]);

        // The inbox took it and gave a receipt. The phone did not, and is still an attempt.
        self::assertSame(2, $counts['attempts']);
        self::assertSame(1, $counts['receipts']);
        self::assertSame(['accepted' => 1], $counts['by_channel'][Channels::IN_APP]);
        self::assertSame(['failed' => 1], $counts['by_channel'][Channels::PUSH]);

        self::assertSame(0, app(DeliveryLog::class)->since($from, [NotificationTypes::LOW_STOCK])['attempts']);
    }

    #[Test]
    public function with_no_push_service_the_record_says_so_and_claims_no_receipt(): void
    {
        $this->device('one');
        $this->raise('a');

        self::assertSame([DeliveryAttempt::NOT_CONFIGURED], $this->outcomes('a', Channels::PUSH));
        self::assertSame(0, NotificationDelivery::query()->where('channel', Channels::PUSH)->whereNotNull('receipt')->count());
    }

    #[Test]
    public function an_email_carries_the_sentence_of_its_type_and_nothing_from_the_notice(): void
    {
        config([
            'premier.notifications.email_enabled' => true,
            'mail.default' => 'array',
            // A real mailer's transport under the array driver's name would be a lie, so the test
            // names a mailer of its own that sends into memory.
            'mail.mailers.array' => ['transport' => 'array'],
            'mail.from.address' => 'alerts@example.com',
        ]);

        $this->reader->forceFill(['email' => 'reader@example.com', 'locale' => 'en'])->save();
        $this->ruleFor([Channels::IN_APP, Channels::EMAIL]);

        // `array` delivers nothing, so it is not a mail service and nothing may claim it was sent.
        $this->raise('a');
        self::assertSame([DeliveryAttempt::NOT_CONFIGURED], $this->outcomes('a', Channels::EMAIL));

        config(['mail.mailers.array.transport' => 'smtp']);
        Mail::shouldReceive('raw')->once()->withArgs(function (string $body): bool {
            self::assertSame('A large order was confirmed.', $body);

            return true;
        })->andReturn(null);

        $this->raise('b');
        self::assertSame([DeliveryAttempt::ACCEPTED], $this->outcomes('b', Channels::EMAIL));
    }

    #[Test]
    public function access_withdrawn_before_the_message_leaves_is_an_outcome_and_not_a_send(): void
    {
        $this->device('one');
        $transport = $this->transportAnswering(['one' => PushResult::sent('m')]);

        $notice = Notification::query()->create([
            'user_id' => $this->reader->id,
            'company_id' => $this->company->id,
            'type' => NotificationTypes::LARGE_ORDER,
            'title' => 'Order',
            'dedupe_key' => 'late',
        ]);

        $this->reader->companies()->sync([]);

        (new SendPushNotification((int) $notice->id))->handle($transport);
        app()->call([new SendNoticeByChannel((int) $notice->id, Channels::EMAIL), 'handle']);

        self::assertSame(
            [DeliveryAttempt::NOT_PERMITTED, DeliveryAttempt::NOT_PERMITTED],
            NotificationDelivery::query()->where('notification_id', $notice->id)->pluck('outcome')->all(),
        );
    }

    private function raise(string $key): void
    {
        app(NotificationDispatcher::class)->dispatch(new Candidate(
            type: NotificationTypes::LARGE_ORDER,
            companyId: $this->company->id,
            dedupeKey: $key,
            severity: 'info',
            title: 'Order S-1 from an invented customer',
            titleAr: 'طلب',
            ageExempt: true,
        ), new DetectionWindow(CarbonImmutable::now()->subDay(), CarbonImmutable::now()));
    }

    /** @return list<string> */
    private function outcomes(string $key, string $channel): array
    {
        return NotificationDelivery::query()
            ->whereHas('notification', static fn ($notice) => $notice->where('dedupe_key', $key))
            ->where('channel', $channel)
            ->orderBy('id')
            ->pluck('outcome')
            ->all();
    }

    private function device(string $token): void
    {
        DeviceToken::query()->create([
            'user_id' => $this->reader->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'platform' => 'android',
        ]);
    }

    /** @param  list<string>  $channels */
    private function ruleFor(array $channels): void
    {
        NotificationRule::query()->create([
            'user_id' => $this->reader->id,
            'type' => NotificationTypes::LARGE_ORDER,
            'enabled' => true,
            'channels' => $channels,
        ]);
        app()->forgetScopedInstances();
    }

    /** @param  array<string, PushResult>  $answers */
    private function transportAnswering(array $answers): PushTransport
    {
        $transport = new class($answers) implements PushTransport
        {
            /** @param  array<string, PushResult>  $answers */
            public function __construct(private readonly array $answers) {}

            public function send(DeviceToken $device, PushMessage $message): PushResult
            {
                return $this->answers[(string) $device->token];
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function name(): string
            {
                return 'test';
            }
        };

        $this->app->instance(PushTransport::class, $transport);

        return $transport;
    }
}
