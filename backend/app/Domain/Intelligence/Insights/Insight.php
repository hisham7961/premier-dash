<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use JsonSerializable;

/**
 * One thing the owner should know, with the arithmetic that produced it attached.
 *
 * Deliberately not a sentence a model wrote. Every insight here is computed by a detector from
 * figures the metric registry measured, which is what makes three things true at once:
 *
 * - **It is reproducible.** The same data produces the same insight, in the same order, with
 *   the same figures. Ask twice, get the same answer.
 * - **It is checkable.** `figures` carries the numbers the sentence is built from, and
 *   `method` names how they were compared, so a reader who disbelieves it can go and look.
 * - **It is arithmetic, not opinion.** *"Do not delegate mathematical forecasting entirely to
 *   an LLM"* applies to detection too: the model's job, when it is involved at all, is to say
 *   this in a sentence — not to decide whether it is true.
 *
 * `where` is a route and a filter set, not a free-text hint, so the drill-down lands on the
 * same filtered view the figures came from rather than somewhere approximate.
 */
final class Insight implements JsonSerializable
{
    /** Something is wrong and costs money today. */
    public const URGENT = 'urgent';

    /** Worth a look this week. */
    public const NOTABLE = 'notable';

    /** Context, not a problem. */
    public const INFORMATIONAL = 'informational';

    public const SEVERITIES = [self::URGENT, self::NOTABLE, self::INFORMATIONAL];

    /** Tone, for a reader skimming: is this a gain, a loss, or neither? */
    public const UP = 'up';

    public const DOWN = 'down';

    public const FLAT = 'flat';

    /**
     * @param  string  $kind  Stable identifier of the detector that produced it.
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $body
     * @param  array<string, mixed>  $figures  The measured numbers the body is built from.
     * @param  array{route: string, query?: array<string, mixed>}|null  $where  Where to look.
     * @param  array{en: string, ar: string}|null  $method  How it was decided, in a sentence.
     * @param  list<int>  $companyIds  Whose figures these are.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $severity,
        public readonly array $title,
        public readonly array $body,
        public readonly array $figures = [],
        public readonly ?array $where = null,
        public readonly ?array $method = null,
        public readonly string $direction = self::FLAT,
        public readonly array $companyIds = [],
        /** Higher sorts first within a severity. Set from the size of the effect, not taste. */
        public readonly float $weight = 0.0,
    ) {}

    public function rank(): int
    {
        return match ($this->severity) {
            self::URGENT => 0,
            self::NOTABLE => 1,
            default => 2,
        };
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'kind' => $this->kind,
            'severity' => $this->severity,
            'direction' => $this->direction,
            'title' => $this->title,
            'body' => $this->body,
            'figures' => $this->figures,
            'where' => $this->where,
            'method' => $this->method,
            'companies' => $this->companyIds,
        ];
    }
}
