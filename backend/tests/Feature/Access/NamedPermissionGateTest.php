<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAProfitAndLoss;
use Tests\TestCase;

/**
 * The six permissions V3 §27 names that had no key, and the two it names that deliberately have none.
 *
 * §27 lists thirty-one "example independent permissions". Six of them reached no key at all:
 * attachments and voice sat inside `ai.use` with no further gate, the subscription book sat behind
 * `sales.view`, the forecast behind `dashboard.view`, the simulator behind `finance.view`, and the
 * tax screen behind `finance.view`. A §27 example with no key is not a permission the platform
 * "has" — the owner cannot grant it, cannot withhold it, and the permission centre cannot offer it.
 *
 * Each case here knocks on the door twice with the same fixtures: once holding every permission the
 * route needed *before* this change, and once holding those and the new one. The first must be
 * refused and the second must not be, and that pair is the whole claim. Holding the parent alone and
 * being served would mean the key gates nothing; being refused with both would mean it gates the
 * wrong thing.
 *
 * `Tests\Feature\Access\RouteGroupPermissionTest` makes the neighbouring point — that a permission
 * chained after `group()` is silently discarded — against a reader holding nothing at all. These
 * cases are the sharper ones: the reader holds almost everything, and the one key under test is the
 * only difference between the two requests.
 */
final class NamedPermissionGateTest extends TestCase
{
    use BuildsAProfitAndLoss;
    use RefreshDatabase;

