<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Supply\Articles;
use App\Domain\Enterprise\Supply\Consignment;
use App\Domain\Enterprise\Supply\Consignments;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What a piece came to once it was here, against the consignment before it, in the same currency. */
final class GoodsCostMoreHere extends OverSupply
{
    protected const USUAL = ['percent' => '10', 'urgent' => '30', 'days' => '60'];

    protected const SCALES = ['percent', 'urgent'];

    protected const RESTS_ON = 'freights';

    protected const BOOKS = '';

    public function __construct(private readonly Consignments $consignments) {}

    public function key(): string
    {
        return 'supply_goods_cost_more_here';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        $by = [];

        foreach ($this->consignments->once($this->consignments->of($companies)) as $one) {
            foreach ($one->lines as $key => $line) {
                $its = Articles::bySku([$one->company], $one->source, $line['sku']);
                $each = $one->cost->lines[$key]['each']->money();
                // A cost of which a bill is missing is no cost to lay beside another.
                $by[$one->company.'|'.$its['at'].'|'.$one->currency][] = ['name' => $its['name'], 'each' => $each !== null && $one->cost->open === [] ? $each : null, 'one' => $one];
            }
        }

        $since = BusinessTime::today()->subDays((int) $this->at('days'))->toDateString();
        $found = [];

        foreach ($by as $key => $these) {
            usort($these, static fn (array $one, array $other): int => (string) $other['one']->told['booked_on'] <=> (string) $one['one']->told['booked_on']);
            [$now, $was] = [$these[0], $these[1] ?? null];

            if ($was === null || $now['each'] === null || $was['each'] === null || (string) $now['one']->told['booked_on'] < $since || $was['each']->isZero()) {
                continue;
            }

            [$is, $before] = [BigDecimal::of($now['each']->toDecimalString()), BigDecimal::of($was['each']->toDecimalString())];
            $more = $is->minus($before)->multipliedBy(100)->dividedBy($before, 1, RoundingMode::HalfUp);

            if ($more->isLessThan($this->at('percent'))) {
                continue;
            }

            /** @var Consignment $last */
            $last = $now['one'];
            $said = static fn (object $money): string => $money->rounded()->toDecimalString().' '.$money->currency;
            $found[] = $this->found('dearer', ['name' => $now['name'], 'was' => $said($was['each']), 'is' => $said($now['each']), 'percent' => self::short($more), 'one' => $last->key, 'other' => $was['one']->key], $more->isGreaterThanOrEqualTo($this->at('urgent')) ? Insight::URGENT : Insight::NOTABLE,
                'landed', ['was' => (string) $before, 'is' => (string) $is, 'percent' => self::short($more)], $more, (string) $key, 'landed', ['search' => $last->key], Insight::UP);
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, self::MOST);
    }
}
