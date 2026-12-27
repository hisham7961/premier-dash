<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\RunningOut;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;

/** Articles that are gone before the next ones come, or of which none are on their way. How many to order is said by the reorder page. */
final class RunsOutFirst extends OverSupply
{
    protected const USUAL = ['days' => '14', 'urgent' => '5'];

    protected const SCALES = ['days'];

    protected const RESTS_ON = 'stock';

    protected const BOOKS = Permissions::INVENTORY_VIEW;

    public function __construct(private readonly RunningOut $out) {}

    public function key(): string
    {
        return 'supply_runs_out_first';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        $open = array_values(array_filter(Purchases::of($companies, ...[...Suppliers::year(), $context->can(Permissions::PURCHASES_VIEW)]), static fn (object $one): bool => $one->isOpen()));
        $found = [];

        foreach ($this->out->of($companies, $withBooks, $open) as $one) {
            // Where something is on its way and nobody said for when, it is not known whether it comes too late.
            if ($one['is_too_late'] !== true || $one['days'] > (int) $this->at('days')) {
                continue;
            }

            $found[] = $this->found($one['next_on'] === null ? 'out' : 'out_before', ['name' => $one['name'], 'free' => self::short($one['free']), 'day' => $one['gone_on'], 'days' => (string) $one['days'], 'next' => (string) $one['next_on']],
                $one['days'] <= (int) $this->at('urgent') ? Insight::URGENT : Insight::NOTABLE, 'overview', ['days' => $one['days'], 'free' => self::short($one['free'])], 1_000 - $one['days'], $one['company'].'|'.$one['article'], 'pace');
        }

        return array_slice($found, 0, self::MOST);
    }
}
