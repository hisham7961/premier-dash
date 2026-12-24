<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Http\Middleware\EnforceGuardrail;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRecentAuthentication;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every address of the strategic center that changes something takes a right to do so, and a yes takes the
 * password again and passes the guardrails. The addresses come from the router, so a new one is held to it.
 */
final class ActsOfTheCenterTest extends TestCase
{
    private const NAMES = 'api.v1.strategy.companies.';

    /** Those for which reading the center is enough at the door, and why. */
    private const ASKS_NO_MORE_AT_THE_DOOR = [
        'What one reader keeps for themselves: that something was seen, how they are told, an address to come back to' => [
            'inbox.mark', 'office.briefs.acknowledge', 'office.settings.update', 'views.store', 'views.destroy', 'board_sessions.mark', 'board_sessions.unmark',
        ],
        'A meeting of ones own. What it reads and what it writes down ask for their rights one by one' => [
            'office.meetings.open', 'office.meetings.end', 'office.meetings.reports.store',
        ],
        'The right is that of the record behind it, which is looked up first' => [
            'requests.approve', 'requests.refuse', 'requests.withdraw', 'bridges.tasks.update', 'bridges.tasks.assign',
        ],
    ];

    /** The rights with which something is decided for a company or for everybody. */
    private const SERIOUS = ['strategy.approve', 'strategy.administer', 'strategy.manage_research'];

    /** Acts that need one of them and ask for no password, and why. */
    private const ASKS_NO_PASSWORD = [
        'Asks for a yes. The yes is given with a password' => ['companies.budgets.ask'],
        'Says no, takes back or ends. Nothing comes into force' => [
            'companies.budgets.end', 'companies.budgets.refuse', 'companies.budgets.withdraw', 'companies.officer.mandates.withdraw', 'companies.opportunities.moves.refuse', 'companies.plans.end', 'companies.plans.versions.refuse',
        ],
        'Which public pages are read and when. Nothing is paid by it, and what is refused to everybody stays refused' => [
            'center.sources.browser.look', 'center.sources.lists.store', 'center.sources.lists.update', 'center.sources.lists.destroy', 'center.sources.pause',
            'center.sources.sites.store', 'center.sources.sites.update', 'center.sources.sites.standing', 'companies.research_pause.update',
        ],
        'Has a page translated out of a budget somebody approved' => ['center.sources.pages.translate'],
        'Lets the officer rest. To let it go on takes the password' => ['companies.officer.pause', 'companies.officer.stop'],
        'Says whether something that was learned still holds' => ['companies.lessons.review'],
    ];

    #[Test]
    public function every_act_takes_a_right_beside_that_to_read(): void
    {
        $without = [];

        foreach (self::acts() as $name => $route) {
            if (array_diff(self::rights($route), ['strategy.view']) === []) {
                $without[] = $name;
            }
        }

        $known = array_map(static fn (string $one): string => self::NAMES.$one, array_merge(...array_values(self::ASKS_NO_MORE_AT_THE_DOOR)));
        self::assertEqualsCanonicalizing($known, $without, 'Name the permission the new one takes, or say here why reading is enough.');
    }

    #[Test]
    public function a_yes_takes_the_password_again_and_passes_the_guardrails(): void
    {
        $found = 0;

        foreach (self::acts() as $name => $route) {
            if (preg_match('/\bapprove$/', $name) !== 1) {
                continue;
            }

            $found++;
            $asks = app('router')->gatherRouteMiddleware($route);
            self::assertContains(EnsureRecentAuthentication::class, $asks, $name);
            self::assertNotEmpty(array_filter($asks, static fn (mixed $one): bool => is_string($one) && str_starts_with($one, EnforceGuardrail::class.':approval.grant')), $name.' passes the guardrails by');
        }

        self::assertGreaterThanOrEqual(4, $found);
    }

    #[Test]
    public function whatever_is_decided_with_a_serious_right_takes_the_password_or_says_why_it_does_not(): void
    {
        $without = [];

        foreach (self::acts() as $name => $route) {
            if (array_intersect(self::rights($route), self::SERIOUS) !== [] && ! in_array(EnsureRecentAuthentication::class, app('router')->gatherRouteMiddleware($route), true)) {
                $without[] = substr($name, strlen('api.v1.strategy.'));
            }
        }

        self::assertEqualsCanonicalizing(array_merge(...array_values(self::ASKS_NO_PASSWORD)), $without);
    }

    /** @return array<string, RoutingRoute> by name */
    private static function acts(): array
    {
        $acts = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/strategy/') && array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                $name = $route->getName();
                self::assertNotNull($name, $route->uri().' has no name');
                $acts[$name] = $route;
            }
        }

        self::assertGreaterThan(150, count($acts), 'The addresses were not found, so this reads nothing.');

        return $acts;
    }

    /** @return list<string> */
    private static function rights(RoutingRoute $route): array
    {
        $rights = [];

        foreach (app('router')->gatherRouteMiddleware($route) as $asks) {
            if (is_string($asks) && str_starts_with($asks, EnsurePermission::class.':')) {
                $rights = [...$rights, ...preg_split('/[|,]/', substr($asks, strlen(EnsurePermission::class) + 1)) ?: []];
            }
        }

        return array_values(array_unique($rights));
    }
}
