<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * What a scenario would have a business pay, and when, as far as it says.
 *
 * Everything it would take out of the bank and not only what the law takes: beside a tax withheld or
 * a customs duty stand the money that goes to the owners, the pay of the people who would be hired
 * and the fee that comes back every year. A cash forecast that showed only the first kind would close
 * on a balance that is too high by the second.
 *
 * ## A payment with no date is listed, never placed
 *
 * The author may say when something is paid. Nothing else dates it: a fee is due on filing, a tax
 * after a period that has not begun, and nothing here knows on which day somebody pays salaries.
 * Putting one of those on a day would be inventing the day, so it is listed with its amount and with
 * what the author could state to have it counted.
 *
 * ## Several places are alternatives
 *
 * What forming a company would cost in one place and in another are two answers to one question.
 * Each is listed and none is counted, because only one of them would be paid.
 */
final class ScenarioOutflows
{
    /** Paid every month: the amount beside it is for a year. */
    public const MONTHLY = 'month';

    /** Paid every year, whole. */
    public const YEARLY = 'year';

    /** Kinds that happen in every place they name. Any other compares its places. */
    private const IN_EVERY_PLACE = [LegalScenarioType::NEW_MARKET, LegalScenarioType::CROSS_BORDER_SAAS, LegalScenarioType::DIVIDENDS];

    private const NO_DAY = ['This scenario does not say when it would happen.', 'لا يذكر هذا السيناريو متى يحدث ذلك.'];

    /**
     * @param  array<string, mixed>  $answer  as `ScenarioOutcome::for()` gives it
     * @return list<array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, every: string|null, why_undated: string|null, why_undated_ar: string|null, jurisdiction_id: int|null, rule_version_id: int|null}>
     */
    public static function from(LegalScenarioDefinition $definition, array $answer): array
    {
        $flows = [
            ...self::charges($definition, $answer),
            ...self::costs($definition, $answer),
            ...self::employment($definition, $answer),
        ];

        if (count($definition->jurisdictionIds) < 2 || in_array($definition->type, self::IN_EVERY_PLACE, true)) {
            return $flows;
        }

        return array_map(static fn (array $flow): array => [
            ...$flow,
            'on' => null,
            'every' => null,
            'why_undated' => 'This scenario compares several places, and what one costs is not added to what another does. Ask about one place to have it counted.',
            'why_undated_ar' => 'يقارن هذا السيناريو بين عدة أماكن، ولا تُضاف تكلفة أحدها إلى تكلفة غيره. اسأل عن مكان واحد ليُحتسب.',
        ], $flows);
    }

    /**
     * What a scenario is about and has no payment for, named so that nobody takes it for counted.
     *
     * @return list<array{key: string, label: string, label_ar: string, amount: Metric, why: string, why_ar: string}>
     */
    public static function leftOut(LegalScenarioDefinition $definition): array
    {
        if ($definition->type !== LegalScenarioType::IMPORT) {
            return [];
        }

        return [[
            'key' => 'goods',
            'label' => 'The goods themselves, at their customs value',
            'label_ar' => 'البضاعة نفسها، بقيمتها الجمركية',
            'amount' => self::typed((string) $definition->decimal('customs_value'), (string) $definition->currency()),
            'why' => 'What the supplier is paid, and on which day, is not part of this scenario.',
            'why_ar' => 'ما يُدفع للمورّد، وفي أي يوم، ليس من هذا السيناريو.',
        ]];
    }

    /**
     * What is charged when the thing supposed happens, and what is paid out with it.
     *
     * @param  array<string, mixed>  $answer
     * @return list<array<string, mixed>>
     */
    private static function charges(LegalScenarioDefinition $definition, array $answer): array
    {
        $on = $definition->text('expected_on');
        $undated = $on === null ? self::NO_DAY : null;

        if ($definition->type === LegalScenarioType::DIVIDENDS) {
            return self::distribution($definition, $answer, $on, $undated);
        }

        if ($definition->type === LegalScenarioType::SALES_GROWTH) {
            // Only what the scenario adds: the tax on the profit there already is stands among the
            // taxes of the statement, and would be in it twice. Less tax is no payment at all.
            $added = $answer['tax']['change'] ?? $answer['tax']['liability'];

            // The date an author gives says when sales would grow, which is not when a tax on the
            // profit of a whole period is paid.
            return $added->money()?->isPositive() === false ? [] : [self::flow(
                'tax_on_profit',
                'Increase in tax on the profit of the period',
                'زيادة الضريبة على ربح المدة',
                $added,
                undated: ['It falls due after the period it is charged on, and nothing here says on which day.', 'تُستحق بعد المدة التي تُفرض عليها، ولا شيء هنا يحدّد في أي يوم.'],
            )];
        }

        return array_map(static fn (array $part): array => self::flow(
            (string) $part['component'],
            (string) $part['label'],
            (string) $part['label_ar'],
            $part['amount'],
            $on,
            undated: $undated,
            place: $part['jurisdiction_id'] ?? null,
            rule: $part['rule_version_id'] ?? null,
        ), $answer['tax']['components'] ?? []);
    }

