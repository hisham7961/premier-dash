<?php

declare(strict_types=1);

use App\Http\Controllers\LegalController;
use App\Http\Controllers\OutsidePageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web
|--------------------------------------------------------------------------
|
| One route. The dashboard is a single-page application that authenticates over
| /api/v1 with a bearer token, so Laravel serves the shell for every path the
| router owns and the client decides what to render. Nothing here is public: the
| shell contains no data, only the bundle, and the first thing it does is ask the
| API who the caller is.
|
| `api/*` and the health check are matched by their own routes first; the pattern
| below deliberately excludes them so a mistyped API path returns the API's 404
| JSON rather than the HTML shell.
|
*/

// The privacy policy, which both app stores require at a URL their reviewer can open
// without an account. Declared before the shell so it is served as a page in its own
// right, with no bundle to download and no JavaScript to run.
Route::get('/legal/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');

// For somebody who holds a link and no session here. What opens the page stands behind the `#`, which
// a browser does not send, so it is in no address this server sees and in no log. Without the group's
// own middleware, because these pages start no session and leave no cookie.
Route::withoutMiddleware('web')->middleware('throttle:outside-page')->name('outside.')->group(function (): void {
    foreach (['invitation', 'room', 'recover'] as $page) {
        Route::get("/{$page}", OutsidePageController::class)->defaults('page', $page)->name($page);
    }

    // For whoever holds the account and did not ask to be let back in. It takes no link.
    Route::get('/recover/stop', OutsidePageController::class)->defaults('page', 'stop')->name('stop');
});

Route::get('/{any?}', fn () => view('app', [
    // The boot payload carries no business data and no identity — only what the shell
    // needs before its first API call. Everything else arrives from /api/v1/auth/me.
    'boot' => [
        'appName' => config('premier.app_name', 'Premier Dashboard'),
        'locale' => app()->getLocale(),
        'timezone' => config('premier.business_timezone', 'Asia/Kuwait'),
        'demoMode' => (bool) config('premier.demo_mode'),
        'apiBase' => '/api/v1',
    ],
]))
    ->where('any', '^(?!api|up|storage).*$')
    ->name('app');
