<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Simulation\ChargeBasis;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * One rule and the wording somebody means to put in place of the one it has.
 *
 * Some changes move an amount that is worked out from the books: the percentage of a tax, a band of
 * the profit, what is relieved from it. Others cost something only once something else has happened: a
 * limit is passed, a penalty is incurred. {@see self::whyNoAmount()} tells which, because a change
 * nobody can put a figure on is not a change that costs nothing.
 */
final readonly class RuleChange
{
    /**
     * @param  ?LegalRuleVersion  $was  the wording it would replace, or null where the rule is new
     * @param  ?LegalRuleVersion  $now  the wording proposed, or null where the rule ends or nobody wrote one
     * @param  array<string, int>  $also  where it was proposed, for a line that leads there
     */
    public function __construct(
        public LegalRule $rule,
        public ?LegalRuleVersion $was,
        public ?LegalRuleVersion $now,
        public array $also = [],
        public bool $ends = false,
    ) {}

    /**
     * A rule as it stands with another percentage in it, and nothing else changed.
     *
     * @param  array<string, int>  $also
     */
    public static function ofRate(LegalRuleVersion $was, string $rate, array $also = []): self
    {
        return self::worded($was, ['outcome' => ['rate' => $rate]], $also);
    }

    /**
     * A rule as it stands with what was proposed laid over it, which is how a draft of it begins.
     *
     * @param  array{outcome?: array<string, mixed>, expression?: mixed, inputs?: mixed, effective_from?: mixed}  $proposed
     * @param  array<string, int>  $also
     */
    public static function worded(LegalRuleVersion $was, array $proposed, array $also = []): self
    {
        $now = clone $was;
        $now->forceFill([
            'outcome' => [...(array) $was->outcome, ...(array) ($proposed['outcome'] ?? [])],
            'expression' => $proposed['expression'] ?? $was->expression,
            'inputs' => $proposed['inputs'] ?? $was->inputs,
            'effective_from' => $proposed['effective_from'] ?? $was->effective_from,
        ]);

        return new self($was->rule, $was, $now, $also);
    }

    /** `begins`, `ends`, or `changes`. */
    public function move(): string
    {
        return match (true) {
            $this->ends => 'ends',
            $this->was === null => 'begins',
            default => 'changes',
        };
    }

    public function place(): ?Jurisdiction
    {
        return $this->rule->pack?->jurisdiction;
    }

    /** The version a line about this change is known by: the one in force, or the new one where there is none. */
    public function versionId(): int
    {
        return (int) ($this->was ?? $this->now)?->id;
    }

    /** The tax it is about, by the words it has or would have. */
    public function tax(): string
    {
        return TaxType::of((array) ($this->now ?? $this->was)?->outcome, (string) $this->rule->key);
    }

    /**
     * The new wording under the version it replaces, so that what each comes to stands under one name.
     */
    public function supposed(): ?LegalRuleVersion
    {
        if ($this->was === null || $this->now === null) {
            return $this->now;
        }

        $supposed = clone $this->was;
        $supposed->forceFill(['outcome' => $this->now->outcome, 'expression' => $this->now->expression, 'inputs' => $this->now->inputs]);

        return $supposed;
    }

    /**
     * Why no amount is worked out for this change, or null where the tax it moves can be worked out twice.
     */
    public function whyNoAmount(): ?string
    {
        $said = $this->now ?? $this->was;
        $outcome = (array) $said?->outcome;
        $isRelief = $this->rule->kind === RuleOutcome::EXEMPTION;
        $isARate = $this->rule->kind === RuleOutcome::RATE;
        $reliefs = [$this->was?->outcome['relief_method'] ?? null, $this->now?->outcome['relief_method'] ?? null];

        return match (true) {
            $this->rule->kind === RuleOutcome::REGISTRATION_THRESHOLD => 'limit',
            $this->rule->kind === RuleOutcome::PENALTY => 'penalty',
            $this->rule->kind === RuleOutcome::DEDUCTIBLE_COST => 'deductible_cost',
            $this->rule->kind === RuleOutcome::LOSS_RELIEF => 'loss_relief',
            $this->rule->kind === RuleOutcome::CROSS_BORDER_TREATMENT => 'across_a_border',
            ! $isRelief && ! $isARate && ! in_array($this->rule->kind, [RuleOutcome::PROFIT_DIVISION, RuleOutcome::DOUBLE_TAX_RELIEF], true) => 'no_money',
            $this->now === null && ! $this->ends => 'no_wording',
            // A credit comes off after the tax is worked out, and the tax is what is worked out twice.
            in_array(DoubleTaxRelief::CREDIT, $reliefs, true) => in_array(DoubleTaxRelief::EXEMPTION, $reliefs, true) ? 'credit_or_exemption' : 'credit_for_tax_abroad',
            // What takes the place of a rate that ends is not written anywhere.
            $this->ends && $isARate => 'the_rate_ends',
            $isRelief && TaxRelief::of($this->rule, $said) === null => 'relief_from_a_duty',
            $isARate && (($outcome['unit'] ?? null) !== 'percent' || ! is_numeric($outcome['rate'] ?? null)) => 'not_a_percentage',
            $this->tax() === TaxType::UNKNOWN => 'no_tax_named',
            ChargeBasis::isAtTheBorder($outcome['basis'] ?? null) => 'at_the_border',
            default => null,
        };
    }
}
