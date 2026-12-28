<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\CostRules;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Technology\DayRates;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Told;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Technology\Idle;
use App\Domain\Intelligence\Technology\IdleResources;
use App\Domain\Intelligence\Technology\Rented;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseCostRule;
use App\Models\FabricResource;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What clouds and hosting cost: by service, project and label, what no label explains, against a budget, and what lies idle. */
final class CloudsView implements OffersItsOwn, View
{
    use OfTechnology;

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly Costs $costs, private readonly AnomalyDetector $jumps) {}

    public function definition(): ViewDefinition
    {
        return self::defined('clouds', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.05', 'D07.06', 'D07.19'], ['cost_lines', 'usage_days', 'resources']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('course', self::say('blocks.course'), fn (): ?Course => $this->course($ask, $companies))
            ->block('by_service', self::say('blocks.by_service'), fn (): ?Table => $this->byService($ask, $companies))
            ->block('whose', self::say('blocks.whose'), fn (): ?Table => $this->whoseCosts($ask, $companies))
            ->block('labels', self::say('blocks.labels'), fn (): ?Table => $this->labels($ask, $companies))
            ->block('budgets', self::say('blocks.budgets'), fn (): ?Table => $this->budgets($ask, $companies), P::TARGETS_VIEW)
            ->block('idle', self::say('blocks.idle'), fn (): ?Table => $this->idle($ask, $companies))
            ->block('rented', self::say('blocks.rented'), fn (): ?Table => $this->rented($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'cost_lines'))
            ->answer(self::coverage($ask, ['cost_lines', 'resources', 'usage_days']), method: self::say('clouds.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        $of = function (LegalEntity $company, DateRange $days) use ($ask): array {
            $currency = $this->currency($ask, $company);
            $all = $this->its($ask, $company, $days, $currency);
            $whole = $this->costs->sum($company, $days, $all, $currency);
            $credits = $this->costs->sum($company, $days, $all === null ? null : array_filter($all, static fn (CostPart $one): bool => in_array($one->kind, ['credit', 'refund'], true)), $currency);
            $of = $this->costs->sum($company, $days, $all === null ? null : array_filter($all, static fn (CostPart $one): bool => $one->project === null), $currency);
            $idle = IdleResources::between($this->idleOf($company, $days)['idle'], $currency);

            return ['cost' => $whole, 'credits' => $credits] + (self::project($ask) !== null ? [] : [
                'nobodys' => $of,
                'nobodys_share' => self::share($of, $whole),
                'could_save' => $idle === null ? (Rentals::of((int) $company->id)->isEmpty() ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::zero($currency))) : self::asAQuestion($idle),
            ]);
        };
        $one = count($companies) === 1 ? $companies[array_key_first($companies)] : null;

        return self::glance('clouds', $companies, array_map(static fn (LegalEntity $company): array => $of($company, $ask->days), $companies), $one !== null && $ask->against !== null && self::isReadFor($one, 'cost_lines', $ask->against) ? array_diff_key($of($one, $ask->against), ['could_save' => 0]) : [], bad: ['cost', 'nobodys', 'nobodys_share', 'could_save']);
    }

    /** What seems idle may be needed, however sure its price is. */
    private static function asAQuestion(Metric $idle): Metric
    {
        [$en, $ar] = array_map(static fn (string $locale): string => (string) __('enterprise_tech.untold.could_save', locale: $locale), ['en', 'ar']);

        return $idle->low instanceof Money && $idle->high instanceof Money ? Metric::range($idle->low, $idle->high, $en.' '.$idle->basis, basisAr: $ar.' '.$idle->basisAr) : $idle->doubted($en, $ar);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function course(Ask $ask, array $companies): ?Course
    {
        $company = $companies[array_key_first($companies)];
        $currency = $this->currency($ask, $company);
        $days = $ask->isAboutOne() ? $this->byDay($company, $ask->days, $currency) : null;

        if ($days === null || count($days) < 2) {
            return null;
        }

        return new Course('course', self::say('blocks.course'), 'day', array_keys($days), [['key' => 'cost', 'title' => self::say('columns.cost'), 'values' => array_map(static fn (?BigDecimal $one): Metric => $one === null ? Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE) : Metric::ok(Money::of($one, $currency)), array_values($days))]],
            array_map(static fn (Anomaly $one): array => ['day' => $one->bucket, 'said' => self::say('clouds.jump'), 'link' => null], $this->unusual($days)), says: self::say('clouds.course_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function byService(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->currency($ask, $company);
            $whole = $this->costs->sum($company, $ask->days, $all = $this->its($ask, $company, $ask->days, $currency), $currency);
            $before = $ask->against === null ? [] : CostFigures::by($this->its($ask, $company, $ask->against, $currency) ?? [], static fn (CostPart $one): string => $one->source.'|'.$one->service);

            foreach (CostFigures::by($all ?? [], static fn (CostPart $one): string => $one->source.'|'.$one->service) as $key => $parts) {
                $sum = $this->costs->sum($company, $ask->days, $parts, $currency, $parts[0]->source);
                $isReadBefore = $ask->against !== null && self::isReadFor($company, 'cost_lines', $ask->against, $parts[0]->source);
                $rows[] = ['worth' => $sum->money(), 'row' => self::row('service-'.$id.'-'.md5($key), ['company' => self::whose($company), 'service_name' => self::named($parts[0]->service), 'source' => self::named(self::sources($ask)[$parts[0]->source] ?? ''), 'category' => self::say('categories.'.$parts[0]->category), 'cost' => $sum,
                    'before' => $isReadBefore && isset($before[$key]) ? CostFigures::sum($before[$key], $currency) : Metric::unavailable($ask->against === null ? Unavailable::DATA_NOT_AVAILABLE : ($isReadBefore ? Unavailable::NO_ACTIVITY : Unavailable::BEFORE_COVERAGE)), 'share' => self::share($sum, $whole)])];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $a['worth'] === null || $b['worth'] === null ? ($a['worth'] === null) <=> ($b['worth'] === null) : ($a['worth']->currency === $b['worth']->currency ? $b['worth']->compareTo($a['worth']) : $a['worth']->currency <=> $b['worth']->currency));

        return self::table($ask, 'by_service', [self::whoseColumn($ask), self::column('service_name', isMain: true), self::column('source'), self::column('category'), self::column('cost', Column::FIGURE, true), self::column('before', Column::FIGURE), self::column('share', Column::FIGURE)], array_column($rows, 'row'));
    }

    /**
     * Whose the costs are, and by whose word.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function whoseCosts(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach (self::project($ask) === null ? $companies : [] as $id => $company) {
            $currency = $this->currency($ask, $company);
            $by = CostFigures::by($this->costs->of($company, $ask->days, $currency) ?? [], static fn (CostPart $one): string => ($one->project ?? 0).'|'.$one->how);
            uksort($by, static fn (string $a, string $b): int => [(int) $a === 0, (int) $a, $a] <=> [(int) $b === 0, (int) $b, $b]);

            foreach ($by as $key => $parts) {
                $project = $parts[0]->project;
                $rows[] = self::row("whose-{$id}-{$key}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'known_by' => self::say('clouds.'.($project === null ? 'nobodys' : $parts[0]->how)), 'cost' => $this->costs->sum($company, $ask->days, $parts, $currency)], tone: $project === null ? Block::WATCH : null);
            }
        }

        return self::table($ask->onPage(1), 'whose', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('known_by'), self::column('cost', Column::FIGURE, true)], $rows, self::say('clouds.whose_how'));
    }

    /**
     * Marks that costs of nobody carry: what a rule could be written about.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function labels(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach (self::project($ask) === null ? $companies : [] as $id => $company) {
            $known = array_filter(array_map(static fn (EnterpriseCostRule $one): ?string => $one->tag === null ? null : $one->tag.'='.$one->value, CostRules::labels($id, $ask->days)));
            $told = Told::rows(ToldSources::COST_LINES, $id, $ask->days)?->whereNull('f.project_key')->crossJoin(DB::raw('lateral jsonb_each_text(f.tags) as mark'))->selectRaw('mark.key as tag, mark.value as value, f.currency, sum(f.amount) as amount')->groupByRaw('1, 2, 3')->orderByRaw('sum(f.amount) desc, 1, 2')->limit(50)->get() ?? [];

            foreach ($told as $one) {
                $isKnown = in_array($one->tag.'='.$one->value, $known, true);
                $rows[] = self::row('label-'.$id.'-'.md5($one->tag.'='.$one->value.$one->currency), ['company' => self::whose($company), 'label' => self::named($one->tag.' = '.$one->value), 'cost' => self::money($one->amount, $one->currency), 'known_by' => self::say('clouds.'.($isKnown ? 'label' : 'unexplained'))], tone: $isKnown ? null : Block::WATCH);
            }
        }

        return self::table($ask->onPage(1), 'labels', [self::whoseColumn($ask), self::column('label', isMain: true), self::column('cost', Column::FIGURE, true), self::column('known_by')], $rows, self::say('clouds.labels_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function budgets(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach (self::project($ask) === null ? $companies : [] as $id => $company) {
            $books = EntityBooks::verifiedCompanies($company);

            foreach (PlansInForce::of([$id => $books], $ask->days->startDate(), $ask->days->endDate()) as $one) {
                foreach ($one->subject->measure === 'service_cost' && $one->subject->scope === BudgetScope::COMPANY ? array_slice($one->within($ask->days->startDate(), $ask->days->endDate()), 0, 24) : [] as $its) {
                    $until = min($its->end, now()->toDateString());
                    $spent = $until < $its->start ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::figures($ask, $company, ['service_cost'], $one->currency, DateRange::of($its->start, $until))['service_cost'];
                    $plan = self::money($its->amount, $one->currency);
                    $rows[] = self::row('budget-'.$one->key.'-'.$its->start, ['company' => self::whose($company), 'from' => $its->start, 'to' => $its->end, 'budget' => $plan, 'cost' => $spent, 'share' => self::share($spent, $plan)],
                        $one->version === null ? '/budgets' : '/enterprise/budgets/'.$one->version.'?entity='.$id, $spent->money() !== null && $spent->money()->compareTo($plan->money()) > 0 ? Block::ACT : null);
                }
            }
        }

        return self::table($ask->onPage(1), 'budgets', [self::whoseColumn($ask), self::column('from', Column::DAY, true), self::column('to', Column::DAY), self::column('budget', Column::FIGURE), self::column('cost', Column::FIGURE), self::column('share', Column::FIGURE)], $rows, self::say('clouds.budgets_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function idle(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $rented = Rentals::of($id)->keyBy('id');

            foreach ($this->idleOf($company, $ask->days)['idle'] as $one) {
                $its = $rented[(int) $one->what->key];
                $project = Projects::of($id)->meant((int) $its->connect_source_id, $its->project_key);

                if (self::project($ask) === null || $project === self::project($ask)) {
                    $with = $one->why === Idle::TWICE ? ['other' => self::named(self::sources($ask)[$rented[(int) $one->evidence['other']]->connect_source_id] ?? '')] : $one->evidence;
                    $rows[] = self::row('idle-'.$one->what->key.'-'.$one->why, ['company' => self::whose($company), 'name' => self::named($one->what->name), 'kind' => self::say('kinds.'.$one->what->kind), 'seems' => self::say('idle.'.$one->why, $with), 'a_month' => $one->aMonth, 'project' => self::projectNamed($id, $project)], tone: Block::WATCH);
                }
            }
        }

        return self::table($ask, 'idle', [self::whoseColumn($ask), self::column('name', isMain: true), self::column('kind'), self::column('seems'), self::column('a_month', Column::FIGURE, true), self::column('project')], $rows, self::say('clouds.idle_how'));
    }

    /**
     * What is rented, by kind.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function rented(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $its = Rentals::of($id)->filter(static fn (FabricResource $one): bool => ! in_array($one->kind, ['repository', 'app'], true) && (self::project($ask) === null || Projects::of($id)->meant((int) $one->connect_source_id, $one->project_key) === self::project($ask)));

            foreach ($its->groupBy(static fn (FabricResource $one): string => $one->kind.'|'.trim((string) $one->currency)) as $key => $same) {
                [$kind, $currency] = explode('|', $key);
                $sum = self::money($currency === '' ? null : $same->reduce(static fn (string $all, FabricResource $one): string => bcadd($all, (string) ($one->price_month ?? 0), 6), '0'), $currency);
                $without = $same->whereNull('price_month')->count();
                $rows[] = self::row("rented-{$id}-{$key}", ['company' => self::whose($company), 'kind' => self::say('kinds.'.$kind), 'number' => Metric::ok($same->count()), 'cpu' => self::number($same->whereNotNull('cpu')->isEmpty() ? null : (int) $same->sum('cpu')), 'disk_gb' => self::number($same->whereNotNull('disk_gb')->isEmpty() ? null : (int) $same->sum('disk_gb')),
                    'a_month' => $without === 0 || ! $sum->isAvailable() ? $sum : $sum->doubted((string) __('enterprise_tech.untold.rent', ['n' => $without], 'en'), (string) __('enterprise_tech.untold.rent', ['n' => $without], 'ar'))]);
            }
        }

        return self::table($ask->onPage(1), 'rented', [self::whoseColumn($ask), self::column('kind', isMain: true), self::column('number', Column::FIGURE, true), self::column('cpu', Column::FIGURE), self::column('disk_gb', Column::FIGURE), self::column('a_month', Column::FIGURE)], $rows, self::say('clouds.rented_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach (self::project($ask) === null ? $companies : [] as $id => $company) {
            $currency = $this->currency($ask, $company);
            $days = $this->byDay($company, $ask->days, $currency);

            foreach (array_slice($days === null ? [] : array_filter($this->unusual($days), static fn (Anomaly $one): bool => $one->direction === Anomaly::HIGH), 0, 3) as $one) {
                $said[] = ['said' => self::say('clouds.look.jump', ['day' => $one->bucket, 'amount' => self::inWords(Metric::ok(Money::of($one->observed, $currency))), 'usual' => self::inWords(Metric::ok(Money::of($one->expected, $currency)))]), 'tone' => Block::WATCH, 'link' => null];
            }

            $unwatched = count($this->idleOf($company, $ask->days)['not_watched']);
            $unwatched > 0 && $said[] = ['said' => self::say('clouds.look.not_watched', ['n' => $unwatched, 'days' => IdleResources::LEAST_DAYS]), 'tone' => Block::UNKNOWN, 'link' => null];

            foreach (self::toldTwice($id, $ask->days) as $one) {
                $names = implode(', ', array_map(static fn (int $its): string => self::sources($ask)[$its] ?? '', $one['sources']));
                $said[] = ['said' => self::say('clouds.look.told_twice', ['n' => $one['many'], 'names' => $names, 'amount' => self::inWords(self::money($one['amount'], $one['currency']))]), 'tone' => Block::WATCH, 'link' => '/enterprise/authority?entity='.$id];
            }

            foreach ($this->costs->of($company, $ask->days, $currency) ?? [] as $one) {
                if ($one->amount === null) {
                    $said['no rate '.$one->currency] = ['said' => self::say('clouds.look.no_rate', ['currency' => $one->currency]), 'tone' => Block::UNKNOWN, 'link' => null];
                }
            }
        }

        return self::sentences('look_at', array_values($said));
    }

    /**
     * Charges of one day for one service and one amount that more than one source tells of. They may be one, and then all but
     * one of them is too much in every sum here.
     *
     * @return list<array{sources: list<int>, currency: string, many: int, amount: string}> by who tells of them; the amount is what would be too much
     */
    private static function toldTwice(int $company, DateRange $days): array
    {
        $same = Told::rows(ToldSources::COST_LINES, $company, $days)?->where('f.amount', '>', 0)->groupByRaw('f.on_day, lower(btrim(f.service)), f.amount, f.currency')->havingRaw('count(distinct f.connect_source_id) > 1')
            ->selectRaw("string_agg(distinct f.connect_source_id::text, ',') as sources, trim(f.currency) as currency, f.amount * (count(distinct f.connect_source_id) - 1) as amount");

        return $same === null ? [] : DB::query()->fromSub($same, 'one')->groupBy('sources', 'currency')->orderBy('sources')->orderBy('currency')->selectRaw('sources, currency, count(*) as many, sum(amount) as amount')->get()
            ->map(static fn (object $one): array => ['sources' => array_map(intval(...), explode(',', $one->sources)), 'currency' => $one->currency, 'many' => (int) $one->many, 'amount' => (string) $one->amount])->all();
    }

    private function currency(Ask $ask, LegalEntity $company): string
    {
        $told = $ask->currency === null ? (Costs::currencies((int) $company->id, $ask->days) ?? []) : [];

        return $ask->currency ?? (count($told) === 1 ? $told[0] : FigureNow::currencyOf($company));
    }

    /** @return list<CostPart>|null those of the project that is asked about, or all */
    private function its(Ask $ask, LegalEntity $company, DateRange $days, string $currency): ?array
    {
        $all = $this->costs->of($company, $days, $currency);

        return $all === null || self::project($ask) === null ? $all : array_values(array_filter($all, static fn (CostPart $one): bool => $one->project === self::project($ask)));
    }

    /** @return array{idle: list<Idle>, not_watched: list<Rented>} */
    private function idleOf(LegalEntity $company, DateRange $days): array
    {
        // Whether something is idle is asked of the last month, however short the days are that a reader looks at.
        $end = min($days->endDate(), now()->toDateString());

        return ReadOnce::of("idle of company {$company->id} until {$end}", static fn (): array => IdleResources::among(Rentals::seen((int) $company->id, DateRange::of(CarbonImmutable::parse($end)->subDays(29)->toDateString(), $end))));
    }

    /** @return array<string, ?BigDecimal>|null what each day cost, credits and taxes left out: they come at once and are no jump */
    private function byDay(LegalEntity $company, DateRange $days, string $currency): ?array
    {
        return ReadOnce::of("costs by day of company {$company->id} in {$currency} ".$days->key(), function () use ($company, $days, $currency): ?array {
            $rows = Told::rows(ToldSources::COST_LINES, (int) $company->id, $days)?->where('f.kind', 'usage')->selectRaw('f.on_day::text as on_day, f.currency, sum(f.amount) as amount')->groupBy('f.on_day', 'f.currency')->orderBy('f.on_day')->get();

            if ($rows === null || $rows->isEmpty()) {
                return null;
            }

            $found = [];

            for ($day = CarbonImmutable::parse($rows->first()->on_day), $last = $rows->last()->on_day; $day->toDateString() <= $last; $day = $day->addDay()) {
                $found[$day->toDateString()] = BigDecimal::zero();
            }

            $exchange = app(DayRates::class);

            foreach ($rows as $one) {
                $amount = $exchange->turn($company, (string) $one->amount, trim($one->currency), $currency, $one->on_day);
                $found[$one->on_day] = $amount === null || $found[$one->on_day] === null ? null : $found[$one->on_day]->plus($amount);
            }

            return $found;
        });
    }

    /**
     * @param  array<string, ?BigDecimal>  $days
     * @return list<Anomaly>
     */
    private function unusual(array $days): array
    {
        return in_array(null, $days, true) ? [] : $this->jumps->scan(Series::of($days), 'day');
    }
}
