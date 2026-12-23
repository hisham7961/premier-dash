<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions as P;
use App\Http\Middleware\EnsurePermission;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Http\Response;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\KnocksOnDoors;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * Each permission of the legal centre, of tax, of a group of companies, of recovering an account and of
 * files a malware scan set aside opens what it says, opens nothing without what it rests on, and is
 * asked for at every address that names it.
 *
 * The addresses come from the router and the permissions from the catalogue, so an address or a
 * permission added tomorrow is tried here tomorrow.
 */
final class PermissionOpensWhatItSaysTest extends TestCase
{
    use KnocksOnDoors;
    use LinksALegalEntity;
    use RefreshDatabase;

    private const PARTS = ['legal/', 'tax/', 'finance/consolidation/', 'admin/recoveries', 'admin/files'];

    /**
     * An address for each permission that needs no more than a company to be asked. One that reads is
     * answered with what it holds. One that writes is sent nothing, and says what is missing.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const OPENS = [
        P::LEGAL_VIEW => ['GET', 'legal/entities'],
        P::LEGAL_MANAGE_ENTITIES => ['POST', 'legal/entities'],
        P::LEGAL_MANAGE_JURISDICTIONS => ['POST', 'legal/jurisdictions'],
        P::LEGAL_MANAGE_OBLIGATIONS => ['POST', 'legal/entities/{entity}/obligations'],
        P::LEGAL_MANAGE_DOCUMENTS => ['POST', 'legal/entities/{entity}/documents'],
        P::LEGAL_APPROVE_ACTIONS => ['POST', 'legal/entities/{entity}/outward/attempts'],
        P::LEGAL_MANAGE_ADVISORS => ['GET', 'legal/advisors'],
        P::LEGAL_MANAGE_SETTINGS => ['GET', 'legal/settings'],
        P::LEGAL_VIEW_FINANCIAL_EXPOSURE => ['GET', 'legal/entities/{entity}/legal-cost-entries'],
        P::LEGAL_VIEW_SENSITIVE_PARTIES => ['GET', 'legal/entities/{entity}/sanctions-runs'],
        P::TAX_VIEW_REGISTRATIONS => ['GET', 'legal/entities/{entity}/tax-registrations'],
        P::TAX_VIEW_EXPOSURE => ['GET', 'legal/entities/{entity}/tax-adjustments?company_id={company}&from=2026-11-01&to=2026-11-30'],
        P::TAX_PREPARE_CALCULATIONS => ['POST', 'legal/entities/{entity}/tax-workings'],
        P::TAX_PREPARE_RETURNS => ['POST', 'legal/filings'],
        P::FINANCE_VIEW_CONSOLIDATION => ['GET', 'finance/consolidation/groups'],
        P::FINANCE_PREPARE_CONSOLIDATION => ['POST', 'finance/consolidation/groups'],
        P::ADMIN_RECOVER_ACCOUNTS => ['GET', 'admin/recoveries'],
        P::ADMIN_DECIDE_FILES => ['GET', 'admin/files'],
    ];

    private Company $company;

    /** @var array<string, User> */
    private array $readers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
    }

    /** With everything else in hand, and with the permission itself in hand and nothing it rests on. */
    #[Test]
    public function no_address_opens_without_each_permission_it_names(): void
    {
        // No record stands behind these addresses. One that names a record would say that it is not there
        // before it asked for anything.
        $this->withoutMiddleware([ThrottleRequests::class, SubstituteBindings::class]);
        $tried = 0;

        foreach (self::doorsUnder(...self::PARTS) as [$verb, $uri, $route]) {
            foreach (self::costsOf($route) as $anyOf) {
                $this->assertClosed($this->everythingBut($anyOf), $verb, $uri, 'without '.implode(' or ', $anyOf));
                $restsOn = array_map(P::parentsOf(...), $anyOf);

                if (! in_array([], $restsOn, true)) {
                    $this->assertClosed($this->everythingBut(array_merge(...$restsOn)), $verb, $uri, 'with '.implode(' or ', $anyOf).' and without what it rests on');
                }

                $tried++;
            }
        }

        self::assertGreaterThan(1000, $tried);
    }

    #[Test]
    public function an_address_opens_to_whoever_holds_what_it_names_and_nothing_else(): void
    {
        $entity = $this->legalEntity($this->company);

        foreach (self::OPENS as $permission => [$verb, $address]) {
            $uri = '/api/v1/'.strtr($address, ['{entity}' => (string) $entity->id, '{company}' => (string) $this->company->id]);
            $named = array_map(
                static fn (array $anyOf): string => in_array($permission, $anyOf, true) ? $permission : $anyOf[0],
                self::costsOf(Route::getRoutes()->match(HttpRequest::create($uri, $verb))),
            );
            self::assertContains($permission, $named, $uri.' does not ask for '.$permission);

            $holder = $this->userWith(self::withWhatTheyRestOn($named), [$this->company->id]);
            self::assertSame($verb === 'GET' ? 200 : 422, $this->actingAs($holder)->json($verb, $uri)->status(), $verb.' '.$uri.' to whoever holds '.implode(' and ', $named));
        }
    }

    #[Test]
    public function whoever_holds_a_permission_and_what_it_rests_on_is_let_through_and_nobody_with_half_of_it(): void
    {
        $permissions = array_values(array_filter(P::all(), static fn (string $key): bool => preg_match('/^legal\.|^tax\.|^finance\.\w+_consolidation$|^admin\.recover_accounts$|^admin\.decide_files$/', $key) === 1));
        self::assertGreaterThan(25, count($permissions));

        foreach ($permissions as $permission) {
            $whole = self::withWhatTheyRestOn([$permission]);
            self::assertTrue($this->letsThrough($whole, $permission), implode(' and ', $whole).' does not open '.$permission);

            foreach (count($whole) > 1 ? $whole : [] as $one) {
                self::assertFalse($this->letsThrough(array_values(array_diff($whole, [$one])), $permission), $permission.' opens without '.$one);
            }
        }
    }

    // ------------------------------------------------------------------

    private function assertClosed(User $reader, string $verb, string $uri, string $how): void
    {
        $answer = $this->actingAs($reader)->json($verb, $uri);

        self::assertSame(403, $answer->status(), "{$verb} {$uri} {$how}");
        // The refusal of a permission, and not the password that is asked for behind it.
        self::assertSame('http_error', $answer->json('error'), "{$verb} {$uri} {$how}");
    }

    /** @param  list<string>  $held */
    private function letsThrough(array $held, string $permission): bool
    {
        $holder = $this->userWith($held, [$this->company->id]);
        $request = HttpRequest::create('/api/v1/legal/entities');
        $request->setUserResolver(static fn (): User => $holder);

        try {
            return app(EnsurePermission::class)->handle($request, static fn (): Response => new Response('in'), $permission)->getContent() === 'in';
        } catch (HttpException $refused) {
            self::assertSame(403, $refused->getStatusCode());

            return false;
        }
    }

    /** @param  list<string>  $permissions */
    private function everythingBut(array $permissions): User
    {
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        return $this->readers[implode(' ', $permissions)] ??= $this->userWith(array_values(array_diff(P::all(), $permissions)), [$this->company->id]);
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string> the same and, for each that rests on others, the first of those
     */
    private static function withWhatTheyRestOn(array $permissions): array
    {
        $held = array_values(array_unique($permissions));

        for ($i = 0; $i < count($held); $i++) {
            $restsOn = P::parentsOf($held[$i]);

            if ($restsOn !== [] && array_intersect($restsOn, $held) === []) {
                $held[] = $restsOn[0];
            }
        }

        return $held;
    }
}
