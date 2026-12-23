<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Access\Permissions;
use App\Domain\Access\SignedInDevices;
use App\Domain\Notifications\Channels\PushChannel;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushResult;
use App\Domain\Notifications\Push\PushTransport;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * The devices an account is signed in on, and what is left on one of them once it is signed out.
 *
 * A notice goes to the address a phone gave while it was signed in, and nobody asks the phone anything
 * then. So a phone that was lost and signed out from the desk has to be told nothing more, whichever
 * way its session was ended.
 */
final class SignedInDevicesTest extends TestCase
{
    use RefreshDatabase, SignsInAfresh;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private const ANOTHER = 'Another-Horse-Battery-7!';

    private int $company;

    private User $reader;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->company = (int) $this->seedCompanies()[1]->id;
        $this->owner = $this->userWith([], [], isOwner: true);
        $this->reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->company]);
        $this->reader->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
    }

    #[Test]
    public function the_list_is_of_ones_own_devices_and_says_which_of_them_is_asking(): void
    {
        $desk = $this->signedIn($this->reader, 'Desk');
        $this->signedIn($this->reader, 'Phone');
        $this->signedIn($this->owner, 'Somebody else');

        $answer = $this->callWith($desk, 'GET', '/api/v1/auth/sessions')->assertOk();
        $asking = array_column($answer->json('data'), 'current', 'name');
        ksort($asking);

        self::assertSame(['Desk' => true, 'Phone' => false], $asking);
        self::assertStringNotContainsString(explode('|', $desk)[1], (string) $answer->getContent());
        self::assertStringNotContainsString(hash('sha256', explode('|', $desk)[1]), (string) $answer->getContent());
    }

    #[Test]
    public function somebody_elses_session_is_answered_as_a_number_nobody_has_and_goes_on(): void
    {
        $theirs = $this->signedIn($this->owner, 'Their phone', phone: true);
        $mine = $this->signedIn($this->reader, 'Desk');

        foreach (['sessions' => $this->owner->tokens()->value('id'), 'devices' => $this->owner->deviceTokens()->value('id')] as $page => $number) {
            $refused = $this->callWith($mine, 'DELETE', "/api/v1/auth/{$page}/{$number}")->assertNotFound();
            self::assertSame($this->callWith($mine, 'DELETE', "/api/v1/auth/{$page}/999999999")->assertNotFound()->getContent(), $refused->getContent());
        }

        $this->callWith($theirs, 'GET', '/api/v1/auth/me')->assertOk();
        self::assertSame(['Their phone'], $this->phonesTold($this->owner));
    }

    #[Test]
    public function a_session_that_is_ended_opens_nothing_and_its_phone_is_told_nothing_more(): void
    {
        $desk = $this->signedIn($this->reader, 'Desk');
        $lost = $this->signedIn($this->reader, 'Lost phone', phone: true);
        $kept = $this->signedIn($this->reader, 'Other phone', phone: true);
        self::assertSame(['Lost phone', 'Other phone'], $this->phonesTold($this->reader));

        $this->callWith($desk, 'DELETE', '/api/v1/auth/sessions/'.$this->reader->tokens()->where('name', 'Lost phone')->value('id'))->assertOk();

        $this->callWith($lost, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->callWith($kept, 'GET', '/api/v1/auth/me')->assertOk();
        self::assertSame(['Other phone'], $this->phonesTold($this->reader));

        // Found again and signed in on, it is told again. Signing out on the phone itself ends that too.
        $found = $this->signedIn($this->reader, 'Lost phone', phone: true);
        self::assertSame(['Lost phone', 'Other phone'], $this->phonesTold($this->reader));
        $this->callWith($found, 'POST', '/api/v1/auth/logout')->assertOk();
        self::assertSame(['Other phone'], $this->phonesTold($this->reader));
    }

    /** @return iterable<string, array{0: Closure(self, string): mixed}> what is done, given the token of the desk */
    public static function whatEndsThemAll(): iterable
    {
        $account = static fn (self $test): string => '/api/v1/admin/users/'.$test->reader->id;

        yield 'signing out everywhere' => [static fn (self $test, string $desk) => $test->callWith($desk, 'POST', '/api/v1/auth/logout-all')->assertOk()];
        yield 'a password somebody else gave' => [static fn (self $test) => $test->callAs($test->owner, 'PUT', $account($test).'/password', ['password' => self::ANOTHER])->assertOk()];
        yield 'closing the account' => [static fn (self $test) => $test->callAs($test->owner, 'DELETE', $account($test))->assertOk()];
        yield 'closing it as a change of the account' => [static fn (self $test) => $test->callAs($test->owner, 'PATCH', $account($test), ['is_active' => false])->assertOk()];
        yield 'a password typed on the server' => [static fn (self $test) => $test->artisan('premier:reset-password', ['--email' => $test->reader->email])
            ->expectsQuestion('New password', self::ANOTHER)->expectsQuestion('Confirm password', self::ANOTHER)->assertSuccessful()->run()];
    }

    /** @param  Closure(self, string): mixed  $act */
    #[Test]
    #[DataProvider('whatEndsThemAll')]
    public function whatever_ends_every_session_leaves_no_phone_that_is_told(Closure $act): void
    {
        $desk = $this->signedIn($this->reader, 'Desk');
        $phone = $this->signedIn($this->reader, 'Phone', phone: true);
        $others = $this->signedIn($this->owner, 'Their phone', phone: true);

        $act($this, $desk);

        foreach ([$desk, $phone] as $ended) {
            $this->callWith($ended, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        }

        self::assertSame([], $this->phonesTold($this->reader));

        // An account that is opened again starts with no phone. Its owner signs in on one first.
        if ($this->reader->refresh()->trashed()) {
            $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$this->reader->id}/restore")->assertOk();
            self::assertSame([], $this->phonesTold($this->reader));
        }

        $this->callWith($others, 'GET', '/api/v1/auth/me')->assertOk();
        self::assertSame(['Their phone'], $this->phonesTold($this->owner));
    }

    #[Test]
    public function a_new_password_ends_every_session_but_the_one_it_was_typed_on(): void
    {
        $here = $this->signedIn($this->reader, 'Phone', phone: true);
        $lost = $this->signedIn($this->reader, 'Lost phone', phone: true);

        $this->callWith($here, 'PUT', '/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => self::ANOTHER, 'password_confirmation' => self::ANOTHER])
            ->assertOk()->assertJsonPath('other_sessions_revoked', 1);

        $this->callWith($here, 'GET', '/api/v1/auth/me')->assertOk();
        $this->callWith($lost, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(['Phone'], $this->phonesTold($this->reader));
    }

    /** Nobody said that the phone is not theirs any more, and a notice is what brings its owner back. */
    #[Test]
    public function a_session_that_only_ran_out_leaves_its_phone_told_until_they_are_all_ended(): void
    {
        $this->signedIn($this->reader, 'Phone', phone: true);
        $this->travel(3)->days();
        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful()->run();

        self::assertSame(0, $this->reader->tokens()->count());
        self::assertSame(['Phone'], $this->phonesTold($this->reader));

        $this->callWith($this->signedIn($this->reader, 'Desk'), 'POST', '/api/v1/auth/logout-all')->assertOk();
        self::assertSame([], $this->phonesTold($this->reader));
    }

    /** Each notice asks again what its reader may read, so what they still may goes on reaching the phone. */
    #[Test]
    public function a_right_that_was_taken_signs_a_person_out_and_leaves_the_phone_told_of_the_rest(): void
    {
        $phone = $this->signedIn($this->reader, 'Phone', phone: true);

        $this->callAs($this->owner, 'PATCH', '/api/v1/admin/users/'.$this->reader->id, ['company_ids' => []])->assertOk();

        $this->callWith($phone, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(['Phone'], $this->phonesTold($this->reader));
    }

    /**
     * Where the code ends sessions without {@see SignedInDevices}, and why no phone is forgotten there.
     *
     * @var array<string, string>
     */
    private const PHONES_ARE_SEEN_TO = [
        'app/Console/Commands/SettleAfterRestore.php' => 'It signs every phone out itself.',
        'app/Domain/Access/Recovery/RecoveryDoor.php' => 'It signs the phones out itself, and keeps them for the news of the recovery alone.',
        'app/Domain/Access/Recovery/RecoveryUse.php' => 'The door had signed them out when the recovery was opened.',
        'app/Http/Controllers/Api/V1/Admin/RoleAdminController.php' => 'A right was taken from a role, and each notice asks for the right.',
        'app/Http/Controllers/Api/V1/Admin/UserAdminController.php' => 'A right was taken from one person. The same.',
        'app/Http/Middleware/EnsureAccountActive.php' => 'The account is closed or is being recovered, and no phone of either is told anything.',
    ];

    #[Test]
    public function no_other_code_ends_a_session_and_forgets_the_phone(): void
    {
        $ends = '/(?:tokens\(\)|[cC]urrentAccessToken\(\)|personal_access_tokens\'\)|PersonalAccessToken::query\(\))[^;]*->delete\(\)/';
        $found = [];

        foreach (File::allFiles(app_path()) as $file) {
            if (preg_match($ends, (string) preg_replace('#//[^\n]*|/\*.*?\*/#s', '', $file->getContents())) === 1) {
                $found[] = 'app/'.str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        sort($found);

        self::assertSame(['app/Domain/Access/SignedInDevices.php'], array_values(array_diff($found, array_keys(self::PHONES_ARE_SEEN_TO))));
        self::assertSame([], array_values(array_diff(array_keys(self::PHONES_ARE_SEEN_TO), $found)), 'files that end no session any more');
    }

    // ------------------------------------------------------------------ helpers

    /** A session of this person on a device of that name, and where it is a phone, the address it gives for its notices. */
    private function signedIn(User $user, string $device, bool $phone = false): string
    {
        $token = $user->createToken($device, ['*'], CarbonImmutable::now()->addDay())->plainTextToken;

        if ($phone) {
            $this->callWith($token, 'POST', '/api/v1/auth/devices', [
                'token' => hash('sha256', $user->id.$device), 'platform' => 'android', 'device_name' => $device, 'locale' => 'en',
            ])->assertSuccessful();
        }

        return $token;
    }

    /** @param  array<string, mixed>  $body */
    private function callWith(string $token, string $method, string $address, array $body = []): TestResponse
    {
        // The guard remembers whoever it saw last, across calls in one test.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $address, $body);
    }

    /** @return list<string> the phones a notice to this person goes to */
    private function phonesTold(User $user): array
    {
        $transport = new class implements PushTransport
        {
            /** @var list<string> */
            public array $told = [];

            public function send(DeviceToken $device, PushMessage $message): PushResult
            {
                $this->told[] = (string) $device->device_name;

                return PushResult::sent();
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

        (new PushChannel($transport))->send((new Notification)->forceFill(['id' => 1, 'type' => NotificationTypes::LARGE_ORDER, 'severity' => 'info']), $user);
        sort($transport->told);

        return $transport->told;
    }
}
