<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Paying profits out: what would be withheld on the way, and what would arrive.
 *
 * Nought per cent is a statement that a distribution is untaxed, and an owner reading it would
 * distribute on the strength of it. So a place with no approved rate answers *unknown*, and so does
 * one where two approved rates disagree about the shareholder described.
 */
final class DistributionScenario implements ScenarioBlocks
{
    public function blocks(ScenarioRun $run): array
    {
        $definition = $run->definition;
        $amount = (string) $definition->decimal('distribution_amount');
        $currency = (string) $definition->currency();
        $supposed = $this->payment($run, $amount, $currency);
        $legal = [];
        $trace = [];
        $reliefs = [];
        $liability = null;

        foreach ($run->places() as $place) {
            $decision = ScenarioRates::decide(ScenarioRates::read($run, $place, [TaxType::WITHHOLDING], $supposed));
            $treaty = TreatyPosition::onADividend($run, $place, $amount, $currency, $decision['rate']);
            $reliefs = [...$reliefs, ...$treaty['options']];

            if ($decision['reading'] === null) {
                $legal[] = $this->undecided($place, $decision);
            } else {
                $reading = $decision['reading'];
                $rate = (string) $decision['rate'];
                $withheld = ScenarioRates::percentOf($amount, $rate);

                $liability = SimulatedBasis::estimated(Money::of($withheld, $currency), [
                    'base' => $amount,
                    'rate_percent' => $rate,
                    'rule_key' => $reading->key(),
                    'rule_version_id' => (int) $reading->version->id,
                ]);

                $trace[] = [
                    ...ScenarioEntries::cite($reading),
                    'component' => 'withholding',
                    'label' => 'Withheld from the distribution',
                    'label_ar' => 'المستقطَع من التوزيع',
                    'base' => $amount,
                    'base_currency' => $currency,
                    'rate_percent' => $rate,
                    'amount' => $run->disclosure->text((string) $withheld),

                    // Which half of the figure somebody typed, and which came from a rule.
                    'base_is_an_assumption' => true,
                    'rate_is_from_an_approved_rule' => true,
                ];

                $legal[] = [
                    ...ScenarioRates::entry($reading, 'withholding_rate'),
                    ...($treaty['note'] === null ? [] : ['note' => $treaty['note'][0], 'note_ar' => $treaty['note'][1]]),
                    'undecided_beside_it' => array_map(ScenarioEntries::cite(...), $decision['undecided']),
                    'net_to_shareholder' => $run->disclosure->modelled(SimulatedBasis::estimated(
                        Money::of(BigDecimal::of($amount)->minus($withheld), $currency),
                        ['distribution' => $amount, 'withheld' => (string) $withheld],
                    )),
                ];
            }

            if ($treaty['unknown'] !== null) {
                $legal[] = ScenarioEntries::unknown($place, 'treaty', ...$treaty['unknown'], category: ScenarioEntries::TAX);
            }
        }

        return [
            'tax' => [
                'liability' => match (true) {
                    $liability === null => SimulatedBasis::noCoverage(
                        'No approved withholding rate was applied, so there is no figure. An unknown '
                            .'withholding is not a withholding of nought.',
                        'لم تُطبَّق نسبة استقطاع معتمدة، فلا رقم. والاستقطاع المجهول ليس استقطاعاً '
                            .'بصفر.',
                    ),
                    count($run->places()) > 1 => SimulatedBasis::unavailable(
                        Unavailable::NOTHING_TO_COMPARE,
                        'Each place withholds by its own rule. They are listed one by one and not added together.',
                        'كل مكان يستقطع بقاعدته. وهي مذكورة واحدةً واحدة ولا تُجمع.',
                    ),
                    default => $run->disclosure->modelled($liability),
                },
                'trace' => $trace,
            ],
            'legal_impact' => $legal,
            'risks' => $this->reserves($run, $amount, $currency),
            'reliefs' => $reliefs,
        ];
    }

