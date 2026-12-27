<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Seasons\Season;
use App\Domain\Intelligence\Seasons\Seasons;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/** When people buy otherwise: what is coming, and what the seasons that were did here. One season is one case and no rule. */
final readonly class SeasonsView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.seasons';

    /** How far ahead a season is worth preparing for. */
    public const AHEAD = 180;

    /** The seasons that were, the last first. */
    private const MOST = 6;

    /** Whole weeks before a season that it is held against. */
    private const BEFORE = 28;

    /** Days one question is asked about. */
    private const AT_ONCE = 180;

    private const SOLD = ['store_order_count', 'store_sales'];

    public function __construct(private AdAccounts $accounts) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('seasons.title'), self::say('seasons.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.14'], ['orders', 'ad_days', 'campaigns']);
    }

    public function answer(Ask $ask): Answer
    {
        $figures = AdFigures::for($ask);
        $today = BusinessTime::today()->toDateString();
        $places = CountriesSoldTo::in($ask->companies);
        $mayCompare = $ask->has(P::ENTERPRISE_VIEW_COMMERCE);
        $coverage = $this->accounts->coverage($ask->companies, 'ad_days', ...($mayCompare ? ['orders'] : []));
        $since = min([$today, ...array_filter(array_map(static fn (object $one): ?string => $one->dataset === 'orders' ? $one->from : null, $coverage))]);

        return Building::for($ask)
            ->block('coming', self::say('seasons.coming'), static fn (): ?Table => self::coming($places, $today))
            ->block('running', self::say('seasons.running'), static fn (): ?Timeline => self::running($ask, $today))
            ->block('past', self::say('seasons.past'), static fn (): ?Table => self::past($ask, $figures, $places, $since, $today), P::ENTERPRISE_VIEW_COMMERCE)
            ->block('weekdays', self::say('seasons.weekdays'), static fn (): ?Table => self::weekdays($figures, $since, $today), P::ENTERPRISE_VIEW_COMMERCE)
            ->answer($coverage, $mayCompare && CarbonImmutable::parse($since)->diffInDays($today) < 730 ? [self::say('seasons.few_years')] : [], self::say('seasons.method'));
    }

    /** @param  ?list<string>  $places */
    private static function coming(?array $places, string $today): ?Table
    {
        $these = array_values(array_filter(Seasons::between($today, CarbonImmutable::parse($today)->addDays(self::AHEAD)->toDateString(), $places), static fn (Season $one): bool => $one->to >= $today));

        return $these === [] ? null : new Table('coming', self::say('seasons.coming'), [
            new Column('name', self::say('columns.season'), Column::WORDS, true), new Column('from', self::say('columns.from'), Column::DAY, true), new Column('to', self::say('columns.to'), Column::DAY), new Column('where', self::say('columns.where')),
        ], array_map(static fn (Season $one): array => self::row($one->key.'-'.$one->from, ['name' => self::say('seasons.'.$one->key), 'from' => $one->from, 'to' => $one->to, 'where' => $one->countries === [] ? self::say('seasons.everywhere') : implode(', ', $one->countries)]), $these), all: count($these), says: self::say('seasons.coming_how'));
    }

    /** @param  ?list<string>  $places */
    private static function past(Ask $ask, AdFigures $figures, ?array $places, string $since, string $today): ?Table
    {
        $was = array_values(array_filter(Seasons::between($since, $today, $places), static fn (Season $one): bool => $one->from >= $since && $one->to < $today));
        $was = array_slice(array_reverse($was), 0, self::MOST);
        $rows = [];

        if ($was === []) {
            return null;
        }

        // Seasons lie close to each other and each is held against the weeks before it: the days are asked for once and put together for each.
        $begins = CarbonImmutable::parse(min(array_column($was, 'from')))->subDays(self::BEFORE)->toDateString();
        $by = self::byDay($figures, max($since, $begins), max(array_column($was, 'to')));

        foreach ($was as $one) {
            $from = CarbonImmutable::parse($one->from);
            [$first, $last] = [$from->subDays(self::BEFORE), $from->subDay()];
            $hasBefore = $first->toDateString() >= $since;
            $during = self::aDay($by, $one->from, $one->to, (int) $from->diffInDays($one->to) + 1);
            $before = $hasBefore ? self::aDay($by, $first->toDateString(), $last->toDateString(), self::BEFORE) : [];
            $moved = $hasBefore ? Pooled::moved($before['store_order_count'], $during['store_order_count']) : null;
            $rows[] = self::row($one->key.'-'.$one->from, [
                'name' => self::say('seasons.'.$one->key), 'from' => $one->from, 'to' => $one->to, 'orders' => $during['store_order_count'], 'sales' => $during['store_sales'], 'spend' => $during['ad_spend'],
                'against' => $moved !== null ? Unit::on(Metric::ok($moved), Unit::PERCENT) : ($hasBefore ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Metric::missing(Unavailable::INSUFFICIENT_HISTORY, self::say('seasons.too_short')->in('en'), self::say('seasons.too_short')->in('ar'))),
            ]);
        }

        return new Table('past', self::say('seasons.past'), [
            new Column('name', self::say('columns.season'), Column::WORDS, true), new Column('from', self::say('columns.from'), Column::DAY, true), new Column('to', self::say('columns.to'), Column::DAY), new Column('orders', self::say('columns.orders_a_day'), Column::FIGURE),
            new Column('against', self::say('columns.against_before'), Column::FIGURE, true), new Column('sales', self::say('columns.sales_a_day'), Column::FIGURE), new Column('spend', self::say('columns.spend_a_day'), Column::FIGURE),
        ], $rows, all: count($rows), says: self::say('seasons.past_how'));
    }

    /** @return array<string, array<string, Metric>> */
    private static function byDay(AdFigures $figures, string $from, string $to): array
    {
        $by = [];

        // An answer has so many lines and no more.
        for ($first = CarbonImmutable::parse($from); $first->toDateString() <= $to; $first = $first->addDays(self::AT_ONCE)) {
            $by += $figures->during($first->toDateString(), min($to, $first->addDays(self::AT_ONCE - 1)->toDateString()))->course([...self::SOLD, 'ad_spend']);
        }

        return $by;
    }

    /**
     * @param  array<string, array<string, Metric>>  $by
     * @return array<string, Metric>
     */
    private static function aDay(array $by, string $from, string $to, int $days): array
    {
        $these = array_values(array_filter($by, static fn (string $day): bool => $day >= $from && $day <= $to, ARRAY_FILTER_USE_KEY));

        return array_combine([...self::SOLD, 'ad_spend'], array_map(static fn (string $one): Metric => $these === [] ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Pooled::ratio(Pooled::sum(array_column($these, $one)), Metric::ok($days)), [...self::SOLD, 'ad_spend']));
    }

    /** Whole weeks of the chosen days, so that every day of the week is met as often as the others. */
    private static function weekdays(AdFigures $figures, string $since, string $today): ?Table
    {
        $last = CarbonImmutable::parse(min($figures->days()->endDate(), CarbonImmutable::parse($today)->subDay()->toDateString()));
        $first = CarbonImmutable::parse(max($figures->days()->startDate(), $since));
        $weeks = min(52, intdiv((int) $first->diffInDays($last) + 1, 7));

        if ($weeks < 2 || $first->greaterThan($last)) {
            return null;
        }

        $by = $figures->during($last->subDays($weeks * 7 - 1)->toDateString(), $last->toDateString())->course(self::SOLD);
        $rows = [];

        foreach (range(1, 7) as $weekday) {
            $these = array_filter($by, static fn (string $day): bool => CarbonImmutable::parse($day)->isoWeekday() === $weekday, ARRAY_FILTER_USE_KEY);
            $middle = static fn (string $one): Metric => $these === [] ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Pooled::ratio(Pooled::sum(array_map(static fn (array $of): Metric => $of[$one], array_values($these))), Metric::ok($weeks));
            $rows[] = self::row('weekday-'.$weekday, ['name' => self::say('weekdays.'.$weekday), 'orders' => $middle('store_order_count'), 'sales' => $middle('store_sales')]);
        }

        return new Table('weekdays', self::say('seasons.weekdays'), [
            new Column('name', self::say('columns.weekday'), Column::WORDS, true), new Column('orders', self::say('columns.orders_a_day'), Column::FIGURE, true), new Column('sales', self::say('columns.sales_a_day'), Column::FIGURE, true),
        ], $rows, all: 7, says: self::say('seasons.weekdays_how', ['n' => $weeks]));
    }

    private static function running(Ask $ask, string $today): ?Timeline
    {
        $until = CarbonImmutable::parse($today)->addDays(60)->toDateString();
        $rows = DB::table('fabric_campaigns')->whereIn('legal_entity_id', $ask->companies)->whereNull('gone_at')->where('level', 'campaign')->whereNotIn('state', ['ended', 'refused'])
            ->where(static fn (object $any): object => $any->whereBetween('starts_on', [$today, $until])->orWhereBetween('ends_on', [$today, $until]))->orderBy('id')->limit(100)->get(['name', 'key', 'starts_on', 'ends_on']);
        $entries = [];

        foreach ($rows as $one) {
            /** @var stdClass $one */
            foreach (['starts' => $one->starts_on, 'ends' => $one->ends_on] as $what => $day) {
                if ($day !== null && $day >= $today && $day <= $until) {
                    $entries[] = ['at' => $day, 'title' => self::say('seasons.'.$what, ['name' => $one->name ?? $one->key]), 'says' => null, 'tone' => null, 'source' => null, 'link' => null];
                }
            }
        }

        usort($entries, static fn (array $one, array $other): int => $one['at'] <=> $other['at']);

        return $entries === [] ? null : new Timeline('running', self::say('seasons.running'), array_slice($entries, 0, 30), self::say('seasons.running_how'));
    }
}
