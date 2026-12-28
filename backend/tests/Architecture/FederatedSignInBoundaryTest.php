<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A provider's word is checked in one place, and signs nobody in by itself — V4-OPS.
 *
 * `FederatedSignInTest` proves the behaviour. This holds the shape, because the behaviour can be
 * kept while the shape rots: somebody adding the second provider, or a "link from the phone"
 * route, reaches for the fastest way to read a `sub` out of a JWT, and the fastest way is to
 * base64-decode the middle segment. That code verifies nothing, and nothing in the feature suite
 * fails when it appears — the new route simply has its own, broken verifier.
 *
 * ## What it asserts
 *
 * 1. **Exactly one class decodes a provider token.** Anything else in `app/` that pulls a JWT
 *    apart is, by construction, a second verifier. One of the two will be wrong, and it will be
 *    the new one.
 * 2. **No unauthenticated route beyond the three sign-in endpoints.** The whole V4 and V1 surface
 *    sits behind `auth:sanctum`; a fourth public route is either a mistake or a decision that
 *    deserves to be made on purpose, in front of this list.
 * 3. **Linking is behind `reauth`; signing in and revoking are not.** Three separate judgements,
 *    stated so that reversing any one of them fails here. Creating a way into an account is the
 *    sensitive act; removing one can only narrow access, and making revocation the harder of the
 *    two is how a compromised link stays live while somebody hunts for a password.
 *
 * It is written to FAIL on something new rather than to pass on absence, and it says how many
 * public routes it found, so a reader can tell "checked and clean" from "checked nothing".
 */
class FederatedSignInBoundaryTest extends TestCase
{
    /**
     * The only class that may take a provider's ID token apart.
     */
    private const VERIFIER = 'app/Domain/Access/FederatedToken.php';

    /**
     * Every route this platform answers without a session.
     *
     * Not a pattern — a list. A pattern would quietly admit `auth/login/anything`, which is the
     * shape a new sign-in route takes.
     *
     * @var list<string>
     */
    private const PUBLIC_ROUTES = [
        'api/v1/auth/login',
        'api/v1/auth/login/two-factor',
        'api/v1/auth/login/federated',
        // An invited adviser setting the first password of an account somebody here made for them,
        // with the link they were given. It makes no account and signs nobody in, which
        // AdviserDoorsTest walks up to.
        'api/v1/auth/invitation',
        'api/v1/auth/invitation/look',
        // Somebody here who lost their phone and their recovery codes, with the link an administrator
        // gave them, and somebody saying that they never asked for it. No session comes out of any of
        // them: what they lead to is the sign-in page. RecoveryDoorsTest walks up to each.
        'api/v1/auth/recovery/look',
        'api/v1/auth/recovery/begin',
        'api/v1/auth/recovery/enrolment',
        'api/v1/auth/recovery/finish',
        'api/v1/auth/recovery/contest',
        // Where a provider tells that something changed. What it says is believed for its signature and
        // for nothing else, is at most a reason to look at the source, and is never answered with more
        // than that it arrived. TheDoorForMessagesTest knocks at it as a stranger would.
        'api/v1/hooks/{door}',
        // A room of papers for somebody with a link and no account. The link's secret is the whole of
        // what lets them in, to one room and for as long as both stand, and nothing here signs anybody
        // in. DataRoomDoorsTest tries each of these doors.
        'api/v1/outside/room',
        'api/v1/outside/room/documents/{document}',
        'api/v1/outside/room/documents/{document}/copy',
    ];

    #[Test]
    public function only_one_class_takes_a_provider_token_apart(): void
    {
        $offenders = [];

        foreach ($this->phpFiles(base_path('app')) as $path) {
            $relative = str_replace(base_path().'/', '', $path);

            if ($relative === self::VERIFIER) {
                continue;
            }

            $source = (string) file_get_contents($path);

            // The signature of somebody rolling their own: splitting on the dot that separates a
            // JWT's segments, or reaching for the claim it carries.
            $decodes = preg_match("/explode\(\s*'\.'\s*,\s*\\\$[a-zA-Z_]*[Tt]oken/", $source) === 1
                || preg_match('/base64_decode\([^)]*[Jj][Ww][Tt]/', $source) === 1
                || preg_match("/\\\$(claims|payload)\[\s*'sub'\s*\]/", $source) === 1;

            if ($decodes) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'A second place is reading a provider token apart.',
            'There may be only one verifier: '.self::VERIFIER.'.',
            'A new one checks the signature differently, or not at all, and nothing in the',
            'feature suite fails when it appears.',
        ]));
    }

    #[Test]
    public function nothing_else_is_reachable_without_a_session(): void
    {
        $public = [];

        foreach (Route::getRoutes() as $route) {
            /** @var RoutingRoute $route */
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();

            $guarded = false;

            foreach ($middleware as $entry) {
                if (is_string($entry) && str_starts_with($entry, 'auth:')) {
                    $guarded = true;
                    break;
                }
            }

            if (! $guarded) {
                $public[] = $uri;
            }
        }

        $public = array_values(array_unique($public));
        sort($public);

        $expected = self::PUBLIC_ROUTES;
        sort($expected);

        $this->assertSame($expected, $public, implode("\n", [
            'The set of routes answerable without a session has changed.',
            'Every one of these is reachable by anybody on the internet, so each is a decision',
            'rather than an oversight. If the new one belongs here, add it to PUBLIC_ROUTES',
            'with a reason.',
        ]));

        // Said out loud, so a future reader can tell this checked something.
        $this->assertCount(14, $public);
    }

    #[Test]
    public function creating_a_way_in_costs_the_password_and_removing_one_does_not(): void
    {
        $reauth = fn (string $name): bool => in_array(
            'reauth',
            Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [],
            true,
        );

        // Adding a sign-in method to an account: somebody at an unlocked laptop could otherwise
        // attach their own Google account and keep access for ever, having changed no password.
        $this->assertTrue(
            $reauth('api.v1.auth.federated.store'),
            'Linking a provider account must ask for the password again.',
        );

        // Taking one away can only narrow access.
        $this->assertFalse(
            $reauth('api.v1.auth.federated.destroy'),
            'Removing a link must not be harder than creating one.',
        );

        // And the public sign-in route cannot be behind a session-only middleware, which would
        // make the button unreachable for the very people it is for.
        $this->assertNotContains(
            'reauth',
            Route::getRoutes()->getByName('api.v1.auth.login.federated')?->gatherMiddleware() ?? [],
        );
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
