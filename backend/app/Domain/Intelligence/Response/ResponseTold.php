<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

/** Whether the past shows how sales follow the spend, by how much better than supposing no effect, and if not, why. */
final readonly class ResponseTold
{
    public const string LEARNED = 'learned';

    public const string TOO_FEW_WEEKS = 'too_few_weeks';

    public const string SPEND_NEVER_CHANGED = 'spend_never_changed';

    public const string NO_BETTER = 'no_better_than_no_effect';

    /**
     * @param  ?string  $error  by how much a week was missed on average, in weeks the curve had not seen
     * @param  ?string  $without  the same where no effect is supposed
     */
    public function __construct(public string $state, public int $weeks, public ?Curve $curve = null, public ?string $error = null, public ?string $without = null, public ?string $seenLeast = null, public ?string $seenMost = null) {}

    public function isLearned(): bool
    {
        return $this->state === self::LEARNED;
    }
}