    /**
     * Profits paid out: what reaches the owners and what is withheld on the way.
     *
     * All of it leaves the business whatever the law withholds, so a rate nobody has approved leaves
     * the two parts unknown and not what is paid.
     *
     * @param  array<string, mixed>  $answer
     * @param  array{0: string, 1: string}|null  $undated
     * @return list<array<string, mixed>>
     */
    private static function distribution(LegalScenarioDefinition $definition, array $answer, ?string $on, ?array $undated): array
    {
        $withheld = $answer['tax']['liability'];
        $toOwners = array_column($answer['legal_impact'] ?? [], 'net_to_shareholder')[0] ?? null;
        $line = $answer['tax']['trace'][0] ?? [];
        [$place, $rule] = [$line['jurisdiction_id'] ?? null, $line['rule_version_id'] ?? null];

        if ($withheld->isAvailable() && $toOwners instanceof Metric && $toOwners->isAvailable()) {
            return [
                self::flow('to_the_owners', 'Paid to the owners', 'المدفوع للملاك', $toOwners, $on, undated: $undated, place: $place, rule: $rule),
                self::flow('withholding', 'Tax withheld from the distribution', 'الضريبة المستقطعة من التوزيع', $withheld, $on, undated: $undated, place: $place, rule: $rule),
            ];
        }

        return [self::flow(
            'to_the_owners',
            'The distribution, with any tax withheld from it',
            'التوزيع، شاملاً ما يُستقطع منه من ضريبة',
            self::typed((string) $definition->decimal('distribution_amount'), (string) $definition->currency()),
            $on,
            undated: $undated,
        )];
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return list<array<string, mixed>>
     */
    private static function costs(LegalScenarioDefinition $definition, array $answer): array
    {
        $on = $definition->text('expected_on');
        $yearlyFrom = $definition->text('yearly_costs_from');

        return array_map(static function (array $item) use ($on, $yearlyFrom): array {
            [$day, $undated, $every] = match ($item['paid']) {
                ScenarioCosts::ONE_OFF => [$on, self::NO_DAY, null],
                ScenarioCosts::YEARLY => [$yearlyFrom, [
                    'It is paid every year, and this scenario does not say from which day.',
                    'يُدفع كل سنة، ولا يذكر هذا السيناريو من أي يوم.',
                ], self::YEARLY],
                default => [null, ['It is paid only on leaving.', 'لا يُدفع إلا عند الخروج.'], null],
            };

            return self::flow(
                'cost:'.$item['dimension'],
                (string) $item['label'],
                (string) $item['label_ar'],
                $item['amount'],
                $day,
                $day === null ? null : $every,
                $day === null ? $undated : null,
                $item['jurisdiction_id'],
            );
        }, $answer['costs']['items'] ?? []);
    }

    /**
     * The people who would be hired: what they are paid, and what an employer pays on top of it.
     *
     * Both are worked out for a year. The day each is first paid is the author's to state, and the
     * two are asked for apart because an authority is seldom paid on the day the staff are.
     *
     * @param  array<string, mixed>  $answer
     * @return list<array<string, mixed>>
     */
    private static function employment(LegalScenarioDefinition $definition, array $answer): array
    {
        $paid = $definition->text('salaries_paid_from');
        $contributed = $definition->text('contributions_paid_from');
        $flows = [];

        foreach ($answer['employment'] ?? [] as $cost) {
            $flows[] = self::flow(
                'salaries',
                'Salaries for a year',
                'رواتب سنة',
                $cost['salaries'],
                $paid,
                $paid === null ? null : self::MONTHLY,
                $paid !== null ? null : ['They are paid through the year, and this scenario does not say from which day.', 'تُدفع خلال السنة، ولا يذكر هذا السيناريو من أي يوم.'],
                $cost['jurisdiction_id'],
            );
            $flows[] = self::flow(
                'employer_contributions',
                'Employer contributions for a year',
                'اشتراكات صاحب العمل لسنة',
                $cost['employer_contributions'],
                $contributed,
                $contributed === null ? null : self::MONTHLY,
                $contributed !== null ? null : ['They are paid through the year, and neither a rule nor this scenario says from which day.', 'تُدفع خلال السنة، ولا تحدّد قاعدة ولا هذا السيناريو من أي يوم.'],
                $cost['jurisdiction_id'],
            );
        }

        return $flows;
    }

    /** An amount the author typed, which is theirs and an assumption wherever it stands. */
    private static function typed(string $amount, string $currency): Metric
    {
        return SimulatedBasis::estimated(Money::of($amount, $currency), ['is_an_assumption' => true]);
    }

    /**
     * @param  array{0: string, 1: string}|null  $undated
     * @return array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, every: string|null, why_undated: string|null, why_undated_ar: string|null, jurisdiction_id: int|null, rule_version_id: int|null}
     */
    private static function flow(
        string $key,
        string $en,
        string $ar,
        Metric $amount,
        ?string $on = null,
        ?string $every = null,
        ?array $undated = null,
        ?int $place = null,
        ?int $rule = null,
    ): array {
        return [
            'key' => $key,
            'label' => $en,
            'label_ar' => $ar,
            'amount' => $amount,
            'on' => $on,
            'every' => $every,
            'why_undated' => $undated[0] ?? null,
            'why_undated_ar' => $undated[1] ?? null,
            'jurisdiction_id' => $place,
            'rule_version_id' => $rule,
        ];
    }
}
