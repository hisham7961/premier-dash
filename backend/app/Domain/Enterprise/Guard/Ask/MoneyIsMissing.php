<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Assurance\LeakTold;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\Money;
use App\Models\EnterpriseLeak;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * Money that should have come and did not, or that was given or taken beyond what was agreed, of one kind and one currency at
 * a time. It is looked for by night by the area that keeps it. Orders nobody paid are asked about by the guardian of commerce.
 */
final class MoneyIsMissing extends OverACompany
{
    protected const USUAL = ['least' => '1', 'at_most' => '5'];

    public function alsoNeeds(Insight $found): array
    {
        return LeakKinds::needsOf((string) $found->figures['kind']);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $its = DB::table('enterprise_leaks')->where('legal_entity_id', $company->id)->where('state', EnterpriseLeak::OPEN)->whereIn('kind', array_diff(EnterpriseLeak::KINDS, [EnterpriseLeak::ORDER_UNPAID]))
            ->orderByDesc('suspected')->orderBy('id')->get(['id', 'kind', 'currency', 'suspected', 'on_day'])->groupBy(static fn (object $one): string => $one->kind.':'.trim((string) $one->currency));
        $found = [];

        foreach ($its as $group => $ones) {
            [$kind, $currency] = explode(':', (string) $group);

            if ($ones->count() < (int) $this->at('least')) {
                continue;
            }

            $sum = $ones->reduce(static fn (Money $sum, object $one): Money => $sum->plus(Money::fromDatabase($one->suspected, $currency)), Money::zero($currency));
            $found[] = $this->found('missing', ['what' => LeakTold::kind($kind), 'amount' => self::amount($sum), 'n' => $ones->count(), 'day' => (string) $ones->min('on_day')], Insight::NOTABLE,
                ['kind' => $kind, 'amount' => self::amount($sum), 'cases' => $ones->count()], $ones->count(), ['/enterprise/treasury', ['view' => 'treasury.leaks']], 'missing:'.$group, Insight::DOWN,
                happened: $ones->map(static fn (object $one): array => ['id' => 'leak:'.$one->id, 'on' => (string) $one->on_day])->values()->all());
        }

        usort($found, static fn (Insight $a, Insight $b): int => $b->weight <=> $a->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }
}
