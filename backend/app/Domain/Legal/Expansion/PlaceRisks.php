<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\PeriodName;
use App\Models\ExpansionFact;

/**
 * What could go wrong in a place, one entry at a time.
 *
 * Every entry is something somebody read about the place. It has not happened to this business and
 * nobody has imposed anything, so each is marked as potential. What one could cost is what an
 * approved rule of the place charges on the day of the comparison. A figure typed beside it would
 * look exactly like one the law states, so none is taken.
 */
final class PlaceRisks
{
    /** What an amount somebody typed could arrive under. */
    private const FIGURES = ['amount', 'amount_low', 'amount_high', 'penalty', 'penalty_amount'];

    /** The register's own words, worst first. A risk that would do no harm is not one. */
    public static function severities(): array
    {
        return array_values(array_diff(RiskVocabulary::SEVERITIES, [RiskVocabulary::NONE]));
    }

    /**
     * The entries as they are kept, each with its source.
     *
     * @param  list<int>  $penaltyRules  the approved penalty rules of the place
     * @param  list<string>  $problems
     * @return list<array<string, mixed>>
     */
    public static function read(mixed $given, array $penaltyRules, array &$problems): array
    {
        $kept = [];

        foreach (is_array($given) ? $given : [] as $one) {
            $one = is_array($one) ? $one : [];
            [$said, $saidAr, $where] = array_map(
                static fn (string $key): string => is_string($one[$key] ?? null) ? trim($one[$key]) : '',
                ['statement', 'statement_ar', 'source_locator'],
            );
            $about = $one['category'] ?? null;
            $severity = $one['severity'] ?? null;
            $rule = ($one['legal_rule_id'] ?? null) === null ? null : (int) $one['legal_rule_id'];

            $wrong = array_keys(array_filter([
                'each_risk_is_in_both_languages' => $said === '' || $saidAr === '',
                'each_risk_says_where_it_was_read' => $where === '',
                'each_risk_has_a_subject_and_a_severity' => ! is_string($about) || ! array_key_exists($about, RuleCitation::topics())
                    || ! in_array($severity, self::severities(), true),
                'a_risk_takes_no_typed_amount' => array_filter(self::FIGURES, static fn (string $key): bool => ($one[$key] ?? null) !== null) !== [],
                'penalty_rule_not_in_force_there' => $rule !== null && ! in_array($rule, $penaltyRules, true),
            ]));

            if ($wrong !== []) {
                $problems = [...$problems, ...$wrong];

                continue;
            }

            $kept[] = [
                'category' => $about, 'severity' => $severity, 'statement' => $said, 'statement_ar' => $saidAr,
                'source_locator' => $where, 'legal_rule_id' => $rule,
            ];
        }

        return $kept;
    }

    /**
     * The entries as they are read out, worst first.
     *
     * @param  array<int, array<string, mixed>>  $penalties  the penalty rules that govern the day, by rule
     * @param  Metric|null  $withheld  what a reader who may not see exposure is told instead, or null for one who may
     * @return list<array<string, mixed>>
     */
    public static function of(ExpansionFact $fact, array $penalties, string $on, ?Metric $withheld): array
    {
        $subjects = RuleCitation::topics();
        $entries = array_map(static fn (array $one): array => [
            'category' => $one['category'],
            'category_label' => $subjects[$one['category']]['en'] ?? null,
            'category_label_ar' => $subjects[$one['category']]['ar'] ?? null,
            'severity' => $one['severity'],
            'statement' => $one['statement'],
            'statement_ar' => $one['statement_ar'],
            'source_locator' => $one['source_locator'],

            // Read about, and imposed on nobody.
            'potential' => true,
            'penalty' => ($one['legal_rule_id'] ?? null) === null ? null : self::penalty((int) $one['legal_rule_id'], $penalties, $on, $withheld),
        ], is_array($fact->risks) ? array_values($fact->risks) : []);

        usort($entries, static fn (array $one, array $other): int => RiskVocabulary::severityRank((string) $one['severity'])
            <=> RiskVocabulary::severityRank((string) $other['severity']));

        return $entries;
    }

    /**
     * What the rule an entry names charges on that day, as the rule states it.
     *
     * @param  array<int, array<string, mixed>>  $penalties
     * @return array<string, mixed>
     */
    private static function penalty(int $ruleId, array $penalties, string $on, ?Metric $withheld): array
    {
        $line = $penalties[$ruleId] ?? null;

        if ($line === null) {
            return [
                'rule_id' => $ruleId, 'rule_version_id' => null, 'title' => null, 'title_ar' => null, 'depends_on' => [], 'terms' => null,
                'unavailable' => Metric::missing(
                    Unavailable::RULES_DO_NOT_SETTLE_IT,
                    'No one approved version of the rule named here governs '.PeriodName::day($on, 'en').', so no amount is quoted.',
                    'لا نسخة معتمدة واحدة من القاعدة المذكورة هنا تسري في '.PeriodName::day($on, 'ar').'، فلا يُذكر مبلغ.',
                ),
            ];
        }

        return [
            ...$line,
            'terms' => $withheld === null ? $line['terms'] : null,
            'unavailable' => match (true) {
                $withheld !== null => $withheld,
                $line['terms'] === null => Metric::missing(
                    Unavailable::RULES_DO_NOT_SETTLE_IT,
                    'The rule does not state its penalty as an amount or a percentage.',
                    'لا تذكر القاعدة غرامتها مبلغاً ولا نسبة.',
                ),
                default => null,
            },
        ];
    }
}
