<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\Bound;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Staff\Terms;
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
     * @param  list<WorkforceOrder>  $above  as {@see upwardsFrom()} gives it
     * @return list<Bound>
     */
    public function bounds(WorkforceOffice $office, ?WorkforceDeployment $deployment, ?WorkforceOrder $order, array $above): array
    {
        $bounds = [];

        foreach ($above as $one) {
            $most = $this->ofAnOrder($office, $one);

            if (array_filter([$most['usd'], $most['tokens'] ?? null, $most['calls'] ?? null], static fn (mixed $one): bool => $one !== null) !== []) {
                $bounds[] = new Bound(Bound::ORDER, (int) $one->id, $most['usd'], $most['tokens'] ?? null, $most['calls'] ?? null);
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

    /**
     * An order and every one above it, itself first. A limit holds whoever does the work: what the whole needs to be
     * read is asked where it is shown, and never here.
     *
     * @return list<WorkforceOrder>
     */
    public function upwardsFrom(?WorkforceOrder $order): array
    {
        if ($order === null) {
            return [];
        }

        $chain = self::chainOf($order);

        // Read anew, so that a limit that was lowered since holds.
        return WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $order->office_id)->whereKey($chain)->get()
            ->sortBy(static fn (WorkforceOrder $one): int|false => array_search((int) $one->id, $chain, true))->values()->all();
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

    /**
     * How many pages each of these orders may take with everything under it. The time an order names is that of each
     * run, because several may work at the same moment.
     *
     * @param  list<int>  $orders
     * @return array<int, int>
     */
    public function pagesOf(WorkforceOffice $office, array $orders): array
    {
        $limits = $orders === [] ? [] : WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $office->id)->whereKey($orders)->orderBy('id')->pluck('limits', 'id')->all();

        return array_filter(array_map(static fn (?array $one): ?int => self::units($one ?? [])['pages'] ?? null, $limits), is_int(...));
    }

    /**
     * What the version in force lets an employee have here, in dollars, null where nothing is said.
     *
     * @return array{day: string|null, month: string|null, run: array<string, int|string|null>}
     */
    public function ofAnEmployee(WorkforceOffice $office, WorkforceDeployment $deployment): array
    {
        $terms = $this->versions($deployment, null)[0]->terms ?? [];
        $usd = fn (string $window): ?string => $this->usd($office, $terms['budget'][$window] ?? null, $terms['budget']['currency'] ?? null);

        return ['day' => $usd('day'), 'month' => $usd('month'), 'run' => ['usd' => $usd('run'), ...self::units($terms['limits'] ?? [])]];
    }

    /**
     * Which models an employee may be answered by. The version in force and the one its work was begun with each only
     * narrow. A version that names a policy and no model leaves it to that policy.
     *
     * @return list<string>|null null where nobody narrowed it, and an empty list where its terms name no model at all
     */
    public function modelsOf(?WorkforceDeployment $deployment, ?WorkforceOrder $order): ?array
    {
        $may = null;

        foreach ($deployment === null ? [] : $this->versions($deployment, $order) as $version) {
            $says = Terms::read($version->terms);
            $names = $says->modelPolicy === 'none' ? [] : ($says->models ?: null);
            $may = $names === null || $may === null ? $names ?? $may : array_values(array_intersect($may, $names));
        }

        return $may;
    }

    /** @return array<string, int|string|null> what stands on one order, `usd` and {@see UNITS} */
    public function ofAnOrder(WorkforceOffice $office, WorkforceOrder $order): array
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
