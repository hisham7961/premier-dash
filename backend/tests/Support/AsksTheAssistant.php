<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\Definitions\LegalRemediationTool;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Illuminate\Http\Client\Factory;

/**
 * The assistant asked a legal question, with a model that does what the test tells it to.
 *
 * Everything between the question and the wire is the platform's own; only the model is a script.
 */
trait AsksTheAssistant
{
    private Factory $http;

    /**
     * @param  list<array<string, array<string, mixed>>>  $steps  what it calls in each turn, and with what
     * @param  list<AiTool>|null  $tools
     */
    private function answererThat(array $steps, string $says = 'That is what the records say.', ?array $tools = null): Answerer
    {
        $reply = static fn (?string $said, array $calls = []): array => [
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => 'test-model',
            'choices' => [['index' => 0, 'finish_reason' => $calls === [] ? 'stop' : 'tool_calls', 'message' => ['role' => 'assistant', 'content' => $said] + ($calls === [] ? [] : ['tool_calls' => $calls])]],
        ];
        $replies = array_map(static fn (array $step): array => $reply(null, array_map(static fn (string $tool, array $with): array => [
            'id' => 'call_'.$tool, 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode($with)],
        ], array_keys($step), $step)), $steps);

        $this->http = new Factory;
        $this->http->fake(['127.0.0.1:4000/*' => $this->http->sequence(array_map(
            fn (array $body) => $this->http->response($body), [...$replies, $reply($says)],
        ))]);

        return new Answerer(new Router, app(BudgetKeeper::class), new AiChat($this->http), new ToolRegistry($tools ?? [
            app(LegalStandingTool::class), app(LegalObligationsTool::class), app(LegalRemediationTool::class),
        ]), new TaskClassifier);
    }

    private function anApprovedModel(string $upTo = Classification::CONFIDENTIAL, bool $local = true): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $on = ['is_enabled' => true];
        $provider = AiProvider::query()->create(['key' => 'here', 'name' => 'Here', 'name_ar' => 'هنا', 'kind' => 'openai', 'is_local' => $local, 'max_classification' => $upTo, 'approved_at' => now()] + $on);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'test-model', 'name' => 'Test model', 'name_ar' => 'نموذج', 'supports_tools' => true, 'supports_json' => true,
            'generation_ok' => true, 'generation_at' => now(), 'probe_ok' => true, 'probe_at' => now(), 'cost_input_per_million' => 1, 'cost_output_per_million' => 1,
        ] + $on);
        $profile = AiRoutingProfile::query()->create(['key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat', 'max_classification' => Classification::CONFIDENTIAL] + $on);
        AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
    }

    private function entityOf(Company $company, string $name): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);

        return $entity;
    }

    /** Everything that went to the model, readable. */
    private function sentToTheModel(): string
    {
        return $this->http->recorded()->map(static fn (array $pair): string => (string) json_encode(json_decode($pair[0]->body(), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode("\n");
    }
}
