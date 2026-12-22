<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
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
        return $this->ofRates($this->ratesProposed($change), $entity, $from, $to, $may, [
            'Nobody has recorded a new rate for this change.',
            'لم يسجّل أحد نسبة جديدة لهذا التغيير.',
        ]);
    }

    /**
     * What several rates would have come to, each beside the version of the rule it would replace.
     *
     * @param  list<array{0: LegalRuleVersion, 1: string, 2: array<string, mixed>}>  $rates  the version in force, the rate proposed, and what else its line should carry
     * @param  array{0: string, 1: string}  $none  what to say where there is no new rate, in English and in Arabic
     * @return array{period: array{from: string, to: string}, currency: ?string, total: Metric, rules: list<array<string, mixed>>}
     */
    public function ofRates(array $rates, LegalEntity $entity, string $from, string $to, TaxDisclosure $may, array $none): array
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

        if ($rates === []) {
            return $answer(Metric::unavailable(Unavailable::NOTHING_TO_COMPARE, $none[0], [], $none[1]));
        }

        // Asked before anything is added up: sales nobody may read, or nobody has imported, come to
        // no kinds of sale at all, and a sum over none of them would be nought.
        $companies = EntityBooks::verifiedCompanies($entity);
        $refused = EntityBooks::whyNothingCanBeAdded($companies, EntityBooks::currencyFor($entity, $companies), $from);

        if ($refused !== null) {
            return $answer($refused);
        }

        $position = $this->position->for($entity, $from, $to, new TaxDisclosure(true, true));
        $currency = (string) $position['currency'];
        $settled = $position['figures']['base_at_a_decided_rate'];

        if ($settled->reason === Unavailable::RATE_NOT_SETTLED) {
            // Too many kinds of sale to look at each, so which of them the old rate covers is not known.
            return $answer($settled, $currency);
        }

        $total = Money::zero($currency);
        $rules = [];

        foreach ($rates as [$version, $new, $also]) {
            $old = (string) $version->outcome['rate'];
            $base = Money::zero($currency);
            $missing = null;

            foreach ($position['classification']['shapes'] as $shape) {
                if ((int) ($shape['rule_version_id'] ?? 0) !== (int) $version->id) {
                    continue;
                }

                if (! $shape['base']->isAvailable()) {
                    // It already says what is missing, and for which days.
                    $missing ??= $shape['base'];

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
                ...$also,
                'rate_now' => $old,
                'rate_proposed' => $new,
                'base' => Metric::ok($base),
                'difference' => $missing ?? $this->estimate($difference),
                'whole' => $missing === null,
            ];
        }

        return $answer(
            collect($rules)->firstWhere('whole', false)['difference'] ?? $this->estimate($total),
            $currency,
            $rules,
        );
    }

    /**
     * Each rate the change proposes to replace, with the latest proposal that names a new one.
     *
     * @return list<array{0: LegalRuleVersion, 1: string, 2: array{recommendation_id: int}}>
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
                $found[(int) $version->id] = [$version, (string) $new, ['recommendation_id' => (int) $row->id]];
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
}
