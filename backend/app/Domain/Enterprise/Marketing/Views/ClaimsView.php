<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\ClaimsAndOrders;
use App\Domain\Enterprise\Marketing\PaidElsewhere;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Economics\Attribution;
use App\Domain\Intelligence\Economics\Claim;
use App\Domain\Intelligence\Economics\Claimed;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use stdClass;

/** What each platform says it sold, by window and model, beside each other and beside what was sold. No two of them are added to a sale. */
final readonly class ClaimsView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.claims';

    public function __construct(private AdAccounts $accounts) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('claims.title'), self::say('claims.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.05', 'X6.2', 'S6.1.2'], ['ad_days', 'orders'], [Filter::SOURCE]);
    }

    public function answer(Ask $ask): Answer
    {
        if ($this->accounts->of($ask->companies) === []) {
            return Overview::nothingYet($ask, $this->accounts);
        }

        $figures = AdFigures::for($ask);
        $rows = $figures->rows(['attributed_revenue', 'attributed_orders', 'platform_roas'], ['source'], self::filters($ask));
        $mayCompare = $ask->has(P::ENTERPRISE_VIEW_COMMERCE);

        return Building::for($ask)
            ->block('beside', self::say('claims.beside'), static fn (): Figures => self::beside(self::claimed($rows, $figures), $figures, self::filters($ask) !== []), P::ENTERPRISE_VIEW_COMMERCE)
            ->block('warning', self::say('claims.overlap'), static fn (): ?Sentences => self::warning($ask, $rows, $figures))
            ->block('platforms', self::say('claims.platforms'), static fn (): Table => new Table('platforms', self::say('claims.platforms'), [
                new Column('name', self::say('columns.account'), Column::WORDS, true), ...self::columns(['attributed_orders', 'attributed_revenue', 'platform_roas'], 'attributed_orders', 'attributed_revenue'),
            ], array_map(static fn (ResultRow $one): array => self::row('account-'.$one->keys['source'], ['name' => (string) $one->labels['source'], ...self::cells($one->metrics, ['attributed_orders', 'attributed_revenue', 'platform_roas'])]), $rows), all: count($rows), says: self::say('claims.platforms_how')))
            ->block('windows', self::say('claims.windows'), fn (): ?Table => $this->windows($ask))
            ->block('observed', self::say('claims.observed'), fn (): ?Table => $this->observed($ask, $figures), P::ENTERPRISE_VIEW_COMMERCE)
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', ...($mayCompare ? ['orders'] : [])), $mayCompare ? array_values(array_filter([$this->accounts->onAnotherClock($ask->companies)])) : [], method: self::say('claims.method'));
    }

    /**
     * An account that claims orders whose worth nobody can tell in this currency is no account that claims nothing: what is
     * claimed is then at least the rest, and what follows from all of them is not known.
     *
     * @param  list<ResultRow>  $rows
     */
    private static function claimed(array $rows, AdFigures $figures): Claimed
    {
        $claims = $values = $untold = [];

        foreach ($rows as $one) {
            $told = $one->metrics['attributed_revenue'];
            $value = $told->money();

            if ($value !== null) {
                $values[] = $told;
                $claims[] = new Claim('source-'.$one->keys['source'], $value, (int) BigDecimal::of($one->metrics['attributed_orders']->decimal() ?? '0')->toScale(0, RoundingMode::HalfUp)->toInt());
            } elseif (BigDecimal::of($one->metrics['attributed_orders']->decimal() ?? '0')->isPositive()) {
                $untold[(string) $one->labels['source']] = $told->reason;
            }
        }

        $its = Attribution::of($claims, $figures->totals(['store_sales'])['store_sales']);

        if ($untold === []) {
            return new Claimed($its->claimed->asSureAs(...$values), $its->sold->asSureAs(...$values), $its->overlap->asSureAs(...$values), $its->by, $its->unclaimed->asSureAs(...$values), $its->isOverlapKnown);
        }

        $names = ['names' => implode(', ', array_keys($untold))];
        [$least, $why] = [self::say('claims.at_least', $names), self::say('claims.not_known', $names)];
        $not = Metric::missing((string) reset($untold), $why->in('en'), $why->in('ar'));

        return new Claimed($claims === [] ? $not : $its->claimed->asSureAs(...$values)->doubted($least->in('en'), $least->in('ar')), $not, $not, $its->by, $not, false);
    }

    private static function beside(Claimed $its, AdFigures $figures, bool $isOfOne): Figures
    {
        // What another account claims as well, and what nobody claims, can only be told over all of them.
        return new Figures('beside', self::say('claims.beside'), [
            new Tile('sold', self::nameOf('store_sales'), $figures->totals(['store_sales'])['store_sales'], says: self::say('claims.sold_how')),
            new Tile('claimed', self::say('claims.claimed'), $its->claimed, says: self::say('claims.claimed_how')),
            new Tile('really', self::say('claims.really'), $its->sold, says: self::say('claims.really_how')),
            ...($isOfOne ? [] : [new Tile('overlap', self::say('claims.twice'), $its->overlap, says: self::say($its->isOverlapKnown ? 'claims.twice_known' : 'claims.twice_unknown')), new Tile('unclaimed', self::say('claims.unclaimed'), $its->unclaimed)]),
        ], self::inOneCurrency($figures));
    }

    /** @param  list<ResultRow>  $rows */
    private static function warning(Ask $ask, array $rows, AdFigures $figures): ?Sentences
    {
        $claiming = array_values(array_filter($rows, static fn (ResultRow $one): bool => BigDecimal::of($one->metrics['attributed_orders']->decimal() ?? '0')->isPositive()));
        $these = count($claiming) < 2 ? [] : [['said' => self::say('claims.may_overlap', ['n' => count($claiming)]), 'tone' => Block::WATCH, 'link' => null]];

        if ($ask->has(P::ENTERPRISE_VIEW_COMMERCE) && $claiming !== []) {
            $its = ClaimsAndOrders::of($figures, self::filters($ask));

            if ($its !== null && BigDecimal::of((string) $its->claimed->decimal())->isGreaterThan((string) $its->orders->decimal())) {
                $these[] = ['said' => self::say($its->isPart ? 'claims.more_than_sold_within' : 'claims.more_than_sold', ['claimed' => self::amount((string) $its->claimed->decimal()), 'orders' => (string) $its->orders->decimal(), ...($its->isPart ? ['from' => $its->from, 'to' => $its->to] : [])]), 'tone' => Block::ACT, 'link' => null];
            }
        }

        return self::sentences('warning', self::say('claims.overlap'), $these);
    }

    /**
     * Every window and model a platform tells, each a claim of its own for the same orders, in the money it was told in.
     */
    private function windows(Ask $ask): ?Table
    {
        $source = $ask->only(Filter::SOURCE);
        $rows = DB::table('fabric_ad_claims as c')->join('fabric_ad_days as d', 'd.id', '=', 'c.parent_id')->whereIn('d.legal_entity_id', $ask->companies)->whereNull('d.gone_at')->where('c.action', 'purchase')
            ->whereIn('d.connect_source_id', array_keys($this->accounts->of($ask->companies)))->whereBetween('d.on_day', [$ask->days->startDate(), $ask->days->endDate()])->when($source !== null, static fn (object $query): object => $query->where('d.connect_source_id', $source))
            ->groupBy('d.connect_source_id', 'c.window', 'c.model', 'c.currency')->orderBy('d.connect_source_id')->orderByRaw('bool_or(c.is_counted) desc nulls last')->orderBy('c.window')->orderBy('c.model')->orderBy('c.currency')->limit(200)
            ->selectRaw('d.connect_source_id as source, c."window", c.model, c.currency, sum(c.number) as orders, sum(c.value) as value, count(*) filter (where c.value is null) as untold, bool_or(c.is_counted) as counts')->get()->all();
        $accounts = $this->accounts->of($ask->companies);

        return $rows === [] ? null : self::paged($ask, 'windows', self::say('claims.windows'), [
            new Column('name', self::say('columns.account'), Column::WORDS, true), new Column('window', self::say('columns.window'), Column::WORDS, true), new Column('model', self::say('columns.model')), ...self::columns(['attributed_orders', 'attributed_revenue'], 'attributed_orders'), new Column('used', self::say('columns.used'), Column::STATE),
        ], array_map(static fn (stdClass $one): array => self::row('window-'.md5(json_encode([$one->source, $one->window, $one->model, $one->currency], JSON_THROW_ON_ERROR)), [
            'name' => $accounts[$one->source]->name, 'window' => $one->window ?? self::say('claims.no_window'), 'model' => $one->model ?? self::say('claims.no_model'),
            'attributed_orders' => $one->orders === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(BigDecimal::of($one->orders)->strippedOfTrailingZeros()),
            'attributed_revenue' => $one->value === null || $one->currency === null || $one->untold > 0 ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(Money::fromDatabase($one->value, trim($one->currency))),
            'used' => Column::state(self::say($one->counts ? 'claims.used' : 'claims.beside_only')),
        ]), $rows), self::say('claims.windows_how'));
    }

    /** Orders that name a campaign of an account themselves: each once, under the one it names. */
    private function observed(Ask $ask, AdFigures $figures): ?Table
    {
        $paid = PaidElsewhere::in($figures);
        $chosen = self::filters($ask)['source'] ?? null;
        $accounts = $this->accounts->of($ask->companies);
        $by = [];

        foreach ($paid['by_campaign'] as $campaign => $one) {
            $source = AdAccounts::apart($campaign)[0];

            if ($chosen === null || in_array($source, $chosen, true)) {
                $by[$source][] = $one;
            }
        }

        $rows = array_map(static fn (int $source, array $these): array => self::row('observed-'.$source, ['name' => $accounts[$source]->name ?? (string) $source, 'orders' => Pooled::sum(array_column($these, 'orders')), 'sales' => Pooled::sum(array_column($these, 'sales'))]), array_keys($by), $by);

        foreach ($chosen !== null ? [] : [...array_map(static fn (array $one): array => $one + ['is' => 'not_connected'], $paid['elsewhere']), ...array_map(static fn (array $one): array => $one + ['is' => 'not_matched'], $paid['waiting'])] as $one) {
            $rows[] = self::row('elsewhere-'.$one['key'], ['name' => self::say('claims.'.$one['is'], ['name' => $one['key']]), 'orders' => $one['orders'], 'sales' => $one['sales']]);
        }

        return $rows === [] ? null : new Table('observed', self::say('claims.observed'), [
            new Column('name', self::say('columns.account'), Column::WORDS, true), new Column('orders', self::nameOf('store_order_count'), Column::FIGURE, true), new Column('sales', self::nameOf('store_sales'), Column::FIGURE, true),
        ], $rows, all: count($rows), says: self::say('claims.observed_how'));
    }
}
