<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\WhatIf\Coming\Coming;
use App\Domain\Enterprise\WhatIf\Coming\ForecastFigure;
use App\Domain\Enterprise\WhatIf\Coming\MayCome;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Intelligence\Forecast\AheadTold;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseForecast;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/** What may come of the figures of one area: the next weeks or months with their range, how often it was right, and what it does not say. */
abstract class TellsWhatMayCome implements View
{
    /** Finished periods that stand before what may come. */
    private const int BEFORE = 26;

    private const int CAME = 12;

    public function __construct(protected readonly MayCome $may, protected readonly Calibrations $calibrations) {}

    /** The area it is of. */
    abstract protected function area(): string;

    /** @return list<string> the requirements it answers */
    abstract protected function answers(): array;

    /** @return list<string> */
    abstract protected function datasets(): array;

    /** The question of the what-if it leads to. */
    abstract protected function question(): string;

    /** @return list<string> the rights beside that of its area */
    protected function needs(): array
    {
        return [];
    }

    protected function takesSeveral(): bool
    {
        return true;
    }

    public function definition(): ViewDefinition
    {
        return new ViewDefinition($this->area().'.ahead', $this->area(), Page::word('coming.of.'.$this->area().'.title'), Page::word('coming.of.'.$this->area().'.about'), $this->needs(), $this->answers(), $this->datasets(), isOfDays: false, takesSeveral: $this->takesSeveral());
    }

    public function answer(Ask $ask): Answer
    {
        $all = $this->comings($ask);
        $open = array_filter($all, static fn (Coming $one): bool => $one->history !== []);
        $kept = $this->kept($ask, array_keys($open));
        $building = Building::for($ask);

        if ($open === []) {
            return $building->block('ways', Page::word('blocks.leads'), fn (): Leads => $this->waysOn($ask))->answer($this->coverageOf($ask), [Page::word('coming.nothing')], Page::word('coming.method'), state: Answer::UNAVAILABLE);
        }

        $building->block('at_a_glance', Page::word('coming.blocks.at_a_glance'), static fn (): Figures => new Figures('at_a_glance', Page::word('coming.blocks.at_a_glance'), array_values(array_map(self::tile(...), $open))));

        foreach (array_slice(array_filter($open, static fn (Coming $one): bool => $one->told->isOffered()), 0, 3, true) as $key => $one) {
            $building->block('course_'.$key, self::nameOfIts($one), static fn (): Course => self::course($key, $one));
        }

        foreach ($this->more($ask) as $key => $make) {
            $building->block($key, Page::word('coming.blocks.'.$key), $make);
        }

        return $building
            ->block('how_sure', Page::word('coming.blocks.how_sure'), fn (): Table => $this->howSure($open, $kept))
            ->block('came', Page::word('coming.blocks.came'), static fn (): ?Table => self::came($open, $kept))
            ->block('to_know', Page::word('blocks.to_know'), fn (): Sentences => $this->toKnow($ask, $open))
            ->block('ways', Page::word('blocks.leads'), fn (): Leads => $this->waysOn($ask))
            ->answer($this->coverageOf($ask), method: Page::word('coming.method'));
    }

    /** @return array<string, Coming> */
    protected function comings(Ask $ask): array
    {
        $of = AdFigures::for($ask);
        $found = [];

        foreach (ForecastFigure::of($this->area()) as $key => $figure) {
            // What rests on a right this reader lacks is not worked out for them, and the sentences below name none of it.
            if ($ask->reader->firstMissing($figure->needs()) === null) {
                $found[$key] = $this->may->of($figure, $of);
            }
        }

        return $found;
    }

    /** @return array<string, \Closure(): ?Block> further blocks of an area */
    protected function more(Ask $ask): array
    {
        return [];
    }

    /** @return list<Covered> */
    abstract protected function coverageOf(Ask $ask): array;

    protected static function nameOfIts(Coming $one): Said
    {
        return $one->figure->name ?? Page::word('coming.figures.'.$one->figure->key);
    }

    /** The next period with its range, or why nothing is told of it. */
    protected static function nextOf(Coming $one): Metric
    {
        $next = $one->told->next();

        if ($next === null) {
            $why = self::whyNot($one->told);

            return Metric::missing($one->told->state === AheadTold::TOO_SHORT ? Unavailable::INSUFFICIENT_HISTORY : Unavailable::DATA_NOT_AVAILABLE, $why->in('en'), $why->in('ar'));
        }

        return self::ranged($one, $next['value'], $next['lower'], $next['upper']);
    }

