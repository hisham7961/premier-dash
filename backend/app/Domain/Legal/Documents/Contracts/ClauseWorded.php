<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

/** What a model answered when it was asked to word a clause, or why there is nothing. */
final readonly class ClauseWorded
{
    public const NO_MODEL = 'no_model';

    public const AT_THE_LIMIT = 'at_the_limit';

    /** A model is only asked under a limit that somebody set for whoever asks. */
    public const NO_SPENDING_LIMIT = 'no_spending_limit';

    public const NO_ANSWER = 'no_answer';

    public const UNREADABLE = 'answer_unreadable';

    private function __construct(
        public ?string $text,
        public ?string $textAr,
        public ?string $model,
        public ?string $problem,
    ) {}

    public static function said(?string $text, ?string $textAr, string $model): self
    {
        return new self($text, $textAr, $model, null);
    }

    public static function nothing(string $why, ?string $model = null): self
    {
        return new self(null, null, $model, $why);
    }
}
