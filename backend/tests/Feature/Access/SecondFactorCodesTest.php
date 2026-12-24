<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\TwoFactor;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\RecoversAccounts;
use Tests\TestCase;

/**
 * A code of the second factor is an attempt, at every door that takes one.
 *
 * A wrong one counts as a wrong password does, wherever it was typed, and a right one is good once. What
 * replaces the authenticator takes it: switching it off, and new recovery codes.
 */
final class SecondFactorCodesTest extends TestCase
{
    use RecoversAccounts;
    use RefreshDatabase;

    private const WRONG = '000000';

    private User $person;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->travelTo('2026-11-02 09:00:00');

        [$this->person, $this->token] = $this->somebody();
    }

    /** What the authenticator shows half a minute later, which is accepted already. */
    private function theNextCode(): string
    {
        $authenticator = app(Google2FA::class);

        return $authenticator->oathTotp((string) $this->person->refresh()->two_factor_secret, $authenticator->getTimestamp() + 1);
    }

    /** As far as the code. */
    private function attempt(): string
    {
        return (string) $this->by(null, 'POST', '/auth/login', [
            'email' => $this->person->email, 'password' => self::PASSWORD, 'device_name' => 'a browser',
        ])->assertOk()->json('challenge_token');
    }

    /** @param  array<string, string>  $with */
    private function answer(string $attempt, array $with): TestResponse
    {
        return $this->by(null, 'POST', '/auth/login/two-factor', ['challenge_token' => $attempt] + $with);
    }

    /** @param  array<string, string>  $with */
    private function stop(array $with): TestResponse
    {
        return $this->by(null, 'POST', '/auth/recovery/contest', $with + ['email' => $this->person->email, 'password' => self::PASSWORD]);
    }

    /** @return list<string> recovery codes that work */
    private function recoveryCodes(): array
    {
        $codes = app(TwoFactor::class)->generateRecoveryCodes();
        $this->person->forceFill(['two_factor_recovery_codes' => $codes['hashed']])->save();

        return $codes['plain'];
    }

    #[Test]
    public function new_recovery_codes_take_the_password_and_the_second_factor(): void
    {
        [$old] = $this->recoveryCodes();
        $ask = fn (array $with): TestResponse => $this->by($this->token, 'POST', '/auth/two-factor/recovery-codes', $with);

        $ask([])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $ask(['current_password' => self::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('code')->assertJsonMissingPath('recovery_codes');
        $ask(['current_password' => self::PASSWORD, 'code' => self::WRONG])->assertUnprocessable()->assertJsonValidationErrors('code')->assertJsonMissingPath('recovery_codes');
        self::assertCount(8, $this->person->refresh()->two_factor_recovery_codes, 'the ones before still stand');

        $new = $ask(['current_password' => self::PASSWORD, 'code' => $this->codeOf($this->person)])->assertOk()->json('recovery_codes');
        self::assertCount(8, $new);

        // One of the new ones answers for the authenticator too, and none of the old ones does.
        $this->travel(1)->minutes();
        $ask(['current_password' => self::PASSWORD, 'recovery_code' => $old])->assertUnprocessable()->assertJsonValidationErrors('recovery_code');
        $ask(['current_password' => self::PASSWORD, 'recovery_code' => $new[0]])->assertOk();
        $this->by($this->token, 'GET', '/auth/me')->assertOk()->assertJsonPath('user.security.recovery_codes_left', 8);

        self::assertSame(
            [['recovery_codes', 'totp'], ['recovery_codes', 'recovery_code']],
            AuditLog::query()->where('action', 'auth.2fa_failed')->orderBy('id')->get()->map(static fn (AuditLog $row): array => [$row->context['purpose'], $row->context['reason']])->all(),
        );
    }

    #[Test]
    public function wrong_codes_at_the_sign_in_lock_the_account_and_every_attempt_begun_before(): void
    {
        $begun = $this->attempt();

        foreach (range(1, 4) as $try) {
            $this->answer($this->attempt(), ['code' => self::WRONG])->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->travel(20)->seconds();
        }
        self::assertSame(4, $this->person->refresh()->failed_login_count, 'signing in again as far as the code starts nothing afresh');

        $locked = $this->answer($this->attempt(), ['code' => self::WRONG])->assertStatus(423)->assertJsonPath('error', 'account_locked');
        self::assertStringContainsString('900', (string) $locked->json('message_ar'));

        // The right one now, over an attempt from before.
        $this->answer($begun, ['code' => $this->codeOf($this->person)])->assertStatus(423)->assertJsonMissingPath('token');

        $this->travel(16)->minutes();
        $this->answer($this->attempt(), ['code' => $this->codeOf($this->person)])->assertOk()->assertJsonStructure(['token']);
        self::assertSame(0, $this->person->refresh()->failed_login_count);
    }

    #[Test]
    public function the_right_password_alone_ends_no_run_of_wrong_codes(): void
    {
        $ask = fn (string $code): TestResponse => $this->by($this->token, 'POST', '/auth/reauthenticate', ['password' => self::PASSWORD, 'code' => $code]);

        foreach (range(1, 3) as $try) {
            $ask(self::WRONG)->assertUnprocessable()->assertJsonValidationErrors('code');
            // The password was right each time, here and there.
            $this->by($this->token, 'POST', '/auth/two-factor/begin', ['current_password' => self::PASSWORD])->assertConflict();
            $this->travel(1)->minutes();
        }
        self::assertSame(3, $this->person->refresh()->failed_login_count);

        $ask($this->codeOf($this->person))->assertOk();
        self::assertSame(0, $this->person->refresh()->failed_login_count, 'both together do');
    }

    /** @return array<string, array{string}> */
    public static function doors(): array
    {
        return ['at the sign-in' => ['sign in'], 'in a session' => ['confirm'], 'where a recovery is stopped' => ['stop']];
    }

    #[Test]
    #[DataProvider('doors')]
    public function a_code_is_good_once_wherever_it_was_typed(string $first): void
    {
        $code = $this->codeOf($this->person);

        $taken = match ($first) {
            'sign in' => $this->answer($this->attempt(), ['code' => $code]),
            'confirm' => $this->by($this->token, 'POST', '/auth/reauthenticate', ['password' => self::PASSWORD, 'code' => $code]),
            'stop' => $this->stop(['code' => $code])->assertJsonPath('data.stopped', false),
        };
        $taken->assertOk();

        $this->answer($this->attempt(), ['code' => $code])->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'That code was used a moment ago. Wait for the next one.');
        $this->by($this->token, 'POST', '/auth/reauthenticate', ['password' => self::PASSWORD, 'code' => $code, 'strong' => true])->assertUnprocessable();
        $this->stop(['code' => $code])->assertUnprocessable();

        self::assertSame(0, $this->person->refresh()->failed_login_count, 'whoever types it again is not guessing');

        $this->answer($this->attempt(), ['code' => $this->theNextCode()])->assertOk();
    }

    #[Test]
    public function a_code_is_read_in_the_digits_of_either_keyboard_and_is_one_code_in_both(): void
    {
        $typed = static fn (string $code): string => str_replace(range('0', '9'), mb_str_split('٠١٢٣٤٥٦٧٨٩'), $code);
        $code = $this->codeOf($this->person);

        $this->answer($this->attempt(), ['code' => $typed($code)])->assertOk();
        $this->answer($this->attempt(), ['code' => $code])->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'That code was used a moment ago. Wait for the next one.');

        [$recovery] = $this->recoveryCodes();
        $this->answer($this->attempt(), ['recovery_code' => $typed($recovery)])->assertOk();
        self::assertSame(0, $this->person->refresh()->failed_login_count);
    }

    #[Test]
    public function the_stop_counts_wrong_codes_and_tells_a_locked_account_nothing_while_nobody_recovers_it(): void
    {
        [$recovery] = $this->recoveryCodes();

        foreach ([['code' => self::WRONG], ['recovery_code' => 'AAAAA-BBBBB'], ['code' => self::WRONG], ['password' => 'something else', 'code' => self::WRONG], ['code' => self::WRONG]] as $wrong) {
            $this->travel(1)->minutes();
            $refused = $this->stop($wrong)->assertUnprocessable();
        }
        self::assertTrue($this->person->refresh()->isLocked());

        $right = $this->stop(['recovery_code' => $recovery])->assertUnprocessable();
        self::assertSame($refused->getContent(), $right->getContent());
        self::assertCount(8, $this->person->refresh()->two_factor_recovery_codes, 'it was not looked at');
    }

    #[Test]
    public function one_that_is_locked_still_stops_a_recovery(): void
    {
        [, $administrator] = $this->administrator();
        $this->opened($administrator, $this->person);
        $this->person->refresh()->forceFill(['failed_login_count' => 5, 'locked_until' => now()->addMinutes(15)])->save();

        $code = $this->codeOf($this->person);
        $this->stop(['code' => $code])->assertOk()->assertJsonPath('data.stopped', true);

        // Their own door is open again, and what stopped it opens nothing.
        $this->answer($this->attempt(), ['code' => $code])->assertUnprocessable();
    }

    #[Test]
    public function a_recovery_code_is_good_once_for_two_who_read_the_list_together(): void
    {
        [$one, $two] = $this->recoveryCodes();
        $codes = app(TwoFactor::class);
        [$here, $there] = [$this->person->fresh(), $this->person->fresh()];

        self::assertTrue($codes->consumeRecoveryCode($here, $one));
        self::assertFalse($codes->consumeRecoveryCode($there, $one));
        self::assertTrue($codes->consumeRecoveryCode($there, $two));
        self::assertSame([7, 6], [$codes->remainingRecoveryCodes($here), $codes->remainingRecoveryCodes($there)]);

        // Saving what somebody still holds of the account brings none of them back.
        $there->forceFill(['last_login_at' => now()])->save();
        self::assertFalse($codes->consumeRecoveryCode($this->person->fresh(), $one));
        self::assertFalse($codes->consumeRecoveryCode($this->person->fresh(), $two));
        self::assertCount(6, $this->person->fresh()->two_factor_recovery_codes);
    }

    #[Test]
    public function attempts_that_arrive_together_count_together(): void
    {
        $each = array_map(fn (): User => $this->person->fresh(), range(1, 5));

        foreach ($each as $attempt) {
            $attempt->registerFailedLogin();
        }

        self::assertTrue($each[4]->isLocked());
        self::assertTrue($this->person->fresh()->isLocked());
    }
}
