<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The permission a route group declares is the permission the route actually enforces.
 *
 * `Route::prefix(...)->group(...)->middleware('permission:…')` reads as though the group is
 * gated. It is not: the group's closure runs when `group()` is called, so every route inside
 * is registered before the `middleware()` chained after it is ever evaluated, and the
 * declaration is silently discarded.
 *
 * These tests do not inspect the routes file; they sign in as a reader who holds no
 * permission at all and knock on each door.
 */
final class RouteGroupPermissionTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function gatedEndpoints(): array
    {
        return [
            'analytics metrics' => ['/api/v1/analytics/metrics'],
            'analytics dimensions' => ['/api/v1/analytics/dimensions'],
            'analytics coverage' => ['/api/v1/analytics/coverage'],
            'analytics query' => ['/api/v1/analytics/query?metrics[]=revenue'],
            'analytics forecast' => ['/api/v1/analytics/forecast?metric=revenue'],
            'statistics catalogue' => ['/api/v1/statistics'],
            'statistics explore' => ['/api/v1/statistics/explore?metrics[]=revenue'],
            'saved analyses' => ['/api/v1/saved-analyses'],
            'reports catalogue' => ['/api/v1/reports'],
            'saved reports' => ['/api/v1/reports/saved'],
            'report schedules' => ['/api/v1/reports/schedules'],
        ];
    }

    #[Test]
    #[DataProvider('gatedEndpoints')]
    public function a_reader_who_holds_no_permission_is_refused(string $uri): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        Sanctum::actingAs($this->userWith([], [$company->id]));

        $this->getJson($uri)->assertForbidden();
    }
}
