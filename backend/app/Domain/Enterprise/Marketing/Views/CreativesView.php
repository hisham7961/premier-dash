<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Fatigue;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Marketing\Tiredness;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseCreativeTheme;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use stdClass;

/** What is shown to people: by format and by what it is about, how each did on how many days, and which are seen too often. */
final readonly class CreativesView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.creatives';

    /** Fewer days or claims than these and a row says so instead of comparing. */
    public const LEAST_DAYS = 7;

    public const LEAST_CLAIMS = 10;

    /** What is added over the creatives of one kind; the rest follows from it. */
    private const ADDED = ['ad_spend', 'ad_impressions', 'ad_clicks', 'attributed_orders', 'attributed_revenue'];

    public function __construct(private AdAccounts $accounts, private Tiredness $tiredness) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('creatives.title'), self::say('creatives.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.02', 'D03.09'], ['ad_days', 'creatives', 'campaigns'], [Filter::SOURCE, Filter::SEARCH]);
    }

    public function answer(Ask $ask): Answer
    {
        $accounts = $this->accounts->of($ask->companies);

        if ($accounts === []) {
            return Overview::nothingYet($ask, $this->accounts);
        }

        $figures = AdFigures::for($ask);
        $rows = $figures->rows([...self::ADDED, 'ad_days_shown'], ['creative'], self::filters($ask));
        $known = array_values(array_filter($rows, static fn (ResultRow $one): bool => $one->keys['creative'] !== null));
        $its = $this->creatives($ask->companies);
        $themes = EnterpriseCreativeTheme::query()->whereIn('legal_entity_id', $ask->companies)->get()->mapWithKeys(static fn (EnterpriseCreativeTheme $one): array => [$one->connect_source_id.':'.$one->creative_key => $one->theme])->all();
        $format = static fn (ResultRow $one): string => $its[$one->keys['creative']]->format ?? 'unknown';
        $theme = static fn (ResultRow $one): string => $themes[$one->keys['creative']] ?? '';

        return Building::for($ask)
            ->block('formats', self::say('creatives.by_format'), static fn (): ?Table => self::together('formats', self::say('creatives.by_format'), self::say('columns.format'), $known, $format, static fn (string $one): Said => self::say('formats.'.$one)))
            ->block('themes', self::say('creatives.by_theme'), static fn (): ?Table => $themes === [] ? null : self::together('themes', self::say('creatives.by_theme'), self::say('columns.theme'), $known, $theme, static fn (string $one): Said|string => $one === '' ? self::say('creatives.no_theme') : $one))
            ->block('tired', self::say('fatigue.title'), fn (): ?Table => $this->tired($ask, $figures))
            ->block('creatives', self::say('creatives.table'), static fn (): ?Table => $known === [] ? null : self::each($ask, $known, $its, $themes, $accounts))
            ->block('ways', self::say('creatives.ways'), static fn (): Leads => new Leads('ways', self::say('creatives.ways'), [
                ['key' => 'themes', 'title' => self::say('creatives.say_themes'), 'says' => self::say('creatives.say_themes_how'), 'link' => '/enterprise/marketing/themes'.($ask->isAboutOne() ? '?entity='.$ask->companies[0] : '')],
            ]))
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', 'creatives'), $known === [] ? [self::say('creatives.none_told')] : (count($known) < count($rows) ? [self::say('creatives.some_untold')] : []), self::say('creatives.method'));
    }

    /**
     * @param  list<ResultRow>  $rows
     * @param  callable(ResultRow): string  $of
     * @param  callable(string): (Said|string)  $named
     */
    private static function together(string $key, Said $title, Said $what, array $rows, callable $of, callable $named): ?Table
    {
        $groups = [];

        foreach ($rows as $one) {
            $groups[$of($one)][] = $one;
        }

        if ($groups === []) {
            return null;
        }

        $found = [];

        foreach ($groups as $of => $these) {
            $sum = array_combine(self::ADDED, array_map(static fn (string $one): Metric => Pooled::sum(array_map(static fn (ResultRow $row): Metric => $row->metrics[$one], $these)), self::ADDED));
            $found[] = ['of' => (string) $of, 'sum' => $sum, 'row' => self::row($key.'-'.md5((string) $of), ['what' => $named((string) $of), 'number' => Metric::ok(count($these)), 'ad_spend' => $sum['ad_spend'], ...self::made($sum)])];
        }

        usort($found, static fn (array $one, array $other): int => BigDecimal::of($other['sum']['ad_spend']->decimal() ?? '-1')->compareTo($one['sum']['ad_spend']->decimal() ?? '-1'));

        return new Table($key, $title, [new Column('what', $what, Column::WORDS, true), new Column('number', self::say('columns.creatives'), Column::FIGURE), ...self::columns(['ad_spend', 'ad_click_rate', 'attributed_orders', 'ad_cost_per_claimed_order', 'platform_roas'], 'ad_spend', 'ad_cost_per_claimed_order')],
            array_slice(array_column($found, 'row'), 0, 30), all: count($found), says: self::say('creatives.no_effect'));
    }

    /**
     * What follows from sums. Too few claims carry no cost of one and no return.
     *
     * @param  array<string, Metric>  $sum
     * @return array<string, Metric>
     */
    private static function made(array $sum): array
    {
        $isFew = ! $sum['attributed_orders']->isAvailable() || BigDecimal::of((string) $sum['attributed_orders']->decimal())->isLessThan(self::LEAST_CLAIMS);
        $few = Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Fewer than '.self::LEAST_CLAIMS.' claimed orders say nothing yet.', 'أقل من '.self::LEAST_CLAIMS.' طلبات منسوبة لا تكفي للحكم.');

        return [
            'ad_click_rate' => self::shown('ad_click_rate', Pooled::ratio($sum['ad_clicks'], $sum['ad_impressions'], 100)), 'attributed_orders' => $sum['attributed_orders'],
            'ad_cost_per_claimed_order' => $isFew ? $few : Pooled::ratio($sum['ad_spend'], $sum['attributed_orders']), 'platform_roas' => $isFew ? $few : self::shown('platform_roas', Pooled::ratio($sum['attributed_revenue'], $sum['ad_spend'])),
        ];
    }

    /**
     * @param  list<ResultRow>  $rows
     * @param  array<string, stdClass>  $its
     * @param  array<string, string>  $themes
     * @param  array<int, stdClass>  $accounts
     */
    private static function each(Ask $ask, array $rows, array $its, array $themes, array $accounts): Table
    {
        $search = $ask->only(Filter::SEARCH);
        $rows = array_values(array_filter($rows, static fn (ResultRow $one): bool => $search === null || mb_stripos($one->labels['creative'].' '.($themes[$one->keys['creative']] ?? ''), (string) $search) !== false));

        return self::paged($ask, 'creatives', self::say('creatives.table'), [
            new Column('name', self::say('columns.creative'), Column::WORDS, true), new Column('format', self::say('columns.format')), new Column('theme', self::say('columns.theme')), new Column('account', self::say('columns.account')),
            new Column('days', self::nameOf('ad_days_shown'), Column::FIGURE, true), ...self::columns(['ad_spend', 'ad_click_rate', 'attributed_orders', 'ad_cost_per_claimed_order', 'platform_roas'], 'ad_spend'), new Column('says', self::say('columns.how_much'), Column::STATE),
        ], array_map(static function (ResultRow $one) use ($its, $themes, $accounts): array {
            $key = (string) $one->keys['creative'];
            $days = (int) ($one->metrics['ad_days_shown']->decimal() ?? 0);
            $isFew = $days < self::LEAST_DAYS || BigDecimal::of($one->metrics['attributed_orders']->decimal() ?? '0')->isLessThan(self::LEAST_CLAIMS);

            return self::row('creative-'.$key, [
                'name' => (string) $one->labels['creative'], 'format' => self::say('formats.'.($its[$key]->format ?? 'unknown')), 'theme' => $themes[$key] ?? null, 'account' => $accounts[AdAccounts::apart($key)[0]]->name ?? null,
                'days' => $one->metrics['ad_days_shown'], 'ad_spend' => $one->metrics['ad_spend'], ...self::made($one->metrics),
                'says' => Column::state(self::say($isFew ? 'creatives.too_little' : 'creatives.enough'), $isFew ? Block::UNKNOWN : null),
            ]);
        }, $rows), self::say('creatives.no_effect'));
    }

    private function tired(Ask $ask, AdFigures $figures): ?Table
    {
        $read = $this->tiredness->in($figures, self::filters($ask)) ?? ['rows' => []];
        $order = [Fatigue::TIRES => 0, Fatigue::EXPLAINED => 1, Fatigue::WATCH => 2, Fatigue::STEADY => 3, Fatigue::TOO_LITTLE => 4];
        usort($read['rows'], static fn (array $one, array $other): int => $order[$one['state']] <=> $order[$other['state']]);

        if ($read['rows'] === []) {
            return null;
        }

        $by = static fn (?BigDecimal $one): Metric => $one === null ? Metric::unavailable(Unavailable::NOTHING_TO_COMPARE) : Unit::on(Metric::ok($one), Unit::PERCENT);
        $else = $read['else']['found'] === [] ? null : $read['else']['found'][0]['said'];

        return new Table('tired', self::say('fatigue.title'), [
            new Column('name', self::say('columns.advertisement'), Column::WORDS, true), new Column('state', self::say('columns.state'), Column::STATE, true), new Column('days', self::nameOf('ad_days_shown'), Column::FIGURE),
            new Column('often', self::nameOf('ad_frequency'), Column::FIGURE), new Column('clicks', self::nameOf('ad_click_rate'), Column::FIGURE), new Column('cost', self::nameOf('ad_cost_per_claimed_order'), Column::FIGURE), new Column('else', self::say('changes.else')),
        ], array_map(static fn (array $one): array => self::row('tired-'.$one['key'], [
            'name' => $one['name'], 'state' => Column::state(self::say('fatigue.states.'.$one['state']), match ($one['state']) {
                Fatigue::TIRES => Block::ACT, Fatigue::EXPLAINED, Fatigue::WATCH => Block::WATCH, Fatigue::STEADY => Block::GOOD, default => Block::UNKNOWN
            }), 'days' => Metric::ok($one['days']), 'often' => $by($one['moved']['ad_frequency']), 'clicks' => $by($one['moved']['ad_click_rate']), 'cost' => $by($one['moved']['ad_cost_per_claimed_order']),
            'else' => $one['state'] === Fatigue::EXPLAINED ? $else : null,
        ]), array_slice($read['rows'], 0, 25)), all: count($read['rows']), says: self::say('fatigue.how', ['from' => $read['from'], 'middle' => $read['middle'], 'to' => $read['to']]));
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, stdClass>
     */
    private function creatives(array $companies): array
    {
        return DB::table('fabric_creatives')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->get(['connect_source_id', 'key', 'format'])->keyBy(static fn (stdClass $one): string => $one->connect_source_id.':'.$one->key)->all();
    }
}
