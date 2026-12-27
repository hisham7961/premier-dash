<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Coming;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\WhatIf\Desk;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Intelligence\WhatIf\Models\ModelLine;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Models\WhatIfScenario;

/** What the days of a kept scenario brought, beside what was supposed of them: once they are over, and only where a record tells it. */
final class Came
{
    /** @return list<Block> */
    public static function of(WhatIfScenario $one): array
    {
        if ($one->came === null) {
            $why = match (true) {
                ! WhatCame::canBeTold($one) => Page::word('came.cannot'),
                $one->ends_on->toDateString() >= BusinessTime::today()->toDateString() => Page::word('came.waits', ['day' => $one->ends_on->toDateString()]),
                default => Page::word('came.soon'),
            };

            return [new Sentences('came', Page::word('blocks.came'), [['said' => $why, 'tone' => null, 'link' => null]])];
        }

        $page = Desk::pageOf($one);

        return [new Table('came', Page::word('blocks.came'), [
            new Column('line', Page::word('columns.line'), Column::WORDS, true), new Column('came', Page::word('columns.came'), Column::FIGURE, true), new Column('middle', Page::word('columns.middle'), Column::FIGURE, true),
            new Column('careful', Page::word('columns.careful'), Column::FIGURE), new Column('hopeful', Page::word('columns.hopeful'), Column::FIGURE), new Column('inside', Page::word('columns.inside'), Column::STATE),
        ], array_map(static function (ModelLine $line) use ($one, $page): array {
            $is = WhatCame::isInside($one, $line->key);

            return ['key' => $line->key, 'link' => null, 'tone' => null, 'cells' => [
                'line' => Page::word('lines.'.$one->model.'.'.$line->key), 'came' => $page->figure($one->came['lines'][$line->key], $line->unit), 'middle' => $page->line('middle', $line), 'careful' => $page->line('careful', $line), 'hopeful' => $page->line('hopeful', $line),
                'inside' => Column::state(Page::word('inside.'.$is), in_array($is, ['above', 'below'], true) ? Block::WATCH : null),
            ]];
        }, ScenarioModels::find($one->model)->lines()), says: Page::word('came.says', ['from' => $one->starts_on->toDateString(), 'to' => $one->ends_on->toDateString(), 'day' => $one->came['on']]))];
    }
}
