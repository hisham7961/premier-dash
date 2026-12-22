<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\User;
use Illuminate\Http\Client\Factory;

/**
 * A whole turn of the assistant, against a gateway that says what the test tells it to.
 *
 * Nothing leaves the machine. What the gateway was sent is kept, because the claim worth testing is
 * usually about that.
 */
trait AsksTheAssistant
{
    private ?Factory $gateway = null;

    private function switchTheAssistantOn(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $provider = AiProvider::query()->create([
            'key' => 'scripted', 'name' => 'Scripted', 'name_ar' => 'نموذج مكتوب', 'kind' => 'openai', 'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL, 'approved_at' => now(), 'is_enabled' => true,
        ]);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'test-model', 'name' => 'Test model', 'name_ar' => 'نموذج',
            'supports_tools' => true, 'supports_json' => true, 'generation_ok' => true, 'generation_at' => now(),
            'probe_ok' => true, 'probe_at' => now(), 'cost_input_per_million' => 3, 'cost_output_per_million' => 15,
            'is_enabled' => true,
        ]);
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);
        AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
    }

    /** @param  list<array<string, mixed>>  $replies  what the model says, in order */
    private function ask(User $reader, string $question, array $replies, string $locale = 'en'): Answer
    {
        $this->actingAs($reader);

        $this->gateway = new Factory;
        $this->gateway->fake(['127.0.0.1:4000/*' => $this->gateway->sequence(
            array_map(fn (array $body) => $this->gateway->response($body, 200), $replies),
        )]);

        return (new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($this->gateway),
            app(ToolRegistry::class),
            new TaskClassifier,
        ))->answer($reader, app(CompanyContext::class)->resolve($reader), $question, [], $locale);
    }

    /** @return list<array<string, mixed>> every request the gateway received */
    private function sentToTheModel(): array
    {
        return ($this->gateway?->recorded() ?? collect())
            ->map(static fn ($pair): array => json_decode($pair[0]->body(), true, 64, JSON_THROW_ON_ERROR))
            ->all();
    }

    /** @return array<string, mixed> */
    private function modelSays(string $words): array
    {
        return $this->reply(['role' => 'assistant', 'content' => $words], 'stop');
    }

    /** @return array<string, mixed> */
    private function modelCalls(string $tool, array $arguments): array
    {
        return $this->reply(['role' => 'assistant', 'content' => null, 'tool_calls' => [[
            'id' => 'call_1', 'type' => 'function',
            'function' => ['name' => $tool, 'arguments' => json_encode($arguments, JSON_THROW_ON_ERROR)],
        ]]], 'tool_calls');
    }

    /** @return array<string, mixed> */
    private function reply(array $message, string $finish): array
    {
        return [
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => 'test-model',
            'choices' => [['index' => 0, 'message' => $message, 'finish_reason' => $finish]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20, 'total_tokens' => 120],
        ];
    }
}
