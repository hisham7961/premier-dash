<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiSpend;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Turning the AI on: the only path the owner has, and the ways it refuses to be rushed.
 *
 * Three claims are under test here.
 *
 * **Nothing turns itself on.** A provider is added approved for nothing. A model discovered
 * from the gateway's catalogue is listed, disabled and unpriced — *"do not claim a model is
 * verified simply because it appears in a provider catalog."* A profile is created switched
 * off. Every one of those is a separate decision with a person's name against it.
 *
 * **A paid call is asked for in writing.** The verification endpoint is the one place in this
 * application that deliberately spends the owner's money at a provider, so it refuses without
 * an explicit authorisation and a typed confirmation of which model is about to be paid for.
 *
 * **The key is write-only.** It goes in through this controller and comes back, from anywhere,
 * only as a mask.
 */
final class AiAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        return $this->userWith([Permissions::AI_USE, Permissions::AI_MANAGE], [$company->id]);
    }

    private function provider(array $attributes = []): AiProvider
    {
        return AiProvider::query()->create(array_merge([
            'key' => 'openai',
            'name' => 'OpenAI',
            'name_ar' => 'أوبن إيه آي',
            'kind' => 'openai',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
        ], $attributes));
    }

    private function model(AiProvider $provider, array $attributes = []): AiModel
    {
        return AiModel::query()->create(array_merge([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'premier-fast',
            'name' => 'Fast',
            'name_ar' => 'سريع',
        ], $attributes));
    }

    // ─── The gateway ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function saving_the_gateway_stores_the_key_encrypted_and_returns_it_masked(): void
    {
        $admin = $this->admin();

        $body = $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://litellm:4000/',
            'key' => 'sk-premier-written-once-9876',
            'enabled' => true,
        ])->assertOk()->json();

        $this->assertSame('http://litellm:4000', $body['data']['gateway']['address']);
        $this->assertSame('••••••••9876', $body['data']['gateway']['key']);
        $this->assertTrue($body['data']['gateway']['enabled']);

        $row = AppSetting::query()->where('key', AiSettings::KEY)->firstOrFail();
        $this->assertTrue($row->is_secret);
        $this->assertStringNotContainsString('sk-premier', json_encode($row->value, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_gateway_at_a_public_address_is_refused_before_it_is_stored(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'https://gateway.example.com',
            'key' => 'sk-premier-nope',
            'enabled' => true,
        ])->assertStatus(422)->assertJsonPath('errors.url.0', 'the gateway must be on a private network');

        // Refused means not stored, not stored-and-flagged.
        $this->assertSame('', AiGateway::baseUrl());
        $this->assertSame('', AiGateway::key());
    }

    #[Test]
    public function changing_the_address_withdraws_a_tick_earned_against_the_old_one(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4000',
            'key' => 'sk-premier-first-key-1111',
            'enabled' => true,
        ])->assertOk();

        AiGateway::rememberProbe(true);
        $this->assertTrue(AiGateway::probePassed());

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4100',
            'enabled' => true,
        ])->assertOk();

        // A different gateway. The old gateway's health says nothing about this one.
        $this->assertFalse(AiGateway::probePassed());
    }

    #[Test]
    public function the_key_may_be_left_alone_while_the_address_changes(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4000',
            'key' => 'sk-premier-keep-me-2222',
            'enabled' => true,
        ])->assertOk();

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://litellm:4000',
            'enabled' => false,
        ])->assertOk();

        $this->assertSame('sk-premier-keep-me-2222', AiGateway::key());
        $this->assertFalse(AiGateway::enabled());
    }

    #[Test]
    public function the_audit_trail_records_that_the_key_changed_and_never_what_it_changed_to(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4000',
            'key' => 'sk-premier-secret-3333',
            'enabled' => true,
        ])->assertOk();

        $entry = AuditLog::query()->where('action', 'ai.gateway_configured')->firstOrFail();

        $this->assertTrue($entry->changes['key_changed']);
        $this->assertStringNotContainsString('sk-premier', json_encode($entry->changes, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function probing_the_gateway_records_the_check_and_reports_the_version(): void
    {
        $admin = $this->admin();
        $this->configure($admin);

        Http::fake(['127.0.0.1:4000/health/liveliness' => Http::response(
            'I\'m alive!',
            200,
            ['x-litellm-version' => '1.83.14'],
        )]);

        $body = $this->actingAs($admin)
            ->postJson('/api/v1/ai/gateway/probe')
            ->assertOk()
            ->json();

        $this->assertTrue($body['data']['ok']);
        $this->assertSame('1.83.14', $body['data']['gateway_version']);
        $this->assertTrue(AiGateway::probePassed());
        // A health check is not a model answering, and the reply says so rather than leaving it
        // to be assumed.
        $this->assertStringContainsString('No model has been verified', $body['meta']['note']);
        $this->assertFalse(AiGateway::generationVerified());
    }

    #[Test]
    public function a_gateway_that_rejects_the_key_is_reported_as_a_key_problem(): void
    {
        $admin = $this->admin();
        $this->configure($admin);

        Http::fake(['127.0.0.1:4000/*' => Http::response(
            ['error' => ['message' => 'Invalid proxy server token passed', 'type' => 'auth_error']],
            401,
        )]);

        $body = $this->actingAs($admin)->postJson('/api/v1/ai/gateway/probe')->assertStatus(502)->json();

        $this->assertFalse($body['data']['ok']);
        $this->assertSame(401, $body['data']['status']);
        $this->assertFalse(AiGateway::probePassed());
    }

    #[Test]
    public function nothing_is_sent_when_the_destination_is_refused(): void
    {
        $admin = $this->admin();
        // Stored before the guard tightened, or by a migration from an older release.
        AiSettings::put(AiSettings::URL, 'https://gateway.example.com');
        AiSettings::put(AiSettings::KEY, 'sk-premier-x', true);

        Http::fake();

        $this->actingAs($admin)->postJson('/api/v1/ai/gateway/probe')->assertStatus(502);

        Http::assertNothingSent();
    }

    // ─── Discovery ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_discovered_model_is_listed_and_nothing_more(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $this->provider();

        Http::fake(['127.0.0.1:4000/v1/models' => Http::response([
            'data' => [
                ['id' => 'premier-fast', 'object' => 'model'],
                ['id' => 'premier-deep', 'object' => 'model'],
                ['id' => 'premier-fast', 'object' => 'model'],
            ],
        ])]);

        $body = $this->actingAs($admin)
            ->postJson('/api/v1/ai/gateway/discover', ['provider' => 'openai'])
            ->assertOk()
            ->json();

        $this->assertSame(['premier-fast', 'premier-deep'], $body['data']['listed']);
        $this->assertSame(['premier-fast', 'premier-deep'], $body['data']['added']);

        $model = AiModel::query()->where('gateway_name', 'premier-fast')->firstOrFail();
        $this->assertNotNull($model->listed_at);
        $this->assertFalse((bool) $model->is_enabled);
        $this->assertFalse($model->generationVerified());
        $this->assertFalse($model->costKnown());
        // Unknown is not no: nobody has established whether this model takes tools.
        $this->assertNull($model->supports_tools);
        $this->assertStringContainsString('has not been', $body['meta']['note']);
    }

    #[Test]
    public function discovering_twice_does_not_duplicate_or_re_list_a_model(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $provider = $this->provider();
        $this->model($provider, ['is_enabled' => true]);

        Http::fake(['127.0.0.1:4000/v1/models' => Http::response([
            'data' => [['id' => 'premier-fast']],
        ])]);

        $body = $this->actingAs($admin)
            ->postJson('/api/v1/ai/gateway/discover', ['provider' => 'openai'])
            ->assertOk()
            ->json();

        $this->assertSame([], $body['data']['added']);
        $this->assertSame(1, AiModel::query()->where('gateway_name', 'premier-fast')->count());
        // A re-listing does not quietly disable a model the owner had already enabled.
        $this->assertTrue((bool) AiModel::query()->where('gateway_name', 'premier-fast')->first()->is_enabled);
    }

    #[Test]
    public function an_empty_catalogue_is_an_answer_rather_than_an_error(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $this->provider();

        Http::fake(['127.0.0.1:4000/v1/models' => Http::response(['data' => []])]);

        $body = $this->actingAs($admin)
            ->postJson('/api/v1/ai/gateway/discover', ['provider' => 'openai'])
            ->assertOk()
            ->json();

        $this->assertSame([], $body['data']['listed']);
    }

    // ─── Providers, models and profiles ───────────────────────────────────────────────────

    #[Test]
    public function raising_what_a_provider_may_receive_records_who_said_so(): void
    {
        $admin = $this->admin();
        $provider = $this->provider(['max_classification' => Classification::NONE]);

        $this->actingAs($admin)->putJson("/api/v1/ai/providers/{$provider->id}", [
            'name' => 'OpenAI',
            'name_ar' => 'أوبن إيه آي',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ])->assertOk();

        $provider->refresh();

        $this->assertSame(Classification::CONFIDENTIAL, $provider->classificationCeiling());
        $this->assertSame($admin->id, $provider->approved_by);
        $this->assertNotNull($provider->approved_at);
    }

    #[Test]
    public function lowering_what_a_provider_may_receive_is_not_treated_as_an_approval(): void
    {
        $admin = $this->admin();
        $provider = $this->provider([
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now()->subMonth(),
        ]);
        $stamped = $provider->approved_at;

        $this->actingAs($admin)->putJson("/api/v1/ai/providers/{$provider->id}", [
            'name' => 'OpenAI',
            'name_ar' => 'أوبن إيه آي',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::PUBLIC,
            'is_enabled' => true,
        ])->assertOk();

        $provider->refresh();

        $this->assertSame(Classification::PUBLIC, $provider->classificationCeiling());
        $this->assertSame($stamped->toIso8601String(), $provider->approved_at->toIso8601String());
    }

    #[Test]
    public function a_new_provider_may_be_added_approved_for_nothing(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/v1/ai/providers', [
            'key' => 'anthropic',
            'name' => 'Anthropic',
            'name_ar' => 'أنثروبيك',
            'kind' => 'anthropic',
            'is_local' => false,
            'max_classification' => Classification::NONE,
            'is_enabled' => false,
        ])->assertOk();

        $provider = AiProvider::query()->where('key', 'anthropic')->firstOrFail();

        $this->assertTrue($provider->approvedForNothing());
        $this->assertNull($provider->approved_at);
    }

    #[Test]
    public function a_price_may_be_left_unknown_and_is_not_read_as_free(): void
    {
        $admin = $this->admin();
        $model = $this->model($this->provider());

        $this->actingAs($admin)->putJson("/api/v1/ai/models/{$model->id}", [
            'name' => 'Fast',
            'name_ar' => 'سريع',
            'cost_input_per_million' => null,
            'cost_output_per_million' => null,
            'supports_tools' => true,
            'is_enabled' => true,
        ])->assertOk();

        $model->refresh();

        $this->assertFalse($model->costKnown());
        $this->assertTrue($model->capabilityKnown('supports_tools'));
        $this->assertFalse($model->capabilityKnown('supports_vision'));
    }

    #[Test]
    public function the_transcription_capability_can_be_recorded_through_the_api(): void
    {
        $admin = $this->admin();
        $model = $this->model($this->provider());

        $this->assertNull($model->supports_transcription, 'nothing has been established yet');

        $this->actingAs($admin)->putJson("/api/v1/ai/models/{$model->id}", [
            'name' => 'Fast',
            'name_ar' => 'سريع',
            'supports_transcription' => true,
            'is_enabled' => true,
        ])->assertOk();

        $model->refresh();

        // Without this the column could only ever be set by hand in the database, so the
        // router found no transcribing model and §33's voice question had nowhere to go
        // (LAR-01).
        $this->assertTrue($model->supports_transcription);
        $this->assertTrue($model->capabilityKnown('supports_transcription'));
    }

    #[Test]
    public function the_transcription_capability_has_three_answers_and_reaches_the_screen(): void
    {
        $admin = $this->admin();
        $provider = $this->provider();
        $this->model($provider, ['gateway_name' => 'premier-unknown']);
        $this->model($provider, [
            'gateway_name' => 'premier-no',
            'supports_transcription' => false,
        ]);
        $this->model($provider, [
            'gateway_name' => 'premier-yes',
            'supports_transcription' => true,
        ]);

        $models = collect(
            $this->actingAs($admin)->getJson('/api/v1/ai/status')->assertOk()->json('data.models')
        )->keyBy('gateway_name');

        // Null is "nobody has established this", which is why the router will not send
        // confidential audio to it. Three answers, not two.
        $this->assertNull($models['premier-unknown']['supports_transcription']);
        $this->assertFalse($models['premier-no']['supports_transcription']);
        $this->assertTrue($models['premier-yes']['supports_transcription']);
    }

    #[Test]
    public function editing_a_record_in_one_language_does_not_overwrite_its_name_in_the_other(): void
    {
        $admin = $this->admin();
        $provider = $this->provider();
        $model = $this->model($provider);
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Conversation',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => false,
        ]);

        // The screen is being read in English, so `name` is the English one. An editor given
        // only that has nothing to put in the Arabic field: it used to copy the English name
        // into both, replacing the Arabic name on every save. Both names are now sent.
        $data = $this->actingAs($admin)
            ->withHeader('X-Locale', 'en')
            ->getJson('/api/v1/ai/status')->assertOk()->json('data');

        foreach ([
            ['providers', $provider->key, 'OpenAI', 'أوبن إيه آي'],
            ['models', $model->gateway_name, 'Fast', 'سريع'],
            ['profiles', $profile->key, 'Conversation', 'محادثة'],
        ] as [$group, $key, $english, $arabic]) {
            $row = collect($data[$group])->firstWhere(
                $group === 'models' ? 'gateway_name' : 'key',
                $key,
            );

            $this->assertSame($english, $row['name'], "$group: the name read in English");
            $this->assertSame($english, $row['name_en'], "$group: the English name");
            $this->assertSame($arabic, $row['name_ar'], "$group: the Arabic name");
        }
    }

    #[Test]
    public function a_profile_stores_its_models_in_the_order_they_will_be_tried(): void
    {
        $admin = $this->admin();
        $provider = $this->provider();
        $fast = $this->model($provider);
        $deep = $this->model($provider, ['gateway_name' => 'premier-deep', 'name' => 'Deep', 'name_ar' => 'عميق']);

        $this->actingAs($admin)->postJson('/api/v1/ai/profiles', [
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
            'models' => [$deep->id, $fast->id, $deep->id],
        ])->assertOk();

        $profile = AiRoutingProfile::query()->where('key', 'chat')->firstOrFail();
        $steps = $profile->steps()->get();

        // A repeat is dropped rather than stored twice: the table has a unique constraint on
        // it, and a fallback to the model that just failed is not a fallback.
        $this->assertSame([$deep->id, $fast->id], $steps->pluck('ai_model_id')->all());
        $this->assertSame([1, 2], $steps->pluck('position')->all());
    }

    /**
     * Renaming a profile does not require re-sending its fallback chain.
     *
     * `models` was unconditionally required, and the chain was published only as a count — so
     * the one screen that writes the order could not read it, and every edit to a profile,
     * however small, had to send a replacement list reconstructed from memory. Getting it wrong
     * silently reordered which model is asked first.
     */
    #[Test]
    public function a_profile_can_be_renamed_without_re_sending_its_models(): void
    {
        $admin = $this->admin();
        $provider = $this->provider();
        $fast = $this->model($provider);
        $deep = $this->model($provider, ['gateway_name' => 'premier-deep', 'name' => 'Deep', 'name_ar' => 'عميق']);

        $this->actingAs($admin)->postJson('/api/v1/ai/profiles', [
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
            'models' => [$deep->id, $fast->id],
        ])->assertOk();

        $profile = AiRoutingProfile::query()->where('key', 'chat')->firstOrFail();

        $this->actingAs($admin)->putJson('/api/v1/ai/profiles/'.$profile->id, [
            'name' => 'Conversation',
            'name_ar' => 'حوار',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
        ])->assertOk();

        $profile->refresh();

        $this->assertSame('Conversation', (string) $profile->name);
        // And the chain is exactly as it was, in the order it was written in.
        $this->assertSame([$deep->id, $fast->id], $profile->steps()->orderBy('position')->pluck('ai_model_id')->all());
    }

    #[Test]
    public function a_profile_must_name_at_least_one_model(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/v1/ai/profiles', [
            'key' => 'empty',
            'name' => 'Empty',
            'name_ar' => 'فارغ',
            'purpose' => 'chat',
            'max_classification' => Classification::INTERNAL,
            'is_enabled' => true,
            'models' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('models');
    }

    #[Test]
    public function a_budget_is_set_once_per_scope_and_period(): void
    {
        $admin = $this->admin();

        foreach (['50', '80'] as $limit) {
            $this->actingAs($admin)->putJson('/api/v1/ai/budgets', [
                'scope' => AiBudget::GLOBAL,
                'period' => AiBudget::MONTHLY,
                'limit_usd' => $limit,
                'warn_at_fraction' => '0.8',
                'is_enabled' => true,
            ])->assertOk();
        }

        $this->assertSame(1, AiBudget::query()->count());
        $this->assertSame('80.000000', AiBudget::query()->firstOrFail()->limit_usd);
    }

    // ─── Verification ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_paid_generation_test_is_refused_without_an_explicit_authorisation(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $model = $this->model($this->provider(), ['is_enabled' => true]);

        Http::fake();

        $this->actingAs($admin)
            ->postJson("/api/v1/ai/models/{$model->id}/verify", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('authorised');

        Http::assertNothingSent();
        $this->assertFalse($model->fresh()->generationVerified());
    }

    #[Test]
    public function a_paid_generation_test_is_refused_when_the_wrong_model_is_confirmed(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $model = $this->model($this->provider(), ['is_enabled' => true]);

        Http::fake();

        $this->actingAs($admin)->postJson("/api/v1/ai/models/{$model->id}/verify", [
            'authorised' => true,
            'confirm_model' => 'premier-deep',
        ])->assertStatus(422)->assertJsonValidationErrors('confirm_model');

        Http::assertNothingSent();
    }

    #[Test]
    public function an_authorised_generation_test_records_the_tick_the_cost_and_the_authoriser(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $model = $this->model($this->provider(), [
            'is_enabled' => true,
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
        ]);

        Http::fake(['127.0.0.1:4000/v1/chat/completions' => Http::response(
            [
                'id' => 'chatcmpl-verify',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'ready'], 'finish_reason' => 'stop']],
                'model' => 'premier-fast',
                'usage' => ['prompt_tokens' => 21, 'completion_tokens' => 2, 'total_tokens' => 23],
            ],
            200,
            ['x-litellm-response-cost' => '0.000093'],
        )]);

        $body = $this->actingAs($admin)->postJson("/api/v1/ai/models/{$model->id}/verify", [
            'authorised' => true,
            'confirm_model' => 'premier-fast',
        ])->assertOk()->json();

        $this->assertTrue($body['data']['ok']);
        $this->assertFalse($body['data']['mock']);
        $this->assertSame('0.000093', $body['data']['cost']);
        $this->assertTrue($body['data']['cost_known']);
        $this->assertStringContainsString('may have been charged', $body['meta']['note']);

        $model->refresh();
        $this->assertTrue($model->generationVerified());
        $this->assertSame($admin->id, $model->generation_authorised_by);
    }

    #[Test]
    public function a_failed_generation_test_leaves_the_model_unverified_and_releases_the_hold(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $model = $this->model($this->provider(), [
            'is_enabled' => true,
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
        ]);
        AiBudget::query()->create([
            'scope' => AiBudget::GLOBAL,
            'period' => AiBudget::MONTHLY,
            'limit_usd' => '10.000000',
            'is_enabled' => true,
        ]);

        Http::fake(['127.0.0.1:4000/v1/chat/completions' => Http::response(
            ['error' => ['message' => 'litellm.ContextWindowExceededError: too long', 'type' => 'bad_request']],
            400,
        )]);

        $body = $this->actingAs($admin)->postJson("/api/v1/ai/models/{$model->id}/verify", [
            'authorised' => true,
            'confirm_model' => 'premier-fast',
        ])->assertStatus(502)->json();

        $this->assertFalse($body['data']['ok']);
        $this->assertSame('context_window_exceeded', $body['data']['failure']);
        $this->assertFalse($model->fresh()->generationVerified());
        // The money that was held for a call that failed goes back.
        $this->assertSame('released', AiSpend::query()->firstOrFail()->state);
    }

    #[Test]
    public function a_mock_provider_is_verified_without_ceremony_and_charged_nothing(): void
    {
        $admin = $this->admin();
        $this->configure($admin);
        $model = $this->model(
            $this->provider(['key' => 'demo', 'kind' => AiProvider::KIND_MOCK, 'is_local' => true]),
            ['is_enabled' => true],
        );

        Http::fake();

        $body = $this->actingAs($admin)
            ->postJson("/api/v1/ai/models/{$model->id}/verify", [])
            ->assertOk()
            ->json();

        $this->assertTrue($body['data']['ok']);
        $this->assertTrue($body['data']['mock']);
        $this->assertSame('0', $body['data']['cost']);
        $this->assertStringContainsString('Nothing was sent', $body['meta']['note']);
        // Nothing left the process, whatever the outcome says.
        Http::assertNothingSent();
    }

    // ─── Who may do any of this ───────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_who_may_only_use_the_ai_may_configure_none_of_it(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith([Permissions::AI_USE], [$company->id]);
        $provider = $this->provider();
        $model = $this->model($provider);

        $this->actingAs($user)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4000', 'enabled' => true,
        ])->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/ai/gateway/probe')->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/ai/gateway/discover', ['provider' => 'openai'])->assertForbidden();
        $this->actingAs($user)->putJson('/api/v1/ai/privacy', ['mode' => 'approved'])->assertForbidden();
        $this->actingAs($user)->putJson("/api/v1/ai/providers/{$provider->id}", [])->assertForbidden();
        $this->actingAs($user)->putJson("/api/v1/ai/models/{$model->id}", [])->assertForbidden();
        $this->actingAs($user)->postJson("/api/v1/ai/models/{$model->id}/verify", [
            'authorised' => true, 'confirm_model' => 'premier-fast',
        ])->assertForbidden();
        $this->actingAs($user)->putJson('/api/v1/ai/budgets', [])->assertForbidden();

        $this->assertSame('', AiGateway::baseUrl());
    }

    #[Test]
    public function relaxing_the_privacy_mode_is_recorded_as_a_decision(): void
    {
        $admin = $this->admin();

        $body = $this->actingAs($admin)
            ->putJson('/api/v1/ai/privacy', ['mode' => AiSettings::PRIVACY_APPROVED])
            ->assertOk()
            ->json();

        $this->assertSame('approved', $body['data']['privacy']['mode']);
        $this->assertFalse($body['data']['privacy']['protected']);

        $entry = AuditLog::query()->where('action', 'ai.privacy_mode_changed')->firstOrFail();
        $this->assertSame('protected', $entry->changes['before']);
        $this->assertSame('approved', $entry->changes['after']);
    }

    private function configure(User $admin): void
    {
        $this->actingAs($admin)->putJson('/api/v1/ai/gateway', [
            'url' => 'http://127.0.0.1:4000',
            'key' => 'sk-premier-test-key-1234',
            'enabled' => true,
        ])->assertOk();
    }
}
