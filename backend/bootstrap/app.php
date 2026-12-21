<?php

declare(strict_types=1);

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Http\Middleware\ApiContract;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\ResolveCompanyContext;
use App\Http\Middleware\ResolveLegalEntityContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetRequestLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permission' => EnsurePermission::class,
            'reauth' => EnsureRecentAuthentication::class,
            'two_factor' => EnsureTwoFactorConfirmed::class,
        ]);

        // Ahead of authentication on purpose. A build too old for this server should be told
        // to update even when its token has also expired — sending it to a sign-in screen
        // would land it back in exactly the same place. Laravel sorts Authenticate near the
        // front of the priority list, so appending to the group is not enough on its own.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ApiContract::class,
        );

        // Behind authentication, for the opposite reason: it has to know who the caller is
        // before it can ask whether that account is still allowed in. Group middleware
        // otherwise runs ahead of the route's `auth:sanctum`, where `$request->user()` is
        // still null and the check would quietly pass every request.
        $middleware->appendToPriorityList(
            after: AuthenticatesRequests::class,
            append: EnsureAccountActive::class,
        );

        // Ahead of route model binding, which is where this one was quietly broken. Binding
        // resolves `/orders/{order}` by running a query, and every scoped model carries the
        // company scope, which fails closed to `1 = 0` until the caller's companies have been
        // resolved. Appended to the group alone, this middleware ran *after* binding, so
        // every detail endpoint — an order, an invoice, a product, a purchase order — answered
        // 404 for everyone except the owner, whose scope is unrestricted and so never asks.
        // Both lists are needed: the priority list fixes where it runs, the group fixes that
        // it runs at all.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCompanyContext::class,
        );

        // V4 §29's legal scope, ahead of binding for exactly the reason above: `/legal/entities/
        // {entity}` is resolved by a query, every legal model carries `LegalEntityScope`, and that
        // scope fails closed to `1 = 0` until it has been resolved — so appended to the group
        // alone, every legal detail endpoint would answer 404 for everyone but the owner. Prepended
        // after the company one so that the company scope it derives from is already resolved: the
        // priority list runs in the order it is built, and this entry is added second.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveLegalEntityContext::class,
        );

        // Locale and company scope are resolved for every API request, before any
        // controller runs, so no endpoint can forget to scope itself.
        $middleware->api(append: [
            ApiContract::class,
            SetRequestLocale::class,
            EnsureAccountActive::class,
            ResolveCompanyContext::class,
            ResolveLegalEntityContext::class,
            RequirePasswordChange::class,
        ]);

        // Both surfaces, because the headers are about the browser rather than about the
        // route: an API response rendered in a tab is still a page a browser will act on.
        $middleware->append(SecurityHeaders::class);

        $middleware->trustProxies(at: explode(',', (string) env('TRUSTED_PROXIES', '')) ?: null);

        // There is no web login route to redirect a guest to: the dashboard is a single-page
        // app that signs in over the API. Returning null here keeps Laravel from resolving
        // route('login') — which does not exist — and lets the handler below answer an
        // unauthenticated API request with 401 JSON instead of a 500.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * One error shape for the whole API, and no internal detail in it.
         *
         * A stack trace, a SQL fragment or a class name in a production response tells an
         * attacker about the system; the detail belongs in the log, which is where it goes.
         */
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            [$status, $error, $message] = match (true) {
                // An illegal analytical question is the caller's mistake, and saying which part of
                // it was illegal is the whole value of the message. These are written for a person to
                // read and carry no internal detail — the field name and the registries' own labels.
                $e instanceof InvalidAnalyticsQuery => [
                    $e->status,
                    $e->status === 403 ? 'forbidden' : 'invalid_query',
                    $e->getMessage(),
                ],
                $e instanceof ValidationException => [422, 'validation_failed', 'The information you sent is not valid.'],
                $e instanceof AuthenticationException => [401, 'unauthenticated', 'Please sign in.'],
                $e instanceof AuthorizationException => [403, 'forbidden', 'You do not have permission to do this.'],
                // Its own code rather than the generic one, because the dashboard acts on it:
                // a client that asked to combine companies and may not falls back to the one
                // company it was already showing instead of displaying an error page.
                $e instanceof CombinedScopeNotPermitted => [403, 'combined_scope_forbidden', $e->getMessage()],
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => [404, 'not_found', 'That does not exist.'],
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(),
                    'http_error',
                    $e->getMessage() !== '' ? $e->getMessage() : 'The request could not be completed.',
                ],
                default => [500, 'server_error', 'Something went wrong on our side.'],
            };

            $payload = ['error' => $error, 'message' => $message];

            if ($e instanceof ValidationException) {
                $payload['errors'] = $e->errors();
                $payload['message'] = $e->getMessage();
            }

            if ($e instanceof InvalidAnalyticsQuery) {
                $payload['errors'] = [$e->field => [$e->getMessage()]];
            }

            // Only outside production, and only for the unexpected: a developer needs the
            // class and line; a user never does.
            if ($status === 500 && ! app()->isProduction()) {
                $payload['debug'] = [
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'at' => $e->getFile().':'.$e->getLine(),
                ];
            }

            return response()->json($payload, $status);
        });
    })->create();
