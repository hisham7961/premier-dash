<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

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
    use SpeaksToGateway;

    public function __construct(private readonly Factory $http) {}

    /**
     * Ask the gateway for a completion.
     *
     * @param  list<array<string, mixed>>  $messages  Already built and already minimised: this
     *                                                class does not inspect or rewrite them,
     *                                                and privacy is enforced before here.
     * @param  array<string, mixed>  $options  Temperature, max tokens, tools, tool_choice, web_search_options.
     *
     * @throws AiGatewayException
     */
    public function complete(string $model, array $messages, array $options = []): AiAnswer
    {
        $url = $this->destination('/v1/chat/completions');
        $timeouts = AiGateway::timeouts();

        try {
            $response = $this->http
                ->withHeaders([...$this->headers(), 'Content-Type' => 'application/json'])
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
            throw $this->sawFailure($this->cutOff($e, new AiGatewayException(
                // A connect timeout and a dead gateway are the same thing to a caller: there
                // was no answer. Which of the two it was goes in the message, not the kind.
                AiFailure::UNREACHABLE,
                'Could not reach the AI gateway: '.$this->safeToShow($e->getMessage()),
            )));
        }

        if (! $response->successful()) {
            throw $this->sawFailure($this->classify($response));
        }

        // It answered, and the status was good. Whatever the body turns out to hold, the
        // gateway is alive, so the run of failures ends here rather than after it is parsed.
        Breaker::recordSuccess();

        try {
            return $this->read($response);
        } catch (AiGatewayException $e) {
            // It answered and was paid for that, whether or not the answer can be read.
            $body = $response->json();

            throw $e->afterItWasSent(new Charged(
                $this->cost($response),
                self::count($body, 'usage.prompt_tokens'),
                self::count($body, 'usage.completion_tokens'),
                $response->header('x-litellm-call-id') ?: null,
            ));
        }
    }

    private static function count(mixed $body, string $where): ?int
    {
        $count = is_array($body) ? data_get($body, $where) : null;

        return is_numeric($count) ? (int) $count : null;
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
            // The one sign no text in the database can hold means nothing in an answer.
            content: is_string($message['content'] ?? null) ? str_replace("\0", '', $message['content']) : '',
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
            citations: self::citations($message, $body),
        );
    }

    /**
     * The pages the provider returned where it searched the web for this answer.
     *
     * An address in the text is something the model wrote, and models write addresses that lead nowhere.
     * These come from the fields a provider fills itself. The gateway puts most providers' into
     * `annotations`; one of them keeps its own beside the message, and one hangs a bare list on the reply.
     *
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $body
     * @return list<array{url: string, title: ?string}>
     */
    private static function citations(array $message, array $body): array
    {
        $given = [
            ...array_map(static fn (mixed $one): mixed => is_array($one) ? ($one['url_citation'] ?? null) : null, self::listIn($message, 'annotations')),
            ...array_merge(...array_map(static fn (mixed $of): array => is_array($of) ? array_values($of) : [], self::listIn($message, 'provider_specific_fields.citations'))),
            ...self::listIn($body, 'search_results'),
            ...array_map(static fn (mixed $address): array => ['url' => $address], self::listIn($body, 'citations')),
        ];
        $found = [];

        foreach ($given as $one) {
            $url = is_array($one) && is_string($one['url'] ?? null) ? trim($one['url']) : '';

            if ($url !== '') {
                $title = is_string($one['title'] ?? null) && trim($one['title']) !== '' ? trim($one['title']) : null;
                $found[$url] = ['url' => $url, 'title' => $found[$url]['title'] ?? $title];
            }
        }

        return array_values($found);
    }

    /**
     * @param  array<string, mixed>  $in
     * @return list<mixed>
     */
    private static function listIn(array $in, string $where): array
    {
        $list = data_get($in, $where);

        return is_array($list) ? array_values($list) : [];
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
