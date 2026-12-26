<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboards;

use App\Domain\Access\Permissions;
use App\Domain\Dashboards\DashboardLayout;
use App\Domain\Dashboards\DashboardRenderer;
use App\Domain\Dashboards\DashboardTemplates;
use App\Domain\Dashboards\WidgetKind;
use App\Models\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §38, and the two sentences that decide what has to be true here:
 *
 * > *"Use structured validated configuration. No executable custom JavaScript or SQL.
 * > Revalidate authorization for every widget execution."*
 * > *"Prevent shared dashboards from granting access to restricted companies or metrics."*
 *
 * A dashboard is the one object in this product that one person builds and another opens, so
 * the tests that matter are not about saving and loading. They are about what a layout can
 * carry across that gap — which is a question, and never a company, a permission or a figure.
 */
final class DashboardBuilderTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    /** @param list<array<string, mixed>> $widgets */
    private function dashboardFor(int $userId, array $widgets, array $extra = []): Dashboard
    {
        return Dashboard::create([
            'user_id' => $userId,
            'name' => 'Board '.uniqid(),
            'widgets' => DashboardLayout::validate($widgets),
            'layout_version' => DashboardLayout::VERSION,
            ...$extra,
        ]);
    }

    #[Test]
    public function a_dashboard_can_be_built_from_a_template_and_read_back(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/dashboards', ['name' => 'Mine', 'template' => DashboardTemplates::EXECUTIVE])
            ->assertCreated()
            ->assertJsonPath('data.template', DashboardTemplates::EXECUTIVE)
            // The first dashboard a person makes is the one that opens; they did not ask for a
            // screen that starts empty.
            ->assertJsonPath('data.is_default', true);

        $id = $response->json('data.id');

        self::assertSame(
            count(DashboardTemplates::widgets(DashboardTemplates::EXECUTIVE)),
            count($response->json('data.widgets')),
        );

        $this->actingAs($user)->getJson('/api/v1/dashboards/'.$id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Mine');
    }

    #[Test]
    public function a_widget_naming_something_outside_the_registries_is_refused(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $this->actingAs($user)
            ->postJson('/api/v1/dashboards', [
                'name' => 'Bad',
                'widgets' => [['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['profit_margin_v2']]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_widget');

        $this->actingAs($user)
            ->postJson('/api/v1/dashboards', [
                'name' => 'Bad',
                'widgets' => [['id' => 'w1', 'kind' => 'raw_sql', 'metrics' => ['revenue']]],
            ])
            ->assertStatus(422);
    }

    /**
     * The validator's whole job in one test: what comes out is what the registries name, and
     * everything else somebody put in the payload is gone.
     */
    #[Test]
    public function nothing_a_widget_was_not_asked_for_survives_being_stored(): void
    {
        $clean = DashboardLayout::validate([[
            'id' => 'w1',
            'kind' => WidgetKind::RANKING,
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
            'sort' => 'revenue',
            'limit' => 5,
            // None of the following is part of a widget.
            'sql' => 'select * from invoices',
            'script' => '<script>alert(1)</script>',
            'company_ids' => [1, 2, 3],
            'permission' => 'finance.view_profit',
            'source' => 'https://example.test/steal',
        ]]);

        self::assertCount(1, $clean);
        self::assertSame(
            ['id', 'kind', 'title', 'title_ar', 'width', 'height', 'range', 'metrics', 'dimensions',
                'grain', 'compare', 'tax', 'currency', 'limit', 'sort', 'direction'],
            array_keys($clean[0]),
        );
    }

    #[Test]
    public function a_widget_is_ordered_only_by_a_figure_it_shows(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/dashboards', [
                'name' => 'Odd order',
                'widgets' => [[
                    'id' => 'w1',
                    'kind' => WidgetKind::RANKING,
                    'metrics' => ['revenue'],
                    'dimensions' => ['customer'],
                    'sort' => 'gross_profit',
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_widget');

        self::assertSame(
            ['widgets.0.sort'],
            array_keys($response->json('errors')),
            'the refusal names the control that is wrong, so the builder can mark it',
        );
    }

    /**
     * §38's sharing rule. The reader who opens somebody else's dashboard is authorised again,
     * widget by widget, and the one they may not see says so rather than disappearing — a
     * dashboard that silently dropped it would leave them believing they had the whole picture.
     */
    #[Test]
    public function a_shared_dashboard_refuses_in_place_what_the_reader_may_not_see(): void
    {
        $author = $this->userWithEverything([$this->first]);
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->first]);

        $dashboard = $this->dashboardFor($author->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
            ['id' => 'w2', 'kind' => WidgetKind::CASH_FLOW],
            // The figure itself is the gate here, not the widget kind: a KPI is open to
            // anybody, and `gross_profit` is not.
            ['id' => 'w3', 'kind' => WidgetKind::KPI, 'metrics' => ['gross_profit']],
        ], ['shared' => true]);

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')
            ->assertOk();

        $widgets = collect($response->json('data.widgets'))->keyBy('id');

        self::assertSame(DashboardRenderer::OK, $widgets['w1']['state'], $widgets['w1']['reason'] ?? '');
        self::assertSame(DashboardRenderer::NOT_PERMITTED, $widgets['w2']['state'],
            'the cash flow widget needs finance.view, which this reader does not hold');
        self::assertArrayNotHasKey('rows', $widgets['w2'], 'a refused widget carries no figures at all');

        self::assertSame(DashboardRenderer::NOT_PERMITTED, $widgets['w3']['state'],
            'a figure the reader may not see refuses as a permission, not as a fault');
        self::assertArrayNotHasKey('rows', $widgets['w3']);

        self::assertSame(2, $response->json('meta.refused'));
    }

    /**
     * A dashboard's company is a filter. It narrows against the reader's scope and never widens it.
     *
     * On the reader's **own** dashboard, which is what a withdrawn grant leaves behind: the row is
     * still theirs to open, and every widget on it refuses for want of a company rather than
     * answering about one they no longer hold.
     */
    #[Test]
    public function a_dashboard_about_a_company_the_reader_does_not_hold_shows_them_nothing(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->first]);

        $dashboard = $this->dashboardFor($reader->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['company_id' => $this->second]);

        $widgets = $this->actingAs($reader)
            ->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')
            ->assertOk()
            ->json('data.widgets');

        self::assertSame(DashboardRenderer::NO_COMPANY, $widgets[0]['state']);
        self::assertArrayNotHasKey('rows', $widgets[0]);
    }

    /**
     * Somebody else's shared dashboard about a company the reader does not hold is not theirs to
     * open at all.
     *
     * The stronger half of the same rule, and the one that was missing: `index()` has always
     * hidden such a row, while `show`, `render` and `duplicate` answered 200 and named the other
     * account's company back to the reader — and `duplicate` wrote the foreign connection id onto
     * the copy. Refusing as not-found rather than as forbidden is deliberate: a 403 would confirm
     * that the dashboard, and therefore the company, exists.
     */
    #[Test]
    public function a_shared_dashboard_about_a_company_the_reader_does_not_hold_is_not_theirs_to_open(): void
    {
        $author = $this->userWithEverything([$this->first, $this->second]);
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->first]);

        $dashboard = $this->dashboardFor($author->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
        ], ['shared' => true, 'company_id' => $this->second]);

        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id)->assertNotFound();
        $this->actingAs($reader)->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')->assertNotFound();
        $this->actingAs($reader)->postJson('/api/v1/dashboards/'.$dashboard->id.'/duplicate')->assertNotFound();

        // And it was never in the list, which is the predicate the three above now share.
        self::assertSame(
            [],
            $this->actingAs($reader)->getJson('/api/v1/dashboards')->assertOk()->json('data'),
        );
    }

    #[Test]
    public function saving_a_dashboard_about_a_company_the_author_cannot_see_does_not_store_it(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $this->actingAs($user)
            ->postJson('/api/v1/dashboards', [
                'name' => 'Reaching',
                'company_id' => $this->second,
                'widgets' => [['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.company', null);
    }

    #[Test]
    public function only_the_author_may_rearrange_or_delete_one(): void
    {
        $author = $this->userWithEverything([$this->first]);
        $reader = $this->userWithEverything([$this->first]);

        $dashboard = $this->dashboardFor($author->id, [], ['shared' => true]);

        $this->actingAs($reader)->patchJson('/api/v1/dashboards/'.$dashboard->id, ['name' => 'Theirs now'])
            ->assertForbidden();
        $this->actingAs($reader)->deleteJson('/api/v1/dashboards/'.$dashboard->id)
            ->assertForbidden();

        // Copying one, however, is exactly what sharing is for.
        $this->actingAs($reader)->postJson('/api/v1/dashboards/'.$dashboard->id.'/duplicate')
            ->assertCreated()
            ->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.shared', false);
    }

    #[Test]
    public function a_dashboard_nobody_shared_is_not_visible_to_anybody_else(): void
    {
        $author = $this->userWithEverything([$this->first]);
        $stranger = $this->userWithEverything([$this->first]);

        $dashboard = $this->dashboardFor($author->id, []);

        $this->actingAs($stranger)->getJson('/api/v1/dashboards/'.$dashboard->id)->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')->assertNotFound();
    }

    #[Test]
    public function one_person_has_one_default_dashboard(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $first = $this->dashboardFor($user->id, [], ['is_default' => true]);
        $second = $this->dashboardFor($user->id, []);

        $this->actingAs($user)->postJson('/api/v1/dashboards/'.$second->id.'/default')
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        self::assertFalse($first->fresh()->is_default);
        self::assertSame(1, Dashboard::query()->where('user_id', $user->id)->where('is_default', true)->count());
    }

    #[Test]
    public function resetting_puts_the_template_back(): void
    {
        $user = $this->userWithEverything([$this->first]);

        $id = $this->actingAs($user)
            ->postJson('/api/v1/dashboards', ['name' => 'Sales', 'template' => DashboardTemplates::SALES])
            ->json('data.id');

        $this->actingAs($user)->patchJson('/api/v1/dashboards/'.$id, ['widgets' => []])
            ->assertOk()
            ->assertJsonPath('data.widget_count', 0);

        $this->actingAs($user)->postJson('/api/v1/dashboards/'.$id.'/reset')
            ->assertOk()
            ->assertJsonPath('data.widget_count', count(DashboardTemplates::widgets(DashboardTemplates::SALES)));
    }

    #[Test]
    public function the_catalogue_says_which_widgets_this_reader_may_actually_use(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first]);

        $kinds = collect($this->actingAs($user)->getJson('/api/v1/dashboards/catalogue')
            ->assertOk()
            ->json('data.widgets'))->keyBy('key');

        // Every one there is, but for the part of a center that is off here.
        self::assertSame(array_values(array_diff(WidgetKind::all(), [WidgetKind::ENTERPRISE_VIEW])), $kinds->keys()->all());
        self::assertTrue($kinds[WidgetKind::KPI]['permitted']);
        self::assertFalse($kinds[WidgetKind::CASH_FLOW]['permitted'],
            'the widget is still listed, so the owner can see the product has one');
    }

    /**
     * Everything the builder has to NAME comes with its name, in both languages.
     *
     * A picker that held its own copy of these would drift from the engine the first time a
     * grain or a comparison was added, and the drift would show as an English identifier in
     * the middle of an Arabic form.
     */
    #[Test]
    public function the_catalogue_names_every_choice_it_offers_in_both_languages(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first]);

        $data = $this->actingAs($user)->getJson('/api/v1/dashboards/catalogue')
            ->assertOk()
            ->json('data');

        foreach (['grains', 'comparisons', 'dimensions'] as $family) {
            self::assertNotEmpty($data[$family], $family);

            foreach ($data[$family] as $entry) {
                $english = $entry['en'] ?? $entry['label'];
                $arabic = $entry['ar'] ?? $entry['label_ar'];

                self::assertNotSame('', trim((string) $english), $family.' is missing an English name');
                self::assertMatchesRegularExpression(
                    '/\p{Arabic}/u',
                    (string) $arabic,
                    $family.' entry '.$entry['id'].' has no Arabic name',
                );
            }
        }

        foreach ($data['widgets'] as $widget) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $widget['label_ar'], $widget['key']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $widget['description_ar'], $widget['key']);
        }

        // A comparison a widget cannot keep is not offered: a dashboard is re-run whenever it
        // is opened, and two fixed dates would quietly age.
        self::assertNotContains('custom', array_column($data['comparisons'], 'id'));
    }

    #[Test]
    public function a_widget_that_cannot_be_answered_does_not_take_the_page_with_it(): void
    {
        $user = $this->userWithEverything([$this->first]);

        // `stock_quantity` is a snapshot; comparing one against an earlier period is refused by
        // the comparison engine. The widget should report that, and the one beside it answer.
        $dashboard = $this->dashboardFor($user->id, [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
            ['id' => 'w2', 'kind' => WidgetKind::KPI, 'metrics' => ['stock_quantity'], 'compare' => 'previous_period'],
        ]);

        $widgets = collect($this->actingAs($user)
            ->getJson('/api/v1/dashboards/'.$dashboard->id.'/render')
            ->assertOk()
            ->json('data.widgets'))->keyBy('id');

        self::assertSame(DashboardRenderer::OK, $widgets['w1']['state']);
        self::assertSame(DashboardRenderer::FAILED, $widgets['w2']['state']);
        self::assertNotSame('', $widgets['w2']['reason']);
    }

    #[Test]
    public function every_starter_template_is_one_the_validator_accepts(): void
    {
        foreach (DashboardTemplates::all() as $key) {
            $widgets = DashboardTemplates::widgets($key);

            self::assertSame(
                count(DashboardTemplates::catalogue()[$key]['widgets']),
                count($widgets),
                "the {$key} template lost a widget in validation",
            );
        }
    }
}
