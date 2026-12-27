<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Commerce\SellingAudit;
use App\Domain\Intelligence\Commerce\Audit\Finding;
use App\Domain\Intelligence\Commerce\CommercialAudit as Audit;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/**
 * What the audit of selling left open of one kind. The audit judges and knows what the company said is meant; only
 * what nobody explained comes from here to a guardian, and its page has every row.
 */
final class SellingIsOdd extends OverACompany
{
    protected const USUAL = ['at_most' => '3'];

    /** Kinds whose sides are out of a hundred. */
    private const SHARES = [Audit::FEE_ROSE, Audit::RETURNS, Audit::LITTLE_LEFT];

    /** @param  Audit::*  $kind */
    public function __construct(string $key, string $right, private readonly string $kind, private readonly SellingAudit $audit)
    {
        parent::__construct($key, $right, array_values(array_diff(SellingAudit::NEEDS[$kind], [$right])));
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $told = $this->audit->over($context, null, [$this->kind])[$this->kind] ?? null;

        if ($told === null || ! $told->couldLook()) {
            return $told?->why === null ? self::cannot('too_few', ['n' => Audit::LEAST[$this->kind]]) : new Unavailable(Unavailable::METRIC_UNAVAILABLE, self::both(Said::of('enterprise_commerce.audit.could_not.'.$told->why)));
        }

        $open = array_values(array_filter($told->findings, static fn (Finding $one): bool => $one->company === (int) $company->id && in_array($one->verdict, [Finding::WRONG, Finding::ASKED], true)));

        return array_map(function (Finding $one) use ($open): Insight {
            $unit = in_array($this->kind, self::SHARES, true) ? '%' : '';
            $with = [
                'name' => $one->about['name'] ?? $one->about['key'] ?? Said::of('enterprise_commerce.audit.unnamed'), 'what' => Said::of('enterprise_commerce.audit.kinds.'.$this->kind), 'why' => Said::of('enterprise_commerce.audit.why.'.$one->why),
                'is' => self::words($one->is, $unit), 'against' => self::words($one->against, $unit), 'rests' => Said::of('enterprise_commerce.audit.rests_on.'.$this->kind, ['n' => $one->sample]), 'n' => count($open),
            ];

            return $this->found('selling', $with, $one->verdict === Finding::WRONG ? Insight::URGENT : Insight::NOTABLE, ['is' => $with['is'], 'against' => $with['against'], 'worth' => $one->worth === null ? null : self::words($one->worth), 'sample' => $one->sample],
                self::number($one->worth) ?? $one->sample, ['/enterprise/commerce', ['view' => 'commerce.audit', 'state' => $this->kind]], $this->subjectOf($one));
        }, array_slice($open, 0, (int) $this->at('at_most')));
    }

    /** A fee of a store is asked about from two sides and is one matter. */
    private function subjectOf(Finding $one): string
    {
        return $this->kind === Audit::FEE_ROSE ? 'source:'.$one->about['key'] : mb_substr($one->key(), 0, 180);
    }
}
