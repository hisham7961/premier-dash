<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Closure;

/**
 * Who answers for what a paid way costs. Outside a ceiling it is whoever has the right. For an employee it takes three
 * things, and each is said when it is missing: a person who may spend by their own right, which no employee ever holds,
 * a budget of the office, and an office that does not forbid it.
 */
final readonly class WhoPays
{
    public const NOBODY = 'nobody_answers_for_the_cost';

    public const NO_BUDGET_OF_THE_OFFICE = 'the_office_has_no_budget_for_it';

    public const FORBIDDEN_BY_THE_OFFICE = 'a_rule_of_the_office_forbids_spending';

    public const MONEY_OF_THE_OFFICE_RESTS = 'the_money_of_the_office_rests';

    public function __construct(private AuthorityCeiling $ceiling, private SpendsForAnEmployee $office) {}

    /**
     * @param  Closure(User): bool  $may  the right it takes to pay
     * @param  string|null  $provider  who would be paid, where that is known already
     */
    public function whyNot(?User $payer, Closure $may, ?string $provider = null): ?string
    {
        return match (true) {
            $payer === null, ! $this->ceiling->ofTheirOwn(static fn (): bool => $may($payer)) => self::NOBODY,
            $this->ceiling->stands() => $this->office->whyNot($provider),
            default => null,
        };
    }
}
