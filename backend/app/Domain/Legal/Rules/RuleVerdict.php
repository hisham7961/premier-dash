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

    /**
     * The reason an obligation is unknown because its rule could not be run at all.
     *
     * Distinct from every other reason in `refused`, which are about *evidence*: this one is about
     * the rule. It is a fixed key and never an exception message, because a message names the
     * validation problems and a future one could quote a value — and this string is stored in
     * `legal_obligations.applicability_reason`, which ordinary API responses serve.
     */
    public const COULD_NOT_BE_EVALUATED = 'the_stored_rule_could_not_be_evaluated';

    /**
     * An unknown verdict for a rule that threw.
     *
     * §9 forbids converting unknown to not-applicable, and the conversion this prevents is the
     * quietest kind: a rule that cannot run produces no obligation at all, the entity's list comes
     * back shorter, and nothing anywhere says a duty went uncounted. `unknown` with a stated reason
     * is the honest answer, and `ObligationEngine` records the obligation rather than declining it,
     * so that the row exists to be counted.
     *
     * The trace is deliberately not an empty array: a reader opening this obligation is owed the
     * same shape they get everywhere else, with the one node saying what happened.
     */
    public static function couldNotBeEvaluated(): self
    {
        return new self(
            answer: RuleEvaluator::UNKNOWN,
            trace: [
                'op' => '',
                'path' => 'expression',
                'answer' => RuleEvaluator::UNKNOWN,
                'reason' => self::COULD_NOT_BE_EVALUATED,
                'children' => [],
            ],
            refused: [self::COULD_NOT_BE_EVALUATED],
        );
    }

    /**
     * The same answer left open, because what the rule was asked about may not be what it seems: a
     * first sale that nobody can say was the first. A plain no stays one, whatever is in doubt.
     *
     * @param  string  $why  a fixed code, for the reason above, with what nobody could say after a colon where that has a name
     */
    public function leftOpenBecause(string $why): self
    {
        $unsaid = array_slice(explode(':', $why, 2), 1);

        return $this->isNo() ? $this : new self(
            RuleEvaluator::UNKNOWN, $this->trace, [...$this->missing, ...$unsaid], [...$this->refused, $why], $this->unused,
        );
    }

    /**
     * A duty that was one before and is a no by the conditions of today, left open because no rule says
     * that this ends it.
     */
    public function keptOpenBecause(string $why): self
    {
        return new self(RuleEvaluator::UNKNOWN, $this->trace, $this->missing, [...$this->refused, $why], $this->unused);
    }

    /**
     * A no to a duty that is not asked for yet or no more, whatever its conditions come to: a return
     * for a time before the registration it begins with. The steps stay as they were walked.
     */
    public function notAskedFor(): self
    {
        return new self(RuleEvaluator::NO, $this->trace, $this->missing, $this->refused, $this->unused);
    }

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