    protected static function whyNot(AheadTold $told): Said
    {
        return Page::word('coming.states.'.$told->state, ['needs' => $told->needs, 'has' => $told->has]);
    }

    protected static function ranged(Coming $one, BigDecimal|string $value, BigDecimal|string|null $lower, BigDecimal|string|null $upper): Metric
    {
        $basis = ['en' => (string) __('enterprise_whatif.coming.basis', locale: 'en'), 'ar' => (string) __('enterprise_whatif.coming.basis', locale: 'ar')];
        $of = static function (BigDecimal|string $number) use ($one): Money|BigDecimal {
            $number = BigDecimal::of($number);

            return $one->figure->unit === ForecastFigure::MONEY
                ? Money::of($number->toScale(CurrencyPrecision::for((string) $one->currency), RoundingMode::HalfUp), (string) $one->currency)
                : $number->toScale($one->figure->unit === null ? 0 : 2, RoundingMode::HalfUp);
        };
        $told = $lower === null || $upper === null ? Metric::estimated($of($value), $basis['en'], basisAr: $basis['ar']) : Metric::range($of($lower), $of($upper), $basis['en'], basisAr: $basis['ar']);

        return $one->figure->unit === null || $one->figure->unit === ForecastFigure::MONEY ? $told : Unit::on($told, $one->figure->unit);
    }

    protected static function inItsUnit(Coming $one, string $value): Metric
    {
        $number = BigDecimal::of($value);
        $told = $one->figure->unit === ForecastFigure::MONEY ? Metric::ok(Money::of($number->toScale(CurrencyPrecision::for((string) $one->currency), RoundingMode::HalfUp), (string) $one->currency)) : Metric::ok($number->toScale($one->figure->unit === null ? 0 : 2, RoundingMode::HalfUp));

        return $one->figure->unit === null || $one->figure->unit === ForecastFigure::MONEY ? $told : Unit::on($told, $one->figure->unit);
    }

    private static function tile(Coming $one): Tile
    {
        $last = array_key_last($one->history);

        return new Tile($one->figure->key, self::nameOfIts($one), self::nextOf($one), self::inItsUnit($one, $one->history[$last]), isMoreBetter: $one->figure->isMoreBetter, says: Page::word('coming.next_'.$one->figure->grain));
    }

    private static function course(string $key, Coming $one): Course
    {
        $before = array_slice($one->history, -self::BEFORE, null, true);
        $none = static fn (): Metric => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_whatif.coming.not_of_this_time', locale: 'en'), (string) __('enterprise_whatif.coming.not_of_this_time', locale: 'ar'));
        $came = array_values(array_map(static fn (string $value): Metric => self::inItsUnit($one, $value), $before));
        $ahead = array_map(static fn (array $point): Metric => self::ranged($one, $point['value'], null, null), $one->told->points);

        return new Course('course_'.$key, self::nameOfIts($one), $one->figure->grain, [...array_map(strval(...), array_keys($before)), ...array_map(static fn (array $point): string => substr($point['bucket'], 0, 10), $one->told->points)], [
            ['key' => 'was', 'title' => Page::word('coming.was'), 'values' => [...$came, ...array_map($none, $ahead)]], ['key' => 'may_come', 'title' => Page::word('coming.may_come'), 'values' => [...array_map($none, $came), ...$ahead]],
        ], band: [...array_map(static fn (): array => ['low' => null, 'high' => null], $came), ...array_map(static fn (array $point): array => ['low' => $point['lower'] === null ? null : (string) $point['lower'], 'high' => $point['upper'] === null ? null : (string) $point['upper']], $one->told->points)]);
    }

    /**
     * @param  array<string, Coming>  $all
     * @param  Collection<int, EnterpriseForecast>  $kept
     */
    private function howSure(array $all, Collection $kept): Table
    {
        return new Table('how_sure', Page::word('coming.blocks.how_sure'), [
            new Column('figure', Page::word('columns.line'), Column::WORDS, true), new Column('state', Page::word('coming.columns.state'), Column::STATE, true), new Column('method', Page::word('coming.columns.method')),
            new Column('error', Page::word('coming.columns.error'), Column::FIGURE, true), new Column('simple', Page::word('coming.columns.simple'), Column::FIGURE), new Column('periods', Page::word('coming.columns.periods'), Column::FIGURE), new Column('inside', Page::word('coming.columns.inside')),
        ], array_values(array_map(function (Coming $one) use ($kept): array {
            $its = $kept->where('figure', $one->figure->key)->filter(static fn (EnterpriseForecast $of): bool => $of->wasInside() !== null);
            $label = $one->told->method === null ? null : ForecastMethod::label($one->told->method);

            return ['key' => $one->figure->key, 'link' => null, 'tone' => null, 'cells' => array_filter([
                'figure' => self::nameOfIts($one), 'state' => Column::state(Page::word('coming.told.'.$one->told->state), $one->told->isOffered() ? null : Block::UNKNOWN), 'method' => $label,
                'error' => $one->told->error === null ? null : self::inItsUnit($one, $one->told->error), 'simple' => $one->told->simpleError === null ? null : self::inItsUnit($one, $one->told->simpleError), 'periods' => Metric::ok(count($one->history)),
                'inside' => $its->isEmpty() ? null : Page::word('coming.inside', ['n' => $its->filter(static fn (EnterpriseForecast $of): bool => $of->wasInside() === true)->count(), 'of' => $its->count()]),
            ])];
        }, $all)), says: Page::word('coming.how_sure_says'));
    }

