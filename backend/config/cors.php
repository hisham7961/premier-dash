<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing
|--------------------------------------------------------------------------
|
| No browser origin other than this application's own needs to reach this API.
|
| The dashboard is a Vue application served by this same Laravel instance, from this same
| origin, so its requests are never cross-origin and never preflighted. The Flutter app is
| not a browser and is not subject to CORS at all. Nothing else is a client.
|
| Without this file the framework default applied, and the API answered every request with
| `Access-Control-Allow-Origin: *` and a preflight that allowed the `Authorization` header
| from anywhere (SEC-04). `paths` empty means the CORS middleware never engages, so no such
| header is written at all — the browser's own same-origin policy is left to do its work
| rather than being told to stand aside.
|
| If the dashboard is ever served from a different host to the API, name that exact origin in
| `allowed_origins` and list `api/*` in `paths`. Never `*`: with `supports_credentials` on it
| is rejected by browsers, and with it off it still publishes every response to every site.
|
*/

return [

    'paths' => [],

    'allowed_methods' => [],

    'allowed_origins' => [],

    'allowed_origins_patterns' => [],

    'allowed_headers' => [],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
