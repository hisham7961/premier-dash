<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Tower\TargetsNow;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\MetricRegistry;

/** What was agreed to be reached and where it stands, with who approved it and what the figure is. */
final class TargetsView implements View
{
    use OfTower;

    public const KEY = 'tower.targets';

    private const TONES = [GoalProgress::REACHED => Block::GOOD, GoalProgress::ON_TRACK => Block::GOOD, GoalProgress::BEHIND => Block::WATCH, GoalProgress::MISSED => Block::ACT, GoalProgress::NOT_KNOWN => Block::UNKNOWN];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('targets.title'), self::say('targets.about'), permissions: [], asks: ['D09.07'], datasets: [...TowerMoved::DATASETS, 'orders', 'ad_days'], isOfDays: false,
        );
    }

    public function answer(Ask $ask): Answer
    {
        [$companies, $results, $budgets, $gaps] = [self::companies($ask), [], [], []];
        $targets = app(TargetsNow::class);

        foreach ($companies as $id => $company) {
            [$its, $plans] = self::inside($ask, $id, static fn (): array => [$targets->results($company, $ask->reader), $targets->budgets($company, $ask->reader)]);
            [$results, $budgets] = [[...$results, ...$its['list']], [...$budgets, ...$plans['list']]];
            $its['closed'] && $gaps[] = self::say('targets.closed', ['company' => self::whose($company)]);
            $its['none'] && $gaps[] = self::say('targets.none', ['company' => self::whose($company)]);
            $plans['hidden'] > 0 && $gaps[] = self::say('targets.hidden', ['company' => self::whose($company), 'n' => $plans['hidden']]);
        }

        $in = static fn (string ...$states): int => count(array_filter($results, static fn (array $one): bool => in_array($one['state'], $states, true)));

        return Building::for($ask)
            ->block('counts', self::say('blocks.targets'), static fn (): ?Figures => $results === [] && $budgets === [] ? null : new Figures('counts', self::say('blocks.targets'), [
                new Tile('good', self::say('tiles.on_track'), Metric::ok($in(GoalProgress::REACHED, GoalProgress::ON_TRACK)), says: self::say('tiles.of', ['all' => count($results)])),
                new Tile('bad', self::say('tiles.behind'), Metric::ok($in(GoalProgress::BEHIND, GoalProgress::MISSED)), isMoreBetter: false),
                new Tile('unknown', self::say('tiles.not_known'), Metric::ok($in(GoalProgress::NOT_KNOWN))),
                new Tile('passed', self::say('tiles.passed'), Metric::ok(count(array_filter($budgets, static fn (array $one): bool => $one['passed'] !== null))), isMoreBetter: false, says: self::say('tiles.of', ['all' => count($budgets)])),
            ]))
            ->block('results', self::say('blocks.results'), static fn (): ?Table => self::whole('results', [
                self::column('target', isMain: true), self::ofWhom($ask), self::column('progress', Column::STATE, true), self::figures('actual', true), self::figures('wanted'), self::figures('baseline'), self::figures('forecast'), self::column('due', Column::DAY), self::column('who'), self::column('figure'), self::column('plan'),
            ], array_map(static fn (array $one): array => self::row($one['key'], [
                'target' => $one['title'], 'company' => self::whose($companies[$one['company']]), 'progress' => Column::state(TargetsNow::stateSaid($one['state']), self::TONES[$one['state']] ?? Block::UNKNOWN), 'actual' => $one['actual'], 'wanted' => $one['target'],
                'baseline' => $one['baseline'], 'forecast' => $one['forecast'], 'due' => $one['due'], 'who' => $one['who'] ?? self::say('nobody'), 'figure' => $one['figure'] === null ? self::say('targets.counted') : self::say('as_told', ['what' => $one['figure']]),
                'plan' => self::say('targets.of_plan', ['plan' => $one['plan'], 'version' => $one['version']]),
            ], $one['link'], self::TONES[$one['state']] ?? null), $results), self::say('targets.results_say', ['version' => MetricRegistry::version()])))
            ->block('budgets', self::say('blocks.budgets'), static fn (): ?Table => self::whole('budgets', [
                self::column('budget', isMain: true), self::ofWhom($ask), self::column('limit', Column::STATE, true), self::figures('actual', true), self::figures('planned'), self::figures('share'), self::column('until', Column::DAY),
            ], array_map(static fn (array $one): array => self::row($one['key'], [
                'budget' => self::say('as_told', ['what' => $one['title']]), 'company' => self::whose($companies[$one['company']]), 'limit' => self::limit($one), 'actual' => $one['actual'], 'planned' => $one['planned'], 'share' => Unit::on($one['share'], Unit::PERCENT), 'until' => $one['until'],
            ], $one['link'], $one['passed'] === null ? null : Block::WATCH), $budgets), self::say('targets.budgets_say')))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...$gaps], self::say('targets.method'), now()->toImmutable());
    }

    /** @param  array<string, mixed>  $one */
    private static function limit(array $one): array
    {
        return match (true) {
            ! $one['isSpent'] => Column::state(self::say('targets.earned'), Block::UNKNOWN),
            $one['passed'] === null => Column::state(self::say('targets.within', ['at' => $one['alert_at']]), Block::GOOD),
            default => Column::state(self::say('targets.passed.'.$one['passed'], ['at' => $one['alert_at']]), $one['passed'] === 'full' ? Block::ACT : Block::WATCH),
        };
    }
}
