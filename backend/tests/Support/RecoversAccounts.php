<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Access\TwoFactor;
use App\Models\AccountRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

/**
 * People with a second factor and a real session, and somebody let back in by one of them.
 *
 * Real tokens and not `actingAs`, because a confirmation is written on the token.
 */
trait RecoversAccounts
{
    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private const MAY_RECOVER = [Permissions::ADMIN_VIEW, Permissions::ADMIN_RECOVER_ACCOUNTS];

    /**
     * @param  list<string>  $permissions
     * @return array{0: User, 1: string} the person and their session
     */
    private function somebody(array $permissions = [], bool $isOwner = false): array
    {
        $user = $this->userWith($permissions, isOwner: $isOwner);
        $codes = app(TwoFactor::class)->generateRecoveryCodes();

        $user->forceFill([
            'password' => Hash::make(self::PASSWORD),
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes['hashed'],
        ])->save();

        return [$user->refresh(), $user->createToken('a browser')->plainTextToken];
    }

    /** @return array{0: User, 1: string} */
    private function administrator(): array
    {
        return $this->somebody(self::MAY_RECOVER);
    }

    /** @param  array<string, mixed>  $sent */
    private function by(?string $token, string $method, string $uri, array $sent = []): TestResponse
    {
        // One application answers every request of a test, and the guard keeps the first person it met.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api/v1'.$uri, $sent, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    /** The password and a code, given a moment ago. */
    private function confirmed(string $token): string
    {
        Reauthentication::stamp($this->rowOf($token));
        StrongReauthentication::stamp($this->rowOf($token));

        return $token;
    }

    private function rowOf(string $token): PersonalAccessToken
    {
        return PersonalAccessToken::findToken($token) ?? self::fail('that session is over');
    }

    private function codeOf(User|string $whose): string
    {
        return app(Google2FA::class)->getCurrentOtp($whose instanceof User ? (string) $whose->refresh()->two_factor_secret : $whose);
    }

    /**
     * @param  array<string, mixed>  $but
     * @return array<string, mixed>
     */
    private static function form(User $for, array $but = []): array
    {
        return $but + [
            'user_id' => $for->id,
            'identity_method' => 'recognised',
            'identity_channel' => 'video_call',
            'identity_checked' => 'Seen on a call that I started myself',
            'reason' => 'The telephone was lost on a journey',
            'password_mode' => AccountRecovery::CONFIRM,
        ];
    }

    /** @param  array<string, mixed>  $but */
    private function opened(string $token, User $for, array $but = []): TestResponse
    {
        return $this->by($this->confirmed($token), 'POST', '/admin/recoveries', self::form($for, $but))->assertCreated();
    }

    /** What stands behind the `#` of the link in an answer. */
    private static function wordIn(TestResponse $answer): string
    {
        return Str::after((string) $answer->json('meta.link'), '#');
    }

    /**
     * A recovery whose link works now.
     *
     * @return array{0: AccountRecovery, 1: string, 2: string|null} with the word in its link, and the number that goes
     *                                                              with one where the person chooses a new password
     */
    private function withALink(string $token, User $for, array $but = []): array
    {
        $answer = $this->opened($token, $for, $but);
        $recovery = AccountRecovery::query()->findOrFail($answer->json('data.id'));
        $this->travelTo(CarbonImmutable::parse($recovery->usable_from)->addMinute());

        return [$recovery, self::wordIn($answer), $answer->json('meta.spoken_number')];
    }
}
