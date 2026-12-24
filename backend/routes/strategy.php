<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Support\Facades\Route;

/*
| The strategic center, inside the signed-in group of `routes/api.php`.
|
| Each part of the center has its addresses in one file under `routes/strategy`, which gives back up to
| three functions by the door they stand behind:
|
|   return [
|       'company' => static function (): void { … },   // strategy/companies/{entity}/…  one company, `{entity}`
|       'group' => static function (): void { … },     // strategy/group/…               several, asked for by name
|       'center' => static function (): void { … },    // strategy/center/…              the installation
|   ];
|
| Behind the first door exactly one company is in scope, so the number of a record of any other is 404 by
| itself. Every address still names its own permission. The name of a route begins with the name of its part.
*/
$doors = [
    'company' => Route::prefix('strategy/companies/{entity}')->name('strategy.companies.')->whereNumber('entity')
        ->middleware(['strategy.company', 'permission:'.Permissions::STRATEGY_VIEW]),
    'group' => Route::prefix('strategy/group')->name('strategy.group.')
        ->middleware(['strategy.group', 'permission:'.Permissions::STRATEGY_VIEW_PORTFOLIO, 'permission:'.Permissions::REPORTS_VIEW_COMBINED]),
    'center' => Route::prefix('strategy/center')->name('strategy.center.')
        ->middleware('permission:'.Permissions::STRATEGY_VIEW),
];

$parts = array_map(static fn (string $file): array => require $file, glob(__DIR__.'/strategy/*.php') ?: []);

foreach ($doors as $door => $group) {
    $group->group(static function () use ($parts, $door): void {
        foreach (array_column($parts, $door) as $addresses) {
            $addresses();
        }
    });
}
