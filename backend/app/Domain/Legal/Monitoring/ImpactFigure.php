<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Money\Money;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use Brick\Math\BigDecimal;

/**
 * What a changed rate would have come to, on this entity's own recorded sales.
 *
 * Only a rate somebody has written down as the proposed one can be priced, and only on sales an
 * approved rule already places under the old one. Anything else has no figure, and says which part is
 * missing: a change nobody has read has an unknown cost, not a cost of nothing.
 */
final readonly class ImpactFigure
{
    public function __construct(private TaxPosition $position) {}

    /** @return array{period: array{from: string, to: string}, currency: ?string, total: Metric, rules: list<array<string, mixed>>} */
    public function for(LegalSourceChange $change, LegalEntity $entity, string $from, string $to, TaxDisclosure $may): array
    {
        $answer = static fn (Metric $total, ?string $currency = null, array $rules = []): array => [
            'period' => ['from' => $from, 'to' => $to],
            'currency' => $currency,
            'total' => $total,
            'rules' => $rules,
        ];

        foreach (['finance.view_tax' => $may->recorded, 'legal.view_financial_exposure' => $may->modelled] as $permission => $held) {
            if (! $held) {
                return $answer(TaxDisclosure::withheld($permission));
            }
        }

        $rates = $this->ratesProposed($change);

        if ($rates === []) {
            return $answer(Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'Nobody has recorded a new rate for this change, so its cost cannot be worked out.',
                [],
                'لم يسجّل أحد نسبة جديدة لهذا التغيير، فلا يمكن حساب كلفته.',
            ));
        }

        $position = $this->position->for($entity, $from, $to, new TaxDisclosure(true, true));
        $currency = $position['currency'];

        if ($currency === null) {
            return $answer(Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'This entity\'s companies keep their books in different currencies and none was stated for the entity itself.',
                [],
                'تُمسك شركات هذا الكيان دفاترها بعملات مختلفة، ولم تُحدَّد عملة للكيان نفسه.',
            ));
        }

        $total = Money::zero($currency);
        $rules = [];

        foreach ($rates as [$version, $new, $recommendation]) {
            $old = (string) $version->outcome['rate'];
            $base = Money::zero($currency);
            $whole = true;

            foreach ($position['classification']['shapes'] as $shape) {
                if ((int) ($shape['rule_version_id'] ?? 0) !== (int) $version->id) {
                    continue;
                }

                if (! $shape['base']->isAvailable()) {
                    $whole = false;

                    continue;
                }

                $base = $base->plus(Money::of($shape['base']->decimal(), $currency));
            }

            // Multiplied by the difference first and divided once, so no rounding is carried.
            $difference = $base->multipliedBy(BigDecimal::of($new)->minus(BigDecimal::of($old)))->dividedBy(100);
            $total = $total->plus($difference);
            $rules[] = [
                'rule_key' => $version->rule?->key,
                'rule_version_id' => (int) $version->id,
                'recommendation_id' => (int) $recommendation->id,
                'rate_now' => $old,
                'rate_proposed' => $new,
                'base' => Metric::ok($base),
                'difference' => $whole ? $this->estimate($difference) : $this->partial(),
                'whole' => $whole,
            ];
        }

        return $answer(
            collect($rules)->every('whole', true) ? $this->estimate($total) : $this->partial(),
            $currency,
            $rules,
        );
    }

    /**
     * Each rate the change proposes to replace, with the latest proposal that names a new one.
     *
     * @return list<array{0: LegalRuleVersion, 1: string, 2: LegalChangeRecommendation}>
     */
    private function ratesProposed(LegalSourceChange $change): array
    {
        $found = [];

        $proposals = $change->recommendations()
            ->where('kind', LegalChangeRecommendation::AMEND_RULE)
            ->where('state', '!=', LegalChangeRecommendation::REJECTED)
            ->with(['ruleVersion.rule'])
            ->orderBy('id')
            ->get();

        foreach ($proposals as $row) {
            $version = $row->ruleVersion;
            $new = $row->proposed['outcome']['rate'] ?? null;

            if ($version?->rule?->kind === RuleOutcome::RATE && is_numeric($new)
                && ($version->outcome['unit'] ?? null) === 'percent' && isset($version->outcome['rate'])) {
                $found[(int) $version->id] = [$version, (string) $new, $row];
            }
        }

        return array_values($found);
    }

    private function estimate(Money $money): Metric
    {
        return Metric::estimated(
            $money,
            'The sales an approved rule places under the old rate, at the difference between the two rates. Nothing here is posted or owed.',
            [],
            'المبيعات التي تضعها قاعدة معتمدة تحت النسبة القديمة، بفرق النسبتين. لا شيء هنا مُرحَّل أو مستحق.',
        );
    }

    private function partial(): Metric
    {
        return Metric::unavailable(
            Unavailable::MISSING_EXCHANGE_RATE,
            'Part of the sales under the old rate could not be stated in one currency.',
            [],
            'تعذّر بيان جزء من المبيعات الخاضعة للنسبة القديمة بعملة واحدة.',
        );
    }
}