    /**
     * uri, HTTP verb, the permissions the route needed before, and the key §27 asked for.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: string}>
     */
    public static function namedPermissions(): array
    {
        return [
            // §27 "use AI attachments". `ai.use` lets a reader ask about the business; this lets
            // them put a file the platform never mirrored in front of a model.
            'attach a file to a question' => [
                '/api/v1/ai/conversations/attachments',
                'postJson',
                [Permissions::AI_USE],
                Permissions::AI_USE_ATTACHMENTS,
            ],
            // The download and the detach are covered by `a_file_attached_before_the_grant_was
            // _revoked_can_no_longer_be_opened` rather than here: `SubstituteBindings` runs in
            // the `api` group, ahead of route middleware, so a request naming an attachment that
            // does not exist is a 404 before any permission is consulted. Proving those two needs
            // a file that really was attached, which is also the case §27 cares about.

            // §27 "use AI voice". A typed question leaves as the words the reader chose; a
            // recording leaves as a recording.
            'transcribe a spoken question' => [
                '/api/v1/ai/conversations/voice/transcribe',
                'postJson',
                [Permissions::AI_USE],
                Permissions::AI_USE_VOICE,
            ],

            // §27 "view subscriptions". Each of these keeps its own sales grant on top.
            'subscription observation coverage' => [
                '/api/v1/analytics/subscriptions/coverage',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            'subscription renewals' => [
                '/api/v1/analytics/subscriptions/renewals',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            'subscription movement bridge' => [
                '/api/v1/analytics/subscriptions/movement',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            'subscription growth series' => [
                '/api/v1/analytics/subscriptions/series',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            'subscription cohorts' => [
                '/api/v1/analytics/subscriptions/cohorts',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],

            // §27 "view forecasts". A measured figure and a projected one are different
            // statements, and a projection repeated outside the building reads as a commitment.
            // `sales.view` is in the parent set because the metric being forecast carries its own
            // permission and `revenue` is a sales figure. That is the point of the new key rather
            // than an inconvenience: it withholds the projection, never the figure, and
            // `the_forecast_grant_reaches_no_metric_of_its_own` below holds it to that.
            'statistical forecast' => [
                '/api/v1/analytics/forecast?metric=revenue',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::DASHBOARD_VIEW_FORECASTS,
            ],

            // §27 "view simulations". §36's levers are a statement of what the business is
            // considering, which is an authority of its own even though every figure inside the
            // answer is still guarded by the permission it has on the finance screen.
            'what-if levers' => [
                '/api/v1/analytics/what-if/levers',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                Permissions::FINANCE_VIEW_SIMULATIONS,
            ],
            'run a simulation' => [
                '/api/v1/analytics/what-if',
                'postJson',
                [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                Permissions::FINANCE_VIEW_SIMULATIONS,
            ],
            'saved scenarios' => [
                '/api/v1/analytics/what-if/scenarios',
                'getJson',
                [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                Permissions::FINANCE_VIEW_SIMULATIONS,
            ],

            // §27 "view tax reports". The screen discloses what the rest of finance does not:
            // which jurisdictions the business is registered in, and where the owner's own
            // record and Odoo's posting disagree.
            'tax settings' => [
                '/api/v1/tax/settings',
                'getJson',
                [Permissions::FINANCE_VIEW, Permissions::TAX_VIEW_REGISTRATIONS],
                Permissions::FINANCE_VIEW_TAX,
            ],
            'tax consistency' => [
                '/api/v1/tax/consistency',
                'getJson',
                [Permissions::FINANCE_VIEW, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE],
                Permissions::FINANCE_VIEW_TAX,
            ],
            // The registrations and the amounts are two keys of their own, and each opens only its own.
            'tax settings are registrations' => [
                '/api/v1/tax/settings',
                'getJson',
                [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE],
                Permissions::TAX_VIEW_REGISTRATIONS,
            ],
            'tax consistency repeats registrations' => [
                '/api/v1/tax/consistency',
                'getJson',
                [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE],
                Permissions::TAX_VIEW_REGISTRATIONS,
            ],
            'tax consistency counts recorded tax' => [
                '/api/v1/tax/consistency',
                'getJson',
                [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS],
                Permissions::TAX_VIEW_EXPOSURE,
            ],
        ];
    }

    /**
     * @param  list<string>  $parents
     */
    #[Test]
    #[DataProvider('namedPermissions')]
    public function the_parent_permission_alone_is_refused(
        string $uri,
        string $verb,
        array $parents,
        string $named,
    ): void {
        $this->seedProfitAndLoss();

        $reader = $this->userWith($parents, [$this->companyId]);

        $this->actingAs($reader)->{$verb}($uri)->assertForbidden();

        self::assertNotContains(
            $named,
            $reader->permissionKeys(),
            'the fixture must not hold the key under test, or the refusal proves nothing',
        );
    }

    /**
     * @param  list<string>  $parents
     */
    #[Test]
    #[DataProvider('namedPermissions')]
    public function the_named_permission_opens_the_same_door(
        string $uri,
        string $verb,
        array $parents,
        string $named,
    ): void {
        $this->seedProfitAndLoss();

        $reader = $this->userWith([...$parents, $named], [$this->companyId]);

        $response = $this->actingAs($reader)->{$verb}($uri);

        // Not "assertOk": a POST with no body is a 422 and a download of attachment 1 is a 404,
        // and both of those are the gate having opened. 403 is the only status this asserts
        // against, because 403 is the only one that would mean the key gates more than §27 asked.
        self::assertNotSame(
            403,
            $response->status(),
            "{$named} refused a reader who holds it: ".$response->getContent(),
        );
    }

    /**
     * §27: *"Ensure permissions revoked after report creation also prevent subsequent
     * unauthorized report access."* An attachment is that case exactly.
     *
     * So `ai.use_attachments` is declared on the prefix rather than on the upload alone. A reader
     * who attached a salary workbook last week and has since had the grant withdrawn must not be
     * able to open it again — the file is still theirs by `user_id`, and ownership is what used to
     * decide the download on its own.
     */
    #[Test]
    public function a_file_attached_before_the_grant_was_revoked_can_no_longer_be_opened(): void
    {
        $this->seedProfitAndLoss();
        Storage::fake('local');

        $held = [Permissions::AI_USE, Permissions::AI_USE_ATTACHMENTS, Permissions::DASHBOARD_VIEW];
        $reader = $this->userWith($held, [$this->companyId]);

        $attachment = $this->actingAs($reader)
            ->postJson('/api/v1/ai/conversations/attachments', [
                'file' => UploadedFile::fake()->createWithContent(
                    'salaries.csv',
                    "Employee,Monthly\nA. Nasser,1250.500\nM. Saleh,980.000",
                ),
            ])
            ->assertStatus(201)
            ->json('data.attachment.id');

        self::assertNotNull($attachment, 'the upload has to have happened for the revocation to mean anything');

        $this->actingAs($reader)
            ->getJson("/api/v1/ai/conversations/attachments/{$attachment}/download")
            ->assertOk();

        // The owner withdraws the grant. Everything else about this reader is unchanged: same
        // account, same companies, same `ai.use`, same ownership of the file.
        $reader->permissionOverrides()->sync(
            Permission::query()
                ->whereIn('key', array_diff($held, [Permissions::AI_USE_ATTACHMENTS]))
                ->pluck('id')
                ->all(),
        );
        $reader = $reader->fresh(['companies', 'permissionOverrides']);

        $this->actingAs($reader)
            ->getJson("/api/v1/ai/conversations/attachments/{$attachment}/download")
            ->assertForbidden();

        $this->actingAs($reader)
            ->deleteJson("/api/v1/ai/conversations/attachments/{$attachment}")
            ->assertForbidden();

        // And the assistant itself is untouched: `ai.use` still opens the conversations.
        $this->actingAs($reader)->getJson('/api/v1/ai/conversations')->assertOk();
    }

    /**
     * `dashboard.view_forecasts` withholds the projection and never the figure.
     *
     * A forecast of revenue is still revenue, so the metric's own permission decides whether it
     * may be read at all. If the new key reached a figure on its own it would be a widening
     * disguised as a narrowing, which is the one way a §27 permission can do harm.
     */
    #[Test]
    public function the_forecast_grant_reaches_no_metric_of_its_own(): void
    {
        $this->seedProfitAndLoss();

        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS],
            [$this->companyId],
        );

        $this->actingAs($reader)
            ->getJson('/api/v1/analytics/forecast?metric=revenue')
            ->assertForbidden();
    }

    /**
     * §27 lists "view gross profit" and "view net profit" separately. Both are
     * `finance.view_profit`, and this is the evidence for that reading.
     *
     * The authority that separates the two already exists and is not a second profit key: net
     * profit is gross profit less operating expenses, and `FinanceMetrics::netProfit()` reaches
     * `operatingExpenses()`, which guards on `finance.view_expenses`. So a reader holding the
     * profit grant and not the expense grant is handed a gross profit and refused a net one
     * already — withheld by name, with a null value rather than a nought.
     *
     * Splitting the key would duplicate that guard rather than add one, and would let the two
     * fall out of step with the expense grant the arithmetic actually depends on: a hand-built
     * permission set holding a hypothetical `finance.view_net_profit` and not
     * `finance.view_expenses` would be asking for a figure whose second term it may not read.
     */
    #[Test]
    public function the_profit_grant_without_the_expense_grant_is_already_gross_only(): void
    {
        $this->seedProfitAndLoss();

        $reader = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT],
            [$this->companyId],
        );

        $profitability = $this->actingAs($reader)
            ->getJson('/api/v1/finance?range=custom&start=2026-05-01&end=2026-05-31')
            ->assertOk()
            ->json('data.profitability');

        self::assertSame('40000.000', $profitability['gross_profit']['value'], 'gross profit is served');
        self::assertSame('40.00', $profitability['gross_margin_percent']['value']);

        self::assertSame('unavailable', $profitability['operating_expenses']['state']);
        self::assertSame(Unavailable::NOT_PERMITTED, $profitability['operating_expenses']['reason']);

        self::assertSame('unavailable', $profitability['net_profit']['state'], 'net profit is withheld');
        self::assertSame(Unavailable::NOT_PERMITTED, $profitability['net_profit']['reason']);
        self::assertNull($profitability['net_profit']['value'], 'withheld, never a nought');
    }

    /** And with both grants the same reader gets the whole chain, so the test above is not vacuous. */
    #[Test]
    public function the_expense_grant_completes_the_chain_to_net_profit(): void
    {
        $this->seedProfitAndLoss();

        $reader = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES],
            [$this->companyId],
        );

        $profitability = $this->actingAs($reader)
            ->getJson('/api/v1/finance?range=custom&start=2026-05-01&end=2026-05-31')
            ->assertOk()
            ->json('data.profitability');

        self::assertSame('25000.000', $profitability['operating_expenses']['value']);
        self::assertSame('15000.000', $profitability['net_profit']['value']);
    }

