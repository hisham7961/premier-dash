<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Rules\RuleEvaluator;

/**
 * The one case a rule needs before it may be put in force, for a test about something else.
 *
 * What the rule answers with nothing on record, which every rule has an answer to. It is taken from
 * the evaluator, so it proves nothing about the rule: a test about what a rule answers writes its own
 * cases, by hand.
 */
final class RuleCase
{
    /**
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     * @return list<array{name: string, name_ar: string, evidence: array<string, mixed>, expects: string}>
     */
    public static function withNothingOnRecord(array $expression = ['always' => true], array $inputs = []): array
    {
        return [[
            'name' => 'Nothing on record',
            'name_ar' => 'لا شيء مسجَّل',
            'evidence' => [],
            'expects' => RuleEvaluator::evaluate($expression, $inputs, [])->answer,
        ]];
    }
}
