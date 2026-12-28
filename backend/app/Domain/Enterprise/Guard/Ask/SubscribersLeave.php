<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;

/** More subscribers left than in as many days before. */
final class SubscribersLeave extends OverACompany
{
    protected const USUAL = ['points' => '2', 'urgent' => '8', 'customers' => '30'];

    protected const SCALES = ['points'];

    public function __construct(string $key, string $right, private readonly SubscribedFigures $figures)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $currency = $this->figures->currency($company, null);
        [$now, $was] = [$this->figures->figures($company, $days, $currency), $this->figures->figures($company, $days->previous(), $currency)];
        [$is, $before, $many] = [self::number($now['churn']), self::number($was['churn']), self::number($now['subscribers'])];

        if ($is === null || $before === null) {
            return self::cannot('no_subscribers');
        }

        if ($many === null || $many->isLessThan($this->at('customers'))) {
            return self::cannot('few_subscribers', ['n' => $this->at('customers')]);
        }

        $by = $is->minus($before);

        return $by->isLessThan($this->at('points')) ? [] : [$this->found('subscribers', ['is' => self::short($is), 'was' => self::short($before), 'n' => (string) $many], $this->isGrave($by), ['points' => self::short($by), 'now' => self::short($is), 'before' => self::short($before), 'subscribers' => (string) $many], $by,
            ['/enterprise/technology', ['view' => 'technology.staying']], null, Insight::UP)];
    }
}
