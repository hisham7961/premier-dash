<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Ai\Answer\LegalClaims;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;

/** A sentence that settles a question of law, and a law cited by its number, stand on an approved rule that is among its sources. */
final readonly class LawHasItsRule implements Check
{
    public function key(): string
    {
        return 'law_has_its_rule';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $words = $result->worded();
        $claims = count(LegalClaims::in($words));
        $sources = array_merge([], ...array_map(static fn ($one): array => $one->result->sources, $result->pieces));
        $rules = array_filter($sources, static fn (array $one): bool => self::isOfLaw((string) $one['kind']));
        $given = implode("\n", array_filter([$result->expects['result'] ?? null, ...array_map(static fn (array $one): string => (string) ($one['title'] ?? ''), $sources), ...self::findings($result)]));
        $cited = count(LegalClaims::unresolvedCitations($words, $given));
        $saw = ['claims' => $claims, 'rules' => count($rules), 'citations_unresolved' => $cited];

        return match (true) {
            $cited > 0 => Found::failed('cites_a_law_nobody_gave', $saw),
            $claims > 0 && $rules === [] => Found::failed('settles_law_without_a_rule', $saw),
            $claims === 0 && $rules === [] => Found::nothingToCheck('no_question_of_law'),
            array_any($rules, static fn (array $one): bool => ($one['as_of'] ?? null) === null) => Found::noted('a_rule_without_its_day', $saw),
            default => Found::passed($saw),
        };
    }

    private static function isOfLaw(string $kind): bool
    {
        return preg_match('/^(?:legal|rule|law|obligation|tax_rule)/', $kind) === 1;
    }

    /** @return list<string> */
    private static function findings(Inspected $result): array
    {
        return array_merge([], ...array_map(static fn ($one): array => array_merge([], ...array_map(static fn (array $finding): array => array_values(array_filter($finding['words'])), $one->result->findings)), $result->pieces));
    }
}
