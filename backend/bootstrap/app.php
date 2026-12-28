<?php

declare(strict_types=1);

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Platform\ErrorCapture;
use App\Domain\Strategy\Ports\WordsNotKept;
use App\Domain\Support\RefusedInBoth;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Http\Middleware\ApiContract;
use App\Http\Middleware\AskOnceWhileReading;
use App\Http\Middleware\AuthorityStandsUnderTheAddress;
use App\Http\Middleware\EnforceGuardrail;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Http\Middleware\EnsureStrongAuthentication;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use App\Http\Middleware\EnterEnterpriseCompany;
use App\Http\Middleware\EnterEnterpriseScope;
use App\Http\Middleware\EnterStrategyCompany;
use App\Http\Middleware\EnterStrategyGroup;
use App\Http\Middleware\EnterWorkforceOffice;
use App\Http\Middleware\EnterWorkforceOffices;
use App\Http\Middleware\KeepAdvisersToTheirEngagement;
use App\Http\Middleware\NumbersARecordCanHave;
use App\Http\Middleware\OneDraftOfAnOffer;
use App\Http\Middleware\RecordRefusedRecoveries;
use App\Http\Middleware\RecordsStandUnderTheirAddress;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\ResolveCompanyContext;
use App\Http\Middleware\ResolveLegalEntityContext;
use App\Http\Middleware\SayBothDigests;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetRequestLocale;
use App\Http\Middleware\StampAuthority;
use App\Http\Middleware\StampPlatformState;
use App\Http\Support\Refusal;
use App\Http\Support\SpokenValidator;
use App\Http\Support\WorkforceDoor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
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
            'reauth.strong' => EnsureStrongAuthentication::class,
            'recovery.refusals' => RecordRefusedRecoveries::class,
            'two_factor' => EnsureTwoFactorConfirmed::class,
            'guardrail' => EnforceGuardrail::class,
            'scanned' => ScanUploads::class,
            'offer.once' => OneDraftOfAnOffer::class,
            'strategy.company' => EnterStrategyCompany::class,
            'strategy.group' => EnterStrategyGroup::class,
            'workforce.office' => EnterWorkforceOffice::class,
            'workforce.mine' => EnterWorkforceOffices::class,
            'enterprise.company' => EnterEnterpriseCompany::class,
            'enterprise.scope' => EnterEnterpriseScope::class,
        ]);

        // Ahead of authentication on purpose. A build too old for this server should be told
        // to update even when its token has also expired — sending it to a sign-in screen
        // would land it back in exactly the same place. Laravel sorts Authenticate near the
        // front of the priority list, so appending to the group is not enough on its own.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ApiContract::class,
        );

        /*
         * On every API response, so a client hears what the dashboard changed without polling for
         * it. Appended to the group rather than prioritised: it only reads a cached version and
         * writes a header, so it does not matter where in the chain it sits — and it must run on
         * error responses too, which it does because it wraps whatever came back.
         */
        $middleware->prependToGroup('api', NumbersARecordCanHave::class);
        $middleware->appendToGroup('api', StampPlatformState::class);
        $middleware->appendToGroup('api', StampAuthority::class);

        // Around authentication, so that a record that is not there and a page that is refused say it too.
        // Who the reader is, it asks once the answer has come back.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: StampAuthority::class,
        );
        $middleware->appendToGroup('api', AskOnceWhileReading::class);

        // Whatever an act on an approval answers when it was given for something else, both fingerprints go
        // with it.
        $middleware->appendToGroup('api', SayBothDigests::class);

        // Behind authentication, for the opposite reason: it has to know who the caller is
        // before it can ask whether that account is still allowed in. Group middleware
        // otherwise runs ahead of the route's `auth:sanctum`, where `$request->user()` is
        // still null and the check would quietly pass every request.
        $middleware->appendToPriorityList(
            after: AuthenticatesRequests::class,
            append: EnsureAccountActive::class,
        );

        // Behind authentication and ahead of the limits, which is before everything that can turn an
        // attempt away. The trail is of who tried and was stopped, and by the time a route's own list
        // runs a limit has answered already.
        $middleware->appendToPriorityList(
            after: AuthenticatesRequests::class,
            append: RecordRefusedRecoveries::class,
        );

        // Ahead of the two scopes below, because for somebody from outside the business both follow
        // from the engagement the request is held to. Built first, so it runs first.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: KeepAdvisersToTheirEngagement::class,
        );

        // Behind the engagement, which decides what somebody from outside is given, and ahead of the
        // scopes: whose companies the reader has is asked by each of them and by every door behind them,
        // and a request that only reads is told it from one reading.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: AskOnceWhileReading::class,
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

        // Behind both scopes and still ahead of binding: an address of the strategic center names its
        // company, and what stands behind that is looked for among the records of this company alone.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterStrategyCompany::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterStrategyGroup::class);
        // An office of the workforce does the same with its companies.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterWorkforceOffice::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterWorkforceOffices::class);
        // And the connectivity center with the companies an address of it names.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterEnterpriseCompany::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterEnterpriseScope::class);

        // Behind binding, which has found every record of the address by then, and ahead of
        // everything that reads what was sent.
        $middleware->appendToPriorityList(
            after: SubstituteBindings::class,
            append: RecordsStandUnderTheirAddress::class,
        );

        // Behind that one, so that what the address names is really one thing, and ahead of the
        // permission on the route, which asks whose companies it is about.
        $middleware->appendToPriorityList(
            after: RecordsStandUnderTheirAddress::class,
            append: AuthorityStandsUnderTheAddress::class,
        );

        // Locale and company scope are resolved for every API request, before any
        // controller runs, so no endpoint can forget to scope itself.
        $middleware->api(append: [
            ApiContract::class,
            SetRequestLocale::class,
            EnsureAccountActive::class,
            KeepAdvisersToTheirEngagement::class,
            ResolveCompanyContext::class,
            ResolveLegalEntityContext::class,
            RecordsStandUnderTheirAddress::class,
            AuthorityStandsUnderTheAddress::class,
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
        /*
         * Every unexpected fault is recorded in this platform's own store, which is what the
         * dashboard's error explorer reads.
         *
         * `report` rather than `render`, because a fault that never produces a response — one
         * thrown in a queued job or by the scheduler — still has to be seen, and those are the
         * faults nobody is looking at a screen for.
         *
         * What is NOT recorded is everything this handler already turns into a deliberate answer:
         * a validation failure, an unauthenticated request, a 404. Those are the API working, and
         * an explorer in which they are 99% of the rows is an explorer nobody opens. The filter is
         * the same list the renderer matches on, inverted.
         */
        $exceptions->report(function (Throwable $e): void {
            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof InvalidAnalyticsQuery
                || $e instanceof CombinedScopeNotPermitted
                || $e instanceof ModelNotFoundException
                || $e instanceof NotFoundHttpException) {
                return;
            }

            // A 4xx the caller caused is their mistake; a 5xx is ours. `HttpExceptionInterface`
            // covers both, so the status decides.
            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                return;
            }

            try {
                $request = request();
                $isHttp = app()->runningInConsole() === false;

                /*
                 * Which company's screen it happened on, where a scope has been resolved. A
                 * combined view resolves to several and the first is not the answer, so the company
                 * travels only when there is exactly one — absent rather than wrong otherwise.
                 */
                $companyId = null;

                if ($isHttp && app()->resolved(CompanyContext::class)) {
                    $scope = app(CompanyContext::class);
                    $companyId = $scope->isSingle() ? ($scope->ids()[0] ?? null) : null;
                }

                app(ErrorCapture::class)->exception(
                    $e,

                    // Which surface: an HTTP request is the API, a command is the scheduler or a
                    // worker. Told apart by the runtime rather than guessed, because a fault in a
                    // nightly job and the same fault in a request are different problems.
                    surface: $isHttp ? 'api' : (app()->runningConsoleCommand('queue:work') ? 'worker' : 'scheduler'),
                    user: $isHttp ? $request->user() : null,
                    /*
                     * Which company's screen it happened on, where a scope has been resolved. A
                     * combined view resolves to several, and the first is not the answer — so the
                     * company travels only when there is exactly one, and is absent rather than
                     * wrong otherwise.
                     */
                    companyId: $isHttp ? $companyId : null,
                    context: $isHttp ? [
                        'route' => $request->route()?->getName() ?? $request->path(),
                        'method' => $request->method(),
                    ] : [],
                );
            } catch (Throwable) {
                /*
                 * Silent, deliberately. A reporter that throws inside the exception handler turns
                 * one fault into two and loses the first — and the first is the one somebody needs.
                 */
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * One error shape for the whole API, in both languages, and no internal detail in it.
         *
         * A stack trace, a SQL fragment or a class name in a production response tells an
         * attacker about the system; the detail belongs in the log, which is where it goes.
         */
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            // One that brings its own answer is answered with that, wherever it was stopped.
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($e instanceof WordsNotKept) {
                return Refusal::because([$e->getMessage()], 'strategy_core');
            }

            // Closed since the door was asked, or asked for without one.
            if ($e instanceof OfficeIsClosed) {
                return WorkforceDoor::closed($e->why);
            }

            [$status, $error, [$english, $arabic]] = match (true) {
                // An illegal analytical question is the caller's mistake, and saying which part of
                // it was illegal is the whole value of the message. These are written for a person to
                // read and carry no internal detail — the field name and the registries' own labels.
                $e instanceof InvalidAnalyticsQuery => [
                    $e->status,
                    $e->status === 403 ? 'forbidden' : 'invalid_query',
                    [$e->getMessage(), $e->arabic ?? (string) __('refusals.query', ['attribute' => SpokenValidator::nameOf($e->field, 'ar')], 'ar')],
                ],
                $e instanceof ValidationException => [422, 'validation_failed', Refusal::words('invalid')],
                $e instanceof AuthenticationException => [401, 'unauthenticated', Refusal::words('signed_out')],
                $e instanceof AuthorizationException => [403, 'forbidden', Refusal::words('forbidden')],
                // Its own code rather than the generic one, because the dashboard acts on it:
                // a client that asked to combine companies and may not falls back to the one
                // company it was already showing instead of displaying an error page.
                $e instanceof CombinedScopeNotPermitted => [403, 'combined_scope_forbidden', Refusal::inBoth($e->getMessage(), 403)],
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => [404, 'not_found', Refusal::words('not_found')],
                $e instanceof RefusedInBoth,
                $e instanceof MissingPermission => [$e->getStatusCode(), 'http_error', [$e->getMessage(), $e->arabic]],
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(),
                    'http_error',
                    Refusal::inBoth($e->getMessage(), $e->getStatusCode()),
                ],
                default => [500, 'server_error', Refusal::words('our_fault')],
            };

            $payload = ['error' => $error, 'message' => $english, 'message_ar' => $arabic];
            $inArabic = app()->getLocale() === 'ar';

            // What was wrong with each field is said in the reader's language alone, so the first of
            // it takes the place of the general sentence. In Arabic it stands in `message` as well: the
            // phone app of the release before reads that one alone, in either language.
            if ($e instanceof ValidationException) {
                $payload['errors'] = $e->errors();
                $payload['message'] = $e->getMessage();
                $payload['message_ar'] = $inArabic ? $e->getMessage() : $arabic;
            }

            if ($e instanceof InvalidAnalyticsQuery) {
                $payload['errors'] = [$e->field => [$inArabic ? $arabic : $english]];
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

            // How long to wait, where a limit was met, and whatever else goes with the status.
            return response()->json($payload, $status, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
        });
    })->create();
