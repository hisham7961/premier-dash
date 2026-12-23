<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\FederatedSignIn;
use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Domain\Access\Recovery\RecoveryTerms;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushResult;
use App\Domain\Notifications\Push\PushTransport;
use App\Domain\Platform\Restore\CutOffWork;
use App\Jobs\SendNoticeByChannel;
use App\Jobs\SendPushNotification;
use App\Models\AccountRecovery;
use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * Letting a colleague back in, from the side of the colleague: what the link opens, for how long and
 * for whom, and what stays shut until it is over.
 */
final class RecoveryDoorsTest extends TestCase
{
    use RecoversAccounts;
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
        [, $this->token] = $this->administrator();
    }

    private function signIn(User $user, string $password = self::PASSWORD): TestResponse
    {
        return $this->by(null, 'POST', '/auth/login', ['email' => $user->email, 'password' => $password, 'device_name' => 'a telephone']);
    }

    private function begin(string $word, string $password = self::PASSWORD, ?string $number = null): TestResponse
    {
        return $this->by(null, 'POST', '/auth/recovery/begin', ['token' => $word, 'password' => $password, 'password_confirmation' => $password, 'spoken_number' => $number]);
    }

    private function finish(string $session, string $code): TestResponse
    {
        return $this->by(null, 'POST', '/auth/recovery/finish', ['session' => $session, 'code' => $code]);
    }

    // ------------------------------------------------------------------ the account while it lasts

    #[Test]
    public function everything_that_was_open_ends_when_a_recovery_begins(): void
    {
        [$subject, $session] = $this->somebody();
        $another = $subject->createToken('a telephone')->plainTextToken;
        $device = DeviceToken::query()->create(['user_id' => $subject->id, 'platform' => 'android', 'token' => 'a device', 'token_hash' => hash('sha256', 'a device')]);
        $halfWay = $this->signIn($subject)->assertOk()->json('challenge_token');

        $this->by($session, 'GET', '/auth/me')->assertOk();
        $this->opened($this->token, $subject);

        $this->by($session, 'GET', '/auth/me')->assertUnauthorized();
        $this->by($another, 'GET', '/auth/me')->assertUnauthorized();
        self::assertNotNull($device->refresh()->revoked_at);

        // The right code, for a sign-in that began before.
        $this->by(null, 'POST', '/auth/login/two-factor', ['challenge_token' => $halfWay, 'code' => $this->codeOf($subject)])->assertJsonMissingPath('token');
        self::assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $subject->id)->count());
    }

    #[Test]
    public function nobody_signs_in_until_it_is_over(): void
    {
        [$subject] = $this->somebody();
        $this->opened($this->token, $subject);

        // Only somebody who knows the password is told why.
        $this->signIn($subject)->assertForbidden()->assertJsonPath('error', 'account_in_recovery');
        self::assertStringNotContainsString('account_in_recovery', (string) $this->signIn($subject, 'something else')->assertUnprocessable()->getContent());

        // A session that got through some other way answers nothing either.
        $slipped = $subject->createToken('it should not be there')->plainTextToken;
        $this->by($slipped, 'GET', '/auth/me')->assertUnauthorized();
        self::assertNull(PersonalAccessToken::findToken($slipped));

        self::assertContains(FederatedSignIn::RECOVERING, (new \ReflectionClass(FederatedSignIn::class))->getConstants());
    }

    // ------------------------------------------------------------------ the link

    #[Test]
    public function a_link_works_once_in_its_hour_and_one_answer_covers_every_other_case(): void
    {
        [$subject] = $this->somebody();
        $answer = $this->opened($this->token, $subject);
        $word = self::wordIn($answer);
        $recovery = AccountRecovery::query()->findOrFail($answer->json('data.id'));

        // Before its time it says when, and opens nothing.
        $this->by(null, 'POST', '/auth/recovery/look', ['token' => $word])->assertOk()->assertJsonPath('data.works_now', false);
        $this->begin($word)->assertUnprocessable()->assertJsonPath('problems', ['too_early']);
        self::assertSame(AccountRecovery::ISSUED, $recovery->refresh()->state);

        $this->travelTo(CarbonImmutable::parse($recovery->usable_from)->addMinute());
        $this->begin($word)->assertOk();
        $used = $this->begin($word)->assertNotFound()->getContent();

        [, $late] = $this->withALink($this->token, $this->somebody()[0]);
        $this->travel(RecoveryTerms::LINK_MINUTES)->minutes();
        $ranOut = $this->begin($late)->assertNotFound()->getContent();

        [$withdrawn, $takenBack] = $this->withALink($this->token, $this->somebody()[0]);
        $this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$withdrawn->id}/withdrawal")->assertOk();
        $gone = $this->begin($takenBack)->assertNotFound()->getContent();

        $never = $this->begin(str_repeat('a', 64))->assertNotFound()->getContent();

        self::assertSame([$used, $used, $used], [$ranOut, $gone, $never]);
    }

    /** Whoever made a link has read the word in it, and could use it themselves. */
    #[Test]
    public function a_link_goes_with_the_right_of_whoever_made_it(): void
    {
        $never = $this->begin(str_repeat('a', 64))->assertNotFound()->getContent();
        $permission = Permission::query()->where('key', Permissions::ADMIN_RECOVER_ACCOUNTS)->value('id');

        foreach ([
            'their permission was taken back' => static fn (User $one) => $one->permissionOverrides()->detach($permission),
            'their account was turned off' => static fn (User $one) => $one->forceFill(['is_active' => false])->save(),
            'their account is being recovered itself' => static fn (User $one) => $one->forceFill(['recovering_since' => now()])->save(),
        ] as $since => $lost) {
            [$administrator, $token] = $this->administrator();
            [$subject] = $this->somebody();
            [$recovery, $word, $number] = $this->withALink($token, $subject, ['password_mode' => AccountRecovery::SET]);
            $before = [$subject->refresh()->password, $subject->two_factor_secret];
            $lost($administrator);

            self::assertSame($never, $this->begin($word, 'Another-Horse-Battery-9!', $number)->assertNotFound()->getContent(), $since);
            self::assertSame(AccountRecovery::ISSUED, $recovery->refresh()->state, $since);
            self::assertSame($before, [$subject->refresh()->password, $subject->two_factor_secret], $since);
            $this->by($this->token, 'GET', "/admin/recoveries/{$recovery->id}")->assertJsonPath('data.no_longer_good_because.code', 'opener_left');
        }

        // Nor is one finished that was begun before.
        [$administrator, $token] = $this->administrator();
        [$subject] = $this->somebody();
        [, $word] = $this->withALink($token, $subject);
        $started = $this->begin($word)->assertOk()->json('data');
        $administrator->permissionOverrides()->detach($permission);

        $this->finish((string) $started['session'], $this->codeOf((string) $started['secret']))->assertNotFound();
        self::assertNotSame($started['secret'], $subject->refresh()->two_factor_secret);
    }

    /**
     * Whether one person may open it alone, and whether whoever agreed still may, is asked again for
     * every link and each time one is used.
     */
    #[Test]
    public function a_link_is_worth_nothing_once_somebody_else_would_have_to_agree(): void
    {
        $never = $this->begin(str_repeat('a', 64))->assertNotFound()->getContent();
        $permission = static fn (string $key): int => (int) Permission::query()->where('key', $key)->value('id');
        $noLinkFor = function (AccountRecovery $recovery, string $because): void {
            foreach ([$this->token, $this->confirmed($this->administrator()[1])] as $reader) {
                $this->by($reader, 'GET', "/admin/recoveries/{$recovery->id}")->assertOk()
                    ->assertJsonPath('data.may.make_link', false)->assertJsonPath('data.no_longer_good_because.code', $because);
            }

            $this->by($this->token, 'GET', "/admin/recoveries/{$recovery->id}")->assertJsonPath('data.no_link_because.code', $because);
            $this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$recovery->id}/link")
                ->assertUnprocessable()->assertJsonPath('problems', [$because]);
            // The way out that the refusal names.
            $this->by($this->token, 'POST', "/admin/recoveries/{$recovery->id}/withdrawal")->assertOk();
        };

        // The account was given a yes that counts for the business, before the link was used and after.
        [$subject] = $this->somebody();
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $subject->permissionOverrides()->attach($permission(Permissions::LEGAL_APPROVE_ACTIONS));
        self::assertSame($never, $this->begin($word)->assertNotFound()->getContent());
        $noLinkFor($recovery, 'takes_two_people_now');

        [$another] = $this->somebody();
        [$recovery, $word] = $this->withALink($this->token, $another);
        $started = $this->begin($word)->assertOk()->json('data');
        $another->permissionOverrides()->attach($permission(Permissions::LEGAL_APPROVE_ACTIONS));
        $this->finish((string) $started['session'], $this->codeOf((string) $started['secret']))->assertNotFound();
        self::assertNotSame($started['secret'], $another->refresh()->two_factor_secret);
        $noLinkFor($recovery, 'takes_two_people_now');

        // Two people let the first one in now, and the second of them loses the right to.
        [$second, $seconds] = $this->administrator();
        $opened = $this->opened($this->token, $subject)->assertJsonPath('data.state.code', AccountRecovery::WAITING);
        $recovery = AccountRecovery::query()->findOrFail($opened->json('data.id'));
        $this->by($this->confirmed($seconds), 'POST', "/admin/recoveries/{$recovery->id}/approval", ['seen_digest' => $opened->json('data.digest')])->assertOk();
        $word = self::wordIn($this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$recovery->id}/link")->assertCreated());
        $this->travelTo(CarbonImmutable::parse($recovery->refresh()->usable_from)->addMinute());
        $this->by(null, 'POST', '/auth/recovery/look', ['token' => $word])->assertOk()->assertJsonPath('data.works_now', true);

        $second->permissionOverrides()->detach($permission(Permissions::ADMIN_RECOVER_ACCOUNTS));
        self::assertSame($never, $this->begin($word)->assertNotFound()->getContent());
        $noLinkFor($recovery, 'second_person_left');
    }

    #[Test]
    public function the_link_and_what_follows_from_it_are_never_in_an_address_and_are_kept_by_nobody(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'api.v1.auth.recovery.')) {
                self::assertSame([], $route->parameterNames(), (string) $route->getName());
                self::assertSame(['POST'], $route->methods());
            }
        }

        [$subject] = $this->somebody();
        $chosen = 'Quite-Another-Horse-7!';
        [, $word, $number] = $this->withALink($this->token, $subject, ['password_mode' => AccountRecovery::SET]);
        $kept = static fn (): string => (string) json_encode(array_map(static fn (string $table) => DB::table($table)->get(), ['audit_logs', 'account_recoveries', 'notifications', 'users']));
        $whileItStands = $kept();
        $this->begin($word, $chosen, '000 000');

        $answer = $this->begin($word, $chosen, $number)->assertOk();
        self::assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $answer->headers->get('Referrer-Policy'));

        $session = (string) $answer->json('data.session');
        $secret = (string) $answer->json('data.secret');
        $codes = $this->finish($session, $this->codeOf($secret))->assertOk()->json('data.recovery_codes');

        foreach ([$word, $number, str_replace(' ', '', (string) $number), $chosen, $session, $secret, ...$codes] as $said) {
            self::assertStringNotContainsString((string) $said, $whileItStands.$kept());
        }
    }

    // ------------------------------------------------------------------ what it leads to

    #[Test]
    public function what_the_link_starts_reaches_the_new_second_factor_and_nothing_else(): void
    {
        [$subject] = $this->somebody();
        $before = $subject->two_factor_secret;
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $session = (string) $this->begin($word)->assertOk()->json('data.session');

        // It is no token, in any of the places one is presented.
        foreach (['/auth/me', '/companies', '/admin/recoveries', '/notifications'] as $elsewhere) {
            $this->by($session, 'GET', $elsewhere)->assertUnauthorized();
        }
        self::assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $subject->id)->count());

        // The old one stands until the new one is proven, so closing the page has cost nothing.
        self::assertSame($before, $subject->refresh()->two_factor_secret);
        $this->by(null, 'POST', '/auth/recovery/enrolment', ['session' => $session])->assertOk();

        $this->travel(RecoveryTerms::SESSION_MINUTES)->minutes();
        $this->finish($session, $this->codeOf((string) $recovery->refresh()->new_secret))->assertNotFound();
        self::assertSame($before, $subject->refresh()->two_factor_secret);
    }

    #[Test]
    public function finishing_replaces_the_second_factor_and_signs_nobody_in(): void
    {
        [$subject] = $this->somebody();
        $old = (string) $subject->two_factor_secret;
        $oldCodes = $subject->two_factor_recovery_codes;
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $begun = $this->begin($word)->assertOk();
        $new = (string) $begun->json('data.secret');

        $this->finish((string) $begun->json('data.session'), $this->codeOf($old))->assertUnprocessable()->assertJsonPath('problems', ['code_wrong']);
        $finished = $this->finish((string) $begun->json('data.session'), $this->codeOf($new))->assertOk()->assertJsonMissingPath('data.token');
        self::assertCount(8, $finished->json('data.recovery_codes'));

        self::assertSame(AccountRecovery::FINISHED, $recovery->refresh()->state);
        self::assertSame([null, null], [$recovery->new_secret, $recovery->session_hash]);
        self::assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $subject->id)->count());
        self::assertSame($new, $subject->refresh()->two_factor_secret);
        self::assertNotEquals($oldCodes, $subject->two_factor_recovery_codes);

        // And then as everybody: the password, and a code from the new one. The old one opens nothing.
        $challenge = $this->signIn($subject)->assertOk()->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('token')->json('challenge_token');
        $this->by(null, 'POST', '/auth/login/two-factor', ['challenge_token' => $challenge, 'code' => $this->codeOf($old)])->assertJsonMissingPath('token');
        $this->by(null, 'POST', '/auth/login/two-factor', ['challenge_token' => $challenge, 'code' => $this->codeOf($new)])->assertOk()->assertJsonStructure(['token']);
    }

    #[Test]
    public function a_new_password_meets_the_policy_and_counts_only_once_it_is_finished(): void
    {
        [$subject] = $this->somebody();
        [, $word, $number] = $this->withALink($this->token, $subject, ['password_mode' => AccountRecovery::SET]);

        $this->begin($word, 'a', $number)->assertUnprocessable()->assertJsonValidationErrors('password');
        $begun = $this->begin($word, 'Quite-Another-Horse-7!', $number)->assertOk();
        self::assertTrue(Hash::check(self::PASSWORD, $subject->refresh()->password));

        $this->finish((string) $begun->json('data.session'), $this->codeOf((string) $begun->json('data.secret')))->assertOk();
        self::assertTrue(Hash::check('Quite-Another-Horse-7!', $subject->refresh()->password));
        self::assertFalse(Hash::check(self::PASSWORD, $subject->password));
    }

    /**
     * Nobody can show with a new password that the link reached the right person. So whoever checked them
     * is told a number with it, once, and says it to them the way they checked who they are.
     */
    #[Test]
    public function a_new_password_takes_the_number_that_was_told_beside_the_link(): void
    {
        [$subject] = $this->somebody();
        $chosen = 'Quite-Another-Horse-7!';

        foreach (['in_person', 'video_call', 'known_number'] as $channel) {
            $answer = $this->opened($this->token, $subject, ['password_mode' => AccountRecovery::SET, 'identity_channel' => $channel])
                ->assertJsonPath('meta.spoken_note', __('account_recovery.number_said_once.'.$channel, locale: 'en'))
                ->assertJsonPath('meta.spoken_note_ar', __('account_recovery.number_said_once.'.$channel, locale: 'ar'));
            $id = $answer->json('data.id');
            self::assertMatchesRegularExpression('/^\d{3} \d{3}$/', (string) $answer->json('meta.spoken_number'));

            // It is in no other answer, and nobody finds it in what is kept.
            $again = $this->by($this->token, 'GET', "/admin/recoveries/{$id}")->assertOk()->assertJsonMissingPath('meta');
            self::assertStringNotContainsString((string) $answer->json('meta.spoken_number'), (string) $again->getContent());
            $this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$id}/withdrawal")->assertOk();
            self::assertNull(AccountRecovery::query()->findOrFail($id)->spoken_hash);
        }

        $this->travel(RecoveryTerms::PER_PERSON_DAYS)->days();
        [$recovery, $word, $number] = $this->withALink($this->token, $subject, ['password_mode' => AccountRecovery::SET]);
        $digits = str_replace(' ', '', (string) $number);
        self::assertNotSame($digits, $recovery->refresh()->spoken_hash);
        self::assertArrayNotHasKey('spoken_hash', $recovery->toArray());

        // The link without it says only that it is asked for, and that is no wrong answer.
        $this->begin($word, $chosen)->assertUnprocessable()->assertJsonValidationErrors(['spoken_number' => 'six digits you were told']);
        self::assertSame(0, $recovery->refresh()->wrong_attempts);

        $wrong = str_pad((string) (((int) $digits + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        $this->begin($word, $chosen, $wrong)->assertUnprocessable()
            ->assertJsonPath('problems', ['spoken_number_wrong'])
            ->assertJsonPath('details.0.ar', __('account_recovery.problems.spoken_number_wrong', locale: 'ar'));
        self::assertSame(1, $recovery->refresh()->wrong_attempts);

        // However somebody writes it, it is that number.
        $asWritten = strtr(substr($digits, 0, 2).'-'.substr($digits, 2), array_combine(range(0, 9), ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']));
        $begun = $this->begin($word, $chosen, $asWritten)->assertOk();
        self::assertNull($recovery->refresh()->spoken_hash);

        $this->finish((string) $begun->json('data.session'), $this->codeOf((string) $begun->json('data.secret')))->assertOk();
        self::assertTrue(Hash::check($chosen, $subject->refresh()->password));
    }

    /** There are only so many numbers, so five wrong ones use the link up, and the next one has another. */
    #[Test]
    public function wrong_numbers_use_the_link_up_and_the_next_link_has_a_new_one(): void
    {
        [$subject] = $this->somebody();
        [$recovery, $word, $number] = $this->withALink($this->token, $subject, ['password_mode' => AccountRecovery::SET]);
        $digits = (int) str_replace(' ', '', (string) $number);

        foreach (range(1, RecoveryTerms::WRONG_AT_MOST) as $time) {
            $this->begin($word, 'Quite-Another-Horse-7!', str_pad((string) (($digits + $time) % 1_000_000), 6, '0', STR_PAD_LEFT))
                ->assertStatus($time < RecoveryTerms::WRONG_AT_MOST ? 422 : 404);
        }

        $this->begin($word, 'Quite-Another-Horse-7!', $number)->assertNotFound();
        self::assertSame(AccountRecovery::READY, $recovery->refresh()->state);
        self::assertNull($recovery->spoken_hash);

        $another = $this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$recovery->id}/link")->assertCreated();
        self::assertNotSame($number, $another->json('meta.spoken_number'));
        $this->begin(self::wordIn($another), 'Quite-Another-Horse-7!', $another->json('meta.spoken_number'))->assertOk();
    }

    /** A link from before there were numbers has none. Its recovery stands, and another link is made for it. */
    #[Test]
    public function a_link_from_before_there_were_numbers_is_made_anew(): void
    {
        [$chooses] = $this->somebody();
        [$confirms] = $this->somebody();
        $given = $this->opened($this->token, $chooses, ['password_mode' => AccountRecovery::SET]);
        $other = $this->opened($this->token, $confirms);

        $migration = require database_path('migrations/2027_04_13_100000_a_number_is_told_beside_a_link_that_takes_a_new_password.php');
        $migration->down();
        $migration->up();

        $recovery = AccountRecovery::query()->findOrFail($given->json('data.id'));
        self::assertSame([AccountRecovery::READY, null, 1], [$recovery->state, $recovery->link_hash, $recovery->links_made]);
        self::assertNotNull($chooses->refresh()->recovering_since);
        $this->travelTo(CarbonImmutable::parse($recovery->usable_from)->addMinute());

        $this->begin(self::wordIn($given), 'Quite-Another-Horse-7!', '000 000')->assertNotFound();
        $another = $this->by($this->confirmed($this->token), 'POST', "/admin/recoveries/{$recovery->id}/link")->assertCreated();
        $this->begin(self::wordIn($another), 'Quite-Another-Horse-7!', $another->json('meta.spoken_number'))->assertOk();

        // One that takes the password somebody has goes on as it was.
        $this->begin(self::wordIn($other))->assertOk();
    }

    /** The password somebody has shows it already, so a link that asks for that has no number. */
    #[Test]
    public function a_link_that_takes_the_password_they_have_has_no_number(): void
    {
        [$subject] = $this->somebody();
        $answer = $this->opened($this->token, $subject)->assertJsonMissingPath('meta.spoken_number')->assertJsonMissingPath('meta.spoken_note');
        $recovery = AccountRecovery::query()->findOrFail($answer->json('data.id'));
        self::assertNull($recovery->spoken_hash);

        $this->travelTo(CarbonImmutable::parse($recovery->usable_from)->addMinute());
        $this->begin(self::wordIn($answer), number: '000 000')->assertOk();
    }

    /** Two people could otherwise take the owner's account between them. */
    #[Test]
    public function the_owner_keeps_the_password_they_have(): void
    {
        [$owner] = $this->somebody(isOwner: true);
        $this->administrator();

        $this->by($this->confirmed($this->token), 'POST', '/admin/recoveries', self::form($owner, ['password_mode' => AccountRecovery::SET]))
            ->assertUnprocessable()->assertJsonPath('problems', ['owner_confirms_password']);
    }

    #[Test]
    #[TestWith(['password'])]
    #[TestWith(['code'])]
    public function five_wrong_answers_use_it_up(string $what): void
    {
        [$subject] = $this->somebody();
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $session = $what === 'code' ? (string) $this->begin($word)->assertOk()->json('data.session') : '';
        $wrong = fn (): TestResponse => $what === 'code' ? $this->finish($session, '000000') : $this->begin($word, 'something else');

        for ($i = 1; $i < RecoveryTerms::WRONG_AT_MOST; $i++) {
            $wrong()->assertUnprocessable();
        }

        $wrong()->assertNotFound();
        self::assertSame(AccountRecovery::READY, $recovery->refresh()->state);
        self::assertSame([null, null], [$recovery->link_hash, $recovery->session_hash]);

        // The right one comes too late.
        ($what === 'code' ? $this->finish($session, $this->codeOf($subject)) : $this->begin($word))->assertNotFound();
    }

    #[Test]
    public function a_link_is_not_tried_at_without_end(): void
    {
        $answers = array_map(fn (): TestResponse => $this->by(null, 'POST', '/auth/recovery/look', ['token' => str_repeat('b', 64)]), range(1, 11));

        $answers[0]->assertNotFound();
        $answers[10]->assertStatus(429)->assertHeader('Retry-After');
    }

    // ------------------------------------------------------------------ "I did not ask for this"

    #[Test]
    public function the_person_stops_it_with_what_signing_in_takes(): void
    {
        [$subject] = $this->somebody();
        $before = $subject->two_factor_secret;
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $stop = fn (array $sent): TestResponse => $this->by(null, 'POST', '/auth/recovery/contest', $sent + ['email' => $subject->email, 'password' => self::PASSWORD]);

        $wrong = [
            $stop(['code' => '000000']),
            $stop(['password' => 'something else', 'code' => $this->codeOf($subject)]),
            $this->by(null, 'POST', '/auth/recovery/contest', ['email' => 'nobody@premier-dash.test', 'password' => self::PASSWORD, 'code' => '000000']),
        ];

        foreach ($wrong as $answer) {
            self::assertSame($wrong[0]->assertUnprocessable()->getContent(), $answer->getContent());
        }
        self::assertTrue($recovery->refresh()->isOpen());

        $stop(['code' => $this->codeOf($subject)])->assertOk()->assertJsonPath('data.stopped', true)->assertJsonMissingPath('token');

        self::assertSame(AccountRecovery::CONTESTED, $recovery->refresh()->state);
        self::assertSame((int) $subject->id, (int) $recovery->ended_by);
        $this->begin($word)->assertNotFound();
        self::assertNull($subject->refresh()->recovering_since);
        self::assertSame($before, $subject->two_factor_secret);
        $this->signIn($subject)->assertOk()->assertJsonPath('two_factor_required', true);

        // The next one takes a second person, however little the account may do.
        $this->administrator();
        $next = $this->opened($this->token, $subject)->assertJsonPath('data.state.code', AccountRecovery::WAITING);
        self::assertContains(PrivilegedAccount::CONTESTED, array_column($next->json('data.second_person_because'), 'code'));
    }

    /** Whoever knows the name of somebody can type it anywhere, and it keeps nobody from this door. */
    #[Test]
    public function what_others_type_at_the_sign_in_page_keeps_nobody_from_stopping_it(): void
    {
        [$subject] = $this->somebody();
        [$recovery] = $this->withALink($this->token, $subject);
        $from = function (string $address, string $where, array $sent) use ($subject): TestResponse {
            $this->withServerVariables(['REMOTE_ADDR' => $address]);

            return $this->by(null, 'POST', '/auth/'.$where, $sent + ['email' => $subject->email]);
        };

        for ($i = 0; $i < 5; $i++) {
            $from('203.0.113.7', 'login', ['password' => 'a guess', 'device_name' => 'somewhere'])->assertUnprocessable();
            $from('203.0.113.7', 'recovery/contest', ['password' => 'a guess', 'code' => '000000'])->assertUnprocessable();
        }

        // There it is too much, and the answer says what is left to do, because the recovery goes on.
        $from('203.0.113.7', 'login', ['password' => 'a guess', 'device_name' => 'somewhere'])->assertStatus(429);
        $tooMany = $from('203.0.113.7', 'recovery/contest', ['password' => 'a guess', 'code' => '000000'])
            ->assertStatus(429)->assertJsonPath('error', 'too_many_tries')->assertHeader('Retry-After')
            ->assertJsonPath('message', __('account_recovery.stop_tried_too_often', locale: 'en'))
            ->assertJsonPath('message_ar', __('account_recovery.stop_tried_too_often', locale: 'ar'));
        self::assertStringContainsString('withdraw', (string) $tooMany->json('message'));
        self::assertTrue($subject->refresh()->isLocked());

        $from('198.51.100.4', 'recovery/contest', ['password' => self::PASSWORD, 'code' => $this->codeOf($subject)])
            ->assertOk()->assertJsonPath('data.stopped', true);
        self::assertSame(AccountRecovery::CONTESTED, $recovery->refresh()->state);
    }

    /** The account is shut from the opening on, so what nobody answers does not keep it so for long. */
    #[Test]
    public function an_account_is_not_kept_shut_by_openings_that_nobody_agrees_to(): void
    {
        [$owner] = $this->somebody(isOwner: true);
        $this->administrator();
        $opened = $this->opened($this->token, $owner)->assertJsonPath('data.state.code', AccountRecovery::WAITING);
        $this->signIn($owner)->assertForbidden()->assertJsonPath('error', 'account_in_recovery');

        self::assertSame(24, RecoveryTerms::SECOND_PERSON_HOURS);
        $this->travel(RecoveryTerms::SECOND_PERSON_HOURS)->hours();
        $this->signIn($owner)->assertOk();
        self::assertSame(AccountRecovery::EXPIRED, AccountRecovery::query()->findOrFail($opened->json('data.id'))->state);
    }

    /** The longest wait there can be is for the link. Whoever has to agree answers in a day all the same. */
    #[Test]
    public function a_long_wait_gives_nobody_longer_to_agree(): void
    {
        [$owner, $owners] = $this->somebody(isOwner: true);
        $this->administrator();
        $this->by($this->confirmed($owners), 'PUT', '/admin/recoveries/terms', ['wait_minutes' => RecoveryTerms::LEAST_WAIT, 'wait_minutes_privileged' => RecoveryTerms::LONGEST_WAIT])->assertOk();

        $opened = $this->opened($this->token, $owner);
        $recovery = AccountRecovery::query()->findOrFail($opened->json('data.id'));

        self::assertEqualsWithDelta(RecoveryTerms::SECOND_PERSON_HOURS * 60, $recovery->created_at->diffInMinutes($recovery->stands_until), 1);
        self::assertTrue($recovery->usable_from->isAfter($recovery->stands_until));
    }

    // ------------------------------------------------------------------ who hears of it

    #[Test]
    public function the_person_and_whoever_may_recover_accounts_hear_of_each_step(): void
    {
        [$owner] = $this->somebody(isOwner: true);
        [$bystander] = $this->somebody([Permissions::ADMIN_VIEW]);
        [$subject] = $this->somebody();
        [, $word] = $this->withALink($this->token, $subject);
        $begun = $this->begin($word)->assertOk();
        $this->finish((string) $begun->json('data.session'), $this->codeOf((string) $begun->json('data.secret')))->assertOk();

        $told = static fn (User $whom): array => Notification::query()->withoutGlobalScopes()
            ->where('type', NotificationTypes::ACCOUNT_RECOVERY)->where('user_id', $whom->id)->orderBy('id')->get()
            ->map(static fn (Notification $one): string => $one->data['moment'])->all();

        self::assertSame(['opened', 'begun', 'finished'], $told($subject));
        self::assertSame(['opened', 'begun', 'finished'], $told($owner));
        self::assertSame([], $told($bystander));
    }

    /**
     * As shipped there is no service for a push and none for mail, and what is on the platform the person
     * cannot open. Whoever reads the recovery is told so, and not left to think that they know.
     */
    #[Test]
    public function where_nothing_here_reaches_the_person_somebody_is_asked_to_call_them(): void
    {
        [$subject] = $this->somebody();
        [, $another] = $this->administrator();
        $opened = $this->opened($this->token, $subject);
        $one = '/admin/recoveries/'.$opened->json('data.id');

        self::assertSame(['no_way', null], [$opened->json('data.person_told.code'), $opened->json('data.person_told.at')]);
        self::assertStringContainsString('Call them on the number already on record.', $opened->json('data.person_told.ask.en'));
        self::assertNotEmpty($opened->json('data.person_told.ask.ar'));
        self::assertSame($opened->json('data.person_told'), $this->by($another, 'GET', $one)->assertOk()->json('data.person_told'));

        // Once it is over there is nothing left to call them for, and what was is still said.
        $over = $this->by($this->confirmed($this->token), 'POST', $one.'/withdrawal')->assertOk();
        self::assertSame(['no_way', null], [$over->json('data.person_told.code'), $over->json('data.person_told.ask')]);

        // Notices are deleted with age, and then nobody knows.
        Notification::query()->delete();
        self::assertNull($this->by($this->token, 'GET', $one)->assertOk()->json('data.person_told'));
    }

    #[Test]
    public function whether_the_person_was_told_is_what_the_service_said(): void
    {
        $this->connectMail();
        Queue::fake([SendNoticeByChannel::class, SendPushNotification::class]);
        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('no answer'));

        [$subject] = $this->somebody();
        $one = '/admin/recoveries/'.$this->opened($this->token, $subject)->json('data.id');
        $told = fn (): array => $this->by($this->token, 'GET', $one)->assertOk()->json('data.person_told');
        $send = static fn () => app()->call([new SendNoticeByChannel(
            (int) Notification::query()->where('user_id', $subject->id)->where('type', NotificationTypes::ACCOUNT_RECOVERY)->value('id'),
            Channels::EMAIL,
        ), 'handle']);

        self::assertSame(['on_its_way', null], [$told()['code'], $told()['ask']]);

        // Nothing carries it out where the queue stands still.
        $this->travel(11)->minutes();
        self::assertSame(['not_taken', 'call_them'], [$told()['code'], $told()['ask']['code']]);
        $this->travel(-11)->minutes();

        $send();
        self::assertSame(['not_taken', 'call_them'], [$told()['code'], $told()['ask']['code']]);

        Mail::shouldReceive('raw')->once()->andReturn(null);
        $send();
        self::assertSame(['sent', 'Sent by e-mail', null], [$told()['code'], $told()['en'], $told()['ask']]);
        self::assertTrue(CarbonImmutable::parse($told()['at'])->equalTo(now()->startOfSecond()));
    }

    /** The devices that the opening signed out are the ones this person is known to have. */
    #[Test]
    public function a_telephone_that_was_signed_out_still_hears_of_it(): void
    {
        $this->connectMail();
        $this->app->instance(PushTransport::class, new class implements PushTransport
        {
            public function send(DeviceToken $device, PushMessage $message): PushResult
            {
                return PushResult::sent('m');
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function name(): string
            {
                return 'test';
            }
        });

        // Somebody who signs in with a name has no address, and a phone where they used the app.
        [$subject] = $this->somebody();
        $subject->forceFill(['email' => null, 'username' => 'a.colleague'])->save();
        self::assertSame('no_way', $this->opened($this->token, $subject)->json('data.person_told.code'));

        [$another] = $this->somebody();
        $another->forceFill(['email' => null, 'username' => 'another.colleague'])->save();
        DeviceToken::query()->create(['user_id' => $another->id, 'platform' => 'android', 'token' => 'a device', 'token_hash' => hash('sha256', 'a device')]);
        $opened = $this->opened($this->token, $another);
        self::assertSame(['sent', 'Sent to their phone', 'أُرسل إلى هاتفه', null], [
            $opened->json('data.person_told.code'), $opened->json('data.person_told.en'), $opened->json('data.person_told.ar'), $opened->json('data.person_told.ask'),
        ]);
    }

    private function connectMail(): void
    {
        config([
            'premier.notifications.email_enabled' => true,
            'mail.default' => 'a service',
            'mail.mailers.a service' => ['transport' => 'smtp'],
            'mail.from.address' => 'alerts@example.com',
        ]);
    }

    /** An attempt that went nowhere is an entry of its own, and says of whom where that is known. */
    #[Test]
    public function what_was_turned_away_at_the_door_is_on_the_trail(): void
    {
        [$subject] = $this->somebody();
        [$recovery, $word] = $this->withALink($this->token, $subject);
        $this->begin($word, 'something else')->assertUnprocessable();
        $this->begin(str_repeat('c', 64))->assertNotFound();

        $entries = AuditLog::query()->where('action', 'auth.account_recovery_refused')->orderBy('id')->get();
        self::assertSame([(string) $subject->id, null], $entries->pluck('subject_id')->all());
        self::assertSame([$recovery->id, ['password_wrong']], [$entries[0]->context['recovery_id'], $entries[0]->context['because']]);

        self::assertContains('auth.account_recovery_refused', (new \ReflectionClass(AuditLogger::class))->getConstant('SECURITY_ACTIONS'));
    }

    // ------------------------------------------------------------------ an older copy of the database

    #[Test]
    public function a_link_from_before_a_backup_opens_nothing_after_it_is_restored(): void
    {
        [$subject] = $this->somebody();
        [$recovery, $word] = $this->withALink($this->token, $subject);

        app(CutOffWork::class)->close();

        $this->begin($word)->assertNotFound();
        self::assertSame(AccountRecovery::EXPIRED, $recovery->refresh()->state);
        self::assertNull($subject->refresh()->recovering_since);
    }
}
