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
use App\Models\User;
use Illuminate\Http\Client\Factory;

/**
 * A whole turn of the assistant, against a gateway that says what the test tells it to.
 *
 * Everything between the question and the wire is the platform's own; only the model is a script.
 * Nothing leaves the machine. What the gateway was sent is kept, because the claim worth testing is
 * usually about that.
 */
trait AsksTheAssistant
{
    private ?Factory $gateway = null;

    /** The assistant switched on, with one hosted model approved for what is confidential. */
    private function switchTheAssistantOn(): void
    {
        $this->anApprovedModel(local: false);
    }

    /** The assistant switched on, with one model approved up to a limit. */
    private function anApprovedModel(string $upTo = Classification::CONFIDENTIAL, bool $local = true): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $provider = AiProvider::query()->create([
            'key' => 'scripted', 'name' => 'Scripted', 'name_ar' => 'نموذج مكتوب', 'kind' => 'openai', 'is_local' => $local,
            'max_classification' => $upTo, 'approved_at' => now(), 'is_enabled' => true,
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

        return $this->answererWith($replies, app(ToolRegistry::class))
            ->answer($reader, app(CompanyContext::class)->resolve($reader), $question, [], $locale);
    }

    /**
     * An assistant whose model makes these calls, turn by turn, and then says this.
     *
     * @param  list<array<string, array<string, mixed>>>  $steps  what it calls in each turn, and with what
     * @param  list<AiTool>|null  $tools
     */
    private function answererThat(array $steps, string $says = 'That is what the records say.', ?array $tools = null): Answerer
    {
        return $this->answererWith(
            [...array_map($this->modelCallsAll(...), $steps), $this->modelSays($says)],
            new ToolRegistry($tools ?? [
                app(LegalStandingTool::class), app(LegalObligationsTool::class), app(LegalRemediationTool::class),
            ]),
        );
    }

    /** @param  list<array<string, mixed>>  $replies */
    private function answererWith(array $replies, ToolRegistry $tools): Answerer
    {
        $gateway = $this->gateway = new Factory;
        $gateway->fake(['127.0.0.1:4000/*' => $gateway->sequence(
            array_map(static fn (array $body) => $gateway->response($body), $replies),
        )]);

        return new Answerer(new Router, app(BudgetKeeper::class), new AiChat($gateway), $tools, new TaskClassifier);
    }

    /** @return list<array<string, mixed>> every request the gateway received */
    private function sentToTheModel(): array
    {
        return ($this->gateway?->recorded() ?? collect())
            ->map(static fn ($pair): array => json_decode($pair[0]->body(), true, 64, JSON_THROW_ON_ERROR))
            ->all();
    }

    /** All of it as one text, in letters a person can read. */
    private function wordsSentToTheModel(): string
    {
        return implode("\n", array_map(
            static fn (array $request): string => json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $this->sentToTheModel(),
        ));
    }

    /** @return array<string, mixed> */
    private function modelSays(string $words): array
    {
        return $this->reply(['role' => 'assistant', 'content' => $words], 'stop');
    }

    /** @return array<string, mixed> */
    private function modelCalls(string $tool, array $arguments): array
    {
        return $this->modelCallsAll([$tool => $arguments]);
    }

    /**
     * Several lookups in one turn.
     *
     * @param  array<string, array<string, mixed>>  $calls
     * @return array<string, mixed>
     */
    private function modelCallsAll(array $calls): array
    {
        return $this->reply(['role' => 'assistant', 'content' => null, 'tool_calls' => array_map(
            static fn (string $tool, array $with): array => [
                'id' => 'call_'.$tool, 'type' => 'function',
                'function' => ['name' => $tool, 'arguments' => json_encode($with, JSON_THROW_ON_ERROR)],
            ],
            array_keys($calls),
            $calls,
        )], 'tool_calls');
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

    /** A legal entity whose books are this company's, matched by somebody who may. */
    private function entityOf(Company $company, string $name): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }
}
