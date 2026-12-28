<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Detectors\CashShortage;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;

/** The outlook of the money as the one forecast reckons it, with what payers, disputes and advertising add. It is asked here too, so that whoever watches the treasury sees it beside a payout that did not come. */
final class CashAhead extends OverACompany
{
    protected const USUAL = ['days' => '90'];

    public function __construct(string $key, string $right, private readonly CashShortage $outlook)
    {
        parent::__construct($key, $right);
    }

    public function alsoNeeds(Insight $found): array
    {
        return [$this->outlook->permission(), ...$this->outlook->alsoNeeds($found)];
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        return $context->hasCompanies() ? $this->outlook->tuned(['days' => $this->at('days')])->detect($context, null) : self::cannot('no_books');
    }
}
