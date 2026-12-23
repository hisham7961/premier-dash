<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\RuleReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A permission added later must not quietly remove a feature from a role that had it.
 *
 * V3 §27 asks for finely separated permissions, and six of the examples it names by word had no
 * key at all: AI attachments and AI voice sat inside `ai.use`, the subscription book inside
 * `sales.view`, forecasts inside `dashboard.view`, what-if inside `finance.view`, and the
 * fourteen tax report definitions inside `finance.view` as well. Giving each its own key is a
 * finer boundary, and it is also a trap: every role that reached one of those features through
 * the parent grant loses it on the day the key appears, silently, because nothing fails — the
 * screen is simply refused.
 *
 * The catalogue is a map of authorities, not of history, so the rule is not "every new key goes
 * to everybody". It is narrower than that and this test holds exactly it: **a role that held the
 * parent of a narrowed grant keeps the feature the parent used to open.** A key that opens
 * something new, like `finance.plan_cash`, is granted per person and belongs in no role, which is
 * why this test names its six keys rather than iterating the catalogue.
 */
final class NarrowedGrantTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each narrowed key, and the parent grant that used to open the same feature.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function narrowings(): array
    {
        return [
            'AI attachments were inside ai.use' => [Permissions::AI_USE_ATTACHMENTS, Permissions::AI_USE],
            'AI voice was inside ai.use' => [Permissions::AI_USE_VOICE, Permissions::AI_USE],
            'the subscription book was inside sales.view' => [Permissions::SALES_VIEW_SUBSCRIPTIONS, Permissions::SALES_VIEW],
            'forecasts were inside dashboard.view' => [Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::DASHBOARD_VIEW],
            'what-if was inside finance.view' => [Permissions::FINANCE_VIEW_SIMULATIONS, Permissions::FINANCE_VIEW],
            'the tax reports were inside finance.view' => [Permissions::FINANCE_VIEW_TAX, Permissions::FINANCE_VIEW],
        ];
    }

    #[Test]
    #[DataProvider('narrowings')]
    public function a_role_that_held_the_parent_keeps_the_narrowed_feature(string $narrowed, string $parent): void
    {
        foreach (Roles::catalogue() as $key => $role) {
            $granted = $role['permissions'];

            // The owner holds everything by short-circuit rather than by list.
            if ($granted === '*') {
                continue;
            }

            if (! in_array($parent, $granted, true)) {
                continue;
            }

            self::assertContains(
                $narrowed,
                $granted,
                "the {$key} role holds {$parent}, which used to open this feature, and does not hold {$narrowed} — "
                .'splitting the key removed a screen from that role instead of drawing a finer boundary',
            );
        }
    }

    /**
     * The tax reports are the case a route test cannot see.
     *
     * A report's permission is a property of its `ReportDefinition` and not of a route, so moving
     * a whole category behind a narrowed key is invisible to {@see NamedPermissionGateTest},
     * which drives routes. This asserts the move itself, so that a definition added to the
     * category later and left on the parent grant is caught.
     *
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function reportFamilies(): array
    {
        return [
            // §27 "view tax". Fourteen definitions carry `category: 'tax'`.
            'the tax family' => ['tax', Permissions::FINANCE_VIEW_TAX, 14],
            // §27 "view subscriptions". Four carry `category: 'subscriptions'`.
            'the subscription family' => ['subscriptions', Permissions::SALES_VIEW_SUBSCRIPTIONS, 4],
        ];
    }

    #[Test]
    #[DataProvider('reportFamilies')]
    public function every_report_in_the_family_is_behind_its_own_permission(
        string $category,
        string $permission,
        int $atLeast,
    ): void {
        $family = array_filter(
            ReportCatalogue::all(),
            static fn ($definition): bool => $definition->category === $category,
        );

        self::assertNotEmpty($family, "the '{$category}' report family is empty, so this test proves nothing");

        foreach ($family as $definition) {
            self::assertSame(
                $permission,
                $definition->permission,
                "the '{$category}' report '{$definition->id}' is behind {$definition->permission} and not the permission §27 names",
            );
        }
    }

    /** And the counterpart: a key that gates no report would be a key for nothing. */
    #[Test]
    #[DataProvider('reportFamilies')]
    public function the_permission_gates_at_least_the_report_family(
        string $category,
        string $permission,
        int $atLeast,
    ): void {
        $behind = array_filter(
            ReportCatalogue::all(),
            static fn ($definition): bool => $definition->permission === $permission,
        );

        self::assertGreaterThanOrEqual($atLeast, count($behind));
    }

    /**
     * The dashboard panels §27's keys also moved.
     *
     * A panel's gate is a property of `WidgetKind`, read when the builder decides what a reader
     * may place on a dashboard — a third mechanism, neither a route nor a report definition.
     * Leaving the subscription and forecast panels on their parents would have let a reader
     * refused the figure on its own screen read it off a dashboard tile instead.
     */
    #[Test]
    public function the_narrowed_panels_carry_the_narrowed_keys(): void
    {
        $gates = [];

        foreach (WidgetKind::catalogue() as $key => $kind) {
            $gates[$key] = $kind['permission'] ?? null;
        }

        self::assertSame(
            Permissions::SALES_VIEW_SUBSCRIPTIONS,
            $gates[WidgetKind::SUBSCRIPTION_METRICS] ?? null,
            'the subscription panel is not behind §27\'s subscription key',
        );

        self::assertSame(
            Permissions::DASHBOARD_VIEW_FORECASTS,
            $gates[WidgetKind::FORECAST] ?? null,
            'the forecast panel is not behind §27\'s forecast key',
        );
    }

    /**
     * The refinement rule is a rule about every gate, not only about `hasPermission()`.
     *
     * `ReportDefinition::permits()` read `User::permissionKeys()` — the grant as stored — and so
     * a reader holding `finance.view_tax` with `finance.view` revoked passed it, while
     * `hasPermission('finance.view_tax')` refused them. `permits()` is the gate on running a
     * report and on saving, scheduling, exporting and e-mailing one, so the narrower key was an
     * escape rather than a restriction for seven definitions. Every gate now reads
     * `grantedPermissionKeys()`, and this holds that: the keys the record carries and the keys
     * that open something are allowed to differ, and only the second may be asked.
     *
     * The combination is reachable. No system role grants a child without its parent, but a
     * per-user override may revoke the parent and leave the child, which is what this builds.
     */
    #[Test]
    public function a_refinement_without_its_parent_opens_no_report(): void
    {
        $reader = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::FINANCE_VIEW_TAX,
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            [],
        );

        // The grant is on the record and is reported as such; what it opens is another question.
        self::assertContains(Permissions::FINANCE_VIEW_TAX, $reader->permissionKeys());
        self::assertNotContains(Permissions::FINANCE_VIEW_TAX, $reader->grantedPermissionKeys());
        self::assertNotContains(Permissions::SALES_VIEW_SUBSCRIPTIONS, $reader->grantedPermissionKeys());
        self::assertFalse($reader->hasPermission(Permissions::FINANCE_VIEW_TAX));

        $narrowed = array_filter(
            ReportCatalogue::all(),
            static fn ($definition): bool => in_array(
                $definition->permission,
                [Permissions::FINANCE_VIEW_TAX, Permissions::SALES_VIEW_SUBSCRIPTIONS],
                true,
            ),
        );

        self::assertCount(23, $narrowed, 'the two families are no longer nineteen reports and four');

        foreach ($narrowed as $definition) {
            self::assertFalse(
                $definition->permits($reader),
                "'{$definition->id}' is gated on '{$definition->permission}', which this reader holds ".
                'without the key it refines, so it opens nothing — yet the definition permitted it.',
            );
        }

        // And the parent brings every one of them back, so the refusal above is the missing
        // parent and not some other property of the fixture. A figure of tax asks for the exposure
        // key besides, the review of the settings for the registrations' own, and the returns worked
        // out from rules for the modelled figures' and the profit's.
        $whole = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_TAX,
                Permissions::TAX_VIEW_EXPOSURE,
                Permissions::TAX_VIEW_REGISTRATIONS,
                Permissions::FINANCE_VIEW_PROFIT,
                Permissions::FINANCE_VIEW_EXPENSES,
                Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
                Permissions::SALES_VIEW,
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            [],
        );

        foreach ($narrowed as $definition) {
            self::assertTrue(
                $definition->permits($whole),
                "'{$definition->id}' is refused to a reader holding both the key and its parent.",
            );
        }
    }

    /**
     * A projection in the Reports Centre asks for the same key the projection endpoint does.
     *
     * §27's forecast and simulation keys gate a kind of statement rather than a subject, so the
     * figures inside still need their own: "Revenue outlook" needs `sales.view` for the revenue
     * *and* `dashboard.view_forecasts` for the months that have not happened. `/analytics/forecast`
     * stacks those as two middlewares and a definition held one key, so the report was reachable
     * on `sales.view` alone and a reader refused the endpoint read the identical projection out
     * of the catalogue. `ReportDefinition::$alsoRequires` is the second key, and this holds that
     * each of the two definitions that need one has it and is refused without it.
     *
     * `cash_flow_forecast` is named here deliberately as the one that does *not*: §35's statement
     * walks today's balance through what is already owed, the engine withholds each component on
     * its own key, and `/cash-flow` is on `finance.view` with that reasoning written beside it.
     */
    #[Test]
    public function a_projection_report_needs_the_key_its_endpoint_needs(): void
    {
        $catalogue = ReportCatalogue::all();

        $second = [
            'demand_forecast' => [Permissions::SALES_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::DASHBOARD_VIEW],
            'scenario_comparison' => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS, Permissions::FINANCE_VIEW],
        ];

        foreach ($second as $id => [$subject, $statement, $statementParent]) {
            $definition = $catalogue[$id] ?? null;
            self::assertNotNull($definition, "the catalogue no longer declares '{$id}'");
            self::assertSame($statement, $definition->alsoRequires, "'{$id}' lost its second key");

            // The figures' key alone is not enough.
            $subjectOnly = $this->userWith([Permissions::REPORTS_VIEW, $subject], []);
            self::assertFalse(
                $definition->permits($subjectOnly),
                "'{$id}' opens on '{$subject}' alone, so the key its endpoint asks for gates nothing.",
            );

            // Both, and it opens — so the refusal above is the second key and nothing else.
            $both = $this->userWith(
                array_values(array_unique([Permissions::REPORTS_VIEW, $subject, $statementParent, $statement])),
                [],
            );
            self::assertTrue($definition->permits($both), "'{$id}' is refused to a reader holding both keys.");
        }

        // A return worked out from rules is an estimated liability, so it takes the key every other
        // estimated liability takes, beside the one for recorded tax.
        $returns = array_diff(RuleReports::ALL, [RuleReports::CORPORATE_TAX]);
        $recorded = [Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::LEGAL_VIEW];

        foreach ($returns as $id) {
            self::assertFalse($catalogue[$id]->permits($this->userWith($recorded)), "'{$id}' opens without the modelled figures' key.");
            self::assertTrue($catalogue[$id]->permits($this->userWith([...$recorded, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE])), $id);
        }

        // The review of the tax settings repeats what is declared about the registrations.
        $settings = [Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE];
        self::assertFalse($catalogue['tax_settings_review']->permits($this->userWith($settings)));
        self::assertTrue($catalogue['tax_settings_review']->permits($this->userWith([...$settings, Permissions::TAX_VIEW_REGISTRATIONS])));

        // The cash-flow statement is not an extrapolation and keeps one key, which is the state
        // this test pins rather than an omission it tolerates.
        $cash = $catalogue['cash_flow_forecast'] ?? null;
        self::assertNotNull($cash, 'the catalogue no longer declares the cash-flow forecast');
        self::assertNull($cash->alsoRequires);
        self::assertSame(Permissions::FINANCE_VIEW, $cash->permission);

        // And nothing else in the catalogue has quietly grown a second gate.
        $withSecond = array_keys(array_filter(
            $catalogue,
            static fn ($definition): bool => $definition->alsoRequires !== null,
        ));
        sort($withSecond);
        self::assertEqualsCanonicalizing(
            ['demand_forecast', 'scenario_comparison', 'tax_settings_review', LegalReports::RELATED_PARTY, LegalReports::TRANSFER_PRICING, ...RuleReports::ALL],
            $withSecond,
        );
    }
}
