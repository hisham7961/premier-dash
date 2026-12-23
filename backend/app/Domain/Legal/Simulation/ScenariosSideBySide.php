<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;

/**
 * Several scenarios set beside each other, a row for each thing they have in common.
 *
 * No winner is named and no column is scored. Two plans differ in what they would require, what they
 * would cost and how much of either is known, and which of those matters is the owner's judgement.
 * What this does say is where a row cannot be read across: amounts in two currencies, and a plan
 * with fewer duties only because fewer rules were found.
 */
final class ScenariosSideBySide
{
    /** More than this and it is a wall rather than a comparison. */
    public const LIMIT = 5;

    /**
     * @param  list<array{scenario: array<string, mixed>, answer: array<string, mixed>|null}>  $asked  answer null where a scenario cannot be run
     * @return array<string, mixed>
     */
    public static function of(array $asked): array
    {
        $rows = [
            ...self::whatItDoes($asked),
            // Where the books pay a tax already, what the scenario brings is what it adds to it.
            self::row('liability', 'Taxes and contributions this would bring', 'ما يجلبه من ضرائب واشتراكات', 'money', $asked, static fn (array $a): Metric => $a['tax']['change'] ?? $a['tax']['liability']),
            self::row('cost', 'Fees and one-off costs, stated or researched', 'الرسوم وتكاليف المرة الواحدة، مذكورةً أو مبحوثة', 'money', $asked, static fn (array $a): Metric => $a['costs']['total']),
            self::row('limits_crossed', 'Registration limits passed', 'حدود التسجيل المتجاوَزة', 'count', $asked, static fn (array $a): int => count(array_filter(
                $a['legal_impact'],
                static fn (array $e): bool => ($e['crossed'] ?? null) === true,
            ))),
        ];

        foreach (self::categoriesIn($asked) as $category => $label) {
            $rows[] = [
                ...self::row($category, $label['en'], $label['ar'], 'count', $asked, static fn (array $a): int => array_sum(array_map(
                    static fn (array $c): int => $c['category'] === $category ? $c['would_apply'] : 0,
                    $a['counts'],
                ))),
                'group' => 'duties',
            ];
        }

        $rows[] = self::row('risks', 'Risks named', 'المخاطر المذكورة', 'count', $asked, static fn (array $a): int => count($a['risks']));
        $rows[] = self::row('not_settled', 'Duties not settled yet', 'واجبات لم يُبَتّ فيها بعد', 'count', $asked, static fn (array $a): int => array_sum(array_column($a['counts'], 'not_settled')));
        $rows[] = self::row('unknown', 'Questions no approved rule answers', 'أسئلة لا تجيب عنها قاعدة معتمدة', 'count', $asked, static fn (array $a): int => count(array_filter(
            $a['legal_impact'],
            static fn (array $e): bool => $e['rule_version_id'] === null,
        )));

        return [
            'scenarios' => array_column($asked, 'scenario'),
            'rows' => $rows,

            // What the rows of a group count together, which none of their own names says.
            'groups' => ['duties' => ['en' => 'Duties that would apply', 'ar' => 'الواجبات التي تنطبق']],
            'note' => 'Nothing here is ranked. A scenario with fewer duties may simply be about a place with fewer approved rules, which the last two rows show.',
            'note_ar' => 'لا ترتيب هنا. فقد يكون السيناريو الأقل واجباتٍ متعلقاً بمكان قواعده المعتمدة أقل، وهو ما يبيّنه الصفّان الأخيران.',
        ];
    }

    /**
     * What each does to sales, to profit and to what is left of it: for the company it is about, and
     * for the companies together where any of them was worked out for those.
     *
     * @param  list<array{scenario: array<string, mixed>, answer: array<string, mixed>|null}>  $asked
     * @return list<array<string, mixed>>
     */
    private static function whatItDoes(array $asked): array
    {
        $rows = [];
        $isJoined = array_filter($asked, static fn (array $one): bool => ScenarioEffect::onTheGroup($one['answer']['effect'] ?? []) !== null) !== [];

        foreach ($isJoined ? [false, true] : [false] as $together) {
            foreach ([
                'sales' => ['Change in sales', 'التغيّر في المبيعات'],
                'profit' => ['Change in profit, before tax', 'التغيّر في الربح قبل الضريبة'],
                'left' => ['Change in what is left after tax', 'التغيّر في ما يبقى بعد الضريبة'],
            ] as $line => [$en, $ar]) {
                $rows[] = self::row(
                    $together ? $line.'_together' : $line,
                    $en.($together ? ', companies together' : ''),
                    $ar.($together ? '، للشركات معاً' : ''),
                    'money',
                    $asked,
                    static fn (array $a): Metric => ScenarioEffect::changeIn($a['effect'], $line, $together),
                );
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{scenario: array<string, mixed>, answer: array<string, mixed>|null}>  $asked
     * @param  callable(array<string, mixed>): (Metric|int)  $read
     * @return array<string, mixed>
     */
    private static function row(string $key, string $en, string $ar, string $kind, array $asked, callable $read): array
    {
        $cells = array_map(static fn (array $one): Metric|int => $one['answer'] === null
            ? SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'This scenario cannot be answered as it stands.',
                'لا يمكن الإجابة عن هذا السيناريو بحالته هذه.',
            )
            : $read($one['answer']), $asked);

        $currencies = [];

        foreach ($cells as $cell) {
            $currency = $cell instanceof Metric ? ($cell->money()?->currency ?? ($cell->isRange() ? $cell->low->currency ?? null : null)) : null;

            if ($currency !== null) {
                $currencies[$currency] = true;
            }
        }

        $mixed = count($currencies) > 1;

        return [
            'key' => $key,
            'label' => $en,
            'label_ar' => $ar,
            'kind' => $kind,
            'cells' => $cells,
            'reads_across' => ! $mixed,
            'group' => null,
            'why_not' => $mixed ? 'These amounts are in different currencies, so they are not compared.' : null,
            'why_not_ar' => $mixed ? 'هذه المبالغ بعملات مختلفة، فلا تُقارَن.' : null,
        ];
    }

    /**
     * @param  list<array{scenario: array<string, mixed>, answer: array<string, mixed>|null}>  $asked
     * @return array<string, array{en: string, ar: string}>
     */
    private static function categoriesIn(array $asked): array
    {
        $present = [];

        foreach ($asked as $one) {
            foreach ($one['answer']['counts'] ?? [] as $count) {
                $present[$count['category']] = true;
            }
        }

        return array_intersect_key(ScenarioEntries::categories(), $present);
    }
}
