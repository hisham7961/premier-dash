<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Http\Support\AddressedCompanies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A permission given for one company is judged by the company the address names.
 *
 * An address nobody can tell that of is judged by whatever its reader has chosen to look at, and they
 * choose that themselves. So an address added tomorrow for such a permission says whose it is, or is
 * written down here with what keeps it right.
 */
final class AddressesSayWhoseTheyAreTest extends TestCase
{
    use RefreshDatabase;

    /** Addresses that cost a permission given for one company and name neither a company nor a record of one. */
    private const NAME_NOBODY = [
        'POST legal/filings' => 'the duty in its body is looked for among the companies the permission is judged over',
        'GET legal/modules/{module}/stays' => 'every legal entity in view is asked about',
        'GET legal/tax-registrations' => 'a list over the companies it names, and the permission is needed for every one of them',
        'GET legal/tax-settlements' => 'a list over the companies it names, and the permission is needed for every one of them',
        'GET tax/settings' => 'a list of companies that leaves out each its reader may not read',
        'GET ledger/entry-lines' => 'a list over the chosen companies: the permission is needed for all of them, and each kind of line for the company the line is of',
        'GET tax/consistency' => 'one figure over the chosen companies, and the permission is needed for all of them',
    ];

    #[Test]
    public function an_address_that_costs_a_permission_given_for_one_company_says_whose_it_is(): void
    {
        $silent = [];
        $told = 0;

        foreach (Route::getRoutes() as $route) {
            if (! self::costsAPermissionGivenByCompany($route)) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                AddressedCompanies::of(self::calledWithNoughts($route, $verb)) === null
                    ? $silent[] = $verb.' '.str_replace('api/v1/', '', $route->uri())
                    : $told++;
            }
        }

        self::assertGreaterThan(60, $told);
        self::assertSame([], array_values(array_diff($silent, array_keys(self::NAME_NOBODY))),
            'nothing says whose these are, so a permission held for one company opens them for another. Add the record to AddressedCompanies');
        self::assertSame([], array_values(array_diff(array_keys(self::NAME_NOBODY), $silent)), 'these say whose they are by now, or cost no such permission');
    }

    /** A table without an owner would answer "nobody's", and nothing given for a company would ever open it. */
    #[Test]
    public function every_record_an_address_can_name_says_which_company_it_belongs_to(): void
    {
        self::assertNotSame([], AddressedCompanies::tables());

        foreach (array_unique(AddressedCompanies::tables()) as $table) {
            self::assertTrue(Schema::hasTable($table), "there is no table {$table}");
            self::assertTrue(Schema::hasColumn($table, 'legal_entity_id') || Schema::hasColumn($table, 'company_id'), "{$table} does not say whose its rows are");
        }
    }

    private static function costsAPermissionGivenByCompany(RoutingRoute $route): bool
    {
        foreach ($route->gatherMiddleware() as $entry) {
            if (is_string($entry) && str_starts_with($entry, 'permission:')
                && array_intersect(explode('|', substr($entry, strlen('permission:'))), Permissions::givenByCompany()) !== []) {
                return true;
            }
        }

        return false;
    }

    /** The address as it is called, with a nought for every number in it. */
    private static function calledWithNoughts(RoutingRoute $route, string $verb): RoutingRoute
    {
        return $route->bind(Request::create('/'.(string) preg_replace('/\{\w+\??\}/', '0', $route->uri()), $verb));
    }
}
