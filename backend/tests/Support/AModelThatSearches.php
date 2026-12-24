<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use Illuminate\Support\Facades\Http;

/** A model whose provider searches the web, at a price, with a budget of the installation. What it answers is the test's. */
trait AModelThatSearches
{
    private function withAModel(): AiBudget
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        $provider = AiProvider::query()->create(['key' => 'fixture', 'name' => 'Fixture', 'name_ar' => 'اختباري', 'kind' => 'openai', 'max_classification' => Classification::INTERNAL, 'is_enabled' => true]);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'fixture-model', 'name' => 'Fixture model', 'name_ar' => 'نموذج اختباري', 'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true,
            'cost_input_per_million' => '3.0000', 'cost_output_per_million' => '15.0000', 'supports_tools' => true, 'supports_web_search' => true, 'cost_per_web_search' => '0.01',
        ]);
        $profile = AiRoutingProfile::query()->create(['key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true]);
        AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);

        return AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '5', 'is_enabled' => true]);
    }

    /** @param  list<string>  $returned  the addresses its provider says the search returned */
    private function theModelSays(string $words, array $returned): void
    {
        Http::fake(['127.0.0.1:4000/*' => Http::response([
            'id' => 'call-1', 'model' => 'fixture-model',
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $words, 'annotations' => array_map(static fn (string $to): array => ['type' => 'url_citation', 'url_citation' => ['url' => $to, 'title' => 'A page']], $returned)]]],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 200, 'total_tokens' => 1100],
        ], 200, ['x-litellm-response-cost' => '0.0500'])]);
    }
}
