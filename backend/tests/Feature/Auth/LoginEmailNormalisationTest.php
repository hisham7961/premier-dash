<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Access\Permissions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two halves of the e-mail round trip agree about case.
 *
 * `UserAdminController` writes `mb_strtolower($data['email'])` when it creates or renames an
 * account (:162, :245), and the sign-in handler compared the address exactly as typed. So an
 * owner whose address is stored `owner@example.test` and who types `Owner@example.test` — which
 * is what an iPhone keyboard offers, and what a password manager filling a field it has
 * capitalised offers — was told their credentials were wrong. Nothing was counted against the
 * account either, so the owner lost the signal that an address-shaped attempt had been made.
 *
 * The fix is on the lookup, not on the comparison: `mb_strtolower` before the `where()`, matching
 * what `store()` writes.
 *
 * ## And it creates no oracle
 *
 * The sign-in handler answers identically for an unknown address and a wrong password, and pays
 * the same bcrypt for both, precisely so that one request per address cannot be used to ask which
 * addresses have accounts here (SEC-06). Normalising the address must not disturb that, so the
 * last case below asserts the unknown-address response is byte-identical to the wrong-password
 * one. A fix that made a wrong-case address answer differently from an unknown one would have
 * traded a small inconvenience for an enumeration oracle.
 */
final class LoginEmailNormalisationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    private const STORED = 'owner@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();

        // The sign-in route is limited per address and per IP, and this file signs in several
        // times from one of each. The limiter has its own tests; a 429 here would be measuring
        // it rather than the lookup.
        RateLimiter::clear('login');
    }

    private function account(): User
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW]);

        $user->forceFill([
            'email' => self::STORED,
            'password' => Hash::make(self::PASSWORD),
        ])->save();

        return $user->refresh();
    }

    /** @return iterable<string, array{string}> */
    public static function casings(): iterable
    {
        yield 'as stored' => [self::STORED];
        yield 'upper case' => ['OWNER@EXAMPLE.TEST'];
        yield 'mixed case' => ['Owner@Example.Test'];
        yield 'the local part capitalised, as a keyboard offers it' => ['Owner@example.test'];
    }

    #[Test]
    #[DataProvider('casings')]
    public function the_same_account_signs_in_whatever_case_the_address_is_typed(string $typed): void
    {
        $this->account();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $typed,
            'password' => self::PASSWORD,
            'device_name' => 'Owner laptop',
        ]);

        $response->assertOk();
        self::assertIsString($response->json('token'), "no token for [{$typed}]: ".$response->getContent());
    }

    #[Test]
    public function a_wrong_case_address_with_a_wrong_password_still_counts_against_the_account(): void
    {
        // The other half of the same bug: the lookup missed, so `registerFailedLogin()` was
        // never reached and the owner's lockout counter did not move for an attempt that had
        // their address in it.
        $user = $this->account();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'OWNER@EXAMPLE.TEST',
            'password' => 'not-the-password',
            'device_name' => 'Somebody else',
        ])->assertStatus(422);

        self::assertSame(1, $user->refresh()->failed_login_count);
    }

    #[Test]
    public function an_unknown_address_is_answered_exactly_as_a_wrong_password_is(): void
    {
        $this->account();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'OWNER@EXAMPLE.TEST',
            'password' => 'not-the-password',
            'device_name' => 'Somebody else',
        ]);

        RateLimiter::clear('login');

        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'Nobody@Example.Test',
            'password' => 'not-the-password',
            'device_name' => 'Somebody else',
        ]);

        self::assertSame($wrongPassword->getStatusCode(), $unknown->getStatusCode());
        self::assertSame(
            $wrongPassword->getContent(),
            $unknown->getContent(),
            'a wrong-case known address must not be distinguishable from an unknown one',
        );
    }

    /** The limit is counted before anything has looked at the shape of what was sent. */
    #[Test]
    public function a_list_where_a_name_or_a_challenge_belongs_is_refused_with_its_field_and_counted(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => ['x'], 'password' => 'x', 'device_name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/login/two-factor', ['challenge_token' => ['x'], 'code' => '123456'])->assertUnprocessable()->assertJsonValidationErrors('challenge_token');

        foreach (range(2, 5) as $again) {
            $this->postJson('/api/v1/auth/login', ['email' => ['x']])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => ['x']])->assertTooManyRequests();
    }
}
