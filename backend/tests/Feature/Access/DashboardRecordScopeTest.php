<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Dashboards\DashboardLayout;
use App\Domain\Dashboards\WidgetKind;
use App\Models\Company;
use App\Models\Dashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a dashboard RECORD may name, as opposed to what it may answer — V3 §4 and §5.
 *
 * `DashboardBuilderTest` covers the layout and the renderer: which widgets refuse, and why.
 * The question here is one step earlier and was never asked. `GET /dashboards` filters the
 * list by two predicates — the dashboard's company must be one the reader holds, and so must
 * its Odoo account — while `GET /dashboards/{id}`, `/render` and `/duplicate` asked only
 * `Dashboard::isVisibleTo()`, which is "yours, or shared" and nothing else. A row the list
 * refused to show was therefore readable by naming its id, and `summary()` returns
 * `company.name` and `connection.name`: the owner-given name of a company, and of a second
 * Odoo account, to a reader who holds nothing in it. `duplicate()` then wrote that foreign
 * `odoo_connection_id` into a row of the copier's own.
 *
 * The second half of this file is the plainest kind of defect and the one that was breaking a
 * page: both eager loads named `companies.display_name`, a column that has never existed.
 * Any dashboard whose company the reader DOES hold — the ordinary case, the one the company
 * selector in the builder produces — answered 500 from the list and from the record.
 */
