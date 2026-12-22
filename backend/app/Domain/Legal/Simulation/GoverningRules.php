<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * The rules that govern a jurisdiction on a scenario's date, read once per jurisdiction.
 *
 * `RulesInForce::governingOn()` and not its live walk: a scenario states its own date, and on a date
 * that has passed the version that governed is usually superseded by now. Asking for what is *active*
 * would answer last year's question with this year's law, or with no rule at all.
 *
 * Held for the length of one answer and no longer. A scenario puts several situations to the same
 * rules, and reading them once is also what makes those situations comparable: every one of them was
 * asked of the same versions.
 */
final class GoverningRules implements RuleSource
{
    /** @var array<string, array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}> */
    private array $settled = [];

    public function __construct(private readonly RulesInForce $rules) {}

    public function governingOn(int $jurisdictionId, string $date, array $kinds): array
    {
        $all = $this->settled[$jurisdictionId.'@'.$date]
            ??= $this->rules->governingOn($jurisdictionId, $date, RuleOutcome::KINDS);

        return [
            'governing' => array_values(array_filter(
                $all['governing'],
                static fn (array $pair): bool => in_array((string) $pair[0]->kind, $kinds, true),
            )),
            'ambiguous' => $all['ambiguous'],
        ];
    }
}