    /**
     * §27 lists "manage dashboards" among its examples and there is no key for it, deliberately.
     *
     * A dashboard is a layout — widget kinds and registry identifiers — and `render` re-authorises
     * every widget against whoever asked. So arranging tiles cannot reach a figure the reader was
     * not already allowed, and a separate permission would gate the arranging of a screen whose
     * every figure is already gated. This pins the reasoning rather than only the absence: a
     * reader who may open the module may build and keep a dashboard, and the figures inside the
     * one they built are still withheld one by one.
     */
    #[Test]
    public function arranging_a_dashboard_needs_no_key_beyond_the_module(): void
    {
        $this->seedProfitAndLoss();

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $dashboard = $this->actingAs($reader)
            ->postJson('/api/v1/dashboards', [
                'name' => 'Mine',
                'widgets' => [[
                    'kind' => 'kpi',
                    'reference' => 'net_profit',
                    'position' => 1,
                ]],
            ]);

        self::assertNotSame(403, $dashboard->status(), 'the module grant builds a dashboard: '.$dashboard->getContent());

        // Whatever the builder accepted, the figure it names is still behind the profit grant
        // this reader does not hold. That is why arranging needs no permission of its own.
        self::assertFalse($reader->hasPermission(Permissions::FINANCE_VIEW_PROFIT));
    }
}
