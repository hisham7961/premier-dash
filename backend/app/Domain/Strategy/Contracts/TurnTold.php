<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** What a turn did, what it could not do and why. */
final readonly class TurnTold implements JsonSerializable
{
    public const DONE = 'done';

    /** It looked, and there was nothing to do. */
    public const NOTHING = 'nothing';

    /** Something is left for the next turn. */
    public const PARTLY = 'partly';

    /** It could not begin: a budget, a pause, a profile that does not say enough. */
    public const REFUSED = 'refused';

    /**
     * @param  list<Said>  $did
     * @param  list<Said>  $couldNot
     * @param  array<string, int>  $counts
     */
    public function __construct(public string $state, public array $did = [], public array $couldNot = [], public array $counts = []) {}

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return ['state' => $this->state, 'did' => Said::allToKept($this->did), 'could_not' => Said::allToKept($this->couldNot), 'counts' => $this->counts];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['state' => $this->state, 'did' => $this->did, 'could_not' => $this->couldNot, 'counts' => $this->counts];
    }
}
