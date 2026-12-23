<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

/** What came back for one part of a text: the proposals as they were sent, or why there are none. */
final readonly class DraftsRead
{
    /** The spending limit does not reach another answer. */
    public const AT_THE_LIMIT = 'at_the_limit';

    /** No model is allowed to be asked this, or none is set up that would really answer. */
    public const NO_MODEL = 'no_model';

    /** It was asked and nothing came back. */
    public const NO_ANSWER = 'no_answer';

    /** Something came back that is not a list of proposals. */
    public const UNREADABLE = 'unreadable';

    /**
     * @param  list<array<string, mixed>>  $rules
     * @param  string  $sent  the words the model was shown, which is all that a proposal may stand on
     * @param  int  $heldBack  lines that speak to an assistant and were left out of them
     */
    private function __construct(
        public ?string $why,
        public array $rules,
        public string $sent,
        public int $heldBack,
        public ?string $model,
    ) {}

    /** @param  list<array<string, mixed>>  $rules */
    public static function proposed(array $rules, string $sent, int $heldBack, ?string $model): self
    {
        return new self(null, $rules, $sent, $heldBack, $model);
    }

    public static function nothing(string $why, int $heldBack = 0, ?string $model = null): self
    {
        return new self($why, [], '', $heldBack, $model);
    }
}
