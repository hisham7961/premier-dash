<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Models\LegalOutwardAttempt;

/** What came of one attempt. It is one of three things, and none of them is "done". */
final readonly class OutwardAnswer
{
    /**
     * @param  array{reference: ?string, acknowledgement: array<string, mixed>}|null  $answered
     * @param  list<string>  $reasons
     */
    public function __construct(
        public LegalOutwardAttempt $attempt,
        public array $reasons = [],
        public ?array $answered = null,
    ) {}

    public function wentOut(): bool
    {
        return $this->attempt->state === LegalOutwardAttempt::HANDED_OVER;
    }
}
