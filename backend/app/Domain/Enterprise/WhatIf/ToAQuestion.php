<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Strategy\Said;

/** The way from a page to a question about what it shows, for whoever may ask one. */
final class ToAQuestion
{
    /** @return list<array{key: string, title: Said, says: Said, link: string}> */
    public static function of(string $model, Ask $ask): array
    {
        return ! $ask->has(Permissions::ENTERPRISE_SIMULATE) ? [] : [[
            'key' => 'what_if', 'title' => Page::word('questions.'.$model), 'says' => Page::word('about.'.$model), 'link' => '/what-if?model='.$model.'&companies='.implode(',', $ask->companies),
        ]];
    }

    /** @return list<array{key: string, title: Said, says: Said, link: string}> what may come in this area */
    public static function ahead(string $area, Ask $ask): array
    {
        return [['key' => 'ahead', 'title' => Page::word('coming.of.'.$area.'.title'), 'says' => Page::word('coming.of.'.$area.'.about'), 'link' => '/enterprise/'.$area.'?view='.$area.'.ahead&companies='.implode(',', $ask->companies)]];
    }
}
