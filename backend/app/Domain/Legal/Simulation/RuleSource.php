<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Where a scenario's rules come from: the ones governing today's question, or the ones a past run
 * recorded.
 *
 * The same arithmetic has to run over both, or "reproduce this run" would be a second calculator that
 * agrees with the first until the day one of them is fixed.
 */
interface RuleSource
{
    /**
     * @param  list<string>  $kinds  `RuleOutcome` kinds the caller can act on
     * @return array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}
     */
    public function governingOn(int $jurisdictionId, string $date, array $kinds): array;
}
