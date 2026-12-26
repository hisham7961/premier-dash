<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Domain\Access\Permissions;
use App\Domain\Navigation\DrilldownRegistry;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\EnterpriseSwitchRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * What the metric catalogue says about where a figure can be opened.
 *
 * A figure's `drilldown` is a bare id; the map served beside it is how a client resolves one. The
 * map is filtered by the target's own permission, and that filtering is the point: a reader who may
 * see revenue but not invoices should get the figure and no link, rather than a link that answers
 * 403 on click. A dead link is worse than no link — it tells the reader there is something there
 * and that they are not allowed it, which is a disclosure in itself, and it makes the figure look
 * broken rather than the permission look deliberate.
 */
final class DrilldownCatalogueTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    #[Test]
    public function a_reader_with_everything_is_offered_every_target(): void
    {
        // Its helper makes a person without rights, and everybody of a test has one role: first the company, then the reader.
        $company = $this->legalEntity(Company::query()->withoutGlobalScopes()->findOrFail($this->companyId));
        $user = $this->userWithEverything([$this->companyId]);
        $served = fn (): array => array_keys($this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk()->json('meta.drilldowns'));

        // What a center told is offered where that center is on for a company of theirs.
        self::assertSame(array_values(array_diff(array_keys(DrilldownRegistry::all()), ['told_facts'])), $served());

        AppSetting::set('enterprise.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => null, 'reason' => null], 'enterprise');
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $company->id, 'is_on' => true, 'turned_at' => now()]);
        self::assertSame(array_keys(DrilldownRegistry::all()), $served());
    }

    #[Test]
    public function each_target_carries_what_a_client_needs_to_open_it(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        $orders = $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk()->json('meta.drilldowns.orders');

        self::assertSame('api.v1.orders.index', $orders['route']);
        self::assertSame('api.v1.orders.show', $orders['detail_route']);
        self::assertSame(Permissions::SALES_VIEW, $orders['permission']);
        self::assertTrue($orders['ranged']);
        self::assertSame('commercial_partner_odoo_id', $orders['filters']['customer']);
        self::assertSame('product_id', $orders['filters']['product']);
    }

    /** The case the filtering exists for. */
    #[Test]
    public function a_reader_who_may_not_open_invoices_is_not_offered_the_link(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW, Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $served = $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk()->json('meta.drilldowns');

        self::assertArrayHasKey('orders', $served, 'a sales reader can open orders');
        self::assertArrayNotHasKey('invoices', $served);
        self::assertArrayNotHasKey('payments', $served);
        self::assertArrayNotHasKey('purchase-orders', $served);
    }

    /**
     * A reader may hold a figure and not its destination, and the response has to be coherent
     * about that: the figure is there, its `drilldown` still names a target, and the target is
     * simply not in the map. The client renders the figure without a link; nothing is hidden and
     * nothing is promised.
     */
    #[Test]
    public function a_figure_whose_target_is_closed_is_still_served_with_its_target_named(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW, Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $body = $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk()->json();

        $offered = [];

        foreach ($body['data'] as $metric) {
            if ($metric['drilldown'] !== null) {
                $offered[$metric['drilldown']] = true;
            }
        }

        self::assertNotSame([], $offered, 'a sales reader is offered no figure with a drilldown at all');

        foreach (array_keys($offered) as $target) {
            self::assertTrue(
                DrilldownRegistry::valid($target),
                "a figure this reader may see opens into `{$target}`, which is not a registered target",
            );
        }
    }

    #[Test]
    public function the_target_with_no_record_page_says_so_rather_than_guessing_one(): void
    {
        $user = $this->userWithEverything([$this->companyId]);

        $stock = $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk()->json('meta.drilldowns.stock');

        self::assertNull($stock['detail_route'], 'a quant is not a document an owner opens');
        self::assertFalse($stock['ranged'], 'a balance has no period to carry');
    }
}
