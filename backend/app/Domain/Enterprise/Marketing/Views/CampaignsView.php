<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\ChangedBudgets;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Marketing\PaidElsewhere;
use App\Domain\Enterprise\Marketing\WhatElse;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Every campaign down to its advertisements, with what the platform itself calls its state and what was changed at it. */
final readonly class CampaignsView implements OffersItsOwn, View
{
    use OfMarketing;
    use TellsOfChanges;

    public const KEY = 'marketing.campaigns';

    private const STATES = ['on', 'paused', 'ended', 'draft', 'refused', 'unknown'];

    private const FIGURES = ['ad_spend', 'ad_click_rate', 'ad_cost_per_click', 'attributed_orders', 'ad_cost_per_claimed_order', 'platform_roas'];

    private const OF_ONE = ['ad_spend', 'ad_impressions', 'ad_frequency', 'ad_click_rate', 'ad_cost_per_click', 'attributed_orders', 'ad_cost_per_claimed_order', 'platform_roas'];

    public function __construct(private AdAccounts $accounts, private ChangedBudgets $budgets) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('campaigns.title'), self::say('campaigns.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.01', 'D03.04', 'X6.3'], ['ad_days', 'campaigns'],
            [Filter::SOURCE, Filter::CAMPAIGN, Filter::STATE, Filter::SEARCH], sorts: array_map(static fn (string $one): array => ['key' => $one, 'title' => self::nameOf($one)], ['ad_spend', 'attributed_orders', 'ad_cost_per_claimed_order']));
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('states.'.$one)], self::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        if ($this->accounts->of($ask->companies) === []) {
            return Overview::nothingYet($ask, $this->accounts);
        }

        $figures = AdFigures::for($ask);
        $chosen = self::chosen($ask);

        return $chosen === null ? $this->all($ask, $figures) : $this->one($ask, $figures, $chosen);
    }

    private function all(Ask $ask, AdFigures $figures): Answer
    {
        $changed = $this->budgets->in($figures, within: self::filters($ask)['source'] ?? null);

        return Building::for($ask)
            ->block('campaigns', self::say('campaigns.table'), function () use ($ask, $figures): Table {
                $its = $this->campaigns($ask->companies);
                $things = self::thingsOf($ask->companies);
                $accounts = $this->accounts->of($ask->companies);
                [$state, $search] = [$ask->only(Filter::STATE), $ask->only(Filter::SEARCH)];
                $rows = array_filter($figures->rows(self::FIGURES, ['campaign'], self::filters($ask)), static fn (ResultRow $one): bool => ($state === null || ($its[$one->keys['campaign'] ?? '']->state ?? 'unknown') === $state)
                    && ($search === null || mb_stripos((string) $one->labels['campaign'], (string) $search) !== false));
                self::inOrder($ask, $rows);

                return self::paged($ask, 'campaigns', self::say('campaigns.table'), [
                    new Column('name', self::say('columns.campaign'), Column::WORDS, true), new Column('account', self::say('columns.account')), new Column('state', self::say('columns.state'), Column::STATE), new Column('said', self::say('columns.said')),
                    ...self::sorted(self::FIGURES), new Column('budget', self::say('columns.budget'), Column::FIGURE),
                ], array_map(static function (ResultRow $one) use ($its, $things, $accounts): array {
                    $key = (string) ($one->keys['campaign'] ?? '');
                    $campaign = $its[$key] ?? null;

                    return self::row('campaign-'.$key, [
                        'name' => $key === '' ? self::say('campaigns.unnamed') : (string) $one->labels['campaign'], 'account' => $accounts[AdAccounts::apart($key)[0]]->name ?? null, 'state' => self::stateOf($campaign), 'said' => $campaign?->said_state,
                        ...self::cells($one->metrics, self::FIGURES), 'budget' => self::budgetOf($campaign),
                    ], isset($things[$key]) ? self::way('campaigns', ['campaign' => $things[$key]]) : null);
                }, array_values($rows)), self::inOneCurrency($figures));
            })
            ->block('changed', self::say('changes.title'), fn (): ?Table => $this->changed($ask, $changed))
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', 'campaigns'), $changed['left'] === 0 ? [] : [Attention::notLookedAt($changed['left'])], self::say('campaigns.method'));
    }

    /** @param  list<string>  $chosen */
    private function one(Ask $ask, AdFigures $figures, array $chosen): Answer
    {
        // An account's own amounts are told in its own currency where nobody asked for another.
        $currencies = array_unique(array_filter(array_map(fn (string $one): ?string => $this->accounts->of($ask->companies)[AdAccounts::apart($one)[0]]->currency ?? null, $chosen)));
        $figures = $ask->currency === null && count($currencies) === 1 ? AdFigures::for($ask, reset($currencies)) : $figures;
        $filters = ['campaign' => $chosen === [] ? ['0:'] : $chosen];
        $changed = $this->budgets->in($figures, $chosen);

        return Building::for($ask)
            ->block('figures', self::say('campaigns.one'), static function () use ($ask, $figures, $filters): Figures {
                $before = $ask->against === null ? null : $figures->during($ask->against)->totals(self::OF_ONE, $filters);
                $now = $figures->totals(self::OF_ONE, $filters);

                return new Figures('figures', self::say('campaigns.one'), array_map(static fn (string $one): mixed => self::tile($one, $now, $before), self::OF_ONE), self::inOneCurrency($figures));
            })
            ->block('changed', self::say('changes.title'), fn (): ?Table => $this->changed($ask, $changed))
            ->block('compared', self::say('changes.compared'), static fn () => self::compared($changed['found']))
            ->block('else', self::say('else.title'), static fn () => self::elseOf($changed['found']))
            ->block('course', self::say('campaigns.course'), static function () use ($ask, $figures, $filters, $changed): Course {
                $of = $figures->course(['ad_spend', 'attributed_revenue'], self::grain($ask), $filters);
                $line = static fn (string $one): array => ['key' => $one, 'title' => self::nameOf($one), 'values' => array_values(array_map(static fn (array $day): Metric => $day[$one], $of))];

                return new Course('course', self::say('campaigns.course'), self::grain($ask), array_keys($of), [$line('ad_spend'), $line('attributed_revenue')], self::marks($ask, CountriesSoldTo::in($ask->companies), $changed['found']), says: self::say('claims.never_added'));
            })
            ->block('observed', self::say('campaigns.observed'), static fn (): Figures => self::observed($figures, $chosen), P::ENTERPRISE_VIEW_COMMERCE)
            ->block('sets', self::say('campaigns.sets'), fn (): ?Table => $this->beneath($ask, $figures, 'ad_set', 'sets', $filters))
            ->block('ads', self::say('campaigns.ads'), fn (): ?Table => $this->beneath($ask, $figures, 'advertisement', 'ads', $filters))
            ->block('history', self::say('campaigns.history'), static fn (): ?Timeline => self::history($ask, $chosen))
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', 'campaigns'), $chosen === [] ? [self::say('campaigns.not_in_ads')] : [], self::say('changes.method'));
    }

    /** What the shops themselves say came by this campaign, each order once. */
    private static function observed(AdFigures $figures, array $chosen): Figures
    {
        $paid = PaidElsewhere::in($figures);
        $its = array_values(array_intersect_key($paid['by_campaign'], array_flip($chosen)));
        $none = Metric::missing('nobody_recorded_it', 'No order names this campaign, or nobody confirmed yet that its name is this one.', 'لا يذكر أي طلب هذه الحملة، أو لم يؤكد أحد بعد أن الاسم المذكور يعود إليها.');

        return new Figures('observed', self::say('campaigns.observed'), [
            self::tile('store_order_count', ['store_order_count' => $its[0]['orders'] ?? $none]), self::tile('store_sales', ['store_sales' => $its[0]['sales'] ?? $none]),
        ], self::say('campaigns.observed_how'));
    }

    /** @param  array<string, list<scalar>>  $filters */
    private function beneath(Ask $ask, AdFigures $figures, string $by, string $block, array $filters): ?Table
    {
        $rows = array_values(array_filter($figures->rows(self::FIGURES, [$by], $filters), static fn (ResultRow $one): bool => $one->keys[$by] !== null));
        $its = $this->campaigns($ask->companies);

        return $rows === [] ? null : self::paged($ask, $block, self::say('campaigns.'.$block), [
            new Column('name', self::say('columns.'.$by), Column::WORDS, true), new Column('state', self::say('columns.state'), Column::STATE), ...self::columns(self::FIGURES, 'ad_spend', 'ad_cost_per_claimed_order'),
        ], array_map(static fn (ResultRow $one): array => self::row($by.'-'.$one->keys[$by], ['name' => (string) $one->labels[$by], 'state' => self::stateOf($its[$one->keys[$by]] ?? null), ...self::cells($one->metrics, self::FIGURES)]), $rows));
    }

    /** @param  list<string>  $chosen */
    private static function history(Ask $ask, array $chosen): ?Timeline
    {
        $entries = [];

        foreach (WhatElse::steps($ask->companies, $ask->days->startDate(), $ask->days->endDate()) as $one) {
            if (! in_array($one['source'].':'.($one['level'] === 'campaign' ? $one['key'] : $one['campaign']), $chosen, true)) {
                continue;
            }

            $entries[] = ['at' => CarbonImmutable::parse($one['day'], 'UTC')->toIso8601String(), 'title' => self::say('history.'.$one['field'], ['name' => $one['name']]), 'says' => self::say('history.from_to', ['was' => self::valued($one['field'], $one['was']), 'is' => self::valued($one['field'], $one['is'])]),
                'tone' => null, 'source' => null, 'link' => null];
        }

        return $entries === [] ? null : new Timeline('history', self::say('campaigns.history'), array_reverse(array_slice($entries, -100)), self::say('campaigns.history_how'));
    }

    /** @return string|array{en: string, ar: string} */
    private static function valued(string $field, mixed $told): string|array
    {
        if (is_array($told)) {
            return implode(', ', array_map(strval(...), $told));
        }

        return match ($field) {
            'budget_day' => self::amount((string) $told),
            'state', 'learning', 'audience' => ['en' => (string) __("enterprise_marketing.{$field}s.{$told}", [], 'en'), 'ar' => (string) __("enterprise_marketing.{$field}s.{$told}", [], 'ar')],
            default => (string) $told,
        };
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, stdClass>
     */
    private function campaigns(array $companies): array
    {
        return DB::table('fabric_campaigns')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->orderBy('id')
            ->get(['connect_source_id', 'key', 'state', 'said_state', 'budget_day', 'currency', 'learning'])->keyBy(static fn (stdClass $one): string => $one->connect_source_id.':'.$one->key)->all();
    }

    /** @return array{said: Said|string, tone: ?string} */
    private static function stateOf(?stdClass $campaign): array
    {
        $state = $campaign->state ?? 'unknown';

        return Column::state(self::say('states.'.$state), match ($state) {
            'on' => Block::GOOD, 'refused' => Block::ACT, 'unknown' => Block::UNKNOWN, default => null
        });
    }

    /** @param  array<int, ResultRow>  $rows */
    private static function inOrder(Ask $ask, array &$rows): void
    {
        $by = ltrim($ask->sort ?? 'ad_spend', '-');
        $turned = str_starts_with((string) $ask->sort, '-') ? 1 : -1;
        // One that is not known stands last, whichever way.
        usort($rows, static function (ResultRow $one, ResultRow $other) use ($by, $turned): int {
            [$first, $then] = [$one->metrics[$by]->decimal(), $other->metrics[$by]->decimal()];

            return $first === null || $then === null ? ($first === null) <=> ($then === null) : $turned * BigDecimal::of($first)->compareTo($then);
        });
    }

    /** @param  list<string>  $figures  @return list<Column> */
    private static function sorted(array $figures): array
    {
        return array_map(static fn (string $one): Column => new Column($one, self::nameOf($one), Column::FIGURE, $one === 'ad_spend', in_array($one, ['ad_spend', 'attributed_orders', 'ad_cost_per_claimed_order'], true) ? $one : null), $figures);
    }
}
