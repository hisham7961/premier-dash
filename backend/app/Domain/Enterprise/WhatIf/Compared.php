<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Intelligence\WhatIf\Models\ModelLine;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Models\User;
use App\Models\WhatIfScenario;

/** Kept scenarios of one question beside each other, by the middle case of each. Nothing is added up. */
final class Compared
{
    /**
     * @param  list<?WhatIfScenario>  $these
     * @return list<Block>
     *
     * @throws Refused
     */
    public static function of(array $these, User $reader): array
    {
        count($these) >= 2 && count($these) <= 5 || throw Refused::of('two_to_five', 'ids');
        array_any($these, static fn (?WhatIfScenario $one): bool => $one === null || ! Desk::isOpenTo($one, $reader)) && throw Refused::of('no_such_scenario', 'ids', 404);
        count(array_unique(array_map(static fn (WhatIfScenario $one): string => $one->model.'|'.$one->currency, $these))) === 1 || throw Refused::of('not_the_same_question', 'ids');
        $pages = [];

        foreach ($these as $one) {
            $pages['s'.$one->id] = Desk::pageOf($one);
        }

        $model = ScenarioModels::find($these[0]->model);

        return array_map(static fn (string $case): Beside => new Beside('beside_'.$case, Page::word('cases.'.$case), array_map(static fn (WhatIfScenario $one): array => ['key' => 's'.$one->id, 'title' => $one->name, 'link' => '/what-if?scenario='.$one->id.'&companies='.implode(',', $one->companies)], $these), array_map(static function (ModelLine $line) use ($pages, $case, $model): array {
            $values = array_map(static fn (Page $page): mixed => $page->line($case, $line), $pages);
            $known = array_filter(array_map(static fn (mixed $one): ?string => $one->decimal(), $values), is_string(...));
            // Better is said only where every one of them is known, and one of them alone stands out.
            uasort($known, static fn (string $one, string $other): int => $line->isMoreBetter === true ? bccomp($other, $one, 6) : bccomp($one, $other, 6));
            $best = $line->isMoreBetter === null || count($known) < count($pages) || bccomp(array_values($known)[0], array_values($known)[1], 6) === 0 ? null : array_key_first($known);

            return ['key' => $line->key, 'title' => Page::word('lines.'.$model->key().'.'.$line->key), 'values' => $values, 'better' => $best];
        }, $model->lines())), ['middle', 'careful', 'hopeful']);
    }
}
