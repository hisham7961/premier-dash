<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\Bound;
use App\Domain\Workforce\ActingFor;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * What stands on the work itself: the terms of the version of an employee, what the order may take, and the ceilings
 * of the installation. Each only narrows the others. The version in force today holds beside the one an order was
 * begun with, so an older version is no way past a limit that was set since.
 */
final readonly class WorkLimits
{
    /** @var list<string> */
    public const UNITS = ['tokens', 'calls', 'pages', 'seconds'];

    public function __construct(private InDollars $dollars, private OfficeDay $days) {}

    /** What one run may take, in dollars. Null in a field: nobody set a limit there. */
    public function ofARun(ActingFor $acting): Amounts
    {
        $said = [$this->ceilings(), $acting->order === null ? [] : $this->ofAnOrder($acting->office, $acting->order)];

        foreach ($acting->deployment === null ? [] : $this->versions($acting->deployment, $acting->order) as $version) {
            $terms = $version->terms;
            $said[] = [...self::units($terms['limits'] ?? []), 'usd' => $this->usd($acting->office, $terms['budget']['run'] ?? null, $terms['budget']['currency'] ?? null)];
        }

        $usd = self::least(array_column($said, 'usd'));

        return new Amounts($usd, $usd === null ? null : InDollars::CURRENCY, ...array_map(
            static fn (string $unit): ?int => ($all = array_filter(array_column($said, $unit), is_int(...))) === [] ? null : min($all),
            ['tokens' => 'tokens', 'pages' => 'pages', 'calls' => 'calls', 'seconds' => 'seconds'],
        ));
    }

    /**
     * What the ledger holds every call to besides the budgets: each order from this one upwards with everything under
     * it, and the day and the month of the employee.
     *
     * @param  list<int>  $chain
     * @return list<Bound>
     */
    public function bounds(WorkforceOffice $office, ?WorkforceDeployment $deployment, ?WorkforceOrder $order, array $chain): array
    {
        $bounds = [];

        foreach ($chain === [] ? [] : WorkforceOrder::query()->whateverTheOffice()->where('office_id', $office->id)->whereKey($chain)->orderBy('id')->get() as $above) {
            $most = $this->ofAnOrder($office, $above);

            if (array_filter([$most['usd'], $most['tokens'] ?? null, $most['calls'] ?? null], static fn (mixed $one): bool => $one !== null) !== []) {
                $bounds[] = new Bound(Bound::ORDER, (int) $above->id, $most['usd'], $most['tokens'] ?? null, $most['calls'] ?? null);
            }
        }

        foreach ($deployment === null ? [] : $this->versions($deployment, $order) as $version) {
            $now = $this->days->now($office);

            foreach (['day' => $now->startOfDay(), 'month' => $now->startOfMonth()] as $window => $since) {
                $usd = $this->usd($office, $version->terms['budget'][$window] ?? null, $version->terms['budget']['currency'] ?? null);

                if ($usd !== null) {
                    $bounds[] = new Bound(Bound::EMPLOYEE, (int) $deployment->id, $usd, since: $since);
                }
            }
        }

        return $bounds;
    }

    /** @return list<int> an order and every one above it, itself first */
    public static function chainOf(?WorkforceOrder $order): array
    {
        if ($order === null || $order->parent_id === null) {
            return $order === null ? [] : [(int) $order->id];
        }

        return array_map(static fn (object $row): int => (int) $row->id, DB::select(
            'with recursive above as (select id, parent_id, 0 as far from workforce_orders where id = ? and office_id = ?
                union all select one.id, one.parent_id, above.far + 1 from workforce_orders one join above on one.id = above.parent_id where one.office_id = ? and above.far < 50)
             select id from above order by far',
            [$order->id, $order->office_id, $order->office_id],
        ));
    }

    /** @return array<string, int|string|null> */
    private function ofAnOrder(WorkforceOffice $office, WorkforceOrder $order): array
    {
        $limits = $order->limits ?? [];

        return [...self::units($limits), 'usd' => $this->usd($office, $limits['money'] ?? null, $limits['currency'] ?? null)];
    }

    /** @return list<WorkforceDeploymentVersion> */
    private function versions(WorkforceDeployment $deployment, ?WorkforceOrder $order): array
    {
        $numbers = array_values(array_unique(array_filter([$deployment->version_id, $order?->deployment_id === $deployment->id ? $order?->version_id : null])));

        return $numbers === [] ? [] : WorkforceDeploymentVersion::query()->whateverTheOffice()->where('office_id', $deployment->office_id)->whereKey($numbers)->orderBy('id')->get()->all();
    }

    /** @return array<string, int> */
    private function ceilings(): array
    {
        return self::units([...(array) config('premier.workforce.ceilings'), 'calls' => (int) config('premier.workforce.calls_of_a_run')]);
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, int>
     */
    private static function units(array $said): array
    {
        return array_map(intval(...), array_filter(array_intersect_key($said, array_flip(self::UNITS)), static fn (mixed $one): bool => is_numeric($one) && $one >= 0));
    }

    /** A limit that cannot be told in dollars leaves nothing to spend: it was set, and it is not known how far it goes. */
    private function usd(WorkforceOffice $office, mixed $amount, mixed $currency): ?string
    {
        return ! is_numeric($amount) ? null : ($this->dollars->of($office, (string) $amount, is_string($currency) && $currency !== '' ? $currency : InDollars::CURRENCY) ?? '0');
    }

    /** @param  array<array-key, string|null>  $amounts */
    private static function least(array $amounts): ?string
    {
        $amounts = array_filter($amounts, is_string(...));

        return $amounts === [] ? null : BigDecimal::min(...array_values($amounts))->__toString();
    }
}
