<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\AiSpend;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Control Center: what it says before anything is configured, and who gets to see what.
 *
 * Two requirements meet on this one screen. *"The AI system must be disabled by default until
 * the owner configures and enables it"* — so a fresh installation must report itself off, and
 * say so in a way that cannot be read as a transient error. And the setup states must be
 * **explicit**: configured, switched on, connection checked, generation verified and approved
 * are five separate facts, and collapsing them into one word is the failure this screen exists
 * to prevent.
 *
 * The second half of these tests is about the audience. A manager who may *use* the assistant
 * has no business seeing which providers exist, what they have been approved for, or what has
 * been spent — that is administrative, and the brief grants administrative secrets as the one
 * exception to full parity. So the narrow reader's payload is asserted key by key, including
 * the keys that must be **absent**.
 */
final class AiControlStatusTest extends TestCase
{
    use RefreshDatabase;

    private function configure(bool $enabled = true, bool $probed = true): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, $enabled);

        if ($probed) {
            AiSettings::put(AiSettings::PROBE_OK, true);
            AiSettings::put(AiSettings::PROBE_FINGERPRINT, AiGateway::fingerprint());
            AiSettings::put(AiSettings::PROBE_AT, now()->toIso8601String());
        }
    }

    /** A provider, a model and a profile that together make a question answerable. */
    private function workingStack(): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => 'openai',
            'name' => 'OpenAI',
            'name_ar' => 'أوبن إيه آي',
            'kind' => 'openai',
            'max_classification' => Classification::INTERNAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'premier-fast',
            'name' => 'Fast',
            'name_ar' => 'سريع',
            'supports_tools' => true,
            'probe_ok' => true,
            'probe_at' => now(),
            'generation_ok' => true,
            'generation_at' => now(),
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
            'is_enabled' => true,
        ]);

        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $profile->id,
            'ai_model_id' => $model->id,
            'position' => 1,
        ]);

        return $model;
    }

    // ─── Off by default ───────────────────────────────────────────────────────────────────

    #[Test]
    public function a_fresh_installation_reports_the_ai_switched_off_and_not_ready(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertFalse($body['data']['gateway']['configured']);
        $this->assertFalse($body['data']['gateway']['enabled']);
        $this->assertFalse($body['data']['gateway']['connection_checked']);
        $this->assertFalse($body['data']['gateway']['generation_verified']);
        $this->assertFalse($body['data']['ready']);
        // Not an error, and not silence: a sentence naming the first thing to do.
        $this->assertSame('The gateway address has not been set.', $body['data']['gateway']['why_not_ready']);
    }

    #[Test]
    public function the_blockers_name_every_missing_piece_rather_than_only_the_first(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $blockers = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json('data.blockers');

        $this->assertContains('The gateway address has not been set.', $blockers);
        $this->assertContains('No provider has been added.', $blockers);
        $this->assertContains('No model has been defined.', $blockers);
        $this->assertContains('No routing profile is switched on.', $blockers);
    }

    #[Test]
    public function a_provider_that_is_approved_for_nothing_is_reported_as_the_thing_in_the_way(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $model = $this->workingStack();
        // The owner has not said what this provider may receive.
        $model->provider->update(['max_classification' => Classification::NONE, 'approved_at' => null]);

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertFalse($body['data']['ready']);
        $this->assertTrue($body['data']['providers'][0]['approved_for_nothing']);
        $this->assertContains(
            'Every provider is approved for nothing, so no question can reach one.',
            $body['data']['blockers'],
        );
    }

    #[Test]
    public function a_gateway_that_answers_but_has_generated_nothing_is_not_ready(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $model = $this->workingStack();
        $model->update(['generation_ok' => false, 'generation_at' => null]);

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        // The connection is fine. That is not the same as a model having answered.
        $this->assertTrue($body['data']['gateway']['connection_checked']);
        $this->assertFalse($body['data']['ready']);
        $this->assertFalse($body['data']['models'][0]['generation_verified']);
        $this->assertContains(
            'No model has produced an answer yet, so nothing is verified.',
            $body['data']['blockers'],
        );
    }

    #[Test]
    public function a_fully_configured_stack_reports_ready_with_nothing_in_the_way(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $this->workingStack();

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertTrue($body['data']['ready']);
        $this->assertSame([], $body['data']['blockers']);
        $this->assertTrue($body['data']['gateway']['on_loopback']);
    }

    #[Test]
    public function switching_the_gateway_off_withdraws_readiness_without_losing_the_checks(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $this->workingStack();
        AiSettings::put(AiSettings::ENABLED, false);

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertFalse($body['data']['ready']);
        // The probe still stands; only the switch moved. Two facts, kept apart.
        $this->assertTrue($body['data']['gateway']['connection_checked']);
        $this->assertSame('The AI integration is switched off.', $body['data']['gateway']['why_not_ready']);
    }

    // ─── Privacy ──────────────────────────────────────────────────────────────────────────

    #[Test]
    public function protected_mode_is_the_default_and_says_what_it_does(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $privacy = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json('data.privacy');

        $this->assertSame('protected', $privacy['mode']);
        $this->assertTrue($privacy['protected']);
        $this->assertSame(Classification::INTERNAL, $privacy['hosted_ceiling']);
        $this->assertSame(
            'Protected mode: a hosted provider receives at most the company’s own figures, naming nobody, '
                .'and names are replaced with references before anything is sent.',
            $privacy['explained'],
        );
    }

    #[Test]
    public function the_arabic_reading_is_arabic_throughout(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $body = $this->actingAs($owner)
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/ai/status')
            ->assertOk()
            ->json();

        $this->assertSame('ar', $body['meta']['locale']);
        $this->assertSame('لم يُضبط عنوان البوابة.', $body['data']['gateway']['why_not_ready']);
        $this->assertContains('لم يُضَف أي مزوّد.', $body['data']['blockers']);
    }

    #[Test]
    public function a_provider_is_named_in_the_requested_language(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $this->workingStack();

        $english = $this->actingAs($owner)->getJson('/api/v1/ai/status')->json('data.providers.0.name');
        $arabic = $this->actingAs($owner)
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/ai/status')
            ->json('data.providers.0.name');

        $this->assertSame('OpenAI', $english);
        $this->assertSame('أوبن إيه آي', $arabic);
    }

    // ─── The key, and who sees the administration ─────────────────────────────────────────

    #[Test]
    public function the_gateway_key_is_only_ever_reported_masked(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();

        $response = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk();

        $this->assertSame('••••••••1234', $response->json('data.gateway.key'));
        $this->assertStringNotContainsString('sk-premier-test-key', $response->getContent());
    }

    #[Test]
    public function a_reader_who_may_only_use_the_ai_is_told_whether_it_works_and_nothing_more(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith([Permissions::AI_USE], [$company->id]);

        $this->configure();
        $this->workingStack();
        AiBudget::query()->create([
            'scope' => AiBudget::GLOBAL,
            'period' => AiBudget::MONTHLY,
            'limit_usd' => '50.000000',
            'is_enabled' => true,
        ]);

        $body = $this->actingAs($user)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertSame('use', $body['meta']['scope']);
        $this->assertSame(['gateway', 'privacy', 'ready', 'blockers'], array_keys($body['data']));
        $this->assertSame(['enabled', 'why_not_ready'], array_keys($body['data']['gateway']));
        $this->assertSame(['protected', 'explained'], array_keys($body['data']['privacy']));
        $this->assertTrue($body['data']['ready']);

        // No address, no key — not even masked — and nothing about providers or spend.
        $this->assertArrayNotHasKey('key', $body['data']['gateway']);
        $this->assertArrayNotHasKey('address', $body['data']['gateway']);
        $this->assertArrayNotHasKey('providers', $body['data']);
        $this->assertArrayNotHasKey('models', $body['data']);
        $this->assertArrayNotHasKey('profiles', $body['data']);
        $this->assertArrayNotHasKey('budgets', $body['data']);
    }

    #[Test]
    public function a_manager_sees_the_providers_models_profiles_and_budgets(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);

        $this->configure();
        $model = $this->workingStack();
        AiBudget::query()->create([
            'scope' => AiBudget::GLOBAL,
            'period' => AiBudget::MONTHLY,
            'limit_usd' => '50.000000',
            'warn_at_fraction' => '0.800',
            'is_enabled' => true,
        ]);
        AiSpend::query()->create([
            'ai_model_id' => $model->id,
            'user_id' => $owner->id,
            'state' => AiSpend::SETTLED,
            'estimated_cost' => '12.000000',
            'actual_cost' => '12.000000',
            'cost_known' => true,
            'reserved_at' => now(),
            'settled_at' => now(),
        ]);

        $body = $this->actingAs($owner)->getJson('/api/v1/ai/status')->assertOk()->json();

        $this->assertSame('manage', $body['meta']['scope']);
        $this->assertSame('openai', $body['data']['providers'][0]['key']);
        $this->assertSame(Classification::INTERNAL, $body['data']['providers'][0]['approved_for']);
        $this->assertSame(1, $body['data']['providers'][0]['models']);
        $this->assertSame('premier-fast', $body['data']['models'][0]['gateway_name']);
        $this->assertTrue($body['data']['models'][0]['price_known']);
        $this->assertSame('chat', $body['data']['profiles'][0]['key']);
        $this->assertSame(1, $body['data']['profiles'][0]['models']);

        /*
         * And the chain itself, in position order.
         *
         * Only the count was published, so the one screen that *writes* the fallback order had
         * no way to read it back: an edit that changed only a profile's name still had to send
         * a full replacement list of models, reconstructed from memory. An order nobody can
         * read is an order nobody can correct, and the order is the whole meaning of a chain —
         * step 1 is asked first and the rest are what happens when it is refused.
         */
        $this->assertSame(
            [['position' => 1, 'ai_model_id' => $model->id, 'model' => $model->name, 'gateway_name' => 'premier-fast']],
            $body['data']['profiles'][0]['steps'],
        );
        $this->assertSame('50.000000', $body['data']['budgets'][0]['limit']);
        $this->assertSame('12.000000', $body['data']['budgets'][0]['committed']);
        $this->assertSame('38.000000', $body['data']['budgets'][0]['remaining']);
    }

    #[Test]
    public function a_reader_with_no_ai_permission_at_all_is_refused(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$company->id]);

        $this->actingAs($user)->getJson('/api/v1/ai/status')->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/ai/capabilities')->assertForbidden();
    }

    #[Test]
    public function an_unauthenticated_request_gets_nothing(): void
    {
        $this->getJson('/api/v1/ai/status')->assertUnauthorized();
        $this->getJson('/api/v1/ai/capabilities')->assertUnauthorized();
    }

    // ─── Capabilities ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function capabilities_lists_only_the_tools_this_reader_may_use(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $wide = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], [$company->id]);
        $narrow = $this->userWith([Permissions::AI_USE], [$company->id]);

        $all = $this->actingAs($wide)->getJson('/api/v1/ai/capabilities')->assertOk()->json('data');
        $none = $this->actingAs($narrow)->getJson('/api/v1/ai/capabilities')->assertOk()->json('data');

        // Every tool this reader may use, and no other. The two report tools are absent
        // because they need `reports.view`, which this reader does not hold — a tool the
        // assistant would refuse on sight is not a capability. `forecast` is absent for the
        // same reason since §27's `dashboard.view_forecasts` was carved out of `dashboard.view`:
        // this reader may read the dashboard and may not read a projected figure, on the screen
        // or through the assistant. Of V3 §41's six, only `concentration_analysis` survives
        // here, because it needs nothing beyond `dashboard.view` — the metric and the dimension
        // it is asked for carry their own permissions and are refused by name inside the query.
        $this->assertSame(
            ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights', 'financial_audit',
                'concentration_analysis'],
            array_column($all['tools'], 'name'),
        );

        $reporting = $this->userWith(
            [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::REPORTS_VIEW],
            [$company->id],
        );

        $this->assertSame(
            ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights',
                'list_reports', 'run_report', 'financial_audit', 'forecast', 'concentration_analysis'],
            array_column(
                $this->actingAs($reporting)->getJson('/api/v1/ai/capabilities')->assertOk()->json('data.tools'),
                'name',
            ),
        );

        // Every tool in this phase reads the dashboard. Without that permission the assistant
        // can look nothing up, and says so rather than listing tools it would then refuse.
        $this->assertSame([], $none['tools']);
        $this->assertSame(12, $all['call_ceiling']);
    }

    /**
     * The three §27 keys that gate a tool rather than a route.
     *
     * `NamedPermissionGateTest` holds the HTTP side: a route declares its key in
     * `routes/api.php` and the middleware refuses. A tool runs in process, so its key lives in
     * `AiTool::permission()` and the refusal happens when the catalogue is assembled — a
     * different mechanism, and one the route table cannot reach. Each row is the parent grant
     * the tool used to answer to, and the narrowed key §27 asked for.
     *
     * @return array<string, array{0: string, 1: list<string>, 2: string}>
     */
    public static function narrowedTools(): array
    {
        return [
            // §27 "view subscriptions". The recurring-revenue book was inside `sales.view`.
            'the subscription book' => [
                'subscription_intelligence',
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                Permissions::SALES_VIEW_SUBSCRIPTIONS,
            ],
            // §27 "view simulations". §36's levers were inside `finance.view`.
            'a what-if simulation' => [
                'simulate_scenario',
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                Permissions::FINANCE_VIEW_SIMULATIONS,
            ],
            // §27 "view forecasts". A projection was inside `dashboard.view`.
            'a statistical projection' => [
                'forecast',
                [Permissions::AI_USE, Permissions::DASHBOARD_VIEW],
                Permissions::DASHBOARD_VIEW_FORECASTS,
            ],
        ];
    }

    #[Test]
    #[DataProvider('narrowedTools')]
    public function a_tool_behind_a_narrowed_key_is_withheld_from_the_parent_grant_alone(
        string $tool,
        array $parents,
        string $narrowed,
    ): void {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        $without = $this->actingAs($this->userWith($parents, [$company->id]))
            ->getJson('/api/v1/ai/capabilities')->assertOk()->json('data.tools');

        self::assertNotContains(
            $tool,
            array_column($without, 'name'),
            "{$tool} was offered to a reader holding only the grant it was carved out of",
        );

        // The same reader, one key richer. The narrowed key is listed after its parent because
        // `User::hasPermission()` requires both: a refinement on its own grants nothing.
        $with = $this->actingAs($this->userWith([...$parents, $narrowed], [$company->id]))
            ->getJson('/api/v1/ai/capabilities')->assertOk()->json('data.tools');

        self::assertContains(
            $tool,
            array_column($with, 'name'),
            "{$narrowed} did not open {$tool}, so the key gates something else",
        );
    }

    #[Test]
    public function capabilities_reports_readiness_without_pretending_the_tools_are_reachable(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], [$company->id]);

        $off = $this->actingAs($user)->getJson('/api/v1/ai/capabilities')->assertOk()->json();
        $this->assertFalse($off['meta']['ready']);
        // The tools are still described: what the assistant *could* look up is a fact about the
        // reader's permissions, not about whether a gateway happens to be up.
        $this->assertNotSame([], $off['data']['tools']);

        $this->configure();
        $on = $this->actingAs($user)->getJson('/api/v1/ai/capabilities')->assertOk()->json();
        $this->assertTrue($on['meta']['ready']);
    }

    #[Test]
    public function no_tool_hands_a_client_or_a_model_a_company_argument(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], [$company->id]);

        $tools = $this->actingAs($user)->getJson('/api/v1/ai/capabilities')->assertOk()->json('data.tools');

        // A client is told the names and the purposes. It is not handed a callable schema,
        // because nothing a client sends decides which company a tool reads: the registry
        // builds the arguments itself from the signed-in session.
        foreach ($tools as $tool) {
            $this->assertSame(['name', 'purpose'], array_keys($tool));
        }

        // And the schemas the model does receive declare no such argument either.
        $context = new ToolContext($user, app(CompanyContext::class));
        $said = strtolower(json_encode(
            app(ToolRegistry::class)->definitions($context),
            JSON_THROW_ON_ERROR,
        ));
        foreach (['company_id', '"companies"', 'user_id', 'sql', '"table"'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $said);
        }
    }
}
