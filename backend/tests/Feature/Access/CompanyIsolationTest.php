<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A company's records must never reach someone who was not granted that company.
 *
 * This is the single most consequential boundary in the platform: the owner's two businesses
 * have different staff, and a sales figure crossing between them is not a bug that gets filed,
 * it is a confidence that gets broken. So the tests here check the boundary from several
 * directions — the default scope, an explicit request for a forbidden company, a direct lookup
 * by id, and a user granted nothing at all.
 */
final class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private int $firstId;

    private int $secondId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();

        $this->firstId = $first->id;
        $this->secondId = $second->id;

        foreach ([[$first->id, 'S-FIRST-1', '1000'], [$second->id, 'S-SECOND-1', '2000']] as [$companyId, $name, $amount]) {
            SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => crc32($name),
                'company_id' => $companyId,
                'name' => $name,
                'partner_name' => 'A Customer',
                'date_order' => CarbonImmutable::now()->subDay(),
                'state' => 'sale',
                'currency_code' => 'KWD',
                'amount_untaxed' => $amount,
                'amount_tax' => '0',
                'amount_total' => $amount,
                'company_currency_code' => 'KWD',
                'amount_untaxed_company' => $amount,
                'amount_total_company' => $amount,
            ]);
        }
    }

    #[Test]
    public function a_user_granted_one_company_sees_only_that_company(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId]);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        $response->assertOk();
        $numbers = array_column($response->json('data'), 'number');

        self::assertSame(['S-FIRST-1'], $numbers);
        self::assertSame([$this->firstId], $response->json('meta.company_scope'));
    }

    #[Test]
    public function asking_for_a_company_you_were_not_granted_does_not_widen_the_scope(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId]);

        $response = $this->actingAs($user)->getJson("/api/v1/orders?companies={$this->secondId}");

        // The requested set intersects the permitted set; it never replaces it. Asking only for
        // a forbidden company leaves nothing to show, which is the correct empty answer rather
        // than an error that confirms the company exists.
        $response->assertOk();
        self::assertSame([], $response->json('data'));
        self::assertSame([], $response->json('meta.company_scope'));
    }

    #[Test]
    public function asking_for_both_companies_still_yields_only_the_granted_one(): void
    {
        // Allowed to combine, so the request is not refused for that reason: what is being
        // tested here is the intersection, and the permission to combine is not a grant of
        // access to a company. Without it the request would 403 before the intersection ran,
        // which would pass this test for the wrong reason.
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->firstId],
        );

        $response = $this->actingAs($user)
            ->getJson("/api/v1/orders?companies={$this->firstId},{$this->secondId}");

        $response->assertOk();
        self::assertSame(['S-FIRST-1'], array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function fetching_another_companys_order_by_id_is_a_404_not_a_403(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId]);
        $other = SalesOrder::withoutGlobalScopes()->where('name', 'S-SECOND-1')->firstOrFail();

        // 404, deliberately: a 403 would confirm that the record exists and belongs to a
        // company this person is not in, which is itself information.
        $this->actingAs($user)->getJson("/api/v1/orders/{$other->id}")->assertNotFound();
    }

    #[Test]
    public function a_user_granted_no_companies_sees_nothing_at_all(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], []);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        // Fails closed. An unscoped query that returned everything would be the worst possible
        // default, so the scope resolves to a condition that matches no rows.
        $response->assertOk();
        self::assertSame([], $response->json('data'));
        self::assertSame(0, $response->json('meta.total'));
    }

    #[Test]
    public function the_owner_sees_every_company_without_being_granted_them_individually(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        // `companies=all`, because since V3 §7 a request that names nothing lands on ONE
        // company — the owner's included. What this test is about is that the owner needs no
        // per-company grant to reach every company, not what happens when nobody chose; that
        // is `ScopeSelectionTest`'s subject.
        $response = $this->actingAs($owner)->getJson('/api/v1/orders?companies=all');

        $response->assertOk();
        $numbers = array_column($response->json('data'), 'number');

        sort($numbers);
        self::assertSame(['S-FIRST-1', 'S-SECOND-1'], $numbers);
    }

    #[Test]
    public function totals_are_scoped_too_not_just_the_rows(): void
    {
        // A list that filters correctly but counts globally still leaks: "1 of 2 results" tells
        // you another record exists.
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId]);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        self::assertSame(1, $response->json('meta.total'));
    }
}
