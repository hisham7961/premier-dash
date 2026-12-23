<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Closure;

/**
 * The law with some of its rules worded otherwise, for as long as one question about it is worked out.
 *
 * What a change comes to is the same tax worked out twice, once under each wording, by the code that
 * works it out every day. That code asks {@see RulesInForce} what governs, so this is where another
 * wording is put, and nothing that works a tax out has to know that it is being asked to suppose.
 *
 * The law of one day is taken for every day asked about. A period in which the law moved is cut there,
 * and a tax on a whole year refuses a year that straddles two rates: neither says what the new wording
 * comes to over a year, which is the question.
 *
 * Only rates, reliefs and how a profit is divided are supposed. Losses are carried through years that
 * each had a law of their own, and those years stay as they were.
 *
 * Nothing is saved, and it ends when the work does, whichever way that ends.
 */
final class SupposedLaw
{
    private const ABOUT = [RuleOutcome::RATE, RuleOutcome::EXEMPTION, RuleOutcome::PROFIT_DIVISION, RuleOutcome::DOUBLE_TAX_RELIEF];

    private static ?self $supposed = null;

    /** @param  array<int, LegalRuleVersion|null>  $instead  by rule, and null for a rule that is not there */
    private function __construct(public readonly string $day, private readonly array $instead) {}

    /**
     * @template TAnswer
     *
     * @param  string  $day  whose law is taken for the rules that are not named
     * @param  array<int, LegalRuleVersion|null>  $instead  the wording each of these rules is taken in
     * @param  Closure(): TAnswer  $work
     * @return TAnswer
     */
    public static function during(string $day, array $instead, Closure $work): mixed
    {
        $before = self::$supposed;
        self::$supposed = new self($day, $instead);

        try {
            return $work();
        } finally {
            self::$supposed = $before;
        }
    }

    /**
     * What is supposed of the rules of these kinds, or nothing where the law is to be read as it is.
     *
     * @param  list<string>  $kinds
     */
    public static function of(array $kinds): ?self
    {
        return self::$supposed !== null && array_intersect($kinds, self::ABOUT) !== [] ? self::$supposed : null;
    }

    /**
     * What governs, with the wordings that are supposed in place of those on record.
     *
     * A rule two versions of which claim the day is settled where one of its wordings is the one
     * supposed: which of them stands is then no longer a question.
     *
     * @param  array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}  $settled
     * @param  list<int>  $jurisdictions
     * @param  list<string>  $kinds
     * @return array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}
     */
    public function over(array $settled, array $jurisdictions, array $kinds): array
    {
        $governing = [];

        foreach ($settled['governing'] as [$rule, $version]) {
            if (! array_key_exists((int) $rule->id, $this->instead)) {
                $governing[(int) $rule->id] = [$rule, $version];
            }
        }

        foreach ($this->instead as $id => $version) {
            $rule = $version?->rule;

            if ($rule instanceof LegalRule && in_array((string) $rule->kind, $kinds, true)
                && in_array((int) $rule->pack?->jurisdiction_id, $jurisdictions, true)) {
                $governing[$id] = [$rule, $version];
            }
        }

        // In the order the rules were written, as they are read from the record.
        ksort($governing);

        return [
            'governing' => array_values($governing),
            'ambiguous' => array_values(array_filter(
                $settled['ambiguous'],
                fn (array $clash): bool => ! array_key_exists((int) $clash['rule_id'], $this->instead),
            )),
        ];
    }
}