final class DashboardRecordScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    /** @param list<array<string, mixed>> $widgets */
    private function dashboardFor(int $userId, array $widgets = [], array $extra = []): Dashboard
    {
        return Dashboard::create([
            'user_id' => $userId,
            'name' => 'Board '.uniqid(),
            'widgets' => DashboardLayout::validate($widgets),
            'layout_version' => DashboardLayout::VERSION,
            ...$extra,
        ]);
    }

    private function reader(array $companyIds): User
    {
        return $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], $companyIds);
    }

    /**
     * The cross-account case. Two Odoo accounts; a dashboard shared inside the second; a
     * reader who holds a company only in the first. Every record route must refuse, and the
     * refusal is a 404 so the route does not confirm the row exists.
     */
    #[Test]
    public function a_shared_dashboard_in_another_odoo_account_is_not_readable_by_its_id(): void
    {
        [, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $author = $this->userWithEverything([$betaFirst->id]);
        $reader = $this->reader([$alphaFirst->id]);

        $dashboard = $this->dashboardFor($author->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['shared' => true, 'odoo_connection_id' => $beta->id]);

        // The list already refused it. The record routes did not.
        self::assertSame([], $this->actingAs($reader)->getJson('/api/v1/dashboards')
            ->assertOk()->json('data'));

        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id)->assertNotFound();
        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')->assertNotFound();
        $this->actingAs($reader)->postJson('/api/v1/dashboards/'.$dashboard->id.'/duplicate')->assertNotFound();
    }

    /**
     * The company twin of the case above. The widget already refused with `no_company_in_scope`;
     * the header did not, and the header is where the name is.
     */
    #[Test]
    public function a_shared_dashboard_about_a_company_the_reader_does_not_hold_is_not_readable_by_its_id(): void
    {
        [, $first, $second] = $this->seedCompanies();

        $author = $this->userWithEverything([$first->id, $second->id]);
        $reader = $this->reader([$first->id]);

        $dashboard = $this->dashboardFor($author->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['shared' => true, 'company_id' => $second->id]);

        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id)->assertNotFound();
        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')->assertNotFound();
        $this->actingAs($reader)->postJson('/api/v1/dashboards/'.$dashboard->id.'/duplicate')->assertNotFound();
    }

    /**
     * A dashboard pinned to a company the reader DOES hold but is not currently looking at is
     * a different question, and must still open — the row-level check reads the grant, and
     * narrowing to the current selection is the renderer's job. This is the case that proves
     * the fix above narrowed nothing it should not have.
     */
    #[Test]
    public function a_shared_dashboard_about_a_held_company_outside_the_current_selection_still_opens(): void
    {
        [, $first, $second] = $this->seedCompanies();

        $author = $this->userWithEverything([$first->id, $second->id]);
        $reader = $this->reader([$first->id, $second->id]);

        $dashboard = $this->dashboardFor($author->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['shared' => true, 'company_id' => $second->id]);

        $widgets = $this->actingAs($reader)
            ->getJson('/api/v1/dashboards/'.$dashboard->id.'/render?companies='.$first->id)
            ->assertOk()
            ->json('data.widgets');

        self::assertSame(
            'no_company_in_scope',
            $widgets[0]['state'],
            'the row opens because the company is granted; the widget refuses because it is not selected',
        );
    }

    /**
     * The renderer's own rule, kept reachable. A dashboard's company is a filter: it narrows
     * against the reader's scope and never widens it. The row-level check above reads the
     * grant, so the way to reach this is the reader's OWN dashboard pinned to a company their
     * grant no longer covers — which is what a withdrawn grant leaves behind.
     */
    #[Test]
    public function a_dashboard_about_a_company_the_reader_does_not_hold_shows_them_nothing(): void
    {
        [, $first, $second] = $this->seedCompanies();

        $reader = $this->reader([$first->id]);

        $dashboard = $this->dashboardFor($reader->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['company_id' => $second->id]);

        $widgets = $this->actingAs($reader)
            ->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')
            ->assertOk()
            ->json('data.widgets');

        self::assertSame('no_company_in_scope', $widgets[0]['state']);
        self::assertArrayNotHasKey('rows', $widgets[0]);
    }

    /**
     * Duplicating is the one act on somebody else's dashboard that writes a row, so the
     * foreign ids must not survive the copy even if the row-level check above were ever
     * loosened. `company_id` already went through the guard; `odoo_connection_id` did not.
     */
    #[Test]
    public function duplicating_does_not_persist_a_company_or_an_account_the_copier_does_not_hold(): void
    {
        [, $alphaFirst, $alphaSecond, $beta] = $this->seedTwoConnections();

        $author = $this->userWithEverything([$alphaFirst->id, $alphaSecond->id]);
        $copier = $this->reader([$alphaFirst->id]);

        // Shared, pinned to nothing the row-level check would refuse, but carrying a
        // connection id the copier holds nothing in. (Reachable because the author may share
        // a dashboard whose connection they hold and the copier's grant may then be narrower
        // than it was — the stored row is not re-checked when a grant changes.)
        $dashboard = $this->dashboardFor($author->id, [], ['shared' => true]);
        $dashboard->forceFill(['odoo_connection_id' => $beta->id])->save();

        $this->actingAs($copier)->postJson('/api/v1/dashboards/'.$dashboard->id.'/duplicate')
            ->assertNotFound();

        // And the same row with no connection, which the copier may open: the company travels
        // only if it is theirs.
        $open = $this->dashboardFor($author->id, [], ['shared' => true]);
        $open->forceFill(['company_id' => $alphaSecond->id])->save();

        $this->actingAs($copier)->postJson('/api/v1/dashboards/'.$open->id.'/duplicate')
            ->assertNotFound();

        self::assertSame(
            0,
            Dashboard::query()->where('user_id', $copier->id)->count(),
            'nothing the copier may not open became a row of theirs',
        );
    }

    /**
     * `lar-dashboard-company-eager-load-names-a-missing-column`: the ordinary case. A
     * dashboard whose company the reader holds, read back through both routes. Both eager
     * loads named `display_name`; the column is `display_name_override`, and Postgres answers
     * the select with an error, so the list and the record both returned 500.
     */
    #[Test]
    public function a_dashboard_pinned_to_a_held_company_reads_back_with_its_display_name(): void
    {
        [, $first] = $this->seedCompanies();

        $first->forceFill(['display_name_override' => 'Premier Kuwait'])->save();

        $user = $this->userWithEverything([$first->id]);
        $dashboard = $this->dashboardFor($user->id, [], ['company_id' => $first->id]);

        $this->actingAs($user)->getJson('/api/v1/dashboards')
            ->assertOk()
            ->assertJsonPath('data.0.company.name', 'Premier Kuwait');

        $this->actingAs($user)->getJson('/api/v1/dashboards/'.$dashboard->id)
            ->assertOk()
            ->assertJsonPath('data.company.name', 'Premier Kuwait');

        // And with no override, where `displayName()` falls back to the name: the fallback is
        // only reachable if the override column was actually loaded.
        $second = Company::query()->where('id', $first->id)->first();
        $second?->forceFill(['display_name_override' => null])->save();

        $this->actingAs($user)->getJson('/api/v1/dashboards/'.$dashboard->id)
            ->assertOk()
            ->assertJsonPath('data.company.name', 'First Company');
    }
}
