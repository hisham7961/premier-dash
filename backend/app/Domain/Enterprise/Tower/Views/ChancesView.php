<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Tower\ChancesNow;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What could be won: opportunities and improvements out of the registers they are kept in. Never set off against a risk. */
final class ChancesView implements View
{
    use OfTower;

    public const KEY = 'tower.chances';

    private const MOST = 25;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'tower', self::say('chances.title'), self::say('chances.about'), permissions: [], asks: ['D09.10'], datasets: [...TowerMoved::DATASETS], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $chances = app(ChancesNow::class);
        $opportunities = $chances->opportunities($ask->companies, $ask->reader, self::MOST);
        $improvements = $chances->improvements($ask->companies, $ask->reader, self::MOST);

        return Building::for($ask)
            ->block('opportunities', self::say('blocks.opportunities'), static fn (): ?Table => self::whole('opportunities', [self::column('chance', isMain: true), self::ofWhom($ask), self::column('stage', isMain: true), self::figures('score'), self::column('since', Column::DAY)],
                array_map(static fn (array $one): array => self::row($one['key'], ['chance' => $one['title'], 'company' => self::whose($companies[$one['company']]), 'stage' => $one['stage'], 'score' => $one['score'] ?? Metric::unavailable(Unavailable::NOT_YET_MEASURED), 'since' => $one['since']], $one['link']), $opportunities['list']),
                self::say('today.of_all', ['n' => count($opportunities['list']), 'all' => $opportunities['all']])))
            ->block('improvements', self::say('blocks.improvements'), static fn (): ?Table => self::whole('improvements', [self::column('chance', isMain: true), self::ofWhom($ask), self::column('stage'), self::figures('worth', true), self::column('since', Column::DAY)],
                array_map(static fn (array $one): array => self::row($one['key'], ['chance' => $one['title'], 'company' => self::whose($companies[$one['company']]), 'stage' => $one['stage'], 'worth' => $one['worth'], 'since' => $one['since']], $one['link']), $improvements['list']),
                self::say('today.of_all', ['n' => count($improvements['list']), 'all' => $improvements['all']])))
            ->block('none', self::say('blocks.opportunities'), static fn (): ?Sentences => $opportunities['list'] !== [] || $improvements['list'] !== [] ? null : new Sentences('none', self::say('blocks.opportunities'), [['said' => self::say('chances.none')]]))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...$opportunities['closed'] === 0 ? [] : [self::say('risks.closed', ['n' => $opportunities['closed']])], ...$improvements['closed'] === 0 ? [] : [self::say('gaps.improvements', ['n' => $improvements['closed']])]], self::say('chances.method'), now()->toImmutable());
    }
}
