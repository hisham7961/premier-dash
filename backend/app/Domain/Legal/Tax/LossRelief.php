<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The terms one period's losses are carried under, as approved rules state them — V4 §10, R10.17.
 *
 * {@see LossReliefInForce} finds it. This answers what {@see LossSchedule} asks of it: until when a
 * loss may be used, how much of a profit losses may absorb, and how far back one may reach.
 */
final readonly class LossRelief
{
    /** @param  list<array{rule_key: string, rule_version_id: int}>  $rules  every version that says this */
    private function __construct(
        private string $carryForward,
        private int $carryForwardYears,
        public int $carryBackYears,
        private BigDecimal $cap,
        private array $rules,
    ) {}

    /** What a version states, or null where its outcome is not one the registry would have accepted. */
    public static function statedBy(LegalRule $rule, LegalRuleVersion $version): ?self
    {
        $outcome = $version->outcome;

        if (RuleOutcome::problemsWith(RuleOutcome::LOSS_RELIEF, $outcome) !== []) {
            return null;
        }

        return new self(
            carryForward: $outcome['carry_forward'],
            carryForwardYears: $outcome['carry_forward_years'] ?? 0,
            carryBackYears: $outcome['carry_back_years'] ?? 0,
            cap: BigDecimal::of($outcome['cap']),
            rules: [['rule_key' => (string) $rule->key, 'rule_version_id' => (int) $version->id]],
        );
    }

    /** By what they say and not by how it was typed: a ceiling of 75 and one of 75.00 are one ceiling. */
    public function saysTheSameAs(self $other): bool
    {
        return $this->carryForward === $other->carryForward
            && $this->carryForwardYears === $other->carryForwardYears
            && $this->carryBackYears === $other->carryBackYears
            && $this->cap->isEqualTo($other->cap);
    }

    /** These terms, resting on the other's rules as well as on their own. */
    public function alsoStatedBy(self $other): self
    {
        return new self(
            $this->carryForward,
            $this->carryForwardYears,
            $this->carryBackYears,
            $this->cap,
            [...$this->rules, ...$other->rules],
        );
    }

    /**
     * The last day a loss may be used on, or null where it never expires.
     *
     * Counted from `$arose`, the last day of the period it arose in. A year that ends with February
     * ends on the 28th or the 29th, and so does the last year a loss from it is good for. Carried
     * as a plain date, a loss from a 28th would miss a leap year's 29th and lose that year to the
     * calendar.
     */
    public function lastDayOf(string $arose): ?string
    {
        if ($this->carryForward === RuleOutcome::CARRY_INDEFINITE) {
            return null;
        }

        $end = CarbonImmutable::parse($arose);

        // `none` is nought years: good for the period it arose in, and expired at the end of it.
        $last = $end->addYearsNoOverflow($this->carryForwardYears);

        return ($end->isLastOfMonth() ? $last->endOfMonth() : $last)->toDateString();
    }

    /** The most of a profit that carried losses may absorb. Rounded down, so it is never exceeded. */
    public function ceilingOn(Money $profit): Money
    {
        return Money::of(
            $profit->amount->multipliedBy($this->cap)
                ->dividedBy(100, CurrencyPrecision::for($profit->currency), RoundingMode::Down),
            $profit->currency,
        );
    }

    /** A period that ended before this day is out of reach of a loss from the one that ended on `$arose`. */
    public function reachesBackTo(string $arose): string
    {
        return CarbonImmutable::parse($arose)->subYearsNoOverflow($this->carryBackYears)->toDateString();
    }

    /**
     * @return array{
     *     carry_forward: string, carry_forward_years: ?int, carry_back_years: int,
     *     cap_percent: string, rules: list<array{rule_key: string, rule_version_id: int}>,
     * }
     */
    public function toArray(): array
    {
        return [
            'carry_forward' => $this->carryForward,
            'carry_forward_years' => $this->carryForward === RuleOutcome::CARRY_YEARS ? $this->carryForwardYears : null,
            'carry_back_years' => $this->carryBackYears,
            'cap_percent' => (string) $this->cap->strippedOfTrailingZeros(),
            'rules' => $this->rules,
        ];
    }
}
