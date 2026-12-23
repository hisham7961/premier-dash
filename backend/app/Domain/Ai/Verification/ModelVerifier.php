<?php

declare(strict_types=1);

namespace App\Domain\Ai\Verification;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\ChatClient;
use App\Domain\Ai\Gateway\MockChat;
use App\Domain\Support\Redactor;
use App\Models\AiModel;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * The single place where this application asks a real model to generate something in order to
 * prove it can.
 *
 * Everything about it is deliberately awkward, because the brief is blunt about the failure to
 * avoid: *"Do not claim a model is verified simply because it appears in a provider catalog.
 * Provider testing must not silently incur paid charges. Require explicit owner authorization
 * before actual paid generation tests."* So:
 *
 * - it refuses to run without `authorised: true` passed in by a caller that got it from a
 *   person, not from a configuration file;
 * - it goes through the budget keeper like any other call, so a verification cannot be the one
 *   request that escapes the ceiling;
 * - it asks for two tokens, not an essay;
 * - a mock provider is answered by the mock client and charged nothing, and the outcome says
 *   so, so a mock tick is never mistaken for a real one.
 *
 * What it records is narrow on purpose: that the model generated something, when, and on whose
 * authority. The answer's text is not stored — a verification is evidence about the pipe, not
 * about the content.
 */
final class ModelVerifier
{
    /** Short, cheap, and in both languages, because the pipe carries both. */
    private const QUESTION = 'Reply with the single word: ready.';

    public function __construct(
        private readonly AiChat $chat,
        private readonly BudgetKeeper $budgets,
    ) {}

    /**
     * @return array{ok: bool, model: string, mock: bool, failure: string|null, detail: string|null, cost: string|null, cost_known: bool, answered_at: string|null}
     */
    public function verify(AiModel $model, User $user, bool $authorised): array
    {
        $provider = $model->provider;
        $mock = $provider?->isMock() ?? false;

        if (! $authorised && ! $mock) {
            // Not an error state to be retried — a refusal. Nobody said this could be paid for.
            return $this->outcome($model, $mock, false, 'not_authorised',
                'A paid generation test needs the owner\'s explicit authorisation.');
        }

        $client = $this->client($mock);

        // Two tokens out, a sentence in. The estimate is deliberately generous rather than
        // optimistic, because a hold that is too small is not a hold.
        try {
            $reservation = $this->budgets->reserve($model, $user, 64, 16, 'model verification');
        } catch (AiGatewayException $e) {
            return $this->outcome($model, $mock, false, $e->failure, Redactor::string($e->getMessage()));
        }

        try {
            $answer = $client->complete($model->gateway_name, [
                ['role' => 'system', 'content' => 'You are being checked for connectivity. Answer in one word.'],
                ['role' => 'user', 'content' => self::QUESTION],
            ], ['max_tokens' => 16, 'temperature' => 0]);
        } catch (AiGatewayException $e) {
            $this->budgets->closeAfter($reservation, $e);

            // The gateway's own message is already redacted by the client. Logged because a
            // failed verification is the first thing an owner will ask about.
            Log::channel('stack')->warning('AI model verification failed', [
                'model' => $model->gateway_name,
                'failure' => $e->failure,
            ]);

            return $this->outcome($model, $mock, false, $e->failure, Redactor::string($e->getMessage()));
        }

        $this->budgets->settle(
            $reservation,
            $answer->cost,
            $answer->promptTokens,
            $answer->completionTokens,
            $answer->callId,
        );

        // A refusal or a content filter is still the pipe working. What is being established
        // here is that a request reaches a model and a reply comes back — not that the model
        // is agreeable.
        // A model generating through the gateway is the gateway generating. Without this the
        // Control Center would show verified models beside a gateway that claims none has ever
        // answered, which is a contradiction rather than a nuance.
        if (! $mock) {
            AiGateway::rememberGeneration(true);
        }

        $model->forceFill([
            'generation_ok' => true,
            'generation_at' => now(),
            'generation_authorised_by' => $user->id,
            'probe_ok' => true,
            'probe_at' => now(),
        ])->save();

        return $this->outcome(
            $model,
            $mock,
            true,
            null,
            null,
            $answer->cost,
            $answer->costKnown(),
        );
    }

    private function client(bool $mock): ChatClient
    {
        return $mock
            ? new MockChat(['ready' => 'ready'])
            : $this->chat;
    }

    /**
     * @return array{ok: bool, model: string, mock: bool, failure: string|null, detail: string|null, cost: string|null, cost_known: bool, answered_at: string|null}
     */
    private function outcome(
        AiModel $model,
        bool $mock,
        bool $ok,
        ?string $failure = null,
        ?string $detail = null,
        ?string $cost = null,
        bool $costKnown = false,
    ): array {
        return [
            'ok' => $ok,
            'model' => $model->gateway_name,
            'mock' => $mock,
            'failure' => $failure,
            'detail' => $detail,
            // Null is not zero. A gateway that priced nothing has told us nothing about cost.
            'cost' => $cost,
            'cost_known' => $costKnown,
            'answered_at' => $ok ? now()->toIso8601String() : null,
        ];
    }
}
