<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The chat contract, exercised entirely against recorded shapes.
 *
 * Not one real request is made here and none should be: the brief forbids paid generation
 * during development, and a test that spends money is a test nobody runs twice. Every reply
 * below is built from LiteLLM's documented response and error shapes.
 *
 * Most of these tests exist because reading the obvious thing gives the wrong answer:
 *
 * - a context overflow arrives as **400**, the same status as a request built wrong;
 * - a provider outage arrives as **429**, the same status as "slow down";
 * - `usage` is simply **absent** when it was never set, and a reader that defaults it to zero
 *   reports a free request;
 * - `finish_reason: "length"` is a **truncated** answer wearing the shape of a complete one.
 */
final class AiChatTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://127.0.0.1:4000/v1/chat/completions';

    /**
     * A factory per stub, deliberately, rather than the Http facade.
     *
     * `Http::fake()` *merges* stub callbacks rather than replacing them, so faking the same URL
     * a second time inside a loop never answers: the first stub keeps replying and every later
     * case passes without having been exercised. Two of the tests below loop over statuses and
     * over finish reasons, and both of them were silently testing the first case three times
     * until this was changed.
     */
    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);

        $this->http = new Factory;
        $this->http->fake();
    }

    private function chat(): AiChat
    {
        return new AiChat($this->http);
    }

    /** @param array<string, mixed> $body */
    private function reply(array $body, array $headers = [], int $status = 200): void
    {
        $this->http = new Factory;
        $this->http->fake([
            '127.0.0.1:4000/*' => $this->http->response($body, $status, $headers),
        ]);
    }

    /** @param array<string, mixed> $message */
    private function completion(array $message, string $reason = 'stop', ?array $usage = null): array
    {
        $body = [
            'id' => 'chatcmpl-abc123',
            'object' => 'chat.completion',
            'model' => 'premier-balanced',
            'choices' => [['index' => 0, 'finish_reason' => $reason, 'message' => $message]],
        ];

        // Absent unless the fixture sets it: `exclude_unset=True` is the whole point.
        if ($usage !== null) {
            $body['usage'] = $usage;
        }

        return $body;
    }

    private function failed(string $message, int $status, array $headers = []): void
    {
        $this->reply(
            ['error' => ['message' => $message, 'type' => 'invalid_request_error', 'param' => null, 'code' => (string) $status]],
            $headers,
            $status,
        );
    }

    // ─── The request ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_request_carries_the_key_and_goes_only_to_the_gateway(): void
    {
        $this->reply($this->completion(['role' => 'assistant', 'content' => 'Revenue rose 12%.']));

        $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'How did May go?']]);

        $this->http->assertSent(function (Request $request): bool {
            $this->assertSame(self::URL, $request->url());
            $this->assertSame('Bearer sk-premier-test-key-1234', $request->header('Authorization')[0]);
            $this->assertSame('premier-balanced', $request['model']);
            $this->assertFalse($request['stream']);
            // Generic client name: never the owner, their company or their email.
            $this->assertStringStartsWith('PremierDashboard/', $request->header('User-Agent')[0]);

            return true;
        });
    }

    #[Test]
    public function nothing_is_sent_while_the_ai_is_switched_off(): void
    {
        AiSettings::put(AiSettings::ENABLED, false);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('A disabled gateway must not be called.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::DISABLED, $e->failure);
        }

        $this->http->assertNothingSent();
    }

    #[Test]
    public function nothing_is_sent_before_a_gateway_is_configured(): void
    {
        AiSettings::forget([AiSettings::URL, AiSettings::KEY]);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('An unconfigured gateway must not be called.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::NOT_CONFIGURED, $e->failure);
        }

        $this->http->assertNothingSent();
    }

    #[Test]
    public function a_gateway_configured_somewhere_it_may_not_be_called_is_not_called(): void
    {
        // A gateway on the open internet holds every provider key the owner owns behind one
        // password. The guard refuses the destination and nothing leaves the process.
        AiSettings::put(AiSettings::URL, 'http://gateway.example.com:4000');

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('A destination the guard refuses must not be called.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::DESTINATION_REFUSED, $e->failure);
            $this->assertStringContainsString('private network', $e->getMessage());
        }

        $this->http->assertNothingSent();
    }

    // ─── Reading a reply ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_plain_answer_is_read_with_its_figures(): void
    {
        $this->reply(
            $this->completion(
                ['role' => 'assistant', 'content' => 'Revenue rose 12%.'],
                usage: ['prompt_tokens' => 412, 'completion_tokens' => 37, 'total_tokens' => 449],
            ),
            ['x-litellm-response-cost' => '0.00123', 'x-litellm-call-id' => 'call-xyz', 'x-litellm-model-name' => 'premier-balanced'],
        );

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'How did May go?']]);

        $this->assertSame('Revenue rose 12%.', $answer->content);
        $this->assertSame('stop', $answer->finishReason);
        $this->assertSame(412, $answer->promptTokens);
        $this->assertSame(449, $answer->totalTokens);
        $this->assertSame('0.00123', $answer->cost);
        $this->assertTrue($answer->costKnown());
        $this->assertSame('call-xyz', $answer->callId);
        $this->assertFalse($answer->truncated());
    }

    #[Test]
    public function an_absent_usage_block_is_unknown_and_not_zero(): void
    {
        // `exclude_unset=True` drops keys that were never set. A reader that defaults these to
        // zero reports a request that cost nothing — which the brief forbids by name.
        $this->reply($this->completion(['role' => 'assistant', 'content' => 'Yes.']));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        $this->assertNull($answer->promptTokens);
        $this->assertNull($answer->completionTokens);
        $this->assertNull($answer->totalTokens);
        $this->assertNull($answer->cost);
        $this->assertFalse($answer->costKnown());
        $this->assertFalse($answer->telemetry()['cost_known']);
    }

    #[Test]
    public function an_absent_cost_header_is_unknown_even_when_tokens_are_counted(): void
    {
        $this->reply($this->completion(
            ['role' => 'assistant', 'content' => 'Yes.'],
            usage: ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
        ));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame(12, $answer->totalTokens);
        $this->assertNull($answer->cost);
    }

    #[Test]
    public function a_cost_of_exactly_zero_is_known_rather_than_unknown(): void
    {
        // A free model really does cost nothing, and that is a different fact from nobody
        // having said. Both arrive here; only one of them is null.
        $this->reply(
            $this->completion(['role' => 'assistant', 'content' => 'Yes.']),
            ['x-litellm-response-cost' => '0'],
        );

        $answer = $this->chat()->complete('premier-local', [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('0', $answer->cost);
        $this->assertTrue($answer->costKnown());
    }

    #[Test]
    public function a_truncated_answer_says_so(): void
    {
        $this->reply($this->completion(
            ['role' => 'assistant', 'content' => 'Revenue for May was 412,55'],
            reason: 'length',
        ));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        // It reads like an answer and ends in the middle of a figure. Nothing downstream may
        // present this as a finished one.
        $this->assertTrue($answer->truncated());
        $this->assertSame('length', $answer->finishReason);
    }

    #[Test]
    public function a_filtered_answer_says_so(): void
    {
        foreach (['content_filter', 'guardrail_intervened'] as $reason) {
            $this->reply($this->completion(['role' => 'assistant', 'content' => ''], reason: $reason));

            $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

            $this->assertTrue($answer->filtered(), $reason);
        }
    }

    #[Test]
    public function a_finish_reason_outside_the_nine_is_recorded_rather_than_swallowed(): void
    {
        // The gateway normalises every provider's reason into nine values. A tenth means the
        // contract moved, so it is kept where someone can see it.
        $this->reply($this->completion(['role' => 'assistant', 'content' => 'Yes.'], reason: 'something_new'));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('stop', $answer->finishReason);
        $this->assertSame('something_new', $answer->unexpectedReason);
    }

    #[Test]
    public function a_reply_with_no_choices_is_a_failure_and_not_a_blank_answer(): void
    {
        $this->reply(['id' => 'chatcmpl-abc', 'object' => 'chat.completion', 'choices' => []]);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('An unreadable reply must not pass as an empty answer.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::MALFORMED_RESPONSE, $e->failure);
        }
    }

    // ─── Tool calls ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function tool_arguments_arrive_as_a_json_string_and_are_parsed(): void
    {
        $this->reply($this->completion([
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [[
                'id' => 'call_01',
                'type' => 'function',
                'function' => ['name' => 'revenue_by_month', 'arguments' => '{"from":"2026-05-01","to":"2026-05-31"}'],
            ]],
        ], reason: 'tool_calls'));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        $this->assertTrue($answer->wantsTools());
        $this->assertSame('call_01', $answer->toolCalls[0]['id']);
        $this->assertSame('revenue_by_month', $answer->toolCalls[0]['name']);
        $this->assertSame(['from' => '2026-05-01', 'to' => '2026-05-31'], $answer->toolCalls[0]['arguments']);
        $this->assertSame('', $answer->content);
    }

    #[Test]
    public function arguments_that_are_not_valid_json_are_a_failure_and_not_an_empty_call(): void
    {
        // The model wrote this string. Calling the tool with no arguments because its JSON
        // broke would run a different query and report the result as an answer.
        $this->reply($this->completion([
            'role' => 'assistant',
            'tool_calls' => [[
                'id' => 'call_01',
                'function' => ['name' => 'revenue_by_month', 'arguments' => '{"from":"2026-05-01её'],
            ]],
        ], reason: 'tool_calls'));

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('Broken tool arguments must not become an empty argument list.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::MALFORMED_RESPONSE, $e->failure);
            $this->assertStringContainsString('revenue_by_month', $e->getMessage());
        }
    }

    #[Test]
    public function a_tool_call_without_an_id_is_refused(): void
    {
        // The id has to be echoed back on the tool result, so a call without one cannot be
        // answered at all.
        $this->reply($this->completion([
            'role' => 'assistant',
            'tool_calls' => [['function' => ['name' => 'revenue_by_month', 'arguments' => '{}']]],
        ], reason: 'tool_calls'));

        $this->expectException(AiGatewayException::class);
        $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
    }

    #[Test]
    public function empty_arguments_are_an_empty_array_rather_than_a_failure(): void
    {
        $this->reply($this->completion([
            'role' => 'assistant',
            'tool_calls' => [['id' => 'call_01', 'function' => ['name' => 'sync_status', 'arguments' => '']]],
        ], reason: 'tool_calls'));

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);

        $this->assertSame([], $answer->toolCalls[0]['arguments']);
    }

    // ─── The two traps ────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_context_overflow_is_not_reported_as_a_malformed_request(): void
    {
        // Status 400, exactly like a request this application built wrong. Only the prefix
        // tells them apart — and the owner's remedy is completely different.
        $this->failed('litellm.ContextWindowExceededError: This model\'s maximum context length is 8192 tokens.', 400);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::CONTEXT_WINDOW, $e->failure);
            $this->assertStringContainsString('wider context window', $e->describe()['en']);
            // Nothing is gained by asking the same thing again.
            $this->assertFalse($e->worthRetrying());
        }
    }

    #[Test]
    public function a_genuinely_malformed_request_is_still_a_malformed_request(): void
    {
        $this->failed('litellm.BadRequestError: messages: must contain at least one message', 400);

        try {
            $this->chat()->complete('premier-balanced', []);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BAD_REQUEST, $e->failure);
        }
    }

    #[Test]
    public function a_router_out_of_deployments_is_an_outage_and_not_a_rate_limit(): void
    {
        // LiteLLM forces 429 when no healthy deployment is left. Read as a rate limit, the
        // owner is told to wait a moment for something that is not coming back on its own.
        foreach (['No healthy deployment available', 'No deployments available for model'] as $message) {
            $this->failed($message, 429);

            try {
                $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
                $this->fail('expected a failure');
            } catch (AiGatewayException $e) {
                $this->assertSame(AiFailure::PROVIDER_FAILURE, $e->failure, $message);
                $this->assertStringContainsString('outage, not a limit', $e->describe()['en']);
                $this->assertFalse($e->worthRetrying());
            }
        }
    }

    #[Test]
    public function a_real_rate_limit_is_worth_retrying_and_carries_the_wait(): void
    {
        $this->failed('litellm.RateLimitError: Rate limit reached for model', 429, ['retry-after' => '20']);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::RATE_LIMITED, $e->failure);
            $this->assertSame(20, $e->retryAfter);
            $this->assertTrue($e->worthRetrying());
        }
    }

    #[Test]
    public function a_spent_budget_is_told_from_a_rate_limit(): void
    {
        // Also 429, and also not fixed by waiting: the budget has to be raised or reset.
        $this->failed('Budget has been exceeded for this key', 429);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::BUDGET_EXCEEDED, $e->failure);
            $this->assertStringContainsString('Waiting will not help', $e->describe()['en']);
            $this->assertFalse($e->worthRetrying());
        }
    }

    // ─── The rest of the status map ───────────────────────────────────────────────────────

    #[Test]
    public function every_other_status_maps_to_the_failure_it_is(): void
    {
        $cases = [
            401 => AiFailure::UNAUTHORIZED,
            403 => AiFailure::FORBIDDEN,
            404 => AiFailure::MODEL_NOT_FOUND,
            408 => AiFailure::TIMEOUT,
            422 => AiFailure::BAD_REQUEST,
            500 => AiFailure::GATEWAY_ERROR,
            502 => AiFailure::GATEWAY_ERROR,
            503 => AiFailure::PROVIDER_FAILURE,
        ];

        foreach ($cases as $status => $expected) {
            $this->failed('something', $status);

            try {
                $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
                $this->fail('expected a failure for '.$status);
            } catch (AiGatewayException $e) {
                $this->assertSame($expected, $e->failure, (string) $status);
                $this->assertSame($status, $e->status);
            }
        }
    }

    #[Test]
    public function a_gateway_that_does_not_answer_is_unreachable(): void
    {
        $this->http = new Factory;
        $this->http->fake(fn () => throw new ConnectionException('cURL error 7: Connection refused'));

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::UNREACHABLE, $e->failure);
            $this->assertStringContainsString('may not be running', $e->describe()['en']);
        }
    }

    #[Test]
    public function the_failure_message_never_carries_the_key(): void
    {
        $this->failed('litellm.AuthenticationError: key sk-premier-test-key-1234 rejected', 401);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiFailure::UNAUTHORIZED, $e->failure);
            $this->assertStringNotContainsString('sk-premier-test-key-1234', $e->getMessage());
        }
    }

    #[Test]
    public function a_providers_key_quoted_back_by_the_gateway_is_masked_too(): void
    {
        // Not Premier's key, so striking ours out by value does not catch it: this one is
        // caught by shape, which is what the redactor is for. A gateway that fails to
        // authenticate with a provider quotes the provider's key in its own error body.
        $this->failed('litellm.AuthenticationError: provider rejected sk-proj-AbCdEf0123456789xyz', 401);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertStringNotContainsString('sk-proj-AbCdEf0123456789xyz', $e->getMessage());
            $this->assertStringContainsString('[redacted]', $e->getMessage());
        }
    }

    /**
     * A provider's error is not Premier's text, and some providers echo the request back in it.
     *
     * The message was credential-redacted and nothing more, so an address or a telephone number
     * the provider quoted back travelled straight on to `Answer::detail` and to the reader. Both
     * were already handled everywhere else that model-facing text passes through
     * `Minimiser::scrubContacts`; this one path was not on it.
     */
    #[Test]
    public function an_address_the_gateway_quotes_back_does_not_reach_the_reader(): void
    {
        $this->failed('Invalid content in messages[2]: contact nawaf@al-noor-trading.invalid for approval', 400);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertStringNotContainsString('nawaf@al-noor-trading.invalid', $e->getMessage());
            $this->assertStringContainsString('[contact removed]', $e->getMessage());
        }
    }

    #[Test]
    public function a_telephone_number_the_gateway_quotes_back_does_not_reach_the_reader_either(): void
    {
        $this->failed('Rejected field customer_phone: +965 2222 3333', 400);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertStringNotContainsString('2222 3333', $e->getMessage());
            $this->assertStringContainsString('[contact removed]', $e->getMessage());
        }
    }

    /**
     * Scrubbing must not cost the owner the ability to diagnose the failure.
     *
     * A model identifier, a dated version and a request reference all look like long digit runs
     * from a distance. `scrubContacts` leaves a run alone when it follows a letter, when it is a
     * date, or when it is joined to a reference — so the sentence stays useful.
     */
    #[Test]
    public function the_message_is_still_diagnosable_after_scrubbing(): void
    {
        $this->failed('model gpt-4o-2024-08-06 is not available; request_id req-01HQ8X2Z4T, retry after 2026-12-18', 404);

        try {
            $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('expected a failure');
        } catch (AiGatewayException $e) {
            $this->assertStringContainsString('gpt-4o-2024-08-06', $e->getMessage());
            $this->assertStringContainsString('req-01HQ8X2Z4T', $e->getMessage());
            $this->assertStringContainsString('2026-12-18', $e->getMessage());
            $this->assertStringNotContainsString('[contact removed]', $e->getMessage());
        }
    }

    #[Test]
    public function every_failure_has_a_sentence_in_both_languages(): void
    {
        $reflection = new \ReflectionClass(AiFailure::class);

        foreach ($reflection->getConstants() as $name => $value) {
            if (! is_string($value)) {
                continue;
            }

            $said = AiFailure::describe($value);

            $this->assertNotSame('', $said['en'], $name);
            $this->assertNotSame('', $said['ar'], $name);
            $this->assertNotSame($said['en'], $said['ar'], $name);
            // The fallback sentence means a failure was added without being described.
            $this->assertNotSame('The AI request did not complete.', $said['en'], $name);
        }
    }

    #[Test]
    public function telemetry_carries_figures_and_never_the_conversation(): void
    {
        $this->reply(
            $this->completion(
                ['role' => 'assistant', 'content' => 'Al-Noor Trading owes 412,556.230 KWD.'],
                usage: ['prompt_tokens' => 400, 'completion_tokens' => 20, 'total_tokens' => 420],
            ),
            ['x-litellm-response-cost' => '0.004'],
        );

        $answer = $this->chat()->complete('premier-balanced', [['role' => 'user', 'content' => 'Who owes the most?']]);
        $recorded = json_encode($answer->telemetry());

        $this->assertStringNotContainsString('Al-Noor', (string) $recorded);
        $this->assertStringNotContainsString('412,556', (string) $recorded);
        $this->assertStringContainsString('0.004', (string) $recorded);
        $this->assertSame(420, $answer->telemetry()['total_tokens']);
    }
}
