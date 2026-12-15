<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Domain\Ai\Routing\Router;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The outbound gate, and the router that answers to it.
 *
 * Everything here is one question asked many ways: can this data leave through this provider?
 * The answer has to be decided in application code, before a request is built, because a model
 * instructed to keep a secret is a model asked nicely — *"system prompts are not security
 * boundaries."*
 *
 * The case worth the most attention is the fallback. A primary model approved for customer
 * names fails; the next model in the profile is not approved for them. Every reasonable-looking
 * implementation of "try the next one" sends the names anyway, and the brief names that exact
 * failure: *"Never send protected data to a fallback provider that is not approved for that
 * classification."*
 */
final class OutboundPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function provider(array $attributes = []): AiProvider
    {
        static $n = 0;
        $n++;

        return AiProvider::query()->create(array_merge([
            'key' => 'provider-'.$n,
            'name' => 'Provider '.$n,
            'name_ar' => 'مزوّد '.$n,
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ], $attributes));
    }

    private function model(AiProvider $provider, array $attributes = []): AiModel
    {
        static $n = 0;
        $n++;

        return AiModel::query()->create(array_merge([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'model-'.$n,
            'name' => 'Model '.$n,
            'name_ar' => 'نموذج '.$n,
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
            'is_enabled' => true,
        ], $attributes));
    }

    private function profile(array $models, array $attributes = []): AiRoutingProfile
    {
        static $n = 0;
        $n++;

        $profile = AiRoutingProfile::query()->create(array_merge([
            'key' => 'profile-'.$n,
            'name' => 'Profile '.$n,
            'name_ar' => 'ملف '.$n,
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ], $attributes));

        foreach (array_values($models) as $index => $model) {
            AiRoutingStep::query()->create([
                'ai_routing_profile_id' => $profile->id,
                'ai_model_id' => $model->id,
                'position' => $index + 1,
            ]);
        }

        return $profile->fresh();
    }

    /** Protected mode is the default, so most tests say when they are turning it off. */
    private function approvedMode(): void
    {
        AiSettings::put(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_APPROVED);
    }

    // ─── The scale itself ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_request_is_as_sensitive_as_its_most_sensitive_part(): void
    {
        $this->assertSame(
            Classification::CONFIDENTIAL,
            Classification::highest([Classification::PUBLIC, Classification::INTERNAL, Classification::CONFIDENTIAL]),
        );
        $this->assertSame(Classification::PUBLIC, Classification::highest([]));
    }

    #[Test]
    public function an_unrecognised_classification_is_treated_as_the_most_sensitive(): void
    {
        // A typo in a stored ceiling must fail closed. Ranked below `public`, it would let
        // everything through.
        $this->assertTrue(Classification::exceeds('somethign-mistyped', Classification::RESTRICTED));
        $this->assertTrue(Classification::exceeds(Classification::PUBLIC, 'somethign-mistyped'));
    }

    #[Test]
    public function nothing_clears_a_ceiling_of_none(): void
    {
        foreach (Classification::levels() as $level) {
            $this->assertTrue(Classification::exceeds($level, Classification::NONE), $level);
        }
    }

    // ─── The provider's own approval ──────────────────────────────────────────────────────

    #[Test]
    public function a_provider_starts_approved_for_nothing(): void
    {
        $provider = AiProvider::query()->create([
            'key' => 'fresh', 'name' => 'Fresh', 'name_ar' => 'جديد', 'kind' => 'openai',
        ]);

        $this->assertTrue($provider->approvedForNothing());
        $this->assertFalse($provider->is_enabled);
        $this->assertFalse($provider->mayReceive(Classification::PUBLIC));
    }

    #[Test]
    public function an_unapproved_provider_refuses_even_public_figures(): void
    {
        $model = $this->model($this->provider(['max_classification' => Classification::NONE]));

        $decision = OutboundPolicy::decide(Classification::PUBLIC, $model);

        $this->assertFalse($decision->allowed);
        $this->assertSame('provider_unapproved', $decision->reason);
        $this->assertStringContainsString('not been approved', $decision->said['en']);
    }

    #[Test]
    public function a_switched_off_provider_refuses_whatever_it_is_approved_for(): void
    {
        $model = $this->model($this->provider([
            'max_classification' => Classification::RESTRICTED,
            'is_enabled' => false,
        ]));

        $decision = OutboundPolicy::decide(Classification::PUBLIC, $model);

        $this->assertFalse($decision->allowed);
        $this->assertSame('provider_disabled', $decision->reason);
    }

    #[Test]
    public function a_provider_approved_for_business_figures_does_not_get_personal_details(): void
    {
        $this->approvedMode();
        $model = $this->model($this->provider(['max_classification' => Classification::CONFIDENTIAL]));

        $this->assertTrue(OutboundPolicy::decide(Classification::CONFIDENTIAL, $model)->allowed);

        $decision = OutboundPolicy::decide(Classification::RESTRICTED, $model);

        $this->assertFalse($decision->allowed);
        $this->assertSame('above_ceiling', $decision->reason);
        $this->assertStringContainsString('not approved', $decision->said['en']);
    }

    // ─── Protected mode ───────────────────────────────────────────────────────────────────

    #[Test]
    public function protected_mode_is_on_without_anybody_turning_it_on(): void
    {
        $this->assertTrue(OutboundPolicy::protectedMode());
    }

    #[Test]
    public function protected_mode_caps_a_hosted_provider_below_what_it_is_approved_for(): void
    {
        $provider = $this->provider(['max_classification' => Classification::RESTRICTED]);
        $model = $this->model($provider);

        // Approved for everything, and still capped while protected mode is on.
        $this->assertSame(Classification::INTERNAL, OutboundPolicy::ceiling($provider));

        $decision = OutboundPolicy::decide(Classification::CONFIDENTIAL, $model);

        $this->assertFalse($decision->allowed);
        $this->assertStringContainsString('Protected privacy mode', $decision->said['en']);
        $this->assertStringContainsString('hosted provider', $decision->said['en']);
    }

    #[Test]
    public function a_local_provider_is_exempt_because_nothing_leaves_the_building(): void
    {
        $provider = $this->provider([
            'is_local' => true,
            'max_classification' => Classification::RESTRICTED,
        ]);
        $model = $this->model($provider);

        $decision = OutboundPolicy::decide(Classification::RESTRICTED, $model);

        $this->assertTrue($decision->allowed);
        $this->assertSame(Classification::RESTRICTED, $decision->ceiling);
        // Nothing to pseudonymise when the model runs on the owner's own hardware.
        $this->assertFalse($decision->minimise);
    }

    #[Test]
    public function protected_mode_requires_identifying_detail_to_be_stripped(): void
    {
        $model = $this->model($this->provider(['max_classification' => Classification::INTERNAL]));

        $decision = OutboundPolicy::decide(Classification::INTERNAL, $model);

        $this->assertTrue($decision->allowed);
        $this->assertTrue($decision->minimise);
    }

    #[Test]
    public function turning_protected_mode_off_restores_the_providers_own_approval(): void
    {
        $this->approvedMode();
        $provider = $this->provider(['max_classification' => Classification::CONFIDENTIAL]);

        $this->assertSame(Classification::CONFIDENTIAL, OutboundPolicy::ceiling($provider));
        $this->assertTrue(OutboundPolicy::decide(Classification::CONFIDENTIAL, $this->model($provider))->allowed);
    }

    // ─── The profile's own ceiling ────────────────────────────────────────────────────────

    #[Test]
    public function a_profile_ceiling_binds_even_a_fully_approved_provider(): void
    {
        $this->approvedMode();
        $model = $this->model($this->provider(['max_classification' => Classification::RESTRICTED]));

        // Widening a provider must not silently widen every profile that includes it.
        $decision = OutboundPolicy::decide(Classification::CONFIDENTIAL, $model, Classification::INTERNAL);

        $this->assertFalse($decision->allowed);
        $this->assertStringContainsString('routing profile', $decision->said['en']);
    }

    #[Test]
    public function the_lowest_of_the_three_ceilings_is_the_one_that_applies(): void
    {
        $provider = $this->provider(['max_classification' => Classification::CONFIDENTIAL]);

        // Protected mode on: internal wins over both.
        $this->assertSame(Classification::INTERNAL, OutboundPolicy::ceiling($provider, Classification::RESTRICTED));

        $this->approvedMode();

        // Off: the profile's `public` is now the lowest.
        $this->assertSame(Classification::PUBLIC, OutboundPolicy::ceiling($provider, Classification::PUBLIC));
        // And with no profile ceiling, the provider's own.
        $this->assertSame(Classification::CONFIDENTIAL, OutboundPolicy::ceiling($provider));
    }

    // ─── Routing ──────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_first_model_that_clears_every_gate_is_chosen(): void
    {
        $this->approvedMode();
        $first = $this->model($this->provider());
        $second = $this->model($this->provider());
        $profile = $this->profile([$first, $second]);

        $choice = (new Router)->choose($profile->key, Classification::CONFIDENTIAL);

        $this->assertTrue($choice->model->is($first));
        $this->assertSame(1, $choice->position);
        $this->assertFalse($choice->isFallback());
    }

    #[Test]
    public function a_fallback_is_taken_when_the_primary_is_switched_off(): void
    {
        $this->approvedMode();
        $first = $this->model($this->provider(), ['is_enabled' => false]);
        $second = $this->model($this->provider());
        $profile = $this->profile([$first, $second]);

        $choice = (new Router)->choose($profile->key, Classification::CONFIDENTIAL);

        $this->assertTrue($choice->model->is($second));
        $this->assertTrue($choice->isFallback());
        $this->assertSame('it is switched off', $choice->passedOver[0]['why']);
    }

    #[Test]
    public function a_fallback_not_approved_for_the_data_is_not_used_as_one(): void
    {
        $this->approvedMode();

        // The primary is approved for customer names and switched off; the fallback is enabled
        // and is not. Every natural reading of "try the next one" sends the names anyway.
        $first = $this->model($this->provider(['max_classification' => Classification::CONFIDENTIAL]), ['is_enabled' => false]);
        $second = $this->model($this->provider(['max_classification' => Classification::INTERNAL]));
        $profile = $this->profile([$first, $second]);

        try {
            (new Router)->choose($profile->key, Classification::CONFIDENTIAL);
            $this->fail('A fallback not approved for the classification must not be used.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::NO_APPROVED_MODEL, $e->failure);
            $this->assertStringContainsString('not approved', $e->getMessage());
        }

        // And the same profile still answers a question that stays within the fallback's
        // approval — the refusal is about the data, not about the profile being broken.
        $choice = (new Router)->choose($profile->key, Classification::INTERNAL);
        $this->assertTrue($choice->model->is($second));
    }

    #[Test]
    public function a_model_nothing_has_been_generated_through_is_not_routed_to(): void
    {
        $this->approvedMode();
        $unproven = $this->model($this->provider(), ['generation_ok' => false, 'generation_at' => null]);
        $profile = $this->profile([$unproven]);

        try {
            (new Router)->choose($profile->key, Classification::INTERNAL);
            $this->fail('A model that has never answered must not be routed to.');
        } catch (AiGatewayException $e) {
            $this->assertStringContainsString('nothing has ever been generated', $e->getMessage());
        }
    }

    #[Test]
    public function the_mock_provider_needs_no_verified_generation(): void
    {
        // It answers from fixtures. There is nothing to verify, and everything it returns is
        // labelled as a mock answer.
        $mock = $this->provider(['kind' => AiProvider::KIND_MOCK, 'is_local' => true, 'max_classification' => Classification::RESTRICTED]);
        $model = $this->model($mock, ['generation_ok' => false, 'generation_at' => null]);
        $profile = $this->profile([$model]);

        $choice = (new Router)->choose($profile->key, Classification::CONFIDENTIAL);

        $this->assertTrue($choice->isMock());
    }

    #[Test]
    public function a_capability_that_is_merely_unknown_does_not_count_as_yes(): void
    {
        $this->approvedMode();
        $unknown = $this->model($this->provider(), ['supports_tools' => null]);
        $known = $this->model($this->provider(), ['supports_tools' => true]);
        $profile = $this->profile([$unknown, $known]);

        $choice = (new Router)->choose($profile->key, Classification::INTERNAL, ['supports_tools']);

        $this->assertTrue($choice->model->is($known));
        $this->assertStringContainsString('not established', $choice->passedOver[0]['why']);
    }

    /**
     * A conversation profile requires tool calling whether or not the caller remembers to ask.
     *
     * Every request the assistant makes through a `chat` profile carries the tool definitions —
     * reading figures is the entire point of it — and `Answerer` asked for no capability at all.
     * So a model whose tool support nobody had established was routed to, received the tools,
     * ignored them, and answered the owner's question about revenue out of its own head. Nothing
     * refused, nothing logged, and §30's rule against a figure the application did not measure
     * resting on whether a model happened to behave.
     *
     * The profile's purpose is where the requirement belongs, because that is the one place it
     * cannot be forgotten by a caller. A caller with a different need — a transcription, which
     * sends no tools — names it, and names it instead of this.
     */
    #[Test]
    public function a_conversation_profile_will_not_route_to_a_model_that_cannot_call_tools(): void
    {
        $this->approvedMode();

        // Both ways a model can fail the requirement, because they are refused for different
        // reasons and the owner reading the Control Center needs to be told which it was.
        foreach ([
            'declared unable' => [['supports_tools' => false], 'does not support tools'],
            'never established' => [['supports_tools' => null], 'tools is not established'],
        ] as $case => [$capability, $expected]) {
            $profile = $this->profile(
                [$this->model($this->provider(), $capability)],
                ['purpose' => 'chat'],
            );

            try {
                // No capability named — exactly what `Answerer` does for every question asked.
                (new Router)->choose($profile->key, Classification::INTERNAL);
                $this->fail('expected a refusal rather than an answer with no figures behind it: '.$case);
            } catch (AiGatewayException $e) {
                $this->assertSame(AiFailure::NO_APPROVED_MODEL, $e->failure, $case);
                $this->assertStringContainsString($expected, $e->getMessage(), $case);
            }
        }
    }

    /** And a request that names its own need is not also made to satisfy the purpose's. */
    #[Test]
    public function a_transcription_through_the_same_profile_asks_for_ears_and_not_tools(): void
    {
        $this->approvedMode();

        // A model that hears but cannot call a tool. Requiring both would leave the owner's
        // voice questions refused by a capability a transcription never uses.
        $listener = $this->model($this->provider(), [
            'supports_tools' => false,
            'supports_transcription' => true,
        ]);
        $profile = $this->profile([$listener], ['purpose' => 'chat']);

        $choice = (new Router)->choose($profile->key, Classification::INTERNAL, ['supports_transcription']);

        $this->assertTrue($choice->model->is($listener));
    }

    /**
     * And the requirement reaches only as far as the purposes whose requests carry tools.
     *
     * Classifying a sentence or summarising one sends no tool definitions at all, so demanding
     * tool support there would retire a perfectly good small model over a capability the work
     * never exercises — and §30's concern is a figure nothing measured, which a classification
     * does not produce. Pinned because the cheap way to write the gate above is to apply it to
     * every profile, and that reads as correct right up until the owner adds a cheap model for
     * the work it was bought for.
     */
    #[Test]
    public function a_profile_for_work_that_carries_no_tools_is_not_held_to_that_requirement(): void
    {
        $this->approvedMode();

        $cheap = $this->model($this->provider(), ['supports_tools' => null]);
        $profile = $this->profile([$cheap], ['purpose' => 'classify']);

        $this->assertTrue((new Router)->choose($profile->key, Classification::INTERNAL)->model->is($cheap));
    }

    /**
     * A model that cannot call tools is passed over, not promoted to primary.
     *
     * The requirement is checked per step, like every other gate, so a profile that lists a
     * tool-less model first still answers — through the next one that can — and the Control
     * Center is told which switch explains the fallback.
     */
    #[Test]
    public function a_step_that_cannot_call_tools_is_passed_over_for_one_that_can(): void
    {
        $this->approvedMode();

        $provider = $this->provider();
        $deaf = $this->model($provider, ['supports_tools' => false]);
        $capable = $this->model($provider, ['supports_tools' => true]);
        $profile = $this->profile([$deaf, $capable], ['purpose' => 'chat']);

        $choice = (new Router)->choose($profile->key, Classification::INTERNAL);

        $this->assertTrue($choice->model->is($capable));
        $this->assertTrue($choice->isFallback());
        $this->assertStringContainsString('does not support tools', $choice->passedOver[0]['why']);
    }

    #[Test]
    public function a_model_that_cannot_do_what_was_asked_is_passed_over(): void
    {
        $this->approvedMode();
        $blind = $this->model($this->provider(), ['supports_vision' => false]);
        $profile = $this->profile([$blind]);

        try {
            (new Router)->choose($profile->key, Classification::INTERNAL, ['supports_vision']);
            $this->fail('expected a refusal');
        } catch (AiGatewayException $e) {
            $this->assertStringContainsString('does not support vision', $e->getMessage());
        }
    }

    #[Test]
    public function a_per_request_ceiling_cannot_be_applied_to_an_unpriced_model(): void
    {
        $this->approvedMode();

        // Absent is not zero. Routing to a model whose price nobody recorded would charge a
        // ceiling against nothing and spend without limit.
        $unpriced = $this->model($this->provider(), [
            'cost_input_per_million' => null,
            'cost_output_per_million' => null,
        ]);
        $profile = $this->profile([$unpriced], ['per_request_ceiling' => '0.050000']);

        try {
            (new Router)->choose($profile->key, Classification::INTERNAL);
            $this->fail('expected a refusal');
        } catch (AiGatewayException $e) {
            $this->assertStringContainsString('price is not recorded', $e->getMessage());
        }

        // Without a ceiling to honour, an unpriced model is fine — the cost is simply recorded
        // as unknown.
        $open = $this->profile([$unpriced]);
        $this->assertTrue((new Router)->choose($open->key, Classification::INTERNAL)->model->is($unpriced));
    }

    #[Test]
    public function an_unknown_or_disabled_profile_is_refused_by_name(): void
    {
        $profile = $this->profile([$this->model($this->provider())], ['is_enabled' => false]);

        foreach ([$profile->key, 'no-such-profile'] as $key) {
            try {
                (new Router)->choose($key, Classification::INTERNAL);
                $this->fail('expected a refusal for '.$key);
            } catch (AiGatewayException $e) {
                $this->assertSame(AiFailure::NO_PROFILE, $e->failure, $key);
            }
        }
    }

    #[Test]
    public function an_empty_profile_says_it_is_empty_rather_than_failing_obscurely(): void
    {
        $profile = $this->profile([]);

        try {
            (new Router)->choose($profile->key, Classification::INTERNAL);
            $this->fail('expected a refusal');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::NO_APPROVED_MODEL, $e->failure);
            $this->assertStringContainsString('has no models in it', $e->getMessage());
        }
    }

    #[Test]
    public function the_choice_carries_the_decision_that_allowed_it(): void
    {
        $model = $this->model($this->provider(['max_classification' => Classification::INTERNAL]));
        $profile = $this->profile([$model], ['max_classification' => Classification::INTERNAL]);

        $choice = (new Router)->choose($profile->key, Classification::INTERNAL);

        // The decision travels with the choice, so a request cannot be approved under one set
        // of rules and sent under another.
        $this->assertTrue($choice->decision->allowed);
        $this->assertTrue($choice->mustMinimise());
        $this->assertSame(Classification::INTERNAL, $choice->decision->ceiling);
    }
}