    /**
     * Whether there are profits to pay out, which this platform cannot see and the author may state.
     *
     * @return list<array<string, mixed>>
     */
    private function reserves(ScenarioRun $run, string $amount, string $currency): array
    {
        $reserves = $run->definition->decimal('distributable_reserves');

        if ($reserves === null) {
            return [ScenarioPenalties::unpriced(
                ['en' => 'Distributable reserves are not tested', 'ar' => 'الاحتياطيات القابلة للتوزيع غير مختبَرة'],
                RiskVocabulary::MEDIUM,
                SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Whether the company may pay this out depends on its distributable reserves, which '
                        .'are not in its Odoo records. State them to have the distribution set against them.',
                    'جواز دفع الشركة هذا المبلغ يتوقّف على احتياطياتها القابلة للتوزيع، وهي ليست في '
                        .'سجلاتها في Odoo. اذكرها لتُقارَن بالتوزيع.',
                ),
            )];
        }

        $short = BigDecimal::of($amount)->minus($reserves);

        if (! $short->isPositive()) {
            return [];
        }

        $by = Money::of($short, $currency)->toResponseString().' '.$currency;

        return [ScenarioPenalties::unpriced(
            ['en' => 'The distribution is more than the reserves stated', 'ar' => 'التوزيع أكبر من الاحتياطيات المذكورة'],
            RiskVocabulary::HIGH,
            SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'It exceeds them by '.$by.'. What follows from that is company law, and an adviser '
                    .'should answer it before anything is paid.',
                'يتجاوزها بمقدار '.$by.'. وما يترتب على ذلك مسألة قانون شركات، ويُسأل عنها مستشار '
                    .'قبل دفع أي شيء.',
                ['exceeds_by' => (string) $short, 'currency' => $currency],
            ),
        )];
    }

    /**
     * @param  array{status: string, applying: list<RuleReading>, undecided: list<RuleReading>}  $decision
     * @return array<string, mixed>
     */
    private function undecided(int $place, array $decision): array
    {
        [$en, $ar] = match ($decision['status']) {
            RateDecision::SEVERAL_RATES_APPLY => [
                count($decision['applying']).' approved rules here state a withholding rate. Which '
                    .'applies depends on facts about the recipient that this scenario does not state, '
                    .'so none is applied.',
                'تنصّ '.count($decision['applying']).' قواعد معتمدة هنا على نسبة استقطاع. وأيُّها ينطبق '
                    .'يتوقّف على وقائع عن المستفيد لا يذكرها هذا السيناريو، فلا يُطبَّق أيٌّ منها.',
            ],
            ScenarioRates::NOBODY_WROTE_ONE => [
                'No approved rule here states a withholding rate. The withholding is unknown, which is '
                    .'not nought.',
                'لا توجد هنا قاعدة معتمدة تنصّ على نسبة استقطاع. والاستقطاع غير معروف، وهذا ليس صفراً.',
            ],
            default => ScenarioRates::whyNone($decision['status'], 'withholding', 'الاستقطاع'),
        };

        return [
            ...ScenarioEntries::unknown($place, 'withholding_rate', $en, $ar, ScenarioEntries::TAX),
            'rules_considered' => array_map(ScenarioEntries::cite(...), [...$decision['applying'], ...$decision['undecided']]),
        ];
    }

    /** What the payment and its recipient look like to a rule. */
    private function payment(ScenarioRun $run, string $amount, string $currency): Supposition
    {
        $definition = $run->definition;
        $share = $definition->decimal('recipient_share_percent');

        return new Supposition(named: array_filter([
            SuppositionName::DISTRIBUTION_AMOUNT => Supposition::money($amount, $currency),
            SuppositionName::RECIPIENT_COUNTRY => $definition->text('recipient_country'),
            SuppositionName::RECIPIENT_IS_A_BUSINESS => $definition->boolean('recipient_is_a_business'),
            SuppositionName::RECIPIENT_SHARE => $share === null ? null : ['value' => $share, 'unit' => 'percent'],
        ], static fn (mixed $value): bool => $value !== null));
    }
}
