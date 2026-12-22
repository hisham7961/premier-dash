<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Calls made with a real token, whose password was typed again just now or was not.
 *
 * `actingAs()` signs in without a token, and a route that asks for the password again reads the
 * token. A test written with it would pass or fail for a reason that has nothing to do with the
 * password.
 */
trait SignsInAfresh
{
    /** @param  array<string, mixed>  $body */
    private function callAs(User $user, string $method, string $uri, array $body = [], bool $freshPassword = true): TestResponse
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $token = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $token);
        $token->forceFill(['reauth_confirmed_at' => $freshPassword ? now() : null])->save();

        // The guard remembers whoever it saw last, across calls in one test.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$plain)->json($method, $uri, $body);
    }
}