    /**
     * @param  array<string, Coming>  $all
     * @param  Collection<int, EnterpriseForecast>  $kept
     */
    private static function came(array $all, Collection $kept): ?Table
    {
        $these = $kept->whereNotNull('came')->take(self::CAME)->values();

        return $these->isEmpty() ? null : new Table('came', Page::word('coming.blocks.came'), [
            new Column('figure', Page::word('columns.line'), Column::WORDS, true), new Column('from', Page::word('coming.columns.from'), Column::DAY, true), new Column('told', Page::word('coming.may_come'), Column::FIGURE, true),
            new Column('came', Page::word('columns.came'), Column::FIGURE, true), new Column('inside', Page::word('coming.columns.in_range'), Column::STATE), new Column('method', Page::word('coming.columns.method')),
        ], $these->map(static function (EnterpriseForecast $one) use ($all): array {
            $of = $all[$one->figure];
            $is = $one->wasInside();

            return ['key' => 'f'.$one->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
                'figure' => self::nameOfIts($of), 'from' => $one->starts_on->toDateString(), 'told' => self::ranged($of, $one->value, $one->lower, $one->upper), 'came' => self::inItsUnit($of, $one->came),
                'inside' => $is === null ? null : Column::state(Page::word($is ? 'inside.yes' : (bccomp($one->came, $one->value, 6) > 0 ? 'inside.above' : 'inside.below')), $is ? null : Block::WATCH), 'method' => ForecastMethod::label($one->method),
            ])];
        })->all());
    }

    /** @return Collection<int, EnterpriseForecast> the last first */
    private function kept(Ask $ask, array $figures): Collection
    {
        // One company's word is not another's, and of several together nobody ever said one.
        return ! $ask->isAboutOne() || $figures === [] ? new Collection : EnterpriseForecast::query()->where('legal_entity_id', $ask->companies[0])->whereIn('figure', $figures)
            ->when($ask->currency !== null, static fn ($these) => $these->where(static fn ($its) => $its->whereNull('currency')->orWhere('currency', $ask->currency)))->orderByDesc('starts_on')->orderBy('figure')->limit(200)->get();
    }

    /** @param  array<string, Coming>  $all */
    private function toKnow(Ask $ask, array $all): Sentences
    {
        $said = [];

        foreach ($all as $key => $one) {
            $moon = $one->told->moon;
            $what = self::nameOfIts($one);

            if ($moon !== null) {
                $said[] = ['said' => Page::word($moon['factor'] === null ? 'coming.moon_seen' : 'coming.moon_taken', ['what' => $what, 'season' => Said::of('enterprise_marketing.seasons.'.$moon['key']), 'n' => $moon['seen']]), 'tone' => $moon['factor'] === null ? Block::WATCH : null, 'link' => null];
            }

            if ($ask->isAboutOne() && $this->calibrations->isLessSure($ask->companies[0], 'forecast:'.$key)) {
                $said[] = ['said' => Page::word('coming.less_sure', ['what' => $what]), 'tone' => Block::WATCH, 'link' => null];
            }
        }

        return new Sentences('to_know', Page::word('blocks.to_know'), [...$said, ['said' => Page::word('coming.if_it_goes_on'), 'tone' => null, 'link' => null]]);
    }

    protected function waysOn(Ask $ask): Leads
    {
        return new Leads('ways', Page::word('blocks.leads'), [[
            'key' => 'what_if', 'title' => Page::word('questions.'.$this->question()), 'says' => Page::word('about.'.$this->question()), 'link' => '/what-if?model='.$this->question().'&companies='.implode(',', $ask->companies),
        ]]);
    }
}
