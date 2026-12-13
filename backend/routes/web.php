<?php

declare(strict_types=1);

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
