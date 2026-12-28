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
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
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
        $parts = $books = [];

        foreach ($ask->named() as $id => $company) {
            $parts['c'.$id] = ['name' => $company->displayName(app()->getLocale()), 'values' => [...$this->sold($figures, $id), ...$this->money($ask, $company, $days, $cash['c'.$id]['values'] ?? null)]];
            $its = $parts['c'.$id]['values'];
            // Where the outlook of the budgets speaks, it speaks of what comes beside bills and advertising.
            $books['c'.$id] = ['service_costs' => $its['service_costs']->value, 'fixed' => ($its['fixed'] ?? null) === ($cash['c'.$id]['values']['operations'] ?? null) ? ($its['fixed'] ?? null)?->value : null];
        }

        [$parts, $twice, $leftOut] = $this->withAreas($ask, $parts, $areas, $figures, $books);
        // Which of the bills that come again and again are of a platform, the books do not say.
        $isAbove = static fn (array $values, string $lever): bool => Number::of(($values[$lever] ?? null)?->value)->isAbove(0);
        $isAdvertised = array_any($parts, static fn (array $one, string $key): bool => $isAbove($one['values'], 'spend') && $isAbove($one['values'], 'fixed') && ($books[$key]['fixed'] !== null || array_any($areas, static fn (array $of): bool => isset($of['in']->parts[$key]))));

        return new GroundTold(['days' => Present::told((string) $days)], $parts, [Said::of('enterprise_whatif.ground.group', ['n' => $days]), ...($isAdvertised ? [Said::of('enterprise_whatif.ground.advertising_in_the_books')] : []), ...($leftOut === 0 ? [] : [Said::of('enterprise_whatif.ground.areas_left_out', ['n' => $leftOut])])], twice: $twice);
    }

    /** @return array<string, Present> */
    private function sold(FiguresOfTheGround $all, int $company): array
    {
        $told = $all->totals(['ad_spend', 'store_sales_net', 'store_order_count', 'store_article_sales_with_cost', 'store_article_cost', 'store_delivery_cost', 'store_marketplace_fees', 'store_payment_fees', 'store_article_pieces', 'store_article_pieces_given_back', 'service_cost'], [], $all->ofCompany($company));
        $isAdvertised = ($return = Pooled::ratio($told['store_sales_net'], $told['ad_spend']))->isAvailable();

        return [
            'spend' => $all->present($told['ad_spend'], Unit::MONEY, 'ad_spend'),
            // All that is sold stands over all that is spent, or beside it where nothing is: in either case it is counted once.
            ...($isAdvertised ? ['return' => $all->present($return, Unit::TIMES, 'store_sales_net', 'ad_spend')] : ['other_sales' => $all->present($told['store_sales_net'], Unit::MONEY, 'store_sales_net')]),
            'order_value' => $all->present(Pooled::ratio($told['store_sales_net'], $told['store_order_count']), Unit::MONEY, 'store_sales_net', 'store_order_count'),
            'goods' => $all->present(Pooled::ratio($told['store_article_cost'], $told['store_article_sales_with_cost'], 100), Unit::PERCENT, 'store_article_cost', 'store_article_sales_with_cost'),
            'delivery' => $all->present(Pooled::ratio($told['store_delivery_cost'], $told['store_order_count']), Unit::MONEY, 'store_delivery_cost', 'store_order_count'),
            'fees' => $all->present(Pooled::ratio(Pooled::sum([$told['store_marketplace_fees'], $told['store_payment_fees']]), $told['store_sales_net'], 100), Unit::PERCENT, 'store_marketplace_fees', 'store_payment_fees', 'store_sales_net'),
            'returns' => $all->present(Pooled::ratio($told['store_article_pieces_given_back'], $told['store_article_pieces'], 100), Unit::PERCENT, 'store_article_pieces_given_back', 'store_article_pieces'), 'service_costs' => $all->present($told['service_cost'], Unit::MONEY, 'service_cost'),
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
            return ['opening' => Present::withheld(...$needs), 'restricted' => Present::withheld(...$needs), 'owed_to_us' => Present::withheld(...$needs), 'we_owe' => Present::withheld(...$needs), 'fixed' => $planned->isAvailable() ? Present::of($planned, Unit::MONEY, null, ...$this->budgets->needs()) : $recurring];
        }

        $owed = array_reduce(['suppliers', 'debt_and_tax', 'other'], static fn (?string $sum, string $one): ?string => $sum === null || ! isset($cash[$one]) ? $sum : ($cash[$one]->value === null ? null : bcadd($sum, $cash[$one]->value, 6)), '0');

        return array_filter([
            'opening' => $cash['opening'], 'restricted' => $cash['restricted'] ?? null, 'owed_to_us' => $cash['receipts'] ?? null, 'we_owe' => Present::told($owed, null, null, ...$needs),
            // The outlook of the budgets where there is one, else what the books show to come again and again.
            'fixed' => $planned->isAvailable() ? Present::of($planned, Unit::MONEY, null, ...$this->budgets->needs()) : $recurring,
        ]);
    }

    /**
     * The scenarios that were asked for and fit: of these companies, in this currency, over as many days as the first of
     * them, by the model as it stands, and resting on nothing this reader may not see.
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

            if ($one === null || ! $one->isVisibleTo($ask->reader) || ! $ask->has(...$one->needs) || $one->currency !== $ask->currency || $one->model_version !== ScenarioModels::find($one->model)?->version() || ($days !== null && $lasts !== $days) || (count($one->companies) > 1 && $one->model !== $this->treasury->model())) {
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
     * @param  array<string, array{service_costs: ?string, fixed: ?string}>  $books  what the figures say of the services, and the books of what comes again and again
     * @return array{0: array<string, array{name: string, values: array<string, Present>}>, 1: list<array<string, mixed>>, 2: int}
     */
    private function withAreas(Asked $ask, array $parts, array $areas, FiguresOfTheGround $figures, array $books): array
    {
        $told = FromAreas::of($areas, $books);
        $lessServices = array_column(array_filter($told['twice'], static fn (array $one): bool => ($one['says'] ?? null) === 'services'), 'company', 'company');

        foreach ($told['parts'] as $company => $levers) {
            if (! isset($parts[$company])) {
                continue;
            }

            $of = array_values(array_filter($areas, static fn (array $one): bool => $one['company'] === $company || isset($one['in']->parts[$company])));
            $needs = array_values(array_unique(array_merge(...array_column($of, 'needs'))));
            $said = static fn (string $key): array => ['en' => (string) __($key, ['names' => implode(', ', array_column($of, 'name'))], 'en'), 'ar' => (string) __($key, ['names' => implode(', ', array_column($of, 'name'))], 'ar')];

            foreach ($levers as $lever => $value) {
                $isLess = $lever === 'fixed' && isset($lessServices[$company]);
                $rests = $isLess ? array_values(array_unique([...$needs, ...($parts[$company]['values']['fixed']->needs ?? []), ...$parts[$company]['values']['service_costs']->needs])) : $needs;
                $parts[$company]['values'][$lever] = Present::told($value, $said('enterprise_whatif.ground.'.($isLess ? 'without_the_services' : 'of_areas')), null, ...$rests);
            }

            // What the facts say of sales and what an area says are two words for one thing: only the word of the area stays.
            if (isset($levers['other_sales']) && ! isset($levers['return'])) {
                $parts[$company]['values']['return'] = Present::told('0', $said('enterprise_whatif.ground.sales_of_areas'), null, ...$needs);
            } elseif (isset($levers['return']) && ! isset($levers['other_sales'])) {
                $parts[$company]['values']['other_sales'] = $this->soldBeside($figures, (int) substr($company, 1), array_find($of, static fn (array $one): bool => $one['model'] === MarketingBudget::KEY)['in'], $ask->days->days(), $said('enterprise_whatif.ground.sales_without'), $needs);
            }
        }

        return [$parts, $told['twice'], count($ask->from) - count($areas) + count($told['left_out'])];
    }

    /**
     * What the shops sell beside what the advertising of a scenario brings: as much in a week as the scenario itself says,
     * over the days of the group. Where all that is sold stands in its return, there is nothing beside it.
     *
     * @param  array{en: string, ar: string}  $why
     * @param  list<string>  $needs
     */
    private function soldBeside(FiguresOfTheGround $figures, int $company, Supposed $in, int $days, array $why, array $needs): Present
    {
        $sold = $figures->totals(['store_sales_net'], [], $figures->ofCompany($company))['store_sales_net'];
        $beside = $in->number('anyway')->isKnown() ? $in->number('anyway')->times($days)->over(7)->told(2) : '0';

        return Present::told($sold->isAvailable() ? $beside : null, $why, null, ...[...$needs, ...FiguresOfTheGround::needsOf('store_sales_net')]);
    }
}
