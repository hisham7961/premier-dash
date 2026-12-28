<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Marketing\CustomersBegan;
use App\Domain\Enterprise\Marketing\Leftover;
use App\Domain\Enterprise\Marketing\PaidElsewhere;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\RoundingMode;

/** What advertising brought: what was spent, what was sold beside it, what is left, and what to look at first. */
final readonly class Overview implements View
{
    use OfMarketing;

    public const KEY = 'marketing.overview';

    private const SPENT = ['ad_spend', 'ad_clicks', 'ad_cost_per_click', 'ad_click_rate'];

    private const BESIDE = ['store_sales', 'store_order_count', 'marketing_efficiency', 'ad_cost_per_new_customer'];

    private const BY_ACCOUNT = ['ad_spend', 'ad_click_rate', 'ad_cost_per_click', 'attributed_orders', 'attributed_revenue', 'platform_roas'];

    public function __construct(private AdAccounts $accounts, private Attention $attention) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('overview.title'), self::say('overview.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.01', 'D03.07', 'S6.1.1', 'S6.1.2'], ['ad_days', 'orders', 'campaigns'], [Filter::SOURCE]);
    }

    public function answer(Ask $ask): Answer
    {
        $figures = AdFigures::for($ask);

        if ($this->accounts->of($ask->companies) === []) {
            return self::nothingYet($ask, $this->accounts);
        }

        $filters = self::filters($ask);
        $mayCompare = $ask->has(P::ENTERPRISE_VIEW_COMMERCE);
        $paid = $mayCompare ? PaidElsewhere::in($figures) : null;
        $look = $this->attention->of($figures, $filters);

        return Building::for($ask)
            ->block('look', self::say('look.title'), static fn (): Sentences => self::look($ask, $look['told'], $paid, $look['left']))
            ->block('spent', self::say('overview.spent'), static fn (): Figures => self::spent($ask, $figures, $filters))
            ->block('beside', self::say('overview.beside'), static fn (): Figures => self::beside($ask, $figures, $paid['elsewhere'] ?? []), P::ENTERPRISE_VIEW_COMMERCE)
            ->block('left', self::say('overview.left'), static fn (): Steps => self::left($figures, $paid['elsewhere'] ?? []), P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT)
            ->block('pays', self::say('overview.pays'), static fn (): Figures => self::pays($figures, $paid['elsewhere'] ?? []), P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT)
            ->block('course', self::say('overview.course'), static fn (): Course => self::course($ask, $figures, $filters, $look['changed'], $mayCompare))
            ->block('accounts', self::say('overview.accounts'), fn (): Table => $this->byAccount($ask, $figures, $filters))
            ->block('ways', self::say('overview.ways'), static fn (): Leads => new Leads('ways', self::say('overview.ways'), array_map(static fn (string $one): array => ['key' => $one, 'title' => self::say($one.'.title'), 'says' => self::say($one.'.about'), 'link' => self::way($one)],
                ['campaigns', 'budget', 'claims', 'creatives', 'funnel', 'customers', 'seasons', 'experiments'])))
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', ...($mayCompare ? ['orders'] : [])), [...array_column(self::elsewhere($paid), 'said'), ...($mayCompare ? array_filter([$this->accounts->onAnotherClock($ask->companies)]) : [])], self::say('overview.method', ['currency' => $figures->currency()]));
    }

    /** With no account at all there is one thing to say, and no empty chart. */
    public static function nothingYet(Ask $ask, AdAccounts $accounts): Answer
    {
        return Building::for($ask)->block('ways', self::say('overview.connect_title'), static fn (): Leads => new Leads('ways', self::say('overview.connect_title'), [
            ['key' => 'connect', 'title' => self::say('overview.connect'), 'says' => self::say('overview.connect_how'), 'link' => '/enterprise/integrations'],
            ['key' => 'file', 'title' => self::say('overview.bring'), 'says' => self::say('overview.bring_how'), 'link' => '/enterprise/integrations/files'],
        ]))->answer($accounts->coverage($ask->companies, 'ad_days'), [self::say('overview.nothing')], state: Answer::UNAVAILABLE);
    }

    /**
     * The paid ways no account is matched to: those nobody connected, and those that wait for somebody to match them.
     *
     * @param  ?array<string, mixed>  $paid  of `PaidElsewhere`
     * @return list<array{said: Said, tone: string, link: string}>
     */
    private static function elsewhere(?array $paid): array
    {
        $said = [];

        foreach (['elsewhere' => ['gap', '/enterprise/integrations'], 'waiting' => ['waiting', '/enterprise/matches']] as $which => [$what, $link]) {
            if (($these = $paid[$which] ?? []) !== []) {
                $said[] = ['said' => self::say('elsewhere.'.$what, ['names' => implode(', ', array_column($these, 'key')), 'n' => (int) Pooled::sum(array_column($these, 'orders'))->decimal()]), 'tone' => 'watch', 'link' => $link];
            }
        }

        return $said;
    }

    /**
     * @param  list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string}>  $told
     * @param  ?array<string, mixed>  $paid  of `PaidElsewhere`
     * @param  int  $left  budgets that were changed as sharply and not looked at
     */
    private static function look(Ask $ask, array $told, ?array $paid, int $left): Sentences
    {
        $things = self::thingsOf($ask->companies);
        $these = array_map(static fn (array $one): array => ['said' => $one['said'], 'tone' => $one['tone'], 'link' => self::way($one['view'], isset($things[$one['campaign'] ?? '']) ? ['campaign' => $things[$one['campaign']]] : [])], $told);

        if ($left > 0) {
            $these[] = ['said' => Attention::notLookedAt($left), 'tone' => 'unknown', 'link' => self::way('campaigns', $ask->only(Filter::SOURCE) === null ? [] : ['source' => (int) $ask->only(Filter::SOURCE)])];
        }

        array_push($these, ...self::elsewhere($paid));

        return new Sentences('look', self::say('look.title'), $these === [] ? [['said' => self::say('look.nothing'), 'tone' => null, 'link' => null]] : $these, self::say('look.how'));
    }

    /** @param  array<string, list<scalar>>  $filters */
    private static function spent(Ask $ask, AdFigures $figures, array $filters): Figures
    {
        $now = $figures->totals(self::SPENT, $filters);
        $before = $ask->against === null ? null : $figures->during($ask->against)->totals(self::SPENT, $filters);
        $course = $figures->course(['ad_spend', 'ad_clicks'], self::grain($ask), $filters);

        return new Figures('spent', self::say('overview.spent'), array_map(static fn (string $one): mixed => self::tile($one, $now, $before, in_array($one, ['ad_spend', 'ad_clicks'], true) ? $course : []), self::SPENT), self::inOneCurrency($figures));
    }

    /** @param  list<array{key: string, orders: Metric, sales: Metric}>  $elsewhere */
    private static function beside(Ask $ask, AdFigures $figures, array $elsewhere): Figures
    {
        // Sales belong to no account, so a filter by one would set all sales against a part of the money.
        $now = $figures->totals([...self::BESIDE, 'store_new_customers']);
        $before = $ask->against === null ? null : $figures->during($ask->against)->totals([...self::BESIDE, 'store_new_customers']);
        $now['marketing_efficiency'] = PaidElsewhere::told($now['marketing_efficiency'], $elsewhere, true);
        $now['ad_cost_per_new_customer'] = PaidElsewhere::told(CustomersBegan::costOfOne($now), $elsewhere, false);
        $before === null || $before['ad_cost_per_new_customer'] = CustomersBegan::costOfOne($before);

        return new Figures('beside', self::say('overview.beside'), array_map(static fn (string $one): mixed => self::tile($one, $now, $before), self::BESIDE), self::say('overview.beside_how'));
    }

    /** @param  list<array{key: string, orders: Metric, sales: Metric}>  $elsewhere */
    private static function left(AdFigures $figures, array $elsewhere): Steps
    {
        $left = Leftover::of($figures)->after;
        $of = $left->sale->money();

        return new Steps('left', self::say('overview.left'), self::nameOf('store_sales_net'), $left->sale, array_map(static fn (Part $one): array => [
            'key' => Leftover::figureOf($one->key), 'title' => self::nameOf(Leftover::figureOf($one->key)), 'value' => $one->amount === null ? ($one->why ?? Metric::unavailable('data_not_available')) : self::off($one->amount, $one),
            'share' => $one->amount === null || $of === null || ! $of->isPositive() ? null : (string) $one->amount->amount->multipliedBy(100)->dividedBy($of->amount, 1, RoundingMode::HalfUp), 'link' => null,
        ], $left->parts), self::say('overview.after'), PaidElsewhere::told($left->amount, $elsewhere, true), self::say('overview.left_how'));
    }

    /** The return at which nothing is left, beside the return there is: both on net sales, so that they may be compared. @param  list<array{key: string, orders: Metric, sales: Metric}>  $elsewhere */
    private static function pays(AdFigures $figures, array $elsewhere): Figures
    {
        $its = Leftover::of($figures);
        $told = $figures->totals(['store_order_count', 'ad_spend']);

        return new Figures('pays', self::say('overview.pays'), [
            new Tile('margin', self::say('overview.margin'), Unit::on($its->margin, Unit::PERCENT), says: self::say('overview.margin_how')),
            new Tile('needed', self::say('overview.needed'), Unit::on(UnitEconomics::breakEvenReturn($its->margin), Unit::TIMES), says: self::say('overview.needed_how')),
            new Tile('there_is', self::say('overview.there_is'), Unit::on(PaidElsewhere::told(Pooled::ratio($its->after->sale, $told['ad_spend']), $elsewhere, true), Unit::TIMES), says: self::say('overview.there_is_how')),
            new Tile('most', self::say('overview.most'), UnitEconomics::mostForAnOrder(Pooled::ratio($its->after->sale, $told['store_order_count']), $its->margin), says: self::say('overview.most_how')),
        ], self::say('overview.pays_how'));
    }

    private static function off(Money $amount, Part $of): Metric
    {
        $off = Metric::ok($amount->negated());

        return $of->basis === null ? $off : $off->doubted($of->basis, (string) $of->basisAr);
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @param  list<array<string, mixed>>  $changed
     */
    private static function course(Ask $ask, AdFigures $figures, array $filters, array $changed, bool $withSales): Course
    {
        $grain = self::grain($ask);
        $spent = $figures->course(['ad_spend', 'ad_clicks'], $grain, $filters);
        $sold = $withSales ? $figures->course(['store_sales'], $grain) : [];
        $steps = array_values(array_unique([...array_keys($spent), ...array_keys($sold)]));
        sort($steps);
        $line = static fn (string $one, array $of): array => ['key' => $one, 'title' => self::nameOf($one), 'values' => array_map(static fn (string $day): Metric => $of[$day][$one] ?? Metric::unavailable('no_activity'), $steps)];

        return new Course('course', self::say('overview.course'), $grain, $steps, [$line('ad_spend', $spent), ...($withSales ? [$line('store_sales', $sold)] : [])], self::marks($ask, CountriesSoldTo::in($ask->companies), $changed), says: self::say('overview.course_how'));
    }

    /** Each account in the money it is billed in: that is what its platform shows, and nothing here is added up. @param  array<string, list<scalar>>  $filters */
    private function byAccount(Ask $ask, AdFigures $figures, array $filters): Table
    {
        $accounts = $this->accounts->of($ask->companies);
        $billed = [];

        foreach (array_intersect_key($accounts, $filters === [] ? $accounts : array_flip($filters['source'])) as $id => $one) {
            $billed[$one->currency ?? $figures->currency()][] = $id;
        }

        $rows = [];

        foreach ($billed as $currency => $these) {
            $rows = [...$rows, ...$figures->in((string) $currency)->rows(self::BY_ACCOUNT, ['source'], ['source' => $these])];
        }

        return self::paged($ask, 'accounts', self::say('overview.accounts'), [
            new Column('name', self::say('columns.account'), Column::WORDS, true), new Column('currency', self::say('columns.currency')), ...self::columns(self::BY_ACCOUNT, 'ad_spend', 'platform_roas'), new Column('final', self::say('columns.final'), Column::DAY),
        ], array_map(static fn (ResultRow $one): array => self::row('account-'.$one->keys['source'], [
            'name' => (string) $one->labels['source'], 'currency' => $accounts[(int) $one->keys['source']]->currency ?? null, ...self::cells($one->metrics, self::BY_ACCOUNT), 'final' => $accounts[(int) $one->keys['source']]->final ?? null,
        ], self::way('campaigns', ['source' => (int) $one->keys['source']])), $rows), self::say('overview.accounts_how'));
    }
}
