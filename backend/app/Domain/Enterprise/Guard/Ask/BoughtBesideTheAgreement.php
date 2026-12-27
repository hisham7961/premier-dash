<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Terms\Aside;
use App\Domain\Enterprise\Terms\WhatStandsOut;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;

/**
 * What was bought beside the verified terms: above the agreed price, less than the agreed least, or with a bill that is due
 * before the agreed day. It says how often and of which kind, and names neither the contract nor an amount: who may open the
 * contract is asked on its page. Goods that came late and credits that did not come are asked elsewhere.
 */
final class BoughtBesideTheAgreement extends OverACompany
{
    protected const USUAL = ['least' => '1'];

    private const array KINDS = [Aside::PAID_ABOVE, Aside::BELOW_LEAST, Aside::DUE_EARLIER];

    public function __construct(string $key, string $right, private readonly WhatStandsOut $beside)
    {
        parent::__construct($key, $right);
    }

    public function alsoNeeds(Insight $found): array
    {
        return [P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::FINANCE_VIEW_PAYABLES];
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $its = $this->beside->in($company, $context->withRange($days), null, self::KINDS);
        $open = array_filter($its->found, static fn (Aside $one): bool => $one->term->paper !== null && $one->term->paper->privileged_at === null && $one->isSure());
        $found = [];

        foreach (self::KINDS as $kind) {
            $ones = array_values(array_filter($open, static fn (Aside $one): bool => $one->kind === $kind));

            if ($ones !== [] && count($ones) >= (int) $this->at('least')) {
                $found[] = $this->found('beside_'.$kind, ['n' => count($ones)], Insight::NOTABLE, ['cases' => count($ones)], count($ones), ['/enterprise/supply', ['view' => 'supply.agreements']], 'beside:'.$kind,
                    happened: array_map(static fn (Aside $one): array => ['id' => mb_substr($one->key, 0, 150), 'on' => $one->on], $ones));
            }
        }

        return $found;
    }
}
