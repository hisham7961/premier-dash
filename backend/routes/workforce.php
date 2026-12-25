<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use Illuminate\Support\Facades\Route;

/*
| The workforce center, inside the signed-in group of `routes/api.php`.
|
| Each piece has its addresses in one file under `routes/workforce`, which gives back up to three functions by the
| door they stand behind:
|
|   return [
|       'office' => static function (): void { … },   // workforce/offices/{office}/…  one office, `{office}`
|       'center' => static function (): void { … },   // workforce/center/…            the installation
|       'mine' => static function (): void { … },     // workforce/mine/…              one person, all their offices
|   ];
|
| Behind the first door exactly one office is in scope with its companies, behind the last the offices open to the
| reader. Behind the second there is none, so no record of any office is there. Every address still names its own
| permission, and its name begins with the name of its piece.
*/
$doors = [
    'office' => Route::prefix('workforce/offices/{office}')->name('workforce.offices.')->whereNumber('office')
        ->middleware(['workforce.office', 'permission:'.Permissions::WORKFORCE_VIEW]),
    'center' => Route::prefix('workforce/center')->name('workforce.center.')
        ->middleware('permission:'.Permissions::WORKFORCE_VIEW),
    'mine' => Route::prefix('workforce/mine')->name('workforce.mine.')
        ->middleware(['workforce.mine', 'permission:'.Permissions::WORKFORCE_VIEW]),
];

$pieces = array_map(static fn (string $file): array => require $file, glob(__DIR__.'/workforce/*.php') ?: []);

foreach ($doors as $door => $group) {
    $group->group(static function () use ($pieces, $door): void {
        foreach (array_column($pieces, $door) as $addresses) {
            $addresses();
        }
    });
}
