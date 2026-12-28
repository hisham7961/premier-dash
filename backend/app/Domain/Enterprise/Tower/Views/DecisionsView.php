<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Tower\Decided;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Tower\Waits;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What waits for a yes, and what came of what was decided: five steps that are never taken for each other. */
final class DecisionsView implements View
{
    use OfTower;

    public const KEY = 'tower.decisions';

    private const TONES = ['won' => Block::GOOD, 'reached' => Block::GOOD, 'partly' => Block::WATCH, 'nothing' => Block::WATCH, 'missed' => Block::WATCH, 'unknown' => Block::UNKNOWN, 'better' => Block::GOOD, 'as_expected' => Block::GOOD];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'tower', self::say('decisions.title'), self::say('decisions.about'), permissions: [], asks: ['D09.12', 'D09.13', 'S12.1.5'], datasets: [...TowerMoved::DATASETS]);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $waits = app(Waits::class)->of($companies, $ask->reader);
        $steps = app(Decided::class)->steps($ask->companies, $ask->reader);
        $came = app(Decided::class)->outcomes($ask->companies, $ask->reader, $ask->days->startDate(), $ask->days->endDate());

        return Building::for($ask)
            ->block('waits', self::say('blocks.waits'), static fn (): Table|Sentences => $waits['list'] === [] ? new Sentences('waits', self::say('blocks.waits'), [['said' => self::say('waits.nothing'), 'tone' => Block::GOOD, 'link' => null]]) : self::table($ask, 'waits', [
                self::column('request', isMain: true), self::column('severity', Column::STATE), self::ofWhom($ask), self::column('yours', Column::STATE, true), self::column('since', Column::DAY), self::column('due', Column::DAY),
            ], array_map(static fn (array $one): array => self::row($one['key'], [
                'request' => $one['title'], 'severity' => self::severity($one['severity']), 'company' => self::whose($companies[$one['company']]), 'yours' => Column::state(self::say($one['theirs'] ? 'waits.yours' : 'waits.anothers'), $one['theirs'] ? Block::ACT : Block::UNKNOWN), 'since' => $one['since'], 'due' => $one['due'],
            ], $one['link']), $waits['list']), $waits['more'] ? self::say('waits.more') : null))
            ->block('steps', self::say('blocks.steps'), static fn (): ?Table => self::whole('steps', [self::column('by', isMain: true), ...array_map(static fn (string $one): Column => self::figures($one, in_array($one, ['proposed', 'verified'], true)), Decided::STEPS)],
                array_map(static fn (string $by, array $counts): array => self::row($by, ['by' => self::say('decisions.by.'.$by), ...array_map(static fn (int $many): Metric => Metric::ok($many), $counts)]), array_keys($steps['steps']), $steps['steps']), array_sum($steps['beside']) === 0 ? self::say('decisions.steps_say') : self::say('decisions.steps_and_beside', $steps['beside'])))
            ->block('outcomes', self::say('blocks.outcomes'), static fn (): Table|Sentences => $came === [] ? new Sentences('outcomes', self::say('blocks.outcomes'), [['said' => self::say('decisions.no_outcome'), 'tone' => Block::UNKNOWN, 'link' => null]]) : self::table($ask, 'outcomes', [
                self::column('what', isMain: true), self::ofWhom($ask), self::column('outcome', Column::STATE, true), self::column('by'), self::column('day', Column::DAY),
            ], array_map(static fn (array $one): array => self::row($one['key'], ['what' => $one['title'], 'company' => self::whose($companies[$one['company']]), 'outcome' => Column::state($one['said'], self::TONES[$one['outcome']] ?? Block::ACT), 'by' => self::say('decisions.by.'.$one['from']), 'day' => $one['on']], $one['link'], self::TONES[$one['outcome']] ?? Block::ACT), $came), self::say('decisions.bad_first')))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...$steps['closed'] === 0 ? [] : [self::say('risks.closed', ['n' => $steps['closed']])], ...$steps['improvements_closed'] === 0 ? [] : [self::say('gaps.improvements', ['n' => $steps['improvements_closed']])]], self::say('decisions.method'), now()->toImmutable());
    }
}
