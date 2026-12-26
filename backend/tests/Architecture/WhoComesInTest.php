<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** The platform is one company's own: nobody signs themselves up, nothing in it is sold, and an account is made by somebody who may. */
final class WhoComesInTest extends TestCase
{
    /** What answers without a session. Each of the first takes a secret somebody was handed, and the last are the pages themselves. */
    private const OPEN = [
        'api.v1.auth.login', 'api.v1.auth.login.federated', 'api.v1.auth.login.two-factor',
        'api.v1.auth.invitation.look', 'api.v1.auth.invitation.accept',
        'api.v1.auth.recovery.look', 'api.v1.auth.recovery.begin', 'api.v1.auth.recovery.enrolment', 'api.v1.auth.recovery.finish', 'api.v1.auth.recovery.contest',
        'api.v1.hooks.knock',
        'api.v1.outside.room.show', 'api.v1.outside.room.read', 'api.v1.outside.room.take',
        'outside.invitation', 'outside.recover', 'outside.stop', 'outside.room',
        'legal.privacy', 'sanctum.csrf-cookie', 'app', 'up',
    ];

    /** Where an account is written: by whoever manages accounts, for an adviser who was invited, for the first owner, and in the place of practice, which is taken back. */
    private const MAKES_ACCOUNTS = [
        'app/Http/Controllers/Api/V1/Admin/UserAdminController.php', 'app/Domain/Access/AdviserInvitations.php', 'app/Console/Commands/CreateOwner.php', 'app/Domain/Workforce/Academy/Place/PlaceOfPractice.php',
    ];

    #[Test]
    public function what_answers_without_a_session_is_a_closed_list(): void
    {
        $open = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! array_any($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && (str_starts_with($one, 'auth:') || $one === 'auth'))) {
                $open[] = $route->getName() ?? $route->uri();
            }
        }

        // The queue's own pages ask their own gate, which `PrivilegedAccountTest` holds.
        self::assertTrue(Gate::has('viewHorizon'));
        self::assertEqualsCanonicalizing(self::OPEN, array_values(array_filter(array_unique($open), static fn (string $one): bool => ! str_starts_with($one, 'horizon.'))));
    }

    #[Test]
    public function an_account_is_made_only_where_somebody_answers_for_it(): void
    {
        $makes = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php')->contains('/\bUser::(?:query\(\)->)?(?:create|forceCreate|firstOrCreate|updateOrCreate)\(|\(new User\)->(?:givePassword|fill|forceFill)\(|(\$\w+) = new User;[\s\S]*\1->[^;]*save\(/') as $file) {
            $makes[] = 'app/'.str_replace('\\', '/', $file->getRelativePathname());
        }

        self::assertEqualsCanonicalizing(self::MAKES_ACCOUNTS, $makes);
    }

    #[Test]
    public function nothing_here_is_sold(): void
    {
        $sells = '/\b(?:sign-?up|registration-plan|checkout|billing|pricing-plans|trial-period|coupon)s?\b/i';
        self::assertSame([], array_values(array_filter(array_map(static fn (Route $route): string => $route->uri(), app('router')->getRoutes()->getRoutes()), static fn (string $uri): bool => preg_match($sells, $uri) === 1)));

        $read = static fn (string $path): string => (string) file_get_contents(base_path($path));
        preg_match_all('/^            "name": "([^"]+)"/m', $read('composer.lock'), $ofTheServer);
        preg_match_all('#^\s+"node_modules/([^"]+)"#m', $read('package-lock.json'), $ofTheWeb);
        preg_match_all('/^  (\w+):$/m', $read('../mobile/pubspec.lock'), $ofThePhone);
        foreach (['server' => $ofTheServer[1], 'web' => $ofTheWeb[1], 'phone' => $ofThePhone[1]] as $where => $packages) {
            self::assertGreaterThan(40, count($packages), $where);
            self::assertSame([], array_values(preg_grep('/cashier|stripe|paddle|braintree|paypal|purchase|myfatoorah|tap-payment|lemonsqueezy|billing/i', $packages) ?: []), $where);
        }
    }
}
