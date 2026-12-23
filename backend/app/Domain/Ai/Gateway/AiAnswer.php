<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * One answer from the gateway, read strictly.
 *
 * Two facts about LiteLLM's response shape decide most of this class.
 *
 * **Absent is not zero.** The proxy serialises with `exclude_unset=True`, so `usage`,
 * `tool_calls` and `system_fingerprint` simply are not there when they were never set. A
 * reader that defaults a missing `usage` to zeros reports a request that cost nothing — and
 * the brief forbids exactly that: *"Do not treat missing cost metadata as a known zero-cost
 * request."* So `promptTokens`, `completionTokens` and `cost` are **nullable**, and null means
 * unknown, never none. A budget that meets a null does not silently charge zero.
 *
 * **A truncated answer is not a successful one.** `finish_reason: "length"` means the model
 * hit its output ceiling mid-sentence. The text looks like an answer and reads like an answer
 * and may end in the middle of a figure. `truncated` is how everything downstream can tell,
 * and nothing presents a truncated answer as a finished one.
 */
final class AiAnswer
{
    /** The nine values LiteLLM normalises every provider's reason into. */
    public const REASONS = [
        'stop',
        'content_filter',
        'function_call',
        'tool_calls',
        'length',
        'guardrail_intervened',
        'eos',
        'finish_reason_unspecified',
        'malformed_function_call',
    ];

    /**
     * @param  list<array{id: string, name: string, arguments: array<string, mixed>}>  $toolCalls
     * @param  list<array{url: string, title: ?string}>  $citations  the pages the provider says it searched
     *                                                               out for this answer, from its own fields
     *                                                               and never from the text
     */
    public function __construct(
        public readonly string $content,
        public readonly string $finishReason,
        public readonly array $toolCalls = [],
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?int $totalTokens = null,
        /** The real cost of this call, from the gateway's own header. Null means unknown. */
        public readonly ?string $cost = null,
        public readonly ?string $model = null,
        public readonly ?string $callId = null,
        /** The reason the gateway sent, when it was not one of the nine. */
        public readonly ?string $unexpectedReason = null,
        public readonly array $citations = [],
    ) {}

    /** The model stopped because it ran out of room, so the text is cut off. */
    public function truncated(): bool
    {
        return $this->finishReason === 'length';
    }

    /** The provider's safety filter cut the answer short. */
    public function filtered(): bool
    {
        return in_array($this->finishReason, ['content_filter', 'guardrail_intervened'], true);
    }

    /** The model asked to call a tool rather than answer. */
    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }

    /** Did the gateway tell us what this cost? */
    public function costKnown(): bool
    {
        return $this->cost !== null;
    }

    /**
     * What may be recorded about this call — figures only, never the text.
     *
     * The question and the answer belong in Premier's own conversation store, under Premier's
     * own permission rules. They do not belong in a log line that a second system reads.
     *
     * @return array<string, mixed>
     */
    public function telemetry(): array
    {
        return [
            'model' => $this->model,
            'call_id' => $this->callId,
            'finish_reason' => $this->finishReason,
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens,
            'cost' => $this->cost,
            'cost_known' => $this->costKnown(),
            'truncated' => $this->truncated(),
            'tool_calls' => count($this->toolCalls),
        ];
    }
}
