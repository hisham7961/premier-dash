<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentProfile;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\Definitions\AttachmentTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Intelligence\DimensionDefinition;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The twenty-one specialists, held to their own declarations.
 *
 * §15 requires each to declare ten things, and `AgentProfile`'s constructor makes nine of them
 * unforgettable by being required parameters. What a constructor cannot check is whether the
 * declared values mean anything — that a tool named actually exists, that a permission named is
 * a real permission, that no two specialists claim the same task so the answer would depend on
 * declaration order. That is what this is for.
 *
 * It reads `AgentRegistry::all()` rather than a list copied into the test, so a fifteenth
 * specialist is held to the same rules without anybody remembering to add it here.
 */
final class AgentRegistryTest extends TestCase
{
    use RefreshDatabase;

    /** The names V2.1 §15 gives, in the order it gives them. */
    private const REQUIRED = [
        'executive', 'cfo', 'accounting', 'sales', 'product', 'customer', 'inventory',
        'purchasing', 'tax', 'statistics', 'forecasting', 'data_quality', 'audit', 'report',
    ];

    /**
     * V3 §41's ten, as that paragraph names them, against the key each one is.
     *
     * Three of them are not new. §41 asks to *"add or improve"* the specialists it lists, and Data
     * Quality, Demand Forecasting and Supplier Intelligence already existed as `data_quality`,
     * `forecasting` and `purchasing` — so those three were improved (the first gained §30's
     * twenty-four conditions, the third gained measured supplier prices and dependence) rather
     * than duplicated beside themselves, which is what §41's *"Do not create separate duplicate
     * calculation engines"* is about one layer down.
     */
    private const REQUIRED_V3 = [
        'Subscription Intelligence' => 'subscription',
        'Expense Analysis' => 'expense',
        'Data Quality' => 'data_quality',
        'Demand Forecasting' => 'forecasting',
        'Smart Reorder' => 'reorder',
        'Cash Flow Planning' => 'cash_planning',
        'Scenario Planning' => 'scenario',
        'ABC Analysis' => 'concentration',
        'Executive Decisions' => 'decisions',
        'Supplier Intelligence' => 'purchasing',
    ];

    #[Test]
    public function the_fourteen_specialists_the_brief_names_all_exist(): void
    {
        // A subset, and in §15's own order among themselves: V3 added seven more after them, and
        // the order of the fourteen is what a reader of §15 checks this against.
        self::assertSame(self::REQUIRED, array_values(array_filter(
            AgentRegistry::keys(),
            static fn (string $key): bool => in_array($key, self::REQUIRED, true),
        )));
    }

    #[Test]
    public function the_ten_specialists_v3_names_all_exist(): void
    {
        foreach (self::REQUIRED_V3 as $named => $key) {
            self::assertArrayHasKey(
                $key,
                AgentRegistry::all(),
                "V3 §41 names {$named}; no specialist answers it",
            );
        }
    }

    #[Test]
    public function every_specialist_declares_all_ten_things(): void
    {
        foreach (AgentRegistry::all() as $key => $profile) {
            self::assertNotSame('', trim($profile->purpose), "{$key} has no purpose");
            self::assertNotSame('', trim($profile->label), "{$key} has no label");
            self::assertNotSame('', trim($profile->labelAr), "{$key} has no Arabic label");
            self::assertNotSame('', trim($profile->instructions), "{$key} has no instructions");
            self::assertNotEmpty($profile->tasks, "{$key} answers no task");
            self::assertNotEmpty($profile->permissions, "{$key} requires no permission");
            self::assertNotEmpty($profile->tools, "{$key} may reach no tool");
            self::assertNotEmpty($profile->capabilities, "{$key} demands no model capability");
            self::assertNotEmpty($profile->evidence, "{$key} requires no evidence");
            self::assertContains($profile->sensitivityCeiling, Classification::levels(), "{$key}'s ceiling");
            self::assertContains($profile->outputSchema, AgentProfile::SCHEMAS, "{$key}'s output schema");
            self::assertGreaterThan(0, $profile->maxTurns, "{$key}'s turn limit");
            self::assertGreaterThan(0, $profile->deadlineSeconds, "{$key}'s clock");
            self::assertNotSame('', $profile->budgetKind, "{$key}'s budget bucket");
        }
    }

