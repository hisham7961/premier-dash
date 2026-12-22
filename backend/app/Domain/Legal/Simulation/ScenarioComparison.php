<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\RuleEvaluator;

/**
 * Two situations put to the same rules, side by side.
 *
 * A branch beside a separate company, a business before a change beside the same business after it.
 * The rows are rules, and what each says of either side is all there is: no side is called better,
 * because nothing here weighs a licence against a return.
 */
final class ScenarioComparison
{
    public const ONLY_FIRST = 'only_first';

    public const ONLY_SECOND = 'only_second';

    public const BOTH = 'both';

    public const NOT_SETTLED = 'not_settled';

    /** Before and after one change. */
    public const CHANGE = 'change';

    /** Two ways of doing one thing. */
    public const CHOICE = 'choice';

    /**
     * @param  array{key: string, en: string, ar: string}  $first
     * @param  array{key: string, en: string, ar: string}  $second
     * @param  list<array<string, mixed>>  $firstAsked  every line, including the ones that do not apply
     * @param  list<array<string, mixed>>  $secondAsked
     * @return array<string, mixed>
     */
    public static function between(string $reads, array $first, array $second, array $firstAsked, array $secondAsked): array
    {
        $rows = [];
        $neither = 0;

        foreach ([[0, $firstAsked], [1, $secondAsked]] as [$index, $asked]) {
            foreach ($asked as $entry) {
                $id = $entry['rule_version_id'] ?? null;

                if ($id === null) {
                    continue;
                }

                $key = $entry['jurisdiction_id'].':'.$id;
                $rows[$key] ??= [
                    ...array_intersect_key($entry, array_flip([
                        'jurisdiction_id', 'rule_id', 'rule_key', 'rule_version_id', 'rule_version_label',
                        'pack', 'pack_version', 'source_version_ids', 'title', 'title_ar', 'kind', 'category', 'topic',
                        'rate_percent', 'issued_by',
                    ])),
                    'answers' => [$first['key'] => RuleEvaluator::NO, $second['key'] => RuleEvaluator::NO],
                ];
                $rows[$key]['answers'][$index === 0 ? $first['key'] : $second['key']] = $entry['applies'];
            }
        }

        foreach ($rows as $key => $row) {
            $effect = self::effect($row['answers'][$first['key']], $row['answers'][$second['key']]);

            if ($effect === null) {
                $neither++;
                unset($rows[$key]);

                continue;
            }

            $rows[$key]['effect'] = $effect;
        }

        $rows = array_values($rows);
        $labels = self::effects($reads, $first, $second);

        return [
            'reads_as' => $reads,
            'sides' => [$first, $second],
            'rows' => $rows,
            'effects' => array_map(
                static fn (string $effect): array => [
                    'effect' => $effect,
                    'label' => $labels[$effect]['en'],
                    'label_ar' => $labels[$effect]['ar'],
                    'count' => count(array_filter($rows, static fn (array $row): bool => $row['effect'] === $effect)),
                ],
                array_keys($labels),
            ),
            'apply_to_neither' => $neither,
        ];
    }

    private static function effect(string $first, string $second): ?string
    {
        return match (true) {
            $first === RuleEvaluator::NO && $second === RuleEvaluator::NO => null,
            $first === RuleEvaluator::UNKNOWN || $second === RuleEvaluator::UNKNOWN => self::NOT_SETTLED,
            $first === $second => self::BOTH,
            $first === RuleEvaluator::YES => self::ONLY_FIRST,
            default => self::ONLY_SECOND,
        };
    }

    /**
     * @param  array{key: string, en: string, ar: string}  $first
     * @param  array{key: string, en: string, ar: string}  $second
     * @return array<string, array{en: string, ar: string}>
     */
    private static function effects(string $reads, array $first, array $second): array
    {
        return $reads === self::CHANGE
            ? [
                self::ONLY_SECOND => ['en' => 'Would begin', 'ar' => 'يبدأ'],
                self::ONLY_FIRST => ['en' => 'Would end', 'ar' => 'ينتهي'],
                self::BOTH => ['en' => 'Would continue', 'ar' => 'يستمر'],
                self::NOT_SETTLED => ['en' => 'Not settled', 'ar' => 'لم يُبَتّ فيه'],
            ]
            : [
                self::ONLY_FIRST => ['en' => 'Only: '.$first['en'], 'ar' => $first['ar'].' فقط'],
                self::ONLY_SECOND => ['en' => 'Only: '.$second['en'], 'ar' => $second['ar'].' فقط'],
                self::BOTH => ['en' => 'Both', 'ar' => 'كلاهما'],
                self::NOT_SETTLED => ['en' => 'Not settled', 'ar' => 'لم يُبَتّ فيه'],
            ];
    }
}
