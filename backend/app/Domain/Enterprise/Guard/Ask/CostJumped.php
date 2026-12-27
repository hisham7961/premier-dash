<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Guard\HowItIsRead;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;
use Brick\Math\RoundingMode;

/** A service costs much more than in as many days before, and it is a part of the bill that is worth a look. */
final class CostJumped extends OverACompany
{
    protected const USUAL = ['percent' => '40', 'urgent' => '100', 'share' => '5', 'at_most' => '5'];

    protected const SCALES = ['percent'];

    public function __construct(string $key, string $right, private readonly Costs $costs, private readonly HowItIsRead $read)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $currency = FigureNow::currencyOf($company);
        [$now, $was] = [$this->costs->of($company, $days, $currency), $this->costs->of($company, $days->previous(), $currency)];

        if ($now === null) {
            return self::cannot('no_costs');
        }

        if ($was === null || $was === []) {
            return self::cannot('no_days_before');
        }

        $all = self::number(CostFigures::sum($now, $currency));
        $by = static fn (CostPart $one): string => $one->source.'|'.$one->service;
        [$its, $before] = [CostFigures::by($now, $by), CostFigures::by($was, $by)];
        $found = [];
        $began = $this->read->thatBeganSince($company, 'cost_lines', $days);
        $compared = 0;

        if ($all === null) {
            return self::cannot('no_rate');
        }

        foreach ($its as $service => $parts) {
            // Its provider knows nothing of the days before, so nobody can say that it is new or cost less.
            if (in_array($parts[0]->source, $began, true)) {
                $this->leftUnknown('service:'.mb_substr((string) $service, 0, 160));

                continue;
            }

            $compared++;
            [$is, $then] = [CostFigures::sum($parts, $currency), CostFigures::sum($before[$service] ?? [], $currency)];
            [$one, $other] = [self::number($is), self::number($then)];

            if ($one === null || $other === null || $all->isZero() || $one->minus($other)->multipliedBy(100)->isLessThan($all->multipliedBy($this->at('share')))) {
                continue;
            }

            // What was not there before did not jump. It is new, and somebody should know it as that.
            $more = self::percent($other, $one);

            if ($more !== null && $more->isLessThan($this->at('percent'))) {
                continue;
            }

            $found[] = $this->found($more === null ? 'cost_new' : 'cost', ['name' => $parts[0]->service, 'is' => self::words($is), 'was' => self::words($then), 'percent' => $more === null ? '' : self::short($more)], $more === null ? Insight::NOTABLE : $this->isGrave($more),
                ['change_percent' => $more === null ? null : (string) $more, 'now' => self::words($is), 'before' => self::words($then), 'share_percent' => (string) $one->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp)], $one->minus($other), ['/enterprise/technology', ['view' => 'technology.clouds']],
                'service:'.mb_substr((string) $service, 0, 160), Insight::UP, array_any($parts, static fn (CostPart $its): bool => $its->isEstimate) ? [self::say('else.an_estimate')] : []);
        }

        if ($compared === 0 && $its !== []) {
            return self::cannot('no_days_before');
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }
}
