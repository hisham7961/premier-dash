<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * Every address under a part of the interface, taken from the router, so one added tomorrow is knocked
 * on tomorrow.
 */
trait KnocksOnDoors
{
    /** @return list<array{0: string, 1: string, 2: RoutingRoute}> the verb, the address with something in each of its places, and the route */
    private static function doorsUnder(string ...$parts): array
    {
        $doors = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || array_filter($parts, static fn (string $part): bool => str_starts_with(substr($route->uri(), 7), $part)) === []) {
                continue;
            }

            // The number 1, a year, a month, a letter, a kind of file, a view of the connectivity center, one of its sources or the first of the words it knows, whichever the route takes: an address it
            // does not answer to is nobody's door, and knocking on it says nothing.
            $address = preg_replace_callback(
                '/\{(\w+)\??\}/',
                static fn (array $part): string => array_values(preg_grep('/^(?:'.($route->wheres[$part[1]] ?? '.+').')$/', ['1', '2026', '2026-03', 'x', 'json', 'integrations.sources_today', 'source:1', 'guard.incident-1', explode('|', trim($route->wheres[$part[1]] ?? '', '()'))[0]]))[0]
                    ?? self::fail($route->uri().' takes a '.$part[1].' this test has none of. Add one.'),
                $route->uri(),
            );

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $doors[] = [$verb, '/'.$address, $route];
            }
        }

        return $doors;
    }

    /** @return list<list<string>> what an address asks for: each of the outer list, and any one of each inner list */
    private static function costsOf(RoutingRoute $route): array
    {
        $costs = [];

        foreach ($route->gatherMiddleware() as $one) {
            if (is_string($one) && str_starts_with($one, 'permission:')) {
                $costs[] = explode('|', substr($one, strlen('permission:')));
            }
        }

        return $costs;
    }
}
