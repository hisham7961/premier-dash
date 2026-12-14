<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Domain\Support\Redactor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

/**
 * The one place a chat completion is asked for, and the one place a reply is read.
 *
 * It speaks OpenAI's chat-completions shape to Premier's own LiteLLM proxy. Everything
 * provider-specific — which vendor serves a model, how that vendor words a refusal, what it
 * calls a finish reason — is normalised at the gateway, which is what lets this class read a
 * provider it has never been pointed at.
 *
 * What it refuses to do is as much the point as what it does:
 *
 * - **It calls nowhere but the configured gateway.** `AiGateway::mayCall()` decides, before a
 *   socket is opened, and redirects are not followed, so a `302` cannot move the destination
 *   after the decision.
 * - **It does not retry on its own.** A caller that knows the budget decides whether to try
 *   again; `AiFailure::worthRetrying()` tells it whether trying again is worth anything at
 *   all. Retrying inside here would spend money a reservation never covered.
 * - **It logs no prompt and no answer.** Only figures. The text lives in Premier's own
 *   conversation store, behind Premier's own permission rules.
 * - **It guesses nothing.** A missing `usage` is unknown, not zero. A malformed tool argument
 *   is a failure, not an empty array. A reply it cannot read is `MALFORMED_RESPONSE`, not a
 *   blank answer.
 */
final class AiChat implements ChatClient
{
    public function __construct(private readonly Factory $http) {}

    /**
     * Ask the gateway for a completion.
     *
     * @param  list<array<string, mixed>>  $messages  Already built and already minimised: this
     *                                                class does not inspect or rewrite them,
     *                                                and privacy is enforced before here.
     * @param  array<string, mixed>  $options  Temperature, max tokens, tools, tool_choice.
     *
     * @throws AiGatewayException
     */
    public function complete(string $model, array $messages, array $options = []): AiAnswer
    {
        if (! AiGateway::configured()) {
            throw new AiGatewayException(AiFailure::NOT_CONFIGURED, 'No AI gateway is configured.');
        }

        if (! AiGateway::enabled()) {
            throw new AiGatewayException(AiFailure::DISABLED, 'The AI integration is switched off.');
        }

        $url = AiGateway::url('/v1/chat/completions');
        $allowed = AiGateway::mayCall($url);

        if (! $allowed['ok']) {
            throw new AiGatewayException(
                AiFailure::DESTINATION_REFUSED,
                'Refused to call the AI gateway: '.$allowed['why'].'.',
            );
        }

        $timeouts = AiGateway::timeouts();

        try {
            $response = $this->http
                ->withHeaders([
                    'Authorization' => 'Bearer '.AiGateway::key(),
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    // Generic: never the owner, their company or their email.
                    'User-Agent' => 'PremierDashboard/1.0 (+ai-gateway)',
                ])
                ->timeout($timeouts['read'])
                ->connectTimeout($timeouts['connect'])
                // A redirect could leave the destination mayCall() just approved.
                ->withOptions(['allow_redirects' => false])
                ->post($url, array_merge($options, [
                    'model' => $model,
                    'messages' => $messages,
                    // Streaming is a different contract with a different reader. When Premier
                    // streams, it will be through a method that says so.
                    'stream' => false,
                ]));
        } catch (ConnectionException $e) {
            throw new AiGatewayException(
                // A connect timeout and a dead gateway are the same thing to a caller: there
                // was no answer. Which of the two it was goes in the message, not the kind.
                AiFailure::UNREACHABLE,
                'Could not reach the AI gateway: '.Redactor::string($this->withoutKey($e->getMessage())),
            );
        }

        if (! $response->successful()) {
            throw $this->classify($response);
        }

        return $this->read($response);
    }

    /**
     * Turn a failed response into the failure it actually was.
     *
     * The status is a hint. LiteLLM wraps every exception into one envelope —
     * `{"error": {"message": …, "type": …, "code": …}}` — and sets the HTTP status from the
     * code, which collapses distinctions that matter:
     *
     * - **400** is both a malformed request and a context overflow. Only the message prefix
     *   `litellm.ContextWindowExceededError:` tells them apart, and reading the status alone
     *   reports "invalid request" for a question whose only fault was being long.
     * - **429** is rate limiting, a spent budget, *and* a router with no healthy deployment
     *   left — LiteLLM forces that last one to 429 explicitly. An outage read as a rate limit
     *   tells the owner to wait for something that is not coming back on its own.
     */
    private function classify(Response $response): AiGatewayException
    {
        $status = $response->status();
        $body = $response->json();
        $message = is_array($body)
            ? (string) (data_get($body, 'error.message') ?? data_get($body, 'message') ?? '')
            : '';
        $lower = mb_strtolower($message);
        $retryAfter = $this->retryAfter($response);

        $failure = match (true) {
            // ① Context overflow hides behind 400. The prefix is the only thing that tells it
            //    from a request this application built wrong.
            $status === 400 && str_contains($message, 'litellm.ContextWindowExceededError:') => AiFailure::CONTEXT_WINDOW,
            $status === 400 && str_contains($message, 'litellm.ContentPolicyViolationError:') => AiFailure::CONTENT_FILTERED,
            $status === 400 => AiFailure::BAD_REQUEST,

            $status === 401 => AiFailure::UNAUTHORIZED,
            $status === 403 => AiFailure::FORBIDDEN,
            $status === 404 => AiFailure::MODEL_NOT_FOUND,
            $status === 408 => AiFailure::TIMEOUT,
            $status === 422 => AiFailure::BAD_REQUEST,

            // ② Three different things arrive as 429. Read the body, in this order: an outage
            //    first, because calling it a rate limit is the error that costs the owner most.
            $status === 429 && (
                str_contains($message, 'No healthy deployment available')
                || str_contains($message, 'No deployments available')
            ) => AiFailure::PROVIDER_FAILURE,
            $status === 429 && str_contains($lower, 'budget') => AiFailure::BUDGET_EXCEEDED,
            $status === 429 => AiFailure::RATE_LIMITED,

            $status === 503 => AiFailure::PROVIDER_FAILURE,
            $status >= 500 => AiFailure::GATEWAY_ERROR,
            default => AiFailure::GATEWAY_ERROR,
        };

        return new AiGatewayException(
            $failure,
            'The AI gateway returned '.$status.': '.Redactor::string($this->withoutKey($message !== '' ? $message : 'no message')),
            $status,
            $retryAfter,
        );
    }

