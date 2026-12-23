<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\Recovery\RecoveryTerms;
use App\Domain\Access\Roles;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Access\TwoFactor;
use App\Domain\Access\TwoPeople;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\AccountRecovery;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * Letting a colleague back in, from the side of whoever does it.
 *
 * What the link does in the hands of the person is {@see RecoveryDoorsTest}.
 */
final class AccountRecoveryTest extends TestCase
{
    use RecoversAccounts;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
    }

    // ------------------------------------------------------------------ who may

    #[Test]
    public function a_recovery_is_read_only_by_whoever_may_recover_accounts(): void
    {
        self::assertSame(0, Role::query()->whereHas('permissions', static fn ($q) => $q->where('key', Permissions::ADMIN_RECOVER_ACCOUNTS))->count(), 'a role holds it as shipped');

        [, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $id = $this->opened($token, $subject)->json('data.id');

        [$everythingElse, $other] = $this->somebody(array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::ADMIN_RECOVER_ACCOUNTS])));
        $this->confirmed($other);

        foreach ([['GET', ''], ['GET', '/people?q=test'], ['GET', '/'.$id], ['POST', ''], ['POST', "/{$id}/link"], ['POST', "/{$id}/withdrawal"]] as [$method, $uri]) {
            $this->by($other, $method, '/admin/recoveries'.$uri, $method === 'POST' ? self::form($subject) : [])->assertForbidden();
        }

        self::assertSame(6, AuditLog::query()->where('action', 'admin.account_recovery_refused')->where('user_id', $everythingElse->id)->count());

        [, $owner] = $this->somebody(isOwner: true);
        $this->by($owner, 'GET', '/admin/recoveries')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    #[Test]
    public function each_act_takes_a_password_and_a_code_given_for_it_a_moment_ago(): void
    {
        [$administrator, $token] = $this->administrator();
        [$subject] = $this->somebody();
        [$another] = $this->somebody();

        $refused = fn () => $this->by($token, 'POST', '/admin/recoveries', self::form($subject))
            ->assertForbidden()->assertJsonPath('error', 'reauth_required')->assertJsonPath('strong', true);

        $refused();

        // What every other act of an administrator takes is not enough.
        Reauthentication::stamp($this->rowOf($token));
        $refused();

        $this->confirmed($token);
        $this->travel(StrongReauthentication::MINUTES)->minutes();
        $refused();

        $this->opened($token, $subject);
        // One confirmation, one act.
        $this->by($token, 'POST', '/admin/recoveries', self::form($another))->assertForbidden()->assertJsonPath('error', 'reauth_required');

        app(TwoFactor::class)->disable($administrator);
        $this->confirmed($token);
        $this->by($token, 'POST', '/admin/recoveries', self::form($another))->assertForbidden()->assertJsonPath('error', 'two_factor_required');

        self::assertSame(1, AccountRecovery::query()->count());
    }

    #[Test]
    public function a_code_confirms_once_and_a_recovery_code_never(): void
    {
        [$administrator, $token] = $this->administrator();
        $code = $this->codeOf($administrator);
        $confirm = fn (array $sent) => $this->by($token, 'POST', '/auth/reauthenticate', $sent + ['password' => self::PASSWORD, 'strong' => true]);

        $confirm(['recovery_code' => 'ABCDE-FGHIJ'])->assertUnprocessable();
        $confirm(['password' => 'something else', 'code' => $code])->assertUnprocessable();
        self::assertFalse(StrongReauthentication::isFresh($this->rowOf($token)));

        $confirm(['code' => $code])->assertOk()->assertJsonPath('strong', true);
        self::assertTrue(StrongReauthentication::isFresh($this->rowOf($token)));
        $confirm(['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    // ------------------------------------------------------------------ what is written down

    #[Test]
    public function how_somebody_was_checked_is_required_and_stands_in_no_log(): void
    {
        [, $token] = $this->administrator();
        [$subject] = $this->somebody();

        foreach (['identity_method', 'identity_channel', 'identity_checked', 'reason', 'password_mode'] as $field) {
            $this->by($this->confirmed($token), 'POST', '/admin/recoveries', self::form($subject, [$field => '']))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        // A paper nobody can have seen.
        $this->by($this->confirmed($token), 'POST', '/admin/recoveries', self::form($subject, ['identity_method' => 'identity_document', 'identity_channel' => 'known_number']))
            ->assertUnprocessable()->assertJsonPath('problems', ['not_seen_on_the_telephone']);

        $checked = 'She named the colleague who sat beside her in 2019';
        $answer = $this->opened($token, $subject, ['identity_checked' => $checked, 'reason' => 'Her telephone fell into the sea']);
        $answer->assertJsonPath('data.identity.checked', $checked)->assertJsonPath('data.reason', 'Her telephone fell into the sea');

        $stored = (array) DB::table('account_recoveries')->first();
        self::assertStringNotContainsString('sat beside', (string) $stored['identity_checked']);
        self::assertStringNotContainsString('fell into', (string) $stored['reason']);

        $word = self::wordIn($answer);
        self::assertSame(64, strlen($word));
        self::assertNotContains($word, $stored, 'the link is stored as it is');

        $written = (string) json_encode([DB::table('audit_logs')->get(), DB::table('approvals')->get(), DB::table('notifications')->get()]);

        foreach ([$word, (string) $stored['link_hash'], 'sat beside', 'fell into'] as $secret) {
            self::assertStringNotContainsString($secret, $written);
        }

        // Said once. Reading it again says how far it has come and not how to use it.
        self::assertStringNotContainsString($word, (string) $this->by($token, 'GET', '/admin/recoveries/'.$answer->json('data.id'))->assertOk()->getContent());
    }

    #[Test]
    public function every_step_is_one_entry_that_names_who_whom_and_which(): void
    {
        [$administrator, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $id = $this->opened($token, $subject)->json('data.id');

        $this->travel(Reauthentication::windowMinutes() + 1)->minutes();
        $this->by($token, 'POST', "/admin/recoveries/{$id}/withdrawal")->assertForbidden();
        Reauthentication::stamp($this->rowOf($token));
        $this->by($token, 'POST', "/admin/recoveries/{$id}/withdrawal")->assertOk();

        $entries = AuditLog::query()->where('action', 'like', '%account_recovery%')->orderBy('id')->get();

        self::assertSame(
            ['admin.account_recovery_opened', 'admin.account_recovery_link_made', 'admin.account_recovery_refused', 'admin.account_recovery_withdrawn'],
            $entries->pluck('action')->all(),
        );

        foreach ($entries as $entry) {
            self::assertSame((int) $administrator->id, (int) $entry->user_id);
            self::assertSame((string) $subject->id, $entry->subject_id);
            self::assertSame($id, $entry->context['recovery_id']);
        }
    }

    // ------------------------------------------------------------------ whom

    #[Test]
    public function nobody_recovers_their_own_account(): void
    {
        [$administrator, $token] = $this->administrator();
        [$owner, $owners] = $this->somebody(isOwner: true);
        $this->administrator();

        foreach ([[$administrator, $token], [$owner, $owners]] as [$person, $session]) {
            $this->by($this->confirmed($session), 'POST', '/admin/recoveries', self::form($person))
                ->assertUnprocessable()->assertJsonFragment(['code' => 'yourself']);
        }

        self::assertSame(0, AccountRecovery::query()->count());

        // And the database does not take one either, whoever writes it.
        $this->expectException(QueryException::class);
        AccountRecovery::query()->create([
            ...array_diff_key(self::form($owner), ['user_id' => 0]),
            'user_id' => $owner->id, 'opened_by' => $owner->id, 'state' => AccountRecovery::READY, 'second_person_because' => [],
            'usable_from' => now(), 'stands_until' => now()->addDay(),
        ]);
    }

    /** @return array<string, array{0: list<string>, 1: bool, 2: string}> what they hold, whether they own it, and why two people are asked */
    public static function privileged(): array
    {
        return [
            'the owner' => [[], true, PrivilegedAccount::OWNER],
            'an administrator' => [[Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_USERS], false, PrivilegedAccount::ADMINISTERS],
            'somebody else who may recover accounts' => [self::MAY_RECOVER, false, PrivilegedAccount::ADMINISTERS],
            'whoever approves' => [[Permissions::LEGAL_APPROVE_ACTIONS], false, PrivilegedAccount::APPROVES],
            'whoever reaches more' => [[Permissions::SALES_VIEW], false, PrivilegedAccount::MORE_THAN_YOU],
        ];
    }

    /** @param  list<string>  $holds */
    #[Test]
    #[DataProvider('privileged')]
    public function a_privileged_account_takes_a_second_person(array $holds, bool $isOwner, string $because): void
    {
        [$opener, $opening] = $this->administrator();
        [$subject, $subjects] = $this->somebody($holds, $isOwner);

        // The one who could agree is the one it is about, or nobody.
        $this->by($this->confirmed($opening), 'POST', '/admin/recoveries', self::form($subject))
            ->assertUnprocessable()->assertJsonFragment(['code' => 'nobody_to_approve']);

        [$second, $seconds] = $this->administrator();
        $answer = $this->opened($opening, $subject);
        $answer->assertJsonPath('data.state.code', AccountRecovery::WAITING)->assertJsonMissingPath('meta.link');
        self::assertContains($because, array_column($answer->json('data.second_person_because'), 'code'));

        $id = $answer->json('data.id');
        $digest = $answer->json('data.digest');
        $agree = fn (string $as, ?string $seen = null) => $this->by($this->confirmed($as), 'POST', "/admin/recoveries/{$id}/approval", ['seen_digest' => $seen ?? $digest]);

        // No link before that, not for whoever opened it and not for the other one.
        $this->by($this->confirmed($opening), 'POST', "/admin/recoveries/{$id}/link")->assertJsonPath('problems', ['waits_for_second_person']);
        $agree($opening)->assertUnprocessable()->assertJsonPath('requested_by', $opener->name);
        $this->by($subjects, 'GET', '/auth/me')->assertUnauthorized();

        [, $outsider] = $this->somebody([Permissions::ADMIN_VIEW]);
        $agree($outsider)->assertForbidden();

        $agree($seconds, str_repeat('0', 64))->assertUnprocessable()->assertJsonPath('problems', ['digest_mismatch']);
        $this->by($seconds, 'POST', "/admin/recoveries/{$id}/approval", ['seen_digest' => $digest])->assertOk()->assertJsonPath('data.state.code', AccountRecovery::READY);

        // Agreeing used the confirmation up as opening does, and it makes no link for them.
        self::assertFalse(StrongReauthentication::isFresh($this->rowOf($seconds)));
        $this->by($this->confirmed($seconds), 'POST', "/admin/recoveries/{$id}/link")->assertJsonPath('problems', ['only_who_opened_it']);

        $link = $this->by($this->confirmed($opening), 'POST', "/admin/recoveries/{$id}/link")->assertCreated();
        self::assertSame(64, strlen(self::wordIn($link)));

        $entry = AuditLog::query()->where('action', 'admin.account_recovery_approved')->sole();
        self::assertSame([(int) $second->id, (string) $subject->id], [(int) $entry->user_id, $entry->subject_id]);
        self::assertNotSame((int) $opener->id, (int) $entry->user_id);
    }

    /** An account the opener made, or whose password they gave, is one they could agree with themselves. */
    #[Test]
    public function whoever_agrees_is_nobody_the_opener_can_sign_in_as(): void
    {
        [$opener, $opening] = $this->administrator();
        [$owner, $owners] = $this->somebody(isOwner: true);
        [$second, $seconds] = $this->administrator();
        $second->forceFill(['created_by' => $opener->id])->save();

        // Nobody else could agree, so it does not begin, and an owner is told that these two are one.
        $others = fn () => $this->by($owners, 'GET', '/admin/recoveries')->assertOk()->json('meta.others_who_can');
        $this->by($this->confirmed($opening), 'POST', '/admin/recoveries', self::form($owner))
            ->assertUnprocessable()->assertJsonFragment(['code' => 'nobody_to_approve']);
        self::assertSame(1, $others());

        $this->administrator();
        self::assertSame(3, $others());
        $answer = $this->opened($opening, $owner);
        $id = $answer->json('data.id');

        $this->by($seconds, 'GET', "/admin/recoveries/{$id}")->assertOk()
            ->assertJsonPath('data.may.answer', true)
            ->assertJsonPath('data.may.agree', false)
            ->assertJsonPath('data.no_agreement_because.code', TwoPeople::THEY_MADE_YOUR_ACCOUNT);
        $this->by($this->confirmed($seconds), 'POST', "/admin/recoveries/{$id}/approval", ['seen_digest' => $answer->json('data.digest')])
            ->assertUnprocessable()->assertJsonPath('problems', [TwoPeople::THEY_MADE_YOUR_ACCOUNT]);

        // A no lets nobody in, so it is theirs to say.
        $this->by($seconds, 'POST', "/admin/recoveries/{$id}/refusal", ['seen_digest' => $answer->json('data.digest')])
            ->assertOk()->assertJsonPath('data.state.code', AccountRecovery::REFUSED);
    }

    #[Test]
    public function a_right_for_one_company_takes_a_second_person_as_well(): void
    {
        [$owner] = $this->somebody(isOwner: true);
        [$subject] = $this->somebody();
        $because = static fn (): array => app(PrivilegedAccount::class)->because($subject->refresh(), $owner);

        self::assertSame([], $because());

        // It has not begun, and whoever has the account by then has it.
        $given = UserCompanyPermission::query()->create([
            'user_id' => $subject->id,
            'permission_id' => Permission::query()->where('key', Permissions::LEGAL_APPROVE_CLOSING)->value('id'),
            'company_id' => Company::query()->value('id'),
            'granted_by' => $owner->id,
            'purpose' => 'The closing of one company',
            'starts_at' => now()->addDay(),
        ]);
        self::assertSame([PrivilegedAccount::APPROVES], $because());

        $given->update(['revoked_at' => now(), 'revoked_reason' => 'Somebody else does it']);
        self::assertSame([], $because());
    }

    #[Test]
    public function saying_no_ends_it_and_opens_the_account_again(): void
    {
        [, $opening] = $this->administrator();
        [$owner] = $this->somebody(isOwner: true);
        [, $seconds] = $this->administrator();
        $answer = $this->opened($opening, $owner);
        Reauthentication::stamp($this->rowOf($seconds));

        $this->by($seconds, 'POST', '/admin/recoveries/'.$answer->json('data.id').'/refusal', ['seen_digest' => $answer->json('data.digest')])
            ->assertOk()->assertJsonPath('data.state.code', AccountRecovery::REFUSED);

        self::assertNull($owner->refresh()->recovering_since);
        self::assertTrue($owner->hasTwoFactorEnabled());
    }

    /** What an approval was given for is what is carried out. */
    #[Test]
    public function a_recovery_that_was_changed_after_it_was_agreed_to_makes_no_link(): void
    {
        [, $opening] = $this->administrator();
        [$owner] = $this->somebody(isOwner: true);
        [, $seconds] = $this->administrator();
        $answer = $this->opened($opening, $owner);
        $id = $answer->json('data.id');
        $this->by($this->confirmed($seconds), 'POST', "/admin/recoveries/{$id}/approval", ['seen_digest' => $answer->json('data.digest')])->assertOk();

        AccountRecovery::query()->findOrFail($id)->update(['password_mode' => AccountRecovery::SET]);

        $this->by($this->confirmed($opening), 'POST', "/admin/recoveries/{$id}/link")->assertUnprocessable()->assertJsonMissingPath('meta.link');
    }

    #[Test]
    public function the_question_to_the_second_person_stands_in_no_list_of_approvals(): void
    {
        [, $opening] = $this->administrator();
        [$owner] = $this->somebody(isOwner: true);
        $this->administrator();
        $id = $this->opened($opening, $owner)->json('data.id');

        self::assertSame(0, Approval::query()->count());
        self::assertSame(1, DB::table('approvals')->count());
        $request = (int) DB::table('approvals')->value('id');

        [, $reader] = $this->somebody(array_keys(Permissions::catalogue()));
        // The answer also says which kinds of request there are at all, and this is one of them.
        self::assertNotContains(ApprovalOperation::ACCOUNT_RECOVER, array_column($this->by($reader, 'GET', '/legal/approvals')->assertOk()->json('data'), 'operation'));
        $this->by($reader, 'GET', "/legal/approvals/{$request}")->assertNotFound();
        $this->by($this->confirmed($reader), 'POST', "/legal/approvals/{$request}/approval", ['seen_digest' => str_repeat('0', 64)])->assertNotFound();
        self::assertSame(AccountRecovery::WAITING, AccountRecovery::query()->findOrFail($id)->state);
    }

    // ------------------------------------------------------------------ how often and how soon

    #[Test]
    public function an_account_is_recovered_three_times_in_a_week_and_ten_are_opened_in_a_day(): void
    {
        [$administrator, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        for ($i = 0; $i < RecoveryTerms::OPENED_PER_PERSON; $i++) {
            app(Recoveries::class)->withdraw(AccountRecovery::query()->findOrFail($this->opened($token, $subject)->json('data.id')), $administrator);
        }

        $again = fn () => $this->by($this->confirmed($token), 'POST', '/admin/recoveries', self::form($subject));
        $again()->assertUnprocessable()->assertJsonPath('problems', ['opened_too_often']);

        for ($i = RecoveryTerms::OPENED_PER_PERSON; $i < RecoveryTerms::OPENED_PER_ADMINISTRATOR; $i++) {
            $this->opened($token, $this->somebody()[0]);
        }

        [$oneMore] = $this->somebody();
        $this->by($this->confirmed($token), 'POST', '/admin/recoveries', self::form($oneMore))->assertUnprocessable()->assertJsonPath('problems', ['you_opened_too_many']);

        $this->travel(RecoveryTerms::PER_PERSON_DAYS)->days();
        $again()->assertCreated();
        // One at a time, all the same.
        $again()->assertUnprocessable()->assertJsonPath('problems', ['already_open']);
    }

    #[Test]
    public function people_can_be_made_to_wait_longer_and_never_less(): void
    {
        [, $token] = $this->administrator();
        [, $owner] = $this->somebody(isOwner: true);
        [$subject] = $this->somebody();
        $set = function (string $by, int $minutes, int $privileged) {
            Reauthentication::stamp($this->rowOf($by));

            return $this->by($by, 'PUT', '/admin/recoveries/terms', ['wait_minutes' => $minutes, 'wait_minutes_privileged' => $privileged]);
        };

        $set($token, 60, 240)->assertForbidden();
        $set($owner, RecoveryTerms::LEAST_WAIT - 1, 240)->assertUnprocessable();
        $set($owner, 60, RecoveryTerms::LEAST_WAIT_PRIVILEGED - 1)->assertUnprocessable();
        $set($owner, 60, 240)->assertOk()->assertJsonPath('data.wait_minutes', 60);

        $this->freezeTime();
        self::assertEquals(CarbonImmutable::now()->addHour()->startOfSecond(), CarbonImmutable::parse($this->opened($token, $subject)->json('data.usable_from')));

        // Whatever somebody wrote into the settings by hand.
        self::assertSame(RecoveryTerms::LEAST_WAIT, RecoveryTerms::of(['wait_minutes' => 0, 'wait_minutes_privileged' => 0])->wait);
        self::assertSame(RecoveryTerms::LEAST_WAIT_PRIVILEGED, RecoveryTerms::of(['wait_minutes' => 'none'])->waitPrivileged);
    }

    #[Test]
    public function another_link_replaces_the_one_before_and_there_are_five(): void
    {
        [, $token] = $this->administrator();
        [$subject] = $this->somebody();
        [$recovery, $first] = $this->withALink($token, $subject);
        $make = fn () => $this->by($this->confirmed($token), 'POST', "/admin/recoveries/{$recovery->id}/link");

        $second = self::wordIn($make()->assertCreated());
        $this->by(null, 'POST', '/auth/recovery/look', ['token' => $first])->assertNotFound();
        $this->by(null, 'POST', '/auth/recovery/look', ['token' => $second])->assertOk();

        for ($i = 2; $i < RecoveryTerms::LINKS_AT_MOST; $i++) {
            $make()->assertCreated();
        }

        $make()->assertUnprocessable()->assertJsonPath('problems', ['links_used_up']);
    }

    /** One that was forgotten keeps nobody out. */
    #[Test]
    public function a_recovery_nobody_finished_ends_by_itself(): void
    {
        [, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $before = $subject->two_factor_secret;
        [$recovery] = $this->withALink($token, $subject);

        $this->artisan('premier:expire-account-recoveries')->assertSuccessful();
        self::assertTrue($recovery->refresh()->isOpen());

        $this->travelTo(CarbonImmutable::parse($recovery->stands_until)->addMinute());
        $this->artisan('premier:expire-account-recoveries --dry-run')->assertSuccessful();
        self::assertTrue($recovery->refresh()->isOpen());
        $this->artisan('premier:expire-account-recoveries')->assertSuccessful();

        self::assertSame(AccountRecovery::EXPIRED, $recovery->refresh()->state);
        self::assertSame([null, null, null, null], [$recovery->link_hash, $recovery->session_hash, $recovery->new_secret, $recovery->new_password]);
        self::assertNull($subject->refresh()->recovering_since);
        self::assertSame($before, $subject->two_factor_secret);
    }

    /** A password somebody else gives them would prove nothing about who has the link. */
    #[Test]
    public function nobody_gives_the_account_another_password_meanwhile(): void
    {
        [, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $this->opened($token, $subject);
        [, $owner] = $this->somebody(isOwner: true);
        Reauthentication::stamp($this->rowOf($owner));

        $this->by($owner, 'PUT', "/admin/users/{$subject->id}/password", ['password' => 'Another-Password-1!'])
            ->assertConflict()->assertJsonPath('error', 'account_in_recovery');
        self::assertSame($subject->password, User::query()->findOrFail($subject->id)->password);

        // Nor by closing it and bringing it back, which gives it one as well.
        $this->by($owner, 'DELETE', "/admin/users/{$subject->id}")->assertOk();
        $this->by($owner, 'POST', "/admin/users/{$subject->id}/restore")->assertConflict()->assertJsonPath('error', 'account_in_recovery');
        self::assertTrue(User::onlyTrashed()->whereKey($subject->id)->exists());
    }

    /** What they sign in with is how they stop it, and what they may do is why one person or two had to agree. */
    #[Test]
    public function nothing_of_the_account_changes_while_it_is_recovered(): void
    {
        [, $token] = $this->administrator();
        [$subject] = $this->somebody();
        $id = $this->opened($token, $subject)->json('data.id');
        [, $owner] = $this->somebody(isOwner: true);
        Reauthentication::stamp($this->rowOf($owner));
        $change = fn (array $sent) => $this->by($owner, 'PATCH', "/admin/users/{$subject->id}", $sent);
        $stands = static fn (): array => [
            $subject->refresh()->only(['name', 'email', 'username', 'role_id']),
            $subject->companies()->count(),
            $subject->permissionOverrides()->count(),
        ];
        $before = $stands();

        foreach ([
            'name' => 'Somebody Else',
            'email' => 'somebody.else@premier-dash.test',
            'username' => 'somebody.else',
            'role_id' => Role::query()->where('key', Roles::MANAGER)->value('id'),
            'company_ids' => [Company::query()->value('id')],
            'permission_overrides' => [['key' => Permissions::SALES_VIEW, 'granted' => true]],
        ] as $field => $other) {
            $change([$field => $other])->assertConflict()->assertJsonPath('error', 'account_in_recovery')
                ->assertJsonPath('message_ar', __('account_recovery.account_waits', locale: 'ar'));
            self::assertSame($before, $stands(), $field);
        }

        // A form that leaves all of it as it was is saved, and an account can be turned off at any time.
        $change(['name' => $subject->name, 'email' => $subject->email, 'role_id' => $subject->role_id, 'company_ids' => [], 'timezone' => 'Asia/Dubai'])->assertOk();
        $change(['is_active' => false])->assertOk();
        self::assertSame($before, $stands());

        $this->by($this->confirmed($token), 'POST', "/admin/recoveries/{$id}/withdrawal")->assertOk();
        $change(['email' => 'somebody.else@premier-dash.test'])->assertOk();
    }
}
