<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Engagement;
use App\Http\Middleware\KeepAdvisersToTheirEngagement;
use App\Http\Support\AdviserDoors;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\TestCase;

/**
 * Every route of this platform, walked up to by somebody from outside the business.
 *
 * They are engaged with everything an engagement can open, which is the widest any adviser will ever
 * be. What does not answer them does not answer any adviser, and a route added tomorrow is walked up
 * to on the day it is added.
 */
final class AdviserDoorsBoundaryTest extends TestCase
{
    use EngagesAnAdviser;
    use RefreshDatabase;

    /** What an address can be filled with. One of these fits every place there is in one. */
    private const FITS = ['1', '1:1', 'x', 'json', '2026'];

    #[Test]
    public function nothing_but_what_is_written_down_answers_somebody_from_outside(): void
    {
        $this->seedPermissions();
        $this->withoutMiddleware(ThrottleRequests::class);
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Lantern Holding', 'country_code' => 'KW']);
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $entity, [
            'areas' => Engagement::AREAS, 'may_take_copies' => true,
            'opens_accounting' => true, 'opens_payroll' => true, 'opens_owners' => true, 'opens_privileged' => true,
        ]);

        // As a session reads them: an account just made lacks the columns the database fills in itself.
        $adviser = User::query()->findOrFail($adviser->id);

        $answered = [];
        $asked = 0;

        foreach ($this->behindASignIn() as $route) {
            if (AdviserDoors::headingOf($route->getName()) !== null) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $answer = $this->actingAs($adviser)->json($verb, $this->addressOf($route));
                $asked++;

                if ($answer->status() !== 403 || $answer->json('error') !== 'outside_engagement') {
                    $answered[] = $verb.' '.$route->uri().' answered '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 160);
                }
            }
        }

        self::assertSame([], $answered, 'These answer an adviser and are not written down in AdviserDoors.');
        self::assertGreaterThan(700, $asked);
    }

    /** A name that no longer belongs to a route is a door nobody would notice was moved. */
    #[Test]
    public function what_is_written_down_is_there_and_reads(): void
    {
        self::assertSame(Engagement::AREAS, AdviserDoors::areas(), 'an engagement can name a part that opens nothing');

        foreach (AdviserDoors::named() as $name) {
            $route = Route::getRoutes()->getByName($name);
            self::assertNotNull($route, $name.' is open to advisers and is no route');

            // Making a file to take away writes one down, and an engagement allows that apart.
            if (AdviserDoors::headingOf($name) !== AdviserDoors::ACCOUNT && ! AdviserDoors::givesACopy($name)) {
                self::assertSame(['GET'], array_values(array_diff($route->methods(), ['HEAD'])), $name.' changes something and is open to advisers outside their own pages');
            }
        }

        // Every other write an adviser can make is on the pages made for them.
        foreach ($this->behindASignIn() as $route) {
            if (AdviserDoors::headingOf($route->getName()) === AdviserDoors::WORK) {
                self::assertStringStartsWith('api/v1/legal/portal/', $route->uri());
            }
        }
    }

    /** The list is only as good as what asks it, and that has to be on every route somebody signs in for. */
    #[Test]
    public function every_route_behind_a_sign_in_asks_whose_engagement_it_is(): void
    {
        $unasked = array_filter(
            $this->behindASignIn(),
            static fn (RoutingRoute $route): bool => ! in_array(KeepAdvisersToTheirEngagement::class, Route::gatherRouteMiddleware($route), true),
        );

        self::assertSame([], array_values(array_map(static fn (RoutingRoute $route): string => $route->uri(), $unasked)));
    }

    /**
     * An account comes from somebody here: one of the administration's, or an invitation, which is
     * sent by a person with that permission.
     */
    #[Test]
    public function no_route_without_a_session_makes_an_account(): void
    {
        $this->seedPermissions();
        $this->withoutMiddleware(ThrottleRequests::class);
        $before = User::query()->withTrashed()->count();
        $everything = [
            'name' => 'Somebody New', 'username' => 'somebody.new', 'email' => 'somebody.new@example.test', 'role' => 'external_accountant', 'role_id' => 1,
            'password' => 'Lantern-Harbour-2026', 'password_confirmation' => 'Lantern-Harbour-2026', 'token' => str_repeat('a', 64), 'device_name' => 'fixture',
            'identifier' => 'somebody.new', 'login' => 'somebody.new', 'provider' => 'google', 'id_token' => 'a.b.c', 'code' => '000000',
        ];
        $public = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || $this->isBehindASignIn($route)) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $answer = $this->json($verb, $this->addressOf($route), $everything);
                self::assertFalse($answer->isSuccessful(), $verb.' '.$route->uri().' let somebody in who holds nothing');
                $public++;
            }
        }

        self::assertGreaterThan(5, $public);
        self::assertSame($before, User::query()->withTrashed()->count());

        // The one address that invites somebody asks who is asking.
        $this->postJson('/api/v1/legal/advisors', $everything)->assertUnauthorized();
        self::assertSame($before, User::query()->withTrashed()->count());
    }

    /** @return list<RoutingRoute> */
    private function behindASignIn(): array
    {
        return array_values(array_filter(
            iterator_to_array(Route::getRoutes(), false),
            fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/') && $this->isBehindASignIn($route),
        ));
    }

    private function isBehindASignIn(RoutingRoute $route): bool
    {
        return array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'auth:')) !== [];
    }

    private function addressOf(RoutingRoute $route): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', function (array $place) use ($route): string {
            $pattern = $route->wheres[$place[1]] ?? null;

            foreach (self::FITS as $value) {
                if ($pattern === null || preg_match('/^(?:'.$pattern.')$/', $value) === 1) {
                    return $value;
                }
            }

            self::fail($route->uri().' takes something none of these fit: '.$pattern);
        }, $route->uri());
    }
}