    /**
     * Strikes Premier's own gateway key out of a message, by value.
     *
     * Always wrapped in `Redactor::string()` at the call site — the two do different jobs.
     * `Redactor` catches credentials by *shape*, which is what catches other people's secrets
     * in a body this application did not write. This catches *ours*, whatever shape it takes,
     * because a gateway quotes the key it rejected back in its own error body and this class
     * is the one place that knows the exact value.
     */
    private function withoutKey(string $message): string
    {
        $key = AiGateway::key();

        return $key === '' ? $message : str_replace($key, '[redacted]', $message);
    }

    /** `retry-after` is set when the router cools a deployment down, so it is read when present. */
    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('retry-after');

        return is_numeric($header) ? max(0, (int) $header) : null;
    }

    /**
     * Read a successful reply, strictly.
     *
     * @throws AiGatewayException
     */
    private function read(Response $response): AiAnswer
    {
        $body = $response->json();

        if (! is_array($body) || ! is_array($body['choices'] ?? null) || $body['choices'] === []) {
            throw new AiGatewayException(
                AiFailure::MALFORMED_RESPONSE,
                'The AI gateway answered without any choices.',
                $response->status(),
            );
        }

        $choice = $body['choices'][0];
        $reason = (string) ($choice['finish_reason'] ?? 'stop');
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];

        // `usage` is absent whenever it was never set — `exclude_unset=True`. Absent is
        // unknown, and unknown stays null all the way to the budget: a request whose cost
        // nobody reported is not a free request.
        $usage = is_array($body['usage'] ?? null) ? $body['usage'] : [];

        return new AiAnswer(
            content: is_string($message['content'] ?? null) ? $message['content'] : '',
            // The gateway normalises every provider's reason into nine values and logs a
            // warning for anything else. A tenth value means the contract moved, so it is
            // recorded rather than swallowed.
            finishReason: in_array($reason, AiAnswer::REASONS, true) ? $reason : 'stop',
            toolCalls: $this->toolCalls($message, $response->status()),
            promptTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            completionTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            totalTokens: isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null,
            // The real cost comes back with the reply itself, so no spend table has to be read
            // to know what a call cost. Absent means unknown, not zero.
            cost: $this->cost($response),
            model: is_string($body['model'] ?? null) ? $body['model'] : $response->header('x-litellm-model-name'),
            callId: $response->header('x-litellm-call-id') ?: (is_string($body['id'] ?? null) ? $body['id'] : null),
            unexpectedReason: in_array($reason, AiAnswer::REASONS, true) ? null : $reason,
        );
    }

    private function cost(Response $response): ?string
    {
        $header = $response->header('x-litellm-response-cost');

        return is_numeric($header) ? (string) $header : null;
    }

    /**
     * The tool calls the model asked for.
     *
     * `arguments` arrives as a **JSON string**, not an object, and the model wrote it. A string
     * that does not parse is a failure and not an empty argument list: calling a tool with no
     * arguments because the model's own JSON was broken would run the wrong query and report
     * its result as an answer.
     *
     * @param  array<string, mixed>  $message
     * @return list<array{id: string, name: string, arguments: array<string, mixed>}>
     *
     * @throws AiGatewayException
     */
    private function toolCalls(array $message, int $status): array
    {
        $calls = $message['tool_calls'] ?? null;

        if (! is_array($calls)) {
            return [];
        }

        $out = [];

        foreach ($calls as $call) {
            if (! is_array($call)) {
                continue;
            }

            $id = (string) ($call['id'] ?? '');
            $name = (string) data_get($call, 'function.name', '');
            $raw = data_get($call, 'function.arguments', '');

            if ($id === '' || $name === '') {
                throw new AiGatewayException(
                    AiFailure::MALFORMED_RESPONSE,
                    'The gateway returned a tool call without an id or a name.',
                    $status,
                );
            }

            // Already an object on some providers; the contract says string, so both are read.
            if (is_array($raw)) {
                $out[] = ['id' => $id, 'name' => $name, 'arguments' => $raw];

                continue;
            }

            $decoded = json_decode(is_string($raw) && $raw !== '' ? $raw : '{}', true);

            if (! is_array($decoded)) {
                throw new AiGatewayException(
                    AiFailure::MALFORMED_RESPONSE,
                    'The model asked to call '.$name.' with arguments that are not valid JSON.',
                    $status,
                );
            }

            $out[] = ['id' => $id, 'name' => $name, 'arguments' => $decoded];
        }

        return $out;
    }
}
