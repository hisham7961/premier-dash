<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Support\AddressesOfPieces;
use Illuminate\Support\Facades\Route;

/*
| The connectivity and operational intelligence center, inside the signed-in group of `routes/api.php`.
|
| Each piece has its addresses in one file under `routes/enterprise`, which gives back up to three functions by the
| door they stand behind:
|
|   return [
|       'company' => static function (): void { … },   // enterprise/companies/{entity}/…  one company, `{entity}`
|       'views' => static function (): void { … },     // enterprise/views/…               one or several, `?companies=`
|       'center' => static function (): void { … },    // enterprise/center/…              the installation
|   ];
|
| Behind the first door exactly one company is in scope, behind the second those that are open of the ones asked for,
| and `EnterpriseScope` says which. Behind the third there is none that was asked for, so whoever answers there names no
| record of a company. Every address still names its own permission, and its name begins with the name of its piece.
*/
AddressesOfPieces::behind(__DIR__.'/enterprise', [
    'company' => Route::prefix('enterprise/companies/{entity}')->name('enterprise.companies.')->whereNumber('entity')
        ->middleware(['enterprise.company', 'permission:'.Permissions::ENTERPRISE_VIEW]),
    'views' => Route::prefix('enterprise/views')->name('enterprise.views.')
        ->middleware(['enterprise.scope', 'permission:'.Permissions::ENTERPRISE_VIEW]),
    'center' => Route::prefix('enterprise/center')->name('enterprise.center.')
        ->middleware('permission:'.Permissions::ENTERPRISE_VIEW),
]);
