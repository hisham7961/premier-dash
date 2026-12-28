<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Technology\KindsOfTrouble;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Troubles;
use App\Domain\Enterprise\Technology\Watched;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\FabricIncident;
use App\Models\FabricResource;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Warnings about security that services told of, by how grave they are and how long they are open, and what hangs on whom. */
final class RisksView implements OffersItsOwn, View
{
    use OfTechnology;

    /** From here on so much hangs on one that its loss would stop most of it. */
    private const int HEAVY_PERCENT = 50;

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly Costs $costs, private readonly Watched $watched, private readonly KindsOfTrouble $kinds) {}

    public function definition(): ViewDefinition
    {
        return self::defined('risks', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.12', 'D07.15'], ['incidents', 'resources', 'cost_lines', 'service_checks']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('warnings', self::say('blocks.warnings'), fn (): ?Table => $this->warnings($ask, $companies))
            ->block('hangs_on', self::say('blocks.hangs_on'), fn (): ?Table => $this->hangsOn($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'incidents'))
            ->answer(self::coverage($ask, ['incidents', 'resources', 'cost_lines']), method: self::say('risks.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('risks', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $told = $this->told($ask, $company);
            $open = $told->filter(static fn (FabricIncident $one): bool => in_array($one->state, ['open', 'watched'], true));
            // Where no source tells of security, that no warning is open is not known, whatever else goes wrong is told.
            $isTold = $this->kinds->isAnyToldOf((int) $company->id, ['security']);
            $count = static fn (string ...$grave): Metric => $isTold ? Metric::ok((int) $open->filter(static fn (FabricIncident $one): bool => in_array($one->severity, $grave, true))->sum(static fn (FabricIncident $one): int => $one->count ?? 1)) : Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);

            return ['critical' => $count('critical'), 'high' => $count('high'), 'medium' => $count('medium'), 'low' => $count('low', 'unknown'), 'oldest' => Unit::on($open->isEmpty() ? Metric::unavailable($isTold ? Unavailable::NO_ACTIVITY : Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok((int) CarbonImmutable::parse($open->min('opened_at'))->diffInDays(now())), Unit::DAYS)];
        }, $companies), bad: ['critical', 'high', 'medium', 'low', 'oldest']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function warnings(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->told($ask, $company) as $one) {
                $isOpen = in_array($one->state, ['open', 'watched'], true);
                $rows[] = self::row('warning-'.$one->id, ['company' => self::whose($company), 'grave' => Column::state(self::say('grave.'.$one->severity), ['critical' => Block::ACT, 'high' => Block::ACT, 'medium' => Block::WATCH, 'low' => null][$one->severity] ?? Block::UNKNOWN), 'code' => $one->code === null ? $one->service_key : mb_strtoupper($one->code), 'project' => self::projectNamed($id, Projects::of($id)->meant((int) $one->connect_source_id, $one->project_key)),
                    'source' => self::named(self::sources($ask)[$one->connect_source_id] ?? ''), 'since' => $one->opened_at->toIso8601String(), 'age' => Unit::on(Metric::ok((int) CarbonImmutable::parse($one->opened_at)->diffInDays($one->closed_at ?? now())), Unit::DAYS), 'times' => self::number($one->count), 'open_state' => Column::state(self::say('risks.'.($isOpen ? 'open' : 'closed')), $isOpen ? Block::WATCH : Block::GOOD)]);
            }
        }

        return self::table($ask, 'warnings', [self::whoseColumn($ask), self::column('grave', Column::STATE), self::column('code', isMain: true), self::column('project'), self::column('source'), self::column('since', Column::MOMENT), self::column('age', Column::FIGURE, true), self::column('times', Column::FIGURE), self::column('open_state', Column::STATE)], $rows, self::say('risks.warnings_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function hangsOn(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->weights($ask, $company) as $source => $one) {
                $rows[] = self::row("on-{$id}-{$source}", ['company' => self::whose($company), 'source' => self::named(self::sources($ask)[$source] ?? ''), 'projects' => Metric::ok(count($one['projects'])), 'which' => self::named(implode(', ', array_slice(array_map(static fn (int $project): string => Projects::of($id)->names[$project] ?? '', array_keys($one['projects'])), 0, 5))), 'rented_here' => Metric::ok($one['rented']), 'watched_here' => Metric::ok($one['watched']), 'cost' => $one['cost'], 'share' => $one['share']],
                    tone: BigDecimal::of($one['share']->decimal() ?? 0)->isGreaterThanOrEqualTo(self::HEAVY_PERCENT) ? Block::WATCH : null);
            }
        }

        return self::table($ask, 'hangs_on', [self::whoseColumn($ask), self::column('source', isMain: true), self::column('projects', Column::FIGURE, true), self::column('which'), self::column('rented_here', Column::FIGURE), self::column('watched_here', Column::FIGURE), self::column('cost', Column::FIGURE), self::column('share', Column::FIGURE)], $rows, self::say('risks.hangs_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            foreach ($this->weights($ask, $company) as $source => $one) {
                if (BigDecimal::of($one['share']->decimal() ?? 0)->isGreaterThanOrEqualTo(self::HEAVY_PERCENT)) {
                    $said[] = ['said' => self::say('risks.look.heavy', ['name' => self::sources($ask)[$source] ?? '', 'percent' => (string) BigDecimal::of($one['share']->decimal())->toScale(0, RoundingMode::Down), 'n' => count($one['projects'])]), 'tone' => Block::WATCH, 'link' => null];
                }
            }

            foreach (Rentals::of($id)->filter(static fn (FabricResource $one): bool => in_array($one->kind, ['domain', 'certificate'], true) && ($one->ends_on ?? $one->renews_on) !== null && ($one->ends_on ?? $one->renews_on)->toDateString() <= now()->addDays(30)->toDateString()) as $one) {
                $said[] = ['said' => self::say('risks.look.runs_out', ['name' => $one->name, 'day' => ($one->ends_on ?? $one->renews_on)->toDateString()]), 'tone' => Block::ACT, 'link' => self::page('licences', $id)];
            }
        }

        return self::sentences('look_at', $said);
    }

    /** @return Collection<int, FabricIncident> */
    private function told(Ask $ask, LegalEntity $company): Collection
    {
        return Troubles::of((int) $company->id, $this->subscribed->dawn($company, $ask->days->startDate()), $this->subscribed->close($company, $ask->days->endDate()), ['security'])
            ->filter(static fn (FabricIncident $one): bool => self::project($ask) === null || Projects::of((int) $company->id)->meant((int) $one->connect_source_id, $one->project_key) === self::project($ask))->values();
    }

    /** @return array<int, array{projects: array<int, true>, rented: int, watched: int, cost: Metric, share: Metric}> by source, on which most projects hang first */
    private function weights(Ask $ask, LegalEntity $company): array
    {
        $id = (int) $company->id;
        $projects = Projects::of($id);
        $found = [];
        $isAsked = static fn (?int $project): bool => self::project($ask) === null || $project === self::project($ask);
        $add = static function (int $source, ?int $project, string $what) use (&$found): void {
            $found[$source] ??= ['projects' => [], 'rented' => 0, 'watched' => 0];
            $project !== null && $found[$source]['projects'][$project] = true;
            $what !== '' && $found[$source][$what]++;
        };

        foreach (Rentals::of($id) as $one) {
            $project = $projects->meant((int) $one->connect_source_id, $one->project_key);
            in_array($one->kind, ['repository', 'app'], true) || ! $isAsked($project) || $add((int) $one->connect_source_id, $project, 'rented');
        }

        foreach ($this->watched->of($company, $ask->days) ?? [] as $one) {
            $isAsked($one->project) && $add($one->source, $one->project, 'watched');
        }

        $currency = $ask->currency ?? $this->subscribed->currency($company, null);
        $all = array_values(array_filter($this->costs->of($company, $ask->days, $currency) ?? [], static fn (CostPart $one): bool => $isAsked($one->project)));

        foreach ($all as $one) {
            $add($one->source, $one->project, '');
        }

        $whole = $this->costs->sum($company, $ask->days, $all === [] ? null : $all, $currency);
        $by = CostFigures::by($all, static fn (CostPart $one): int => $one->source);

        foreach ($found as $source => $one) {
            $cost = $this->costs->sum($company, $ask->days, $by[$source] ?? null, $currency, $source);
            $found[$source] += ['cost' => $cost, 'share' => self::share($cost, $whole)];
        }

        uasort($found, static fn (array $a, array $b): int => count($b['projects']) <=> count($a['projects']) ?: $b['rented'] <=> $a['rented']);

        return $found;
    }
}