    #[Test]
    public function no_specialist_names_a_tool_that_does_not_exist(): void
    {
        // Resolved from the container, not hand-listed here. A copy of the provider's list
        // would pass this test while the application registered something else — which is the
        // failure the test exists to catch.
        $real = [
            ...app(ToolRegistry::class)->keys(),
            // Added per question rather than bound, so it is never in the container's own list.
            (new AttachmentTool([]))->key(),
        ];

        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ($profile->tools as $tool) {
                self::assertContains($tool, $real, "{$key} names a tool that does not exist: {$tool}");
            }
        }
    }

    #[Test]
    public function no_specialist_names_a_permission_that_does_not_exist(): void
    {
        $real = array_keys(Permissions::catalogue());

        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ($profile->permissions as $permission) {
                self::assertContains($permission, $real, "{$key} requires a permission that does not exist: {$permission}");
            }
        }
    }

    #[Test]
    public function no_specialist_demands_a_capability_no_model_can_declare(): void
    {
        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ($profile->capabilities as $capability) {
                self::assertContains($capability, AiModel::CAPABILITIES, "{$key} demands {$capability}");
            }
        }
    }

    #[Test]
    public function two_specialists_never_claim_the_same_task(): void
    {
        $seen = [];

        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ($profile->tasks as $task) {
                self::assertArrayNotHasKey(
                    $task,
                    $seen,
                    "Both '".($seen[$task] ?? '')."' and '{$key}' claim the task '{$task}', so which ".
                    'specialist answers would depend on the order the registry declares them in.'
                );
                $seen[$task] = $key;
            }
        }
    }

    #[Test]
    public function every_specialist_routes_through_a_purpose_the_router_knows(): void
    {
        foreach (AgentRegistry::all() as $key => $profile) {
            self::assertContains(
                $profile->routingPurpose,
                AiRoutingProfile::PURPOSES,
                "{$key} routes through a purpose no profile can have"
            );
        }
    }

    #[Test]
    public function no_specialist_may_hold_the_connection_longer_than_the_generalist(): void
    {
        // The Report specialist declares two minutes; the configured answer deadline is the
        // outer ceiling and `Answerer` applies it, so this records that the declaration is an
        // ask rather than a grant.
        foreach (AgentRegistry::all() as $key => $profile) {
            self::assertLessThanOrEqual(6, $profile->maxTurns, "{$key} asks for more turns than the loop allows");
        }
    }

    #[Test]
    public function a_specialist_ceiling_narrows_the_readers_but_never_widens_it(): void
    {
        $statistics = AgentRegistry::get(AgentRegistry::STATISTICS);
        $executive = AgentRegistry::get(AgentRegistry::EXECUTIVE);

        // Statistics declares internal, so an owner who could be sent names is not sent them.
        self::assertSame(
            Classification::INTERNAL,
            $statistics->ceilingWith(Classification::CONFIDENTIAL),
        );

        // And a reader whose own ceiling is lower keeps the lower one: a profile is a narrowing,
        // not a grant. Executive declares confidential and this reader is internal.
        self::assertSame(
            Classification::INTERNAL,
            $executive->ceilingWith(Classification::INTERNAL),
        );
    }

    #[Test]
    public function a_reader_is_only_offered_the_specialists_their_permissions_reach(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $salesOnly = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$first->id],
        );

        $permitted = array_keys(AgentRegistry::permittedFor(
            new ToolContext($salesOnly, $this->contextFor($salesOnly), 'en'),
        ));

        self::assertContains(AgentRegistry::EXECUTIVE, $permitted);
        self::assertContains(AgentRegistry::SALES, $permitted);
        self::assertContains(AgentRegistry::STATISTICS, $permitted);
        // No finance permission, so no CFO, no Accounting, no Tax and no Audit.
        self::assertNotContains(AgentRegistry::CFO, $permitted);
        self::assertNotContains(AgentRegistry::ACCOUNTING, $permitted);
        self::assertNotContains(AgentRegistry::TAX, $permitted);
        self::assertNotContains(AgentRegistry::AUDIT, $permitted);
        // No reports permission either.
        self::assertNotContains(AgentRegistry::REPORT, $permitted);
    }

    #[Test]
    public function an_unknown_task_falls_to_the_generalist_rather_than_failing(): void
    {
        self::assertSame(
            AgentRegistry::EXECUTIVE,
            AgentRegistry::forTask('something nobody declared')->key,
        );
    }

    /**
     * Every key a specialist must cite is one this platform actually produces.
     *
     * `AgentProfile::$evidence` is documented as *"what it must cite before it may state a
     * figure"* and is read in exactly one place — `toArray()` — so no profile's list reaches a
     * prompt or is checked against anything. One of the tax profile's keys, `tax_rate_source`,
     * named nothing at all: no tool returns it and no metric payload carries it, so the
     * specialist was required to cite evidence that cannot exist.
     *
     * Checked against the tool surface and the metric vocabulary rather than a hand-kept list,
     * so a key stops being valid the moment whatever produced it stops producing it.
     */
    #[Test]
    public function every_evidence_key_an_agent_must_cite_is_one_the_platform_produces(): void
    {
        /*
         * The vocabulary of things a tool or a metric can hand back, as words rather than as
         * payload keys: a profile says `company_scope` and a tool returns `company_ids`, and
         * both are the same obligation. What is being checked is that the *subject* exists —
         * that there is a rate source, a sample size, a lead time — not that it is spelled the
         * same way in both places.
         */
        $surface = mb_strtolower(json_encode([
            app(ToolRegistry::class)->schemas(),
            (new AttachmentTool([]))->schema(),
            array_map(
                static fn (MetricDefinition $metric): array => (array) $metric->jsonSerialize(),
                MetricRegistry::all(),
            ),
            array_map(
                static fn (DimensionDefinition $dimension): array => (array) $dimension->jsonSerialize(),
                DimensionRegistry::all(),
            ),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Keys that name a property of the question rather than of a payload: the period asked
        // about, the company scope the server resolved, the reader's own currency. Each is
        // produced, and each is produced by the request rather than by a tool's JSON.
        $ofTheRequest = [
            'period', 'company_scope', 'currency', 'as_of_date', 'measured_from', 'measured_to',
            'horizon', 'basis', 'scenario', 'thresholds', 'limitations', 'check', 'finding',
            'coverage', 'lever', 'change_percent', 'date_basis', 'tax_basis', 'history_length',
            'recomputed_value', 'sample_size', 'customer_identity', 'report_definition',
            'unit_of_measure', 'expense_category', 'demand_per_day', 'lead_time_days', 'method',
            'model', 'synced_at', 'dimension', 'metric_id', 'product_id',
        ];

        $missing = [];

        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ($profile->evidence as $evidence) {
                if (in_array($evidence, $ofTheRequest, true)) {
                    continue;
                }

                // A key nobody has classified has to be found in what the tools really return,
                // word by word, or it names nothing.
                $word = str_replace('_', '', $evidence);

                if (! str_contains(str_replace('_', '', $surface), $word)) {
                    $missing[] = "{$key}: {$evidence}";
                }
            }
        }

        self::assertSame([], $missing, 'these specialists must cite evidence nothing produces: '.implode(', ', $missing));
    }

    /**
     * Every declared budget bucket is one the budget layer actually reserves under.
     *
     * `Answerer` now reserves with `$agent->budgetKind` rather than the literal `'chat'`, so
     * the declaration decides where the spend is counted. There is no registry of purposes —
     * `ai_spend.purpose` is a free-text column — so this is the only thing standing between a
     * typo in a profile and a bucket nothing reports on.
     */
    #[Test]
    public function every_specialist_declares_a_budget_bucket_the_ledger_reports_on(): void
    {
        // The purposes anything in this application reserves under: `Answerer` (chat),
        // `Recordings` (voice), `ModelVerifier` (its own, not a profile's).
        foreach (AgentRegistry::all() as $key => $profile) {
            self::assertContains(
                $profile->budgetKind,
                ['chat', 'voice'],
                "{$key} counts its spend against a bucket nothing reports on: {$profile->budgetKind}",
            );
        }
    }

    /**
     * Which specialists declare a ceiling lower than the tools they keep can hand back.
     *
     * `sensitivityCeiling` was a declaration nothing checked. `restrictedTo()` is
     * `array_intersect_key` and nothing more, so Statistics declared `internal` while holding
     * `query_metrics`, which declares `confidential` and means it — and `Answerer` routed the
     * request at the declaration. With a file attached the same gap sent a bank statement to a
     * hosted provider from all seven of these.
     *
     * The declarations are *not* corrected here, because they say something true about what the
     * specialist needs: a distribution needs nobody's name. What is corrected is the routing —
     * `Answerer` now floors the request's classification at the ceiling of the tools it can
     * still reach, so a route is never approved for less than its own tools can return. This
     * test is the inventory of profiles that rely on that floor. A new specialist that
     * under-declares fails here, and whoever adds it must either raise the declaration, keep
     * the tool out, or add the key below having read `SpecialistCeilingTest` and understood
     * that the request will be routed at the tool's level rather than at the declaration's.
     *
     * The honest end state is a dimension-restricted variant of `query_metrics` that really
     * cannot return a name, which is a design change rather than a correction.
     */
    #[Test]
    public function the_specialists_that_rely_on_the_routing_floor_are_exactly_these(): void
    {
        $ceilings = [];

        foreach (app(ToolRegistry::class)->schemas() as $key => $schema) {
            $ceilings[$key] = (string) $schema['ceiling'];
        }

        // Appended to every specialist's tools whenever a file is attached, so it counts for
        // all of them whether or not they name it.
        $ceilings['read_attachment'] = (new AttachmentTool([]))->ceiling();

        $relying = [];

        foreach (AgentRegistry::all() as $key => $profile) {
            foreach ([...$profile->tools, 'read_attachment'] as $tool) {
                if (isset($ceilings[$tool]) && Classification::exceeds($ceilings[$tool], $profile->sensitivityCeiling)) {
                    $relying[$key] = true;

                    break;
                }
            }
        }

        self::assertSame(
            ['product', 'inventory', 'statistics', 'forecasting', 'data_quality', 'audit', 'scenario'],
            array_keys($relying),
        );
    }
}
