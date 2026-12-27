<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Funnel;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The way from an advertisement to an order. Three measure it, each a part of it, and a share is only told within one of them. */
final readonly class FunnelView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.funnel';

    /** What a site tells of its days, in the order people go. */
    private const STAGES = ['visits', 'product_views', 'carts', 'checkouts', 'purchases'];

    public function __construct(private AdAccounts $accounts) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('funnel.title'), self::say('funnel.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.10'], ['web_days', 'ad_days', 'orders'], [Filter::SOURCE]);
    }

    public function answer(Ask $ask): Answer
    {
        $figures = AdFigures::for($ask);
        $sites = $this->sites($ask);
        $asked = $ask->only(Filter::SOURCE);
        $site = array_find($sites, static fn (stdClass $one): bool => (int) $one->id === (int) $asked) ?? $sites[0] ?? null;
        $mayCompare = $ask->has(P::ENTERPRISE_VIEW_COMMERCE);
        $accounts = $this->accounts->of($ask->companies);
        $hasAccounts = $accounts !== [];
        // A property that counts visits can be chosen too, and has no advertisements of its own.
        $filters = isset($accounts[(int) $asked]) ? self::filters($ask) : [];

        if (! $hasAccounts && $site === null) {
            return Overview::nothingYet($ask, $this->accounts);
        }

        return Building::for($ask)
            ->block('ads', self::say('funnel.on_ads'), static fn (): ?Funnel => $hasAccounts ? self::ofAds($figures, $filters) : null)
            ->block('site', self::say('funnel.on_site'), static fn (): ?Funnel => $site === null ? null : self::ofSite($site))
            ->block('orders', self::say('funnel.in_shops'), static fn (): Figures => new Figures('orders', self::say('funnel.in_shops'), [self::tile('store_order_count', $figures->totals(['store_order_count']))], self::say('funnel.in_shops_how')), P::ENTERPRISE_VIEW_COMMERCE)
            ->block('says', self::say('funnel.says'), static fn (): Sentences => self::says($site, count($sites), $mayCompare ? $figures->totals(['store_order_count'])['store_order_count'] : null))
            ->block('channels', self::say('funnel.channels'), static fn (): ?Table => $site === null ? null : self::channels($ask, $site))
            ->answer($this->accounts->coverage($ask->companies, 'web_days', 'ad_days', ...($mayCompare ? ['orders'] : [])), $site === null ? [self::say('funnel.no_web')] : [], self::say('funnel.method'));
    }

    /** @param  array<string, list<scalar>>  $filters */
    private static function ofAds(AdFigures $figures, array $filters): Funnel
    {
        $all = $figures->totals(['ad_impressions', 'ad_clicks', 'ad_click_rate'], $filters);

        return new Funnel('ads', self::say('funnel.on_ads'), [
            ['key' => 'shown', 'title' => self::nameOf('ad_impressions'), 'value' => $all['ad_impressions'], 'of_before' => null, 'link' => self::way('campaigns')],
            ['key' => 'clicked', 'title' => self::nameOf('ad_clicks'), 'value' => $all['ad_clicks'], 'of_before' => self::shown('ad_click_rate', $all['ad_click_rate']), 'link' => self::way('campaigns')],
        ], self::say('funnel.how'));
    }

    private static function ofSite(stdClass $site): Funnel
    {
        $stages = [];
        $before = null;

        foreach (self::STAGES as $one) {
            $told = self::told($site, $one);
            // More articles than visits is no share of anything: people look at several.
            $share = $before === null || ! $told->isAvailable() ? null : Pooled::ratio($told, $before, 100);
            $stages[] = ['key' => $one, 'title' => self::say('funnel.stages.'.$one), 'value' => $told, 'of_before' => $share === null || ! $share->isAvailable() || BigDecimal::of((string) $share->decimal())->isGreaterThan(100) ? null : Unit::on($share, Unit::PERCENT), 'link' => null];
            $before = $told->isAvailable() ? $told : $before;
        }

        return new Funnel('site', self::say('funnel.on_site'), $stages, self::say('funnel.by', ['source' => (string) $site->name]));
    }

    private static function says(?stdClass $site, int $sites, ?Metric $orders): Sentences
    {
        $these = [];

        if ($site !== null) {
            $sites > 1 && $these[] = ['said' => self::say('funnel.several', ['source' => (string) $site->name]), 'tone' => null, 'link' => null];
            $site->is_sampled && $these[] = ['said' => self::say('funnel.sampled', ['source' => (string) $site->name]), 'tone' => Block::WATCH, 'link' => null];
            $bought = self::told($site, 'purchases');

            if ($orders !== null && $orders->isAvailable() && $bought->isAvailable()) {
                $these[] = ['said' => self::say('funnel.differs', ['web' => (string) $bought->decimal(), 'orders' => (string) $orders->decimal()]), 'tone' => null, 'link' => null];
            }
        } else {
            $these[] = ['said' => self::say('funnel.no_web'), 'tone' => Block::UNKNOWN, 'link' => '/enterprise/integrations'];
        }

        $these[] = ['said' => self::say('funnel.how'), 'tone' => null, 'link' => null];

        return new Sentences('says', self::say('funnel.says'), $these);
    }

    private static function channels(Ask $ask, stdClass $site): ?Table
    {
        $rows = self::days($ask)->where('d.connect_source_id', $site->id)->groupBy('d.channel')->orderByRaw('sum(d.visits) desc nulls last')->orderBy('d.channel')->limit(100)
            ->selectRaw('d.channel, count(*) as days, '.self::sums(['visits', 'purchases']))->get()->all();

        return $rows === [] ? null : self::paged($ask, 'channels', self::say('funnel.channels'), [
            new Column('name', self::say('funnel.channel'), Column::WORDS, true), new Column('visits', self::say('funnel.visits'), Column::FIGURE, true), new Column('bought', self::say('funnel.bought'), Column::FIGURE, true), new Column('rate', self::say('funnel.rate'), Column::FIGURE),
        ], array_map(static function (stdClass $one): array {
            [$visits, $bought] = [self::told($one, 'visits'), self::told($one, 'purchases')];

            return self::row('channel-'.md5((string) $one->channel), ['name' => $one->channel ?? self::say('funnel.no_channel'), 'visits' => $visits, 'bought' => $bought, 'rate' => Unit::on(Pooled::ratio($bought, $visits, 100), Unit::PERCENT)]);
        }, $rows), self::say('funnel.by', ['source' => (string) $site->name]));
    }

    /** One place of measuring each, the busiest first. Two of them may count one visit, so there is no sum of them. @return list<stdClass> */
    private function sites(Ask $ask): array
    {
        return self::days($ask)->join('connect_sources as s', 's.id', '=', 'd.connect_source_id')->groupBy('s.id', 's.name')->orderByRaw('sum(d.visits) desc nulls last')->orderBy('s.id')
            ->selectRaw('s.id, s.name, count(*) as days, coalesce(bool_or(d.is_sampled), false) as is_sampled, '.self::sums(self::STAGES))->get()->all();
    }

    private static function days(Ask $ask): Builder
    {
        return DB::table('fabric_web_days as d')->whereIn('d.legal_entity_id', $ask->companies)->whereNull('d.gone_at')->whereBetween('d.on_day', [$ask->days->startDate(), $ask->days->endDate()]);
    }

    /** @param  list<string>  $these */
    private static function sums(array $these): string
    {
        return implode(', ', array_map(static fn (string $one): string => "sum(d.{$one}) as {$one}, count(d.{$one}) as {$one}_told", $these));
    }

    private static function told(stdClass $row, string $what): Metric
    {
        if ((int) $row->{$what.'_told'} === 0) {
            return Metric::unavailable(Unavailable::NOBODY_RECORDED_IT);
        }

        $told = Metric::ok((int) $row->{$what});

        return (int) $row->{$what.'_told'} === (int) $row->days ? $told : $told->doubted(self::say('funnel.at_least')->in('en'), self::say('funnel.at_least')->in('ar'));
    }
}
