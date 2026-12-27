<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Technology\ProjectPlans;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Subscriptions;
use App\Domain\Enterprise\Technology\Watched;
use App\Domain\Enterprise\Technology\WatchedService;
use App\Domain\Enterprise\Technology\Work;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Technology\Subscribed;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Every project in one line: who subscribes, what it brings by the month, what it costs, whether it is up and how far its plan is. */
final class ProjectsView implements OffersItsOwn, View
{
    use OfTechnology;

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly Costs $costs, private readonly Watched $watched, private readonly Work $work) {}

    public function definition(): ViewDefinition
    {
        return self::defined('projects', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.07', 'S10.1.1'], ['subscriptions', 'cost_lines', 'service_checks', 'work_items', 'usage_days', 'incidents']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('projects', self::say('blocks.projects'), fn (): ?Table => $this->projects($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('ways', self::say('blocks.ways'), static fn (): Leads => new Leads('ways', self::say('blocks.ways'), array_map(static fn (string $one): array => ['key' => $one, 'title' => self::say($one.'.title'), 'says' => self::say($one.'.about'), 'link' => self::page($one, $ask->companies[0])], ['recurring'])))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'subscriptions'))
            ->answer(self::coverage($ask, ['subscriptions', 'cost_lines', 'service_checks', 'work_items']), method: self::say('projects.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('projects', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $told = $this->subscribed->figures($company, $ask->days, $currency, self::project($ask));
            $services = $this->watched->of($company, $ask->days);
            $its = $services === null ? null : array_filter($services, static fn (WatchedService $one): bool => self::project($ask) === null || $one->project === self::project($ask));

            return ['monthly' => $told['monthly'], 'subscribers' => $told['subscribers'], 'cost' => $this->cost($ask, $company, $currency, self::project($ask)), 'uptime' => self::uptime($its), 'watched' => self::watched($its)];
        }, $companies), good: ['monthly', 'subscribers', 'uptime', 'watched'], bad: ['cost']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function projects(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $names = self::project($ask) === null ? Projects::of($id)->names : array_intersect_key(Projects::of($id)->names, [self::project($ask) => true]);
            $services = $this->watched->of($company, $ask->days);
            $work = $this->work->done($company, $ask->days);
            $progress = $this->work->progress($company, ProjectPlans::holding([$id]));

            foreach (array_keys($names) as $project) {
                $told = $this->subscribed->figures($company, $ask->days, $currency, $project);
                $its = $services === null ? [] : array_filter($services, static fn (WatchedService $one): bool => $one->project === $project);
                [$service, $tone] = self::state($its);
                $rows[] = self::row("project-{$id}-{$project}", [
                    'company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'monthly' => $told['monthly'], 'subscribers' => $told['subscribers'], 'cost' => $this->cost($ask, $company, $currency, $project), 'service' => Column::state($service, $tone), 'uptime' => self::uptime($its),
                    'plan' => Unit::on(($progress[$project] ?? null)?->share ?? Metric::missing(Unavailable::NO_TARGET_SET, (string) __('enterprise_tech.untold.no_plan', locale: 'en'), (string) __('enterprise_tech.untold.no_plan', locale: 'ar')), Unit::PERCENT),
                    'merged' => isset($work[$project]) ? Metric::ok($work[$project]['merged']) : Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT),
                ], self::page('projects', $id, ['project' => $project]), $tone === Block::ACT ? Block::ACT : null);
            }
        }

        return self::table($ask, 'projects', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('monthly', Column::FIGURE, true), self::column('subscribers', Column::FIGURE), self::column('cost', Column::FIGURE), self::column('service', Column::STATE),
            self::column('uptime', Column::FIGURE), self::column('plan', Column::FIGURE), self::column('merged', Column::FIGURE)], $rows, self::say('projects.how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);

            foreach ($this->watched->of($company, $ask->days) ?? [] as $one) {
                if (self::project($ask) !== null && $one->project !== self::project($ask)) {
                    continue;
                }

                $one->down > 0 && $said[] = ['said' => self::say('look.down', ['name' => $one->name, 'minutes' => intdiv($one->down + 59, 60)]), 'tone' => Block::ACT, 'link' => null];
                $one->down === 0 && $one->watched < $one->whole && $said[] = ['said' => self::say('look.not_watched', ['name' => $one->name, 'hours' => intdiv($one->whole - $one->watched + 1800, 3600)]), 'tone' => Block::UNKNOWN, 'link' => null];
            }

            // What names nobody is asked about only where there is somebody it could belong to.
            if (self::project($ask) === null && Projects::of($id)->names !== []) {
                $nobodys = CostFigures::sum(($all = $this->costs->of($company, $ask->days, $currency)) === null ? null : array_filter($all, static fn (CostPart $one): bool => $one->project === null), $currency);
                ($nobodys->money()?->isPositive() ?? false) && $said[] = ['said' => self::say('look.cost_of_nobody', ['amount' => self::inWords($nobodys), 'company' => self::whose($company)]), 'tone' => Block::WATCH, 'link' => null];
                $lost = count(array_filter(Subscriptions::of($id), static fn (Subscribed $one): bool => array_last($one->states)->project === null && ($one->at(CarbonImmutable::now('UTC'))?->isPaying() ?? false)));
                $lost > 0 && $said[] = ['said' => self::say('look.subscriptions_of_nobody', ['n' => $lost, 'company' => self::whose($company)]), 'tone' => Block::WATCH, 'link' => null];
            }
        }

        return self::sentences('look_at', $said);
    }

    private function cost(Ask $ask, LegalEntity $company, string $currency, ?int $project): Metric
    {
        $all = $this->costs->of($company, $ask->days, $currency);

        return CostFigures::sum($all === null || $project === null ? $all : array_filter($all, static fn (CostPart $one): bool => $one->project === $project), $currency);
    }

    /** @param  array<WatchedService>|null  $services */
    private static function uptime(?array $services): Metric
    {
        $watched = array_sum(array_map(static fn (WatchedService $one): int => $one->watched, $services ?? []));

        return Unit::on($watched === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::of($watched - array_sum(array_map(static fn (WatchedService $one): int => $one->down, $services)))->multipliedBy(100)->dividedBy($watched, 6, RoundingMode::Down)), Unit::PERCENT);
    }

    /** @param  array<WatchedService>|null  $services */
    private static function watched(?array $services): Metric
    {
        $whole = array_sum(array_map(static fn (WatchedService $one): int => $one->whole, $services ?? []));

        return Unit::on($whole === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::of(array_sum(array_map(static fn (WatchedService $one): int => min($one->watched, $one->whole), $services)))->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::Down)), Unit::PERCENT);
    }

    /**
     * @param  array<WatchedService>  $services
     * @return array{0: Said, 1: string}
     */
    private static function state(array $services): array
    {
        return match (true) {
            array_all($services, static fn (WatchedService $one): bool => $one->watched === 0) => [self::say('states.not_watched'), Block::UNKNOWN],
            array_any($services, static fn (WatchedService $one): bool => $one->down > 0) => [self::say('states.was_down'), Block::ACT],
            array_any($services, static fn (WatchedService $one): bool => $one->watched < $one->whole) => [self::say('states.partly_watched'), Block::WATCH],
            default => [self::say('states.up'), Block::GOOD],
        };
    }
}
