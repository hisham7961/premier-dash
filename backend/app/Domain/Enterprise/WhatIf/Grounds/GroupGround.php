<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\FiguresOfTheGround;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Kept;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use App\Domain\Intelligence\WhatIf\Models\FromAreas;
use App\Domain\Intelligence\WhatIf\Models\GroupChain;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\Outcome;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\WhatIfScenario;

/**
 * The chain of every company in view, from what was sold to the money that is left, and in place of its figures what kept
 * scenarios of single areas came to. An amount two of them speak of is taken once, and told.
 */
final readonly class GroupGround implements TellsAGround
{
    public function __construct(private TreasuryGround $treasury, private TellsTheOutlookOfBudgets $budgets) {}

    public function model(): string
    {
        return GroupChain::KEY;
    }

    public function permissions(): array
    {
        return [];
    }

    public function takesSeveral(): bool
    {
        return true;
    }

    public function tellsWhatCame(): bool
    {
        return false;
    }

    public function of(Asked $ask): GroundTold
    {
        [$areas, $days] = $this->areas($ask);
        $ask = $ask->over(DateRange::of($ask->days->end->subDays($days - 1)->toDateString(), $ask->days->endDate()));
        $figures = new FiguresOfTheGround($ask);
        $seesCash = $ask->has(...$this->treasury->permissions());
        $cash = $seesCash ? $this->treasury->parts($ask, $days) : [];
        $parts = [];

        foreach ($ask->named() as $id => $company) {
            $parts['c'.$id] = ['name' => $company->displayName(app()->getLocale()), 'values' => [...$this->sold($figures, $id), ...$this->money($ask, $company, $days, $cash['c'.$id]['values'] ?? null)]];
        }

        [$parts, $twice, $leftOut] = $this->withAreas($ask, $parts, $areas, $figures);

        return new GroundTold(['days' => Present::told((string) $days)], $parts, [Said::of('enterprise_whatif.ground.group', ['n' => $days]), ...($leftOut === 0 ? [] : [Said::of('enterprise_whatif.ground.areas_left_out', ['n' => $leftOut])])], twice: $twice);
    }

    /** @return array<string, Present> */
    private function sold(FiguresOfTheGround $all, int $company): array
    {
        $told = $all->totals(['ad_spend', 'marketing_efficiency', 'store_sales_net', 'store_order_count', 'store_article_sales_with_cost', 'store_article_cost', 'store_delivery_cost', 'store_marketplace_fees', 'store_payment_fees', 'store_article_back_rate', 'service_cost'], [], $all->ofCompany($company));
        $isAdvertised = $told['ad_spend']->money()?->isPositive() === true && $told['marketing_efficiency']->isAvailable();

        return [
            'spend' => $all->present($told['ad_spend'], Unit::MONEY, 'ad_spend'),
            // All that is sold stands over all that is spent, or beside it where nothing is: in either case it is counted once.
            ...($isAdvertised ? ['return' => $all->present($told['marketing_efficiency'], Unit::TIMES, 'marketing_efficiency')] : ['other_sales' => $all->present($told['store_sales_net'], Unit::MONEY, 'store_sales_net')]),
            'order_value' => $all->present(Pooled::ratio($told['store_sales_net'], $told['store_order_count']), Unit::MONEY, 'store_sales_net', 'store_order_count'),
            'goods' => $all->present(Pooled::ratio($told['store_article_cost'], $told['store_article_sales_with_cost'], 100), Unit::PERCENT, 'store_article_cost', 'store_article_sales_with_cost'),
            'delivery' => $all->present(Pooled::ratio($told['store_delivery_cost'], $told['store_order_count']), Unit::MONEY, 'store_delivery_cost', 'store_order_count'),
            'fees' => $all->present(Pooled::ratio(Pooled::sum([$told['store_marketplace_fees'], $told['store_payment_fees']]), $told['store_sales_net'], 100), Unit::PERCENT, 'store_marketplace_fees', 'store_payment_fees', 'store_sales_net'),
            'returns' => $all->present($told['store_article_back_rate'], Unit::PERCENT, 'store_article_back_rate'), 'service_costs' => $all->present($told['service_cost'], Unit::MONEY, 'service_cost'),
        ];
    }

    /**
     * @param  array<string, Present>|null  $cash
     * @return array<string, Present>
     */
    private function money(Asked $ask, LegalEntity $company, int $days, ?array $cash): array
    {
        $needs = $this->treasury->permissions();
        $today = BusinessTime::today();
        $planned = $this->budgets->plannedCosts($ask->reader, $company, DateRange::of($today->toDateString(), $today->addDays($days - 1)->toDateString()), $ask->currency);
        $recurring = $cash === null ? Present::withheld(...$needs) : ($cash['operations'] ?? null);

        if ($cash === null) {
            return ['opening' => Present::withheld(...$needs), 'restricted' => Present::withheld(...$needs), 'owed_to_us' => Present::withheld(...$needs), 'we_owe' => Present::withheld(...$needs), 'fixed' => $planned->isAvailable() ? Present::of($planned, Unit::MONEY) : $recurring];
        }

        $owed = array_reduce(['suppliers', 'debt_and_tax', 'other'], static fn (?string $sum, string $one): ?string => $sum === null || ! isset($cash[$one]) ? $sum : ($cash[$one]->value === null ? null : bcadd($sum, $cash[$one]->value, 6)), '0');

        return array_filter([
            'opening' => $cash['opening'], 'restricted' => $cash['restricted'] ?? null, 'owed_to_us' => $cash['receipts'] ?? null, 'we_owe' => Present::told($owed, null, null, ...$needs),
            // The outlook of the budgets where there is one, else what the books show to come again and again.
            'fixed' => $planned->isAvailable() ? Present::of($planned, Unit::MONEY) : $recurring,
        ]);
    }

    /**
     * The scenarios that were asked for and fit: of these companies, in this currency, over as many days as the first of
     * them, and resting on nothing this reader may not see.
     *
     * @return array{0: list<array{name: string, needs: list<string>, model: string, company: string, in: Supposed, out: Outcome}>, 1: int}
     */
    private function areas(Asked $ask): array
    {
        [$areas, $days] = [[], null];
        $kept = $ask->from === [] ? collect() : WhatIfScenario::query()->whereNotNull('model')->where('model', '<>', GroupChain::KEY)->whereIn('id', $ask->from)->get()->keyBy('id');

        foreach ($ask->from as $id) {
            $one = $kept->get($id);
            $lasts = $one === null ? null : (int) $one->starts_on->diffInDays($one->ends_on) + 1;

            if ($one === null || ! $one->isVisibleTo($ask->reader) || ! $ask->has(...$one->needs) || $one->currency !== $ask->currency || ($days !== null && $lasts !== $days) || (count($one->companies) > 1 && $one->model !== $this->treasury->model())) {
                continue;
            }

            $days = $lasts;
            [$in, $out] = Kept::middleOf($one);
            $areas[] = ['name' => $one->name, 'needs' => $one->needs, 'model' => $one->model, 'company' => 'c'.$one->companies[0], 'in' => $in, 'out' => $out];
        }

        return [$areas, min(366, max(1, $days ?? $ask->days->days()))];
    }

    /**
     * @param  array<string, array{name: string, values: array<string, Present>}>  $parts
     * @param  list<array{name: string, needs: list<string>, model: string, company: string, in: Supposed, out: Outcome}>  $areas
     * @return array{0: array<string, array{name: string, values: array<string, Present>}>, 1: list<array<string, mixed>>, 2: int}
     */
    private function withAreas(Asked $ask, array $parts, array $areas, FiguresOfTheGround $figures): array
    {
        $told = FromAreas::of($areas);

        foreach ($told['parts'] as $company => $levers) {
            if (! isset($parts[$company])) {
                continue;
            }

            $of = array_values(array_filter($areas, static fn (array $one): bool => $one['company'] === $company || isset($one['in']->parts[$company])));
            $needs = array_values(array_unique(array_merge(...array_column($of, 'needs'))));
            $said = static fn (string $key): array => ['en' => (string) __($key, ['names' => implode(', ', array_column($of, 'name'))], 'en'), 'ar' => (string) __($key, ['names' => implode(', ', array_column($of, 'name'))], 'ar')];

            foreach ($levers as $lever => $value) {
                $parts[$company]['values'][$lever] = Present::told($value, $said('enterprise_whatif.ground.of_areas'), null, ...$needs);
            }

            // What the facts say of sales and what an area says are two words for one thing: only the word of the area stays.
            if (isset($levers['other_sales']) && ! isset($levers['return'])) {
                $parts[$company]['values']['return'] = Present::told('0', $said('enterprise_whatif.ground.sales_of_areas'), null, ...$needs);
            } elseif (isset($levers['return']) && ! isset($levers['other_sales'])) {
                $parts[$company]['values']['other_sales'] = $this->soldWithout($figures, (int) substr($company, 1), array_find($of, static fn (array $one): bool => $one['model'] === MarketingBudget::KEY)['in'], $said('enterprise_whatif.ground.sales_without'), $needs);
            }
        }

        return [$parts, $told['twice'], count($ask->from) - count($areas) + count($told['left_out'])];
    }

    /**
     * What the shops sell without the advertising a scenario is of: all they sold less what the spend of today brings by it.
     *
     * @param  array{en: string, ar: string}  $why
     * @param  list<string>  $needs
     */
    private function soldWithout(FiguresOfTheGround $figures, int $company, Supposed $in, array $why, array $needs): Present
    {
        $now = static fn (array $values): array => array_map(static fn (array $one): array => Supposed::value($one['was'] ?? $one['value'], Supposed::READ), $values);
        $brings = (new MarketingBudget)->run(new Supposed($now($in->whole), array_map(static fn (array $part): array => ['name' => $part['name'], 'values' => $now($part['values'])], $in->parts)))->lines['sales'];
        $sold = $figures->totals(['store_sales_net'], [], $figures->ofCompany($company))['store_sales_net'];
        $without = Number::of($sold->decimal())->minus($brings)->atLeast(0);

        return Present::told($sold->isAvailable() && $without->isKnown() ? $without->told(2) : null, $why, null, ...[...$needs, ...FiguresOfTheGround::needsOf('store_sales_net')]);
    }
}
