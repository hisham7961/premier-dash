<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §8 of the subsystem document names the permissions the routes actually carry.
 *
 * §27 narrowed every subscription endpoint to `sales.view_subscriptions`, declared on the route
 * prefix with each route keeping its own grant on top, and the API table in
 * `docs/v3/SUBSCRIPTION_INTELLIGENCE.md` was not updated with them: it went on giving the pre-§27
 * answer, which is a problem because §9 of that same document is the reference the permission
 * matrix is cross-checked against. Nothing was wrongly granted or refused — the enforcement was
 * right and tested — but a reader working out which role may open the screen was told the wrong
 * thing.
 *
 * So the table is read here and compared with the router, which is the only thing that decides.
 * Mechanical on purpose: the defect was a document drifting from code nobody re-read beside it,
 * and the guard against that is a test that reads both.
 *
 * It is deliberately NOT a test of the gates themselves. `SubscriptionInsightTest` and
 * `SubscriptionHistoryTest` prove a reader holding each grant can or cannot reach each endpoint;
 * this only proves the document says what those tests prove.
 */
final class SubscriptionDocPermissionTest extends TestCase
{
    private const DOC = 'docs/v3/SUBSCRIPTION_INTELLIGENCE.md';

    /**
     * Endpoint name → the permission keys §8 claims for it.
     *
     * @return array<string, list<string>>
     */
    private function documented(): array
    {
        $path = dirname(__DIR__, 3).'/../'.self::DOC;
        self::assertFileExists($path, self::DOC.' is the subsystem document this test is about');

        $rows = [];

        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            if (! preg_match('/^\|\s*`GET (\w+)`\s*\|(.*?)\|/', $line, $match)) {
                continue;
            }

            preg_match_all('/`([a-z_]+\.[a-z_]+)`/', $match[2], $keys);
            $rows[$match[1]] = $keys[1];
        }

        return $rows;
    }

    /**
     * Endpoint name → the permission keys the router enforces, in order.
     *
     * @return array<string, list<string>>
     */
    private function enforced(): array
    {
        $found = [];

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_contains($route->uri(), 'analytics/subscriptions/')) {
                continue;
            }

            $keys = [];

            foreach ($route->gatherMiddleware() as $middleware) {
                // Either spelling: the router reports the alias `permission:key` until the
                // aliases are resolved, and the resolved class name afterwards.
                if (is_string($middleware) && preg_match('/(?:EnsurePermission|^permission):(.+)$/', $middleware, $match)) {
                    $keys[] = $match[1];
                }
            }

            // `dashboard.view` is on every authenticated route in the application and is not what
            // this table is about.
            $found[basename($route->uri())] = array_values(array_diff($keys, ['dashboard.view']));
        }

        return $found;
    }

    #[Test]
    public function every_permission_the_document_names_is_on_the_route_it_names(): void
    {
        $documented = $this->documented();
        $enforced = $this->enforced();

        self::assertNotSame([], $documented, '§8 must still list the endpoints in a table this can read');
        self::assertSame(
            array_keys($enforced),
            array_keys($documented),
            'the document lists exactly the subscription endpoints the router serves',
        );

        foreach ($documented as $endpoint => $documentedKeys) {
            sort($documentedKeys);
            $enforcedKeys = $enforced[$endpoint];
            sort($enforcedKeys);

            self::assertSame(
                $enforcedKeys,
                $documentedKeys,
                "§8 states the permissions for `GET {$endpoint}` as "
                .(implode(' + ', $documentedKeys) ?: '(none)').'; the router enforces '
                .(implode(' + ', $enforcedKeys) ?: '(none)'),
            );
        }
    }
}
