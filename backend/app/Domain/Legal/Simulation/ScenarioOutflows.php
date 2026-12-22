<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;

/**
 * What a scenario would have a business pay, and when, as far as it says.
 *
 * Only what the law or an official schedule would take: tax withheld, duty, an employer's
 * contributions, the fee for forming a company. Salaries, stock and the distribution itself are the
 * author's own plans, and a cash forecast that wants them has a place to put them.
 *
 * ## A payment with no date is listed, never placed
 *
 * The author may say when it would happen. Nothing else dates it: a fee is due on filing, a tax
 * after a period that has not begun, and a contribution every month of a job that does not exist
 * yet. Putting one of those on a day somebody then plans cash around would be inventing the day.
 */
final class ScenarioOutflows
{
    /**
     * @param  array<string, mixed>  $answer  as `ScenarioOutcome::for()` gives it
     * @return list<array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, why_undated: string|null, why_undated_ar: string|null, jurisdiction_id: int|null, rule_version_id: int|null}>
     */
    public static function from(LegalScenarioDefinition $definition, array $answer): array
    {
        $on = $definition->text('expected_on');
        $flows = [];

        foreach (self::charges($definition, $answer) as [$key, $en, $ar, $amount, $place, $rule]) {
            $flows[] = self::flow($key, $en, $ar, $amount, $on, $place, $rule, $on === null ? [
                'This scenario does not say when it would happen.',
                'لا يذكر هذا السيناريو متى يحدث ذلك.',
            ] : null);
        }

        if ($definition->type === LegalScenarioType::SALES_GROWTH) {
            // The date an author gives says when sales would grow, which is not when a tax on the
            // profit of a whole period is paid.
            $flows[] = self::flow(
                'tax_on_profit',
                'Tax on the profit of the period',
                'الضريبة على ربح المدة',
                $answer['tax']['liability'],
                null,
                null,
                null,
                ['It falls due after the period it is charged on, and nothing here says on which day.', 'تُستحق بعد المدة التي تُفرض عليها، ولا شيء هنا يحدّد في أي يوم.'],
            );
        }

        foreach ($answer['costs']['items'] ?? [] as $item) {
            $once = $item['paid'] === ScenarioCosts::ONE_OFF;

            $flows[] = self::flow(
                'cost:'.$item['dimension'],
                $item['label'],
                $item['label_ar'],
                $item['amount'],
                $once ? $on : null,
                $item['jurisdiction_id'],
                null,
                match (true) {
                    $once && $on !== null => null,
                    $once => ['This scenario does not say when it would happen.', 'لا يذكر هذا السيناريو متى يحدث ذلك.'],
                    $item['paid'] === ScenarioCosts::YEARLY => ['It is paid every year, and nothing says on which day.', 'يُدفع كل سنة، ولا شيء يحدّد في أي يوم.'],
                    default => ['It is paid only on leaving.', 'لا يُدفع إلا عند الخروج.'],
                },
            );
        }

        foreach ($answer['employment'] ?? [] as $cost) {
            $flows[] = self::flow(
                'employer_contributions',
                'Employer contributions for a year',
                'اشتراكات صاحب العمل لسنة',
                $cost['employer_contributions'],
                null,
                $cost['jurisdiction_id'],
                null,
                ['They are paid through the year, and no rule here says on which days.', 'تُدفع خلال السنة، ولا قاعدة هنا تحدّد الأيام.'],
            );
        }

        return $flows;
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return list<array{0: string, 1: string, 2: string, 3: Metric, 4: int|null, 5: int|null}>
     */
    private static function charges(LegalScenarioDefinition $definition, array $answer): array
    {
        if ($definition->type === LegalScenarioType::DIVIDENDS) {
            return [[
                'withholding', 'Tax withheld from the distribution', 'الضريبة المستقطعة من التوزيع',
                $answer['tax']['liability'], $answer['tax']['trace'][0]['jurisdiction_id'] ?? null, $answer['tax']['trace'][0]['rule_version_id'] ?? null,
            ]];
        }

        return array_map(static fn (array $part): array => [
            (string) $part['component'],
            (string) $part['label'],
            (string) $part['label_ar'],
            $part['amount'],
            $part['jurisdiction_id'] ?? null,
            $part['rule_version_id'] ?? null,
        ], $answer['tax']['components'] ?? []);
    }

    /**
     * @param  array{0: string, 1: string}|null  $undated
     * @return array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, why_undated: string|null, why_undated_ar: string|null, jurisdiction_id: int|null, rule_version_id: int|null}
     */
    private static function flow(
        string $key,
        string $en,
        string $ar,
        Metric $amount,
        ?string $on,
        ?int $place,
        ?int $rule,
        ?array $undated,
    ): array {
        return [
            'key' => $key,
            'label' => $en,
            'label_ar' => $ar,
            'amount' => $amount,
            'on' => $on,
            'why_undated' => $undated[0] ?? null,
            'why_undated_ar' => $undated[1] ?? null,
            'jurisdiction_id' => $place,
            'rule_version_id' => $rule,
        ];
    }
}
