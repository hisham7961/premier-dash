<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * What a rule answered, and everything needed to say why.
 *
 * §9 asks for "explicit applicability yes/no/unknown and reasons". The answer alone is not a reason,
 * and an answer a reader cannot interrogate is the thing this whole module exists to avoid — so the
 * verdict carries the trace, the inputs it could not read, and the evidence it refused, as data
 * rather than as a sentence. The sentence is built at the edge, from the `legal`
 * language files, because the same trace has to read in Arabic.
 *
 * @see RuleEvaluator for how each field is filled.
 */
final readonly class RuleVerdict
{
    /**
     * @param  'yes'|'no'|'unknown'  $answer
     * @param  array<string, mixed>  $trace  the evaluated tree, node for node
     * @param  list<string>  $missing  inputs the rule read that nothing supplied
     * @param  list<string>  $refused  problem keys for evidence that was supplied but unusable
     * @param  list<string>  $unused  evidence supplied for inputs the rule never read
     */
    public function __construct(
        public string $answer,
        public array $trace,
        public array $missing = [],
        public array $refused = [],
        public array $unused = [],
    ) {}

    public function isYes(): bool
    {
        return $this->answer === RuleEvaluator::YES;
    }

    public function isNo(): bool
    {
        return $this->answer === RuleEvaluator::NO;
    }

    /**
     * Neither yes nor no.
     *
     * Worth a method of its own because the mistake §9 forbids — treating unknown as not-applicable —
     * is easiest to make by writing `! $verdict->isYes()`.
     */
    public function isUnknown(): bool
    {
        return $this->answer === RuleEvaluator::UNKNOWN;
    }

    /**
     * Whether anything stood in the way of a determinate answer.
     *
     * An unknown answer always has at least one of these behind it; a yes or a no can still carry
     * them, because one branch of an `any` can be unknown while another settles the question.
     */
    public function hasGaps(): bool
    {
        return $this->missing !== [] || $this->refused !== [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'answer' => $this->answer,
            'trace' => $this->trace,
            'missing' => $this->missing,
            'refused' => $this->refused,
            'unused' => $this->unused,
        ];
    }
}
