<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use Illuminate\Console\Command;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Builds the OpenAPI document from the routes that actually exist.
 *
 * Generated rather than hand-written on purpose. A hand-written spec starts accurate and drifts:
 * a route gets a new permission, the document still shows the old one, and a client is written
 * against a contract the server stopped honouring months ago. Here the paths, methods and
 * required permissions are read from the router and the middleware, so the document cannot say
 * something the application does not do. Prose descriptions are the one hand-written part,
 * keyed by route name, and a route with no description is reported rather than shipped blank.
 */
final class GenerateOpenApi extends Command
{
    protected $signature = 'premier:openapi {--output=../docs/openapi.json} {--check}';

    protected $description = 'Generate the OpenAPI document from the live route table';

    public function handle(): int
    {
        $paths = [];
        $undocumented = [];

        foreach ($this->apiRoutes() as $route) {
            $name = (string) $route->getName();
            $uri = '/'.ltrim($route->uri(), '/');
            $openApiPath = preg_replace('/\{(\w+)\??\}/', '{$1}', $uri) ?? $uri;

            $description = self::DESCRIPTIONS[$name] ?? null;

            if ($description === null) {
                $undocumented[] = $name;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $paths[$openApiPath][mb_strtolower($method)] = $this->operation($route, $name, $description);
            }
        }

        ksort($paths);

        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Premier Dashboard API',
                'version' => '1.0.0',
                'summary' => 'Private executive dashboard over Odoo. Read-only with respect to Odoo.',
                'description' => $this->overview(),
                'contact' => ['name' => 'Internal platform — not a public API'],
            ],
            'servers' => $this->servers(),
            'tags' => $this->tags(),
            'paths' => $paths,
            'components' => $this->components(),
            'security' => [['bearerAuth' => []]],
        ];

        $json = json_encode(
            $document,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        if ($json === false) {
            $this->error('The document could not be encoded.');

            return self::FAILURE;
        }

        $output = $this->option('output');
        $target = Str::startsWith($output, '/') ? $output : base_path($output);

        if ($this->option('check')) {
            $existing = is_file($target) ? (string) file_get_contents($target) : '';

            if (trim($existing) !== trim($json)) {
                $this->error('docs/openapi.json is out of date. Run: php artisan premier:openapi');

                return self::FAILURE;
            }

            $this->info('OpenAPI document is up to date.');

            return self::SUCCESS;
        }

        @mkdir(dirname($target), 0o755, true);
        file_put_contents($target, $json."\n");

        $this->info('Wrote '.$target);
        $this->line(sprintf(
            '%d paths, %d operations.',
            count($paths),
            array_sum(array_map('count', $paths)),
        ));

        if ($undocumented !== []) {
            $this->newLine();
            $this->warn(count($undocumented).' route(s) have no description:');

            foreach ($undocumented as $routeName) {
                $this->line('  '.$routeName);
            }

            // A blank description in a shipped spec is worse than a missing route: it looks
            // documented. Fail so it is noticed now rather than by whoever writes the client.
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Where the API is.
     *
     * The document is committed to the repository, so it is generated on whichever machine
     * happens to run the command — and said `http://localhost:8000`, "This deployment", to
     * everybody who read it afterwards (ODO-03). A relative URL is true of every deployment
     * and of none in particular, which is the only honest thing a committed artefact can say.
     * A configured, non-local APP_URL is named first, because then the generator does know.
     *
     * @return list<array<string, string>>
     */
    private function servers(): array
    {
        $url = rtrim((string) config('app.url'), '/');
        $relative = [
            'url' => '/',
            'description' => 'The deployment serving this document. Paths below are absolute from the site root.',
        ];

        $isLocal = $url === ''
            || preg_match('#^https?://(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$#i', $url) === 1;

        if ($isLocal) {
            return [
                $relative,
                ['url' => $url !== '' ? $url : 'http://localhost', 'description' => 'A local development server.'],
            ];
        }

        return [['url' => $url, 'description' => 'This deployment.'], $relative];
    }

    /**
     * @return list<RoutingRoute>
     */
    private function apiRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'api/v1'))
            ->sortBy(fn (RoutingRoute $route): string => $route->uri())
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(RoutingRoute $route, string $name, ?string $description): array
    {
        $middleware = $route->gatherMiddleware();
        $permissions = $this->permissionsFrom($middleware);
        $isPublic = ! in_array('auth:sanctum', $middleware, true);
        $throttle = $this->throttleFrom($middleware);

        $operation = [
            'operationId' => Str::camel(str_replace(['api.v1.', '.', '-'], ['', '_', '_'], $name)),
            'summary' => $description ?? 'UNDOCUMENTED — add a description in GenerateOpenApi.',
            'tags' => [$this->tagFor($route->uri())],
            'parameters' => $this->parameters($route),
            'responses' => $this->responses($route, $permissions, $isPublic),
        ];

        if ($permissions !== []) {
            $operation['x-required-permissions'] = $permissions;
            $operation['description'] = 'Requires: '.implode(', ', $permissions)
                .'. The owner account holds every permission implicitly.';
        }

        if (in_array('two_factor', $middleware, true)) {
            $operation['x-requires-two-factor'] = true;
            $operation['description'] = ($operation['description'] ?? '')
                .' A confirmed second factor is required, including for the owner.';
        }

        if (in_array('reauth', $middleware, true)) {
            $operation['x-requires-recent-authentication'] = true;
            $operation['description'] = ($operation['description'] ?? '')
                .' The password must have been confirmed within the administrative window'
                .' (`premier.admin_reauth_window_minutes`). Otherwise the answer is 403'
                .' `reauth_required`, carrying `window_minutes`; confirm at'
                .' POST /auth/reauthenticate and send the request again.';
        }

        if ($this->isGuarded($middleware)) {
            $operation['x-guardrail'] = Str::before(Str::after((string) collect($middleware)
                ->first(static fn (mixed $entry): bool => is_string($entry) && Str::startsWith($entry, 'guardrail:')), 'guardrail:'), ',');
            $operation['description'] = ($operation['description'] ?? '')
                .' Under the guardrails. A policy may hold this until somebody releases it (409'
                .' `guardrail_held`) or refuse it (423 `guardrail_blocked`); either way nothing was done, and'
                .' `guardrail` names the policy and the rule. Where a policy only advises, the answer is the'
                .' ordinary one and carries `X-Guardrail-Effect`, `X-Guardrail-Decision` and a percent-encoded'
                .' `X-Guardrail-Message`.';
        }

        if ($throttle !== null) {
            $operation['x-rate-limit'] = $throttle;
        }

        if ($isPublic) {
            $operation['security'] = [];
        }

        if (in_array(mb_strtoupper($route->methods()[0]), ['POST', 'PUT', 'PATCH'], true)) {
            $operation['requestBody'] = [
                'required' => true,
                'content' => ['application/json' => ['schema' => ['type' => 'object']]],
            ];
        }

        return $operation;
    }

    /** @param  list<mixed>  $middleware */
    private function isGuarded(array $middleware): bool
    {
        foreach ($middleware as $entry) {
            if (is_string($entry) && Str::startsWith($entry, 'guardrail:')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $middleware
     * @return list<string>
     */
    private function permissionsFrom(array $middleware): array
    {
        $permissions = [];

        foreach ($middleware as $entry) {
            if (Str::startsWith($entry, 'permission:')) {
                // The middleware takes pipe-separated alternatives: any one of them suffices.
                foreach (explode('|', Str::after($entry, 'permission:')) as $permission) {
                    $permissions[] = $permission;
                }
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @param  list<string>  $middleware
     */
    private function throttleFrom(array $middleware): ?string
    {
        // A route can carry more than one limiter — the group's and its own — and both run.
        // Reporting only the first made the tighter bucket on sign-in and re-authentication
        // invisible in the published contract.
        $buckets = [];

        foreach ($middleware as $entry) {
            if (Str::startsWith($entry, 'throttle:')) {
                $buckets[] = Str::after($entry, 'throttle:');
            }
        }

        return $buckets === [] ? null : implode(', ', array_unique($buckets));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parameters(RoutingRoute $route): array
    {
        $parameters = [];

        foreach ($route->parameterNames() as $parameter) {
            /*
             * The type comes from the route's own constraint, not from a list of names.
             *
             * This used to answer "integer unless the parameter is called `token`", and that was
             * true while every id in a URL was a database key. It is not: `/customers/{customer}`
             * and `/suppliers/{supplier}` take a counterparty identity, which is the pair
             * `<connectionId>:<odooId>` — an Odoo id names a partner only inside one Odoo
             * database, and two connected accounts collide on every one of them. The generated
             * contract went on calling those integers, which is a document promising a shape the
             * route refuses.
             *
             * Derived rather than listed, and only where the route actually says something: a
             * parameter constrained to digits (`whereNumber()`, which writes `[0-9]+`) is an
             * integer, one constrained to anything else is a string, and one with no constraint
             * keeps the old name-based guess — those are route-model bindings on numeric keys,
             * and widening the rule to them would describe `{conversation}` as a string on no
             * evidence. The next route to carry a composite id is then described correctly
             * without anyone remembering to add it here.
             *
             * This also corrects `DELETE /auth/sessions/{token}`, which the name-based rule called
             * a string while the route constrains it to digits and the controller takes
             * `int $tokenId`.
             */
            $constraint = $route->wheres[$parameter] ?? null;

            $type = match (true) {
                $constraint === '[0-9]+' => 'integer',
                $constraint !== null => 'string',
                default => $parameter === 'token' ? 'string' : 'integer',
            };

            $parameters[] = [
                'name' => $parameter,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => $type],
            ];
        }

        if (mb_strtoupper($route->methods()[0]) !== 'GET') {
            return $parameters;
        }

        $parameters[] = [
            'name' => 'companies',
            'in' => 'query',
            'required' => false,
            'description' => 'Comma-separated company ids. Narrows the permitted set; it never widens it. '
                .'Asking only for a company you were not granted returns an empty result, not an error.',
            'schema' => ['type' => 'string', 'example' => '1,2'],
        ];

        if (Str::contains($route->uri(), ['dashboard', 'sales', 'finance', 'inventory', 'kpis', 'insights'])) {
            $parameters[] = [
                'name' => 'range',
                'in' => 'query',
                'required' => false,
                // `presets()` is a list, so `array_keys()` published the enum as 0, 1, 2 …
                // for every analytics endpoint. A client generated from that document could
                // not name a single range the server accepts.
                'schema' => ['type' => 'string', 'enum' => DateRange::presets()],
            ];
            $parameters[] = [
                'name' => 'currency',
                'in' => 'query',
                'required' => false,
                'description' => 'Reporting currency. A figure whose rate is missing comes back unavailable, never converted at parity.',
                'schema' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
            ];
        }

        if (Str::endsWith($route->uri(), 'insights')) {
            foreach (['start', 'end'] as $bound) {
                $parameters[] = [
                    'name' => $bound,
                    'in' => 'query',
                    'required' => false,
                    'description' => 'A custom window, in the business timezone. Required together, '
                        .'and required when range is custom. A named range wins over both.',
                    'schema' => ['type' => 'string', 'format' => 'date'],
                ];
            }

            $parameters[] = [
                'name' => 'severity',
                'in' => 'query',
                'required' => false,
                'description' => 'Narrows the findings returned. meta.counts then describes what came '
                    .'back and meta.found what the period holds, so a filtered screen can say both.',
                'schema' => ['type' => 'string', 'enum' => Insight::SEVERITIES],
            ];
        }

        /*
         * The paged record lists, matched by the end of their path — and only where the path has
         * no parameter in it.
         *
         * The suffix test alone was true of `customers/{customer}/products`, which is a
         * customer's own purchasing aggregated by product and takes none of the four parameters
         * below: the published contract advertised paging and a sort order on an endpoint that
         * silently ignores both, and said of `sort` that anything outside `meta.sortable` is
         * "rejected, not silently ignored" on an endpoint with no `meta.sortable` at all. A
         * client generated from that is written against parameters the server will not honour.
         *
         * Every genuine list here is a collection at the top of the API — `orders`,
         * `invoices`, `products`, `inventory/balances` — and none of them carries a path
         * parameter, so this excludes the nested aggregate and nothing else. A future nested
         * list that really is paged states its own parameters rather than inheriting them from
         * the last word of its URL.
         */
        foreach (['orders', 'invoices', 'products', 'inventory/balances', 'inventory/lots', 'audit-log', 'notifications'] as $listPath) {
            if (! Str::endsWith($route->uri(), $listPath) || Str::contains($route->uri(), '{')) {
                continue;
            }

            $parameters[] = ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]];
            $parameters[] = ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]];
            $parameters[] = [
                'name' => 'sort',
                'in' => 'query',
                'description' => 'One of meta.sortable for this endpoint. Anything else is rejected, not silently ignored.',
                'schema' => ['type' => 'string'],
            ];
            $parameters[] = ['name' => 'direction', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]];
            break;
        }

        return $parameters;
    }

    /**
     * The success codes and bodies each operation actually answers with.
     *
     * Route name => code => body kind. A route with no entry answers `200` with the shared
     * envelope, which is true of about nine operations in ten. The entries are the exceptions,
     * and each was read off the controller rather than inferred from the verb.
     *
     * ## Why this is a map and not a rule
     *
     * It used to be `($method === 'POST' ? '201' : '200')`, which the generator could not
     * know. There are 74 POST routes under api/v1 and 24 places in the API controllers that
     * answer 201, so the majority of the document's 201s named a code the server never sends —
     * and a client generated from it treats the 200 it actually gets as a failure. Four
     * further codes were absent altogether: the 202 `POST /exports` answers when the file is
     * still being built, the 202 and 409 from a cancellation, the 204 from deleting a
     * decision, and the 409 from the two-factor and connection endpoints.
     *
     * The body was the same mistake in the other direction: one untyped `Envelope`, with
     * `required: ["data"]`, was asserted of all 244 success responses. Roughly twenty
     * endpoints answer a flat object with no `data` key at all, and three stream a file.
     *
     * `Tests\Architecture\OpenApiResponseContractTest` holds this map against the
     * application — not against its own regeneration, which is all `--check` can do.
     *
     * @var array<string, array<string, string>>
     */
    private const SUCCESS_RESPONSES = [
        // ── Flat objects, no envelope ──────────────────────────────────────────────────
        'api.v1.auth.me' => ['200' => 'Identity'],
        'api.v1.auth.logout' => ['200' => 'Acknowledgement'],
        'api.v1.auth.logout-all' => ['200' => 'Acknowledgement'],
        'api.v1.auth.sessions.revoke' => ['200' => 'Acknowledgement'],
        'api.v1.auth.password.update' => ['200' => 'Acknowledgement'],
        'api.v1.auth.federated.store' => ['201' => 'Envelope'],
        'api.v1.auth.federated.destroy' => ['200' => 'Envelope'],
        'api.v1.auth.two-factor.begin' => ['200' => 'TwoFactorEnrolment'],
        'api.v1.auth.two-factor.confirm' => ['200' => 'RecoveryCodes'],
        'api.v1.auth.two-factor.recovery-codes' => ['200' => 'RecoveryCodes'],
        'api.v1.auth.two-factor.disable' => ['200' => 'Acknowledgement'],
        'api.v1.auth.devices.destroy' => ['200' => 'Acknowledgement'],
        // 200 when the device was already registered, 201 the first time. Same body.
        'api.v1.auth.devices.store' => ['200' => 'DeviceRegistration', '201' => 'DeviceRegistration'],

        // ── No body at all ─────────────────────────────────────────────────────────────
        'api.v1.insights.decisions.destroy' => ['204' => 'None'],

        // ── A file, not JSON ───────────────────────────────────────────────────────────
        'api.v1.exports.download' => ['200' => 'Binary'],
        'api.v1.ai.conversations.attachments.download' => ['200' => 'Binary'],
        'api.v1.legal.entities.correspondence.evidence.download' => ['200' => 'Binary'],
        'api.v1.legal.entities.documents.download' => ['200' => 'Binary'],
        'api.v1.admin.reconciliation.export' => ['200' => 'Binary'],

        // ── Created ───────────────────────────────────────────────────────────────────
        'api.v1.legal.entities.audit-runs.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-requirements.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-requirements.assess' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-requirements.evidence.attach' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-requirements.controls.link' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-requirements.review-task' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.supersede' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.decision-request' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.evidence.attach' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.review-task' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-records.notices.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-notices.approval-request' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-workflows.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-workflows.runs.start' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-workflows.run-steps.evidence' => ['201' => 'Envelope'],
        'api.v1.legal.entities.sanctions-runs.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.internal-controls.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.internal-controls.tests.store' => ['201' => 'Envelope'],
        'api.v1.legal.sanctions-lists.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-reports.export' => ['201' => 'Envelope'],
        'api.v1.legal.entities.compliance-reports.saved.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.legal-cost-entries.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.audit-findings.remediation-requests.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.books-audit.findings.remediation-requests.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.books-audit.sweeps.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.books-audit.export' => ['201' => 'Envelope'],
        'api.v1.legal.custom-reports.store' => ['201' => 'Envelope'],
        'api.v1.legal.custom-reports.export' => ['201' => 'Envelope'],
        'api.v1.legal.closing.periods.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.access.store' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.policies.store' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.policies.revise' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.policies.rollback' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.policies.end' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.decisions.override' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.decisions.correct' => ['201' => 'Envelope'],
        'api.v1.legal.guardrails.decisions.emergency' => ['201' => 'Envelope'],
        'api.v1.legal.closing.missing-data.store' => ['201' => 'Envelope'],
        'api.v1.legal.closing.review.request' => ['201' => 'Envelope'],
        'api.v1.legal.closing.approval.request' => ['201' => 'Envelope'],
        'api.v1.legal.closing.documents.store' => ['201' => 'Envelope'],
        'api.v1.legal.closing.packages.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.approval-request' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.documents.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.drafts.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.reply' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.requirements.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.revision' => ['201' => 'Envelope'],
        'api.v1.legal.entities.correspondence.tasks.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.documents.clauses.obligation' => ['201' => 'Envelope'],
        'api.v1.legal.entities.documents.links.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.documents.renewal-obligation' => ['201' => 'Envelope'],
        'api.v1.legal.mailboxes.store' => ['201' => 'Envelope'],
        // Read by a worker, so the answer is that it has been asked for.
        'api.v1.legal.entities.documents.readings.store' => ['202' => 'Envelope'],
        // 201 on all three steps of each register: a proposal, a request for approval and a
        // revision each create a row. A revision is one more proposal, and what it would replace is
        // not touched until it is approved.
        'api.v1.legal.entities.tax-provisions.store' => ['201' => 'Envelope'],
        'api.v1.legal.tax-provisions.approval' => ['201' => 'Envelope'],
        'api.v1.legal.tax-provisions.supersede' => ['201' => 'Envelope'],
        'api.v1.legal.entities.tax-credits.store' => ['201' => 'Envelope'],
        'api.v1.legal.tax-credits.approval' => ['201' => 'Envelope'],
        'api.v1.legal.tax-credits.supersede' => ['201' => 'Envelope'],
        'api.v1.legal.entities.tax-adjustments.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.tax-period-results.store' => ['201' => 'Envelope'],
        'api.v1.legal.tax-period-results.approval' => ['201' => 'Envelope'],
        'api.v1.legal.tax-period-results.supersede' => ['201' => 'Envelope'],
        'api.v1.admin.brands.mappings.store' => ['201' => 'Envelope'],
        'api.v1.admin.brands.store' => ['201' => 'Envelope'],
        'api.v1.admin.odoo.store' => ['201' => 'Envelope'],
        // Both, like `auth.devices.store`: 201 the first time a host is authorised, 200 when
        // the request revives a row somebody had revoked.
        'api.v1.admin.odoo.hosts.authorize' => ['200' => 'Envelope', '201' => 'Envelope'],
        'api.v1.admin.roles.store' => ['201' => 'Envelope'],
        'api.v1.admin.thresholds.store' => ['201' => 'Envelope'],
        'api.v1.admin.users.store' => ['201' => 'Envelope'],
        'api.v1.ai.benchmarks.store' => ['201' => 'Envelope'],
        'api.v1.ai.conversations.ask' => ['201' => 'Envelope'],
        'api.v1.ai.conversations.attachments.store' => ['201' => 'Envelope'],
        'api.v1.analytics.cash-flow.assumptions.store' => ['201' => 'Envelope'],
        'api.v1.analytics.query.export' => ['201' => 'Envelope'],
        'api.v1.analytics.reorder.export' => ['201' => 'Envelope'],
        'api.v1.analytics.what-if.scenarios.export' => ['201' => 'Envelope'],
        'api.v1.analytics.what-if.scenarios.store' => ['201' => 'Envelope'],
        'api.v1.budgets.export' => ['201' => 'Envelope'],
        'api.v1.budgets.plans.store' => ['201' => 'Envelope'],
        'api.v1.budgets.store' => ['201' => 'Envelope'],
        'api.v1.dashboards.duplicate' => ['201' => 'Envelope'],
        'api.v1.dashboards.store' => ['201' => 'Envelope'],
        'api.v1.insights.decisions.store' => ['201' => 'Envelope'],
        'api.v1.reports.saved.store' => ['201' => 'Envelope'],
        'api.v1.reports.schedules.store' => ['201' => 'Envelope'],
        'api.v1.saved-analyses.store' => ['201' => 'Envelope'],
        'api.v1.targets.store' => ['201' => 'Envelope'],
        'api.v1.analytics.reorder.decisions.store' => ['201' => 'Envelope'],

        // ── Accepted, and finished-already where the work was quick ───────────────────
        // A queued export that an idle worker finished inside the brief wait answers 201 with
        // the completed row; one still running answers 202 with the row to watch. The
        // generator's own prose for this operation said so while its machine-generated
        // responses block listed 201 alone.
        'api.v1.exports.store' => ['201' => 'Envelope', '202' => 'Envelope'],
        // ── V4's Legal & Compliance Center ────────────────────────────────────────────
        // Three creations. A legal entity, a dated fact and a proposed company link each
        // answer 201 with the row; the two routes that decide an existing link answer 200,
        // because verifying or ending a link creates nothing.
        'api.v1.legal.entities.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.activities.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.crossings.documents.describe' => ['201' => 'Envelope'],
        'api.v1.legal.entities.crossings.classes.describe' => ['201' => 'Envelope'],
        'api.v1.legal.entities.crossings.classifications.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.presences.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.related-parties.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.related-parties.facts.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.related-parties.pairs.store' => ['201' => 'Envelope'],
        'api.v1.legal.intercompany-links.store' => ['202' => 'Envelope'],
        'api.v1.legal.entities.arrangements.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.arrangements.entries.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.arrangements.evidence.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.transfer-pricing.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.transfer-pricing.export' => ['201' => 'Envelope'],
        'api.v1.legal.entities.transfer-pricing.approval.request' => ['202' => 'Envelope'],
        'api.v1.legal.treaties.store' => ['201' => 'Envelope'],
        'api.v1.legal.treaties.versions.store' => ['201' => 'Envelope'],
        'api.v1.legal.treaties.versions.activation.request' => ['202' => 'Envelope'],
        'api.v1.legal.entities.presences.conclusion.request' => ['202' => 'Envelope'],
        'api.v1.legal.entities.facts.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.companies.propose' => ['201' => 'Envelope'],

        /*
         * §18's register. The nouns answer 202 and the verbs 200 or 201, which is the distinction
         * the route names already draw: `recording` raises a request for somebody else to decide
         * — accepted, not done — and `record` is the write.
         */
        // §15's merge reviews. Raising a proposal answers 201 with the row; asking for the
        // decision answers 202, because an approval is accepted and not yet granted.
        'api.v1.legal.packs.merge-reviews.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.merge-reviews.decision' => ['202' => 'Envelope'],
        'api.v1.client-errors.report' => ['202' => 'Envelope'],
        'api.v1.platform.locales.bundle' => ['304' => 'Envelope'],
        'api.v1.admin.locales.store' => ['200' => 'Envelope'],
        'api.v1.legal.expansion-studies.store' => ['201' => 'Envelope'],
        // §20's simulator. Saving a scenario answers 201 with the row; asking for a plan to be
        // adopted answers 201 with the approval request, because the decision itself is made on the
        // shared approval surface and is not granted by asking.
        'api.v1.legal.simulations.store' => ['201' => 'Envelope'],
        'api.v1.legal.simulations.approval' => ['201' => 'Envelope'],
        'api.v1.legal.entities.cases.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.cases.risks.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.risks.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.risks.actions.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.risks.evidence.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.risks.closure-approval' => ['201' => 'Envelope'],
        'api.v1.legal.entities.risks.penalty-estimates.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.store' => ['201' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.recording' => ['202' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.withdrawal' => ['202' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.registrations.attestation' => ['202' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.registrations.attest' => ['201' => 'Envelope'],
        'api.v1.legal.entities.governance-acts.registrations.withdrawal' => ['202' => 'Envelope'],
        // §8's source registry. Registering a source, recording a version and asking for
        // permission to accept one each answer 201 with the row; accepting, rejecting, withdrawing
        // and reviewing answer 200, because each of those decides a row that already exists.
        'api.v1.legal.obligations.evidence.store' => ['201' => 'Envelope'],
        'api.v1.legal.obligations.overrides.store' => ['201' => 'Envelope'],
        'api.v1.legal.obligations.tasks.store' => ['201' => 'Envelope'],
        'api.v1.legal.jurisdictions.store' => ['201' => 'Envelope'],
        'api.v1.legal.jurisdictions.authorities.store' => ['201' => 'Envelope'],
        'api.v1.legal.sources.store' => ['201' => 'Envelope'],
        'api.v1.legal.sources.versions.store' => ['201' => 'Envelope'],
        'api.v1.legal.sources.versions.acceptance' => ['201' => 'Envelope'],
        'api.v1.legal.sources.texts.store' => ['201' => 'Envelope'],
        'api.v1.legal.sources.coverage.certification' => ['201' => 'Envelope'],
        'api.v1.legal.changes.version' => ['201' => 'Envelope'],
        'api.v1.legal.changes.recommendations.store' => ['201' => 'Envelope'],
        // §6's packs and §7's rules. Creating a pack, recording a version of either, writing a
        // rule, proposing one, citing a text and asking for permission to publish or activate each
        // answer 201 with the row or the approval; publishing, activating, withdrawing, taking
        // responsibility and moving a review state answer 200, because each decides a row that
        // already exists. Removing a citation answers 204: there is nothing left to return, and a
        // body saying so would invite a client to read a deletion as a record.
        'api.v1.legal.packs.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.versions.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.versions.publication' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.versions.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.versions.propose' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.versions.cite' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.versions.activation' => ['201' => 'Envelope'],
        'api.v1.legal.standing-tasks.store' => ['201' => 'Envelope'],
        'api.v1.legal.packs.rules.versions.uncite' => ['204' => 'None'],
        // The product files. Everything recorded answers 201 with the file it was recorded in, and a
        // request for somebody else's decision answers 202.
        'api.v1.legal.entities.product-parties.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-adverse-events.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.documents.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.import-restrictions.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.labels.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.parties.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.safety-documents.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.site-certificates.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.verdicts.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-parties.sites.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-recalls.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-recalls.tasks.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-recalls.texts.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-sites.certificates.store' => ['201' => 'Envelope'],
        'api.v1.legal.products.claims.store' => ['201' => 'Envelope'],
        'api.v1.legal.products.files.store' => ['201' => 'Envelope'],
        'api.v1.legal.products.formulations.store' => ['201' => 'Envelope'],
        'api.v1.legal.product-files.verdicts.decision-request' => ['202' => 'Envelope'],
        'api.v1.legal.product-recalls.texts.approval-request' => ['202' => 'Envelope'],
        'api.v1.exports.cancel' => ['202' => 'Envelope'],
        'api.v1.admin.reconciliation.run' => ['202' => 'Envelope'],
        'api.v1.admin.sync.discover' => ['202' => 'Envelope'],
        'api.v1.admin.sync.run' => ['202' => 'Envelope'],
        'api.v1.admin.sync.verify' => ['202' => 'Envelope'],
    ];

    /**
     * Operations that answer 409 on a state the caller cannot see from outside.
     *
     * Not a validation failure and not a permission refusal: the request was well formed and
     * allowed, and the thing it names is in a state that refuses it — a cancellation of an
     * export that has already finished, a second enrolment over a live one, a connection with
     * dependents, a reconciliation already running, a download whose file has expired.
     *
     * @var list<string>
     */
    private const CONFLICTS = [
        'api.v1.admin.odoo.destroy',
        'api.v1.admin.reconciliation.run',
        'api.v1.analytics.reorder.decisions.store',
        'api.v1.auth.two-factor.begin',
        'api.v1.auth.two-factor.recovery-codes',
        'api.v1.exports.cancel',
        'api.v1.exports.download',
        // A file identical to one already held, a stored copy that is not the file that arrived, and
        // a mailbox no mail service is connected to.
        'api.v1.legal.entities.correspondence.evidence.download',
        'api.v1.legal.entities.documents.download',
        'api.v1.legal.entities.documents.store',
        'api.v1.legal.mailboxes.messages',
        // A company already claimed by another legal entity, a link verified twice, a link
        // ended twice. None of those is a validation failure — the request named real rows
        // and the caller was allowed to send it; the link is simply in a state that refuses
        // it, and a reader outside the centre cannot see that state to avoid the call.
        'api.v1.legal.entities.companies.propose',
        'api.v1.legal.entities.companies.verify',
        'api.v1.legal.entities.companies.unlink',
        // A source reviewed twice into the same state, a version rejected when it is already in
        // force, a version withdrawn when it was never accepted. Each is a state the caller cannot
        // see from outside, not a validation failure.
        'api.v1.legal.jurisdictions.destroy',
        'api.v1.legal.jurisdictions.authorities.destroy',
        'api.v1.legal.sources.review',
        'api.v1.legal.sources.versions.reject',
        'api.v1.legal.sources.versions.withdraw',
        // A check that reported no difference, or one somebody has already read. The caller sees the
        // queue, not the moment a colleague emptied part of it.
        'api.v1.legal.sources.checks.reviewed',
        // Answers 409 when no model has been approved for the task and 502 for every other
        // gateway refusal. Found by holding this map against the controllers rather than by
        // reading: neither code was in the document.
        'api.v1.ai.conversations.voice.transcribe',
    ];

    /**
     * What a declared body kind refers to.
     *
     * @return array<string, mixed>
     */
    private function successContent(string $kind): array
    {
        return match ($kind) {
            // 204. No content key at all — an empty `content` would still assert a body.
            'None' => [],
            'Binary' => ['content' => ['application/octet-stream' => [
                'schema' => ['type' => 'string', 'format' => 'binary'],
            ]]],
            default => ['content' => ['application/json' => [
                'schema' => ['$ref' => '#/components/schemas/'.$kind],
            ]]],
        };
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    private function responses(RoutingRoute $route, array $permissions, bool $isPublic): array
    {
        $method = mb_strtoupper($route->methods()[0]);
        $name = (string) $route->getName();

        $responses = [];

        foreach (self::SUCCESS_RESPONSES[$name] ?? ['200' => 'Envelope'] as $code => $kind) {
            $responses[(string) $code] = [
                'description' => self::SUCCESS_DESCRIPTIONS[(string) $code] ?? 'Success',
            ] + $this->successContent($kind);
        }

        if (! $isPublic) {
            $responses['401'] = ['$ref' => '#/components/responses/Unauthenticated'];
        }

        if ($permissions !== []) {
            $responses['403'] = ['$ref' => '#/components/responses/Forbidden'];
        }

        if ($route->parameterNames() !== []) {
            $responses['404'] = ['$ref' => '#/components/responses/NotFound'];
        }

        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $responses['422'] = ['$ref' => '#/components/responses/ValidationFailed'];
        }

        if (in_array($name, self::CONFLICTS, true)) {
            $responses['409'] = ['$ref' => '#/components/responses/Conflict'];
        }

        if ($this->isGuarded($route->gatherMiddleware())) {
            $responses['409'] = ['$ref' => '#/components/responses/GuardrailHeld'];
            $responses['423'] = ['$ref' => '#/components/responses/GuardrailRefused'];
        }

        $responses['429'] = ['$ref' => '#/components/responses/TooManyRequests'];

        return $responses;
    }

    /**
     * What each success code means here, so the document says why there are two of them.
     *
     * @var array<string, string>
     */
    private const SUCCESS_DESCRIPTIONS = [
        '200' => 'Success',
        '201' => 'Created',
        '202' => 'Accepted — the work is under way and the body carries the row to watch',
        '204' => 'Done. No body.',
    ];

    private function tagFor(string $uri): string
    {
        return match (true) {
            Str::contains($uri, 'auth') => 'Authentication',
            Str::contains($uri, 'admin/odoo') => 'Odoo connection',
            Str::contains($uri, 'admin/sync') => 'Synchronisation',
            Str::contains($uri, 'admin') => 'Administration',
            Str::contains($uri, 'exports') => 'Exports',
            Str::contains($uri, 'notifications') => 'Notifications',
            Str::contains($uri, 'targets') => 'Targets',
            Str::contains($uri, ['orders', 'invoices', 'products', 'inventory']) => 'Records',
            default => 'Analytics',
        };
    }

    /**
     * @return list<array<string, string>>
     */
    private function tags(): array
    {
        return [
            ['name' => 'Authentication', 'description' => 'Sign in, two-factor, sessions and devices. There is no registration endpoint.'],
            ['name' => 'Analytics', 'description' => 'The dashboard figures. Money is returned as decimal strings.'],
            ['name' => 'Records', 'description' => 'Orders, invoices, products and stock, mirrored from Odoo.'],
            ['name' => 'Targets', 'description' => 'Sales targets. Stored here only; never written to Odoo.'],
            ['name' => 'Budgets', 'description' => 'Local budgets and the plans that generate them, measured against the records. Management planning, kept separate from the accounting records and never written to Odoo.'],
            ['name' => 'Notifications', 'description' => 'A person\'s own alerts and the rules behind them.'],
            ['name' => 'Exports', 'description' => 'CSV, XLSX and PDF. Links expire; the audit record does not.'],
            ['name' => 'Administration', 'description' => 'Users, roles, companies, brands and stock rules.'],
            ['name' => 'Odoo connection', 'description' => 'Credentials and health. The API key is never returned.'],
            ['name' => 'Synchronisation', 'description' => 'Sync health and manual runs.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function components(): array
    {
        return [
            'securitySchemes' => [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'description' => 'A Sanctum personal access token from POST /api/v1/auth/login. '
                        .'The token carries the permissions its owner held when it was issued, so narrowing a '
                        .'role revokes that person\'s existing tokens.',
                ],
            ],
            'schemas' => [
                'Envelope' => [
                    'type' => 'object',
                    'description' => 'Every successful response is { data, meta }. meta carries pagination, '
                        .'the company scope actually applied, and how fresh the underlying data is.',
                    'properties' => [
                        'data' => ['description' => 'A record, a list of records, or a map of metrics.'],
                        'meta' => ['$ref' => '#/components/schemas/Meta'],
                    ],
                    'required' => ['data'],
                ],
                'Acknowledgement' => [
                    'type' => 'object',
                    'description' => 'A flat object carrying one sentence and no data. These operations change '
                        .'something and have nothing to return: there is no `data` key and a client that reads '
                        .'one will find it absent. Until this review the document declared the shared envelope '
                        .'here, whose `data` is required.',
                    'properties' => [
                        'message' => ['type' => 'string', 'description' => 'What happened, in the request language.'],
                    ],
                    'required' => ['message'],
                ],
                'Identity' => [
                    'type' => 'object',
                    'description' => 'The signed-in account and what this server is serving. Flat, not enveloped.',
                    'properties' => [
                        'user' => [
                            'type' => 'object',
                            'description' => 'The account and its permissions, the companies it may choose between '
                                .'(`companies`), and the ones a request that names none is answered for '
                                .'(`selected_company_ids`).',
                        ],
                        'server_time' => ['type' => 'string', 'format' => 'date-time'],
                        'demo_mode' => [
                            'type' => 'boolean',
                            'description' => 'Follows the active connection\'s provider, not an environment flag — '
                                .'so it cannot be left true after go-live.',
                        ],
                        'data_source' => ['type' => 'string', 'description' => 'Where the figures on this server come from.'],
                    ],
                    'required' => ['user', 'server_time', 'demo_mode', 'data_source'],
                ],
                'TwoFactorEnrolment' => [
                    'type' => 'object',
                    'description' => 'The material to enrol an authenticator with. Shown once, at the start of '
                        .'enrolment; nothing here is retrievable afterwards.',
                    'properties' => [
                        'secret' => ['type' => 'string'],
                        'otpauth_uri' => ['type' => 'string'],
                        'qr_svg' => ['type' => 'string', 'description' => 'The same URI as an inline SVG.'],
                        'message' => ['type' => 'string'],
                    ],
                    'required' => ['secret', 'otpauth_uri', 'qr_svg', 'message'],
                ],
                'RecoveryCodes' => [
                    'type' => 'object',
                    'description' => 'Single-use recovery codes, shown exactly once. They are stored hashed and '
                        .'cannot be read back, so a client that does not show them loses them.',
                    'properties' => [
                        'recovery_codes' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'message' => ['type' => 'string'],
                    ],
                    'required' => ['recovery_codes', 'message'],
                ],
                'DeviceRegistration' => [
                    'type' => 'object',
                    'description' => 'The registered device. 201 the first time a token is seen, 200 when it was '
                        .'already registered — the body is the same either way, which is why both are declared.',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'message' => ['type' => 'string'],
                    ],
                    'required' => ['id', 'message'],
                ],
                'Meta' => [
                    'type' => 'object',
                    'description' => 'What was actually asked and answered. Present on every list and every '
                        .'analytics response; absent where there is nothing to say about scope or freshness. '
                        .'`company_scope` is the companies the server applied, which is not always the set the '
                        .'caller asked for: a company the caller may not see is dropped, silently to the query '
                        .'and visibly here.',
                    'properties' => [
                        'total' => ['type' => 'integer', 'description' => 'Rows matching the filter, across every page.'],
                        'per_page' => ['type' => 'integer'],
                        'current_page' => ['type' => 'integer'],
                        'last_page' => ['type' => 'integer'],
                        'from' => ['type' => ['integer', 'null'], 'description' => 'Index of the first row on this page, 1-based.'],
                        'to' => ['type' => ['integer', 'null']],
                        'sort' => ['type' => 'string', 'description' => 'The column actually sorted on.'],
                        'direction' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                        'sortable' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Every column this endpoint will sort by. A `sort` outside this '
                                .'list is refused, never interpolated.',
                        ],
                        'sort_fallback' => [
                            'type' => ['string', 'null'],
                            'description' => 'Set when the requested sort was not available to this caller — a '
                                .'cost column without the permission for it — and names what was used instead.',
                        ],
                        'company_scope' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'range' => ['$ref' => '#/components/schemas/Range'],
                        'reporting_currency' => ['type' => 'string'],
                        'freshness' => ['$ref' => '#/components/schemas/Freshness'],
                    ],
                ],
                'Range' => [
                    'type' => 'object',
                    'description' => 'The days a figure covers, resolved by the server in the business '
                        .'timezone. A client sends `range` by name and reads the resolved dates back from here; '
                        .'it does not work them out for itself.',
                    'properties' => [
                        'preset' => ['type' => 'string', 'description' => 'e.g. last_30_days, this_month, custom.'],
                        'start' => ['type' => 'string', 'format' => 'date'],
                        'end' => ['type' => 'string', 'format' => 'date', 'description' => 'Inclusive.'],
                        'days' => ['type' => 'integer'],
                        'granularity' => ['type' => 'string', 'description' => 'The bucket a series is grouped into.'],
                    ],
                ],
                'Freshness' => [
                    'type' => 'object',
                    'description' => 'When the mirror this answer was computed from last caught up with Odoo. '
                        .'A figure is only as current as its sync, and saying so is the difference between a '
                        .'stale number and a wrong one.',
                    'properties' => [
                        'synced_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                        'age_minutes' => ['type' => ['integer', 'null']],
                        'is_stale' => ['type' => 'boolean'],
                    ],
                ],
                'Money' => [
                    'type' => 'object',
                    'description' => 'An amount and the currency it is in. The amount is a DECIMAL STRING, '
                        .'never a number: JSON numbers are doubles in JavaScript and Dart, and a fils is lost '
                        .'in the rounding.',
                    'properties' => [
                        'amount' => ['type' => 'string', 'examples' => ['665756.004']],
                        'currency' => ['type' => 'string', 'examples' => ['KWD']],
                        'decimals' => ['type' => 'integer', 'description' => 'KWD, BHD and OMR are 3; JPY is 0; most are 2.'],
                    ],
                    'required' => ['amount', 'currency'],
                ],
                'Metric' => [
                    'type' => 'object',
                    'description' => 'One figure. `state` is ok, estimated, range or unavailable. An '
                        .'unavailable figure carries value null plus a reason and a bilingual explanation — '
                        .'never a zero, which would read as a real result. A `range` figure carries value '
                        .'null too, plus `low` and `high`: it is known only to fall between those two bounds, '
                        .'and no midpoint is published because nobody computed one and each bound is true at '
                        .'one end only. A client that has not been taught the state must show it as '
                        .'unavailable rather than render either bound as the amount.',
                    'properties' => [
                        'state' => ['type' => 'string', 'enum' => ['ok', 'estimated', 'range', 'unavailable']],
                        'value' => [
                            'type' => ['string', 'integer', 'null'],
                            'description' => 'A money amount is a DECIMAL STRING so a JavaScript or Dart client '
                                .'cannot lose precision parsing it as a double.',
                        ],
                        'currency' => ['type' => ['string', 'null']],
                        'decimals' => ['type' => ['integer', 'null'], 'description' => 'KWD is 3, most others 2.'],
                        'reason' => ['type' => ['string', 'null']],
                        'detail' => ['type' => ['string', 'null']],
                        'detail_ar' => ['type' => ['string', 'null']],
                        'basis' => [
                            'type' => ['string', 'null'],
                            'description' => 'How an `estimated` figure was arrived at, in English — the '
                                .'substitution that was made, so the reader can judge the number.',
                        ],
                        'basis_ar' => ['type' => ['string', 'null']],
                        'low' => [
                            'type' => ['string', 'integer', 'null'],
                            'description' => 'The lower bound of a `range` figure, as a decimal string. Null '
                                .'in every other state. Present with `high` or not at all.',
                        ],
                        'high' => [
                            'type' => ['string', 'integer', 'null'],
                            'description' => 'The upper bound of a `range` figure, as a decimal string.',
                        ],
                        'meta' => [
                            'type' => ['object', 'null'],
                            'description' => 'Whatever this particular figure needs to be read honestly: the '
                                .'record count behind it, the currencies that went into it, its unit.',
                        ],
                    ],
                    'required' => ['state'],
                ],
                'Error' => [
                    'type' => 'object',
                    'properties' => [
                        'error' => ['type' => 'string'],
                        'message' => ['type' => 'string'],
                        'errors' => ['type' => 'object'],
                    ],
                ],
            ],
            'responses' => [
                'Unauthenticated' => [
                    'description' => 'No valid token.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'Forbidden' => [
                    'description' => 'Authenticated, but the role does not include this.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'Conflict' => [
                    'description' => 'The request was well formed and permitted, and the thing it names is in a '
                        .'state that refuses it — an export that has already finished, an enrolment over a live '
                        .'one, a connection with dependents, a pass already running, a download that has expired. '
                        .'Not a validation failure: sending it again unchanged will not help.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'GuardrailHeld' => [
                    'description' => 'Nothing was done. Either a policy asks for a person first, in which case '
                        .'`error` is `guardrail_held` and `guardrail.release` says whether somebody has been '
                        .'asked; or the thing named is in a state that refuses the request, as for any other '
                        .'conflict. Sent again unchanged after a release, a held request goes through once.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'GuardrailRefused' => [
                    'description' => 'Nothing was done. `error` is `guardrail_blocked`, and `guardrail` names the '
                        .'policy and the version of the rule it rests on. Not a permission: the caller holds '
                        .'what the route asks for.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'NotFound' => [
                    'description' => 'No such record — including a record that exists in a company the caller '
                        .'was not granted. Deliberately 404 rather than 403, since 403 would confirm it exists.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'ValidationFailed' => [
                    'description' => 'Invalid input. Sign-in failures also return 422, identically for an unknown '
                        .'email and a wrong password, so the endpoint cannot be used to discover accounts.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
                'TooManyRequests' => [
                    'description' => 'Rate limited.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                ],
            ],
        ];
    }

    private function overview(): string
    {
        return <<<'MARKDOWN'
        The API behind the Premier Dashboard web and mobile clients. Private to the owner's
        organisation: accounts are created by the owner and there is no registration endpoint.

        ## Odoo is read-only

        Nothing here writes to Odoo. Records are served from a local mirror that a scheduled sync
        fills by reading. Targets, brands, stock rules and notification settings live only in this
        platform and are never sent back.

        ## Figures refuse rather than mislead

        Money is returned as decimal strings, not numbers, so a client cannot lose precision
        parsing it. A figure that cannot be computed honestly — a missing exchange rate, no cost
        posted, a permission not held — comes back with `state: "unavailable"`, `value: null` and
        a reason in both languages. It is never zero and never converted at parity.

        Orders and invoices are separate figures and are never added together: they are the same
        money at two stages. Cost of revenue is excluded from operating expenses so it is not
        deducted twice.

        ## Two layers of authorization

        A route gate decides whether an endpoint answers at all. A per-figure gate decides whether
        a sensitive number inside an open response is filled in. A manager may legitimately open
        the dashboard and still have no business seeing the bank balance.

        Company isolation fails closed: a caller granted no companies sees nothing, and the
        `companies` query parameter narrows the permitted set without ever widening it.

        ## The contract header

        A shipped mobile build sends `X-Premier-Contract` with the integer it was compiled
        against, and every response carries the integer this deployment serves. A build older
        than the oldest one still supported is refused with `426` and `client_outdated`; a build
        newer than the server is refused with `409` and `server_outdated`. The number is bumped
        only for a change an existing client cannot survive — a field removed or renamed, a type
        changed, an envelope reshaped. Adding a field is not a bump, and a caller that sends no
        such header is not checked.
        MARKDOWN;
    }

    /**
     * Hand-written prose, keyed by route name. The only part of this document a person writes.
     */
    private const DESCRIPTIONS = [
        'api.v1.auth.login' => 'Sign in. Returns a token, or a two-factor challenge when one is enrolled.',
        'api.v1.auth.login.two-factor' => 'Complete a two-factor challenge with a TOTP code or a single-use recovery code.',
        'api.v1.auth.login.federated' => 'Sign in with a Google or Apple ID token. The token is verified against the provider\'s published keys and must have been issued for this installation. It signs in only an account that is already linked: no account is ever created, and an account holding a second factor still receives a challenge.',
        'api.v1.auth.federated.index' => 'The Google and Apple accounts linked to the signed-in account.',
        'api.v1.auth.federated.store' => 'Link a Google or Apple account to the signed-in account. Behind reauthentication.',
        'api.v1.auth.federated.destroy' => 'Remove a Google or Apple link from the signed-in account.',
        'api.v1.auth.me' => 'The signed-in account, its permissions and its companies.',
        'api.v1.auth.logout' => 'Revoke the token used for this request.',
        'api.v1.auth.logout-all' => 'Revoke every token for this account, on every device.',
        'api.v1.auth.sessions' => 'Active sessions. Token values are never returned.',
        'api.v1.auth.sessions.revoke' => 'Revoke one session by id.',
        'api.v1.auth.password.update' => 'Change the password. Revokes every other session.',
        'api.v1.auth.reauthenticate' => 'Confirm the password, and the second factor where one is enrolled, '
            .'to reopen the administrative window on this token. Issues nothing and revokes nothing.',
        'api.v1.auth.two-factor.begin' => 'Start two-factor enrolment: returns a secret, an otpauth URI and a QR code.',
        'api.v1.auth.two-factor.confirm' => 'Confirm enrolment with a code, and receive eight single-use recovery codes.',
        'api.v1.auth.two-factor.recovery-codes' => 'Replace the recovery codes. The old ones stop working immediately.',
        'api.v1.auth.two-factor.disable' => 'Turn two-factor off. Password required.',
        'api.v1.auth.devices.index' => 'Registered devices for push notifications.',
        'api.v1.auth.devices.store' => 'Register this device for push. Tokens are stored hashed and never returned.',
        'api.v1.auth.devices.destroy' => 'Stop sending push to a device.',
        'api.v1.companies.index' => 'The companies this account may see.',
        'api.v1.companies.selection.update' => 'Choose which companies this reader is looking at — the only request that stores a selection. Every scoped read accepts a `companies` parameter and is answered for exactly the companies it names, and nothing more: a read does not become the reader\'s default, so a second tab, a deep link or a background poll cannot relocate their other surfaces mid-session. This is the act that does. The body names the companies as a list of ids; an empty list means "every company I may see" and clears the stored choice, so a reader who has stopped choosing a company is not left pinned to it. `all` is a report shape rather than a place to be and is refused here. The list is resolved exactly as it is on a read — a combination of more than one company needs reports.view_combined, and the result is intersected with the reader\'s own grant — so a company the reader may not see cannot be stored, and a selection that resolves to no company at all is refused rather than written down. The answer is where a request that names no company will land from now on: the stored selection if it is still authorised, otherwise the first company the reader may see.',
        'api.v1.analytics.metrics' => 'Every metric this reader may ask for, with its complete contract: both labels, its description, the records it is measured over, its data type, its aggregation class, its unit, how currency and tax behave, the date it is measured on, the permission it needs, the dimensions it may be cut by, and whether a total may be produced by addition. The interface builds its metric switches from this, so it never offers a figure that would answer "not permitted".',
        'api.v1.analytics.dimensions' => 'Every way the numbers can be cut, which fact sources support each one, the available time grains, tax presentations, comparison modes and date presets. A dimension the mirror cannot support is listed with available=false and a reason in both languages, so the interface can disable it and say why rather than offering a filter that returns nothing.',
        'api.v1.analytics.coverage' => 'How far back the mirrored data actually reaches, per record set, with the count of records, the last successful synchronisation of each model, and whether its backfill is complete. This is what lets a long-range answer say where its history really begins instead of drawing a trend that starts at the edge of the import.',
        'api.v1.analytics.query' => 'The one door every analytical question comes through. The caller names metrics, dimensions, a time grain, filters, a tax presentation and a sort; the SQL is written from the registries alone, so nothing executable crosses the boundary. Totals are computed over the whole filtered set rather than by adding the page, ratios are recomputed from their own components at every level, money is converted at each transaction\'s own date through its own company\'s base currency, and a figure that cannot be computed comes back unavailable with a reason rather than as a zero. Set compare to return both periods with the absolute change, the percentage change and each group\'s share of the overall movement; a ranked comparison pairs the two periods across the whole filtered set before taking a page, so a group below one period\'s cut is never reported as new or as lost. With a comparison, sort also accepts change:<metric> and change_percent:<metric> to rank by the movement itself rather than by the figure. Without one, either is refused.',
        'api.v1.analytics.query.export' => 'The same question as /analytics/query, answered into a file instead of a payload. Section 16 asks that an export match the exact displayed view, and a ranking assembled in the browser has no entry in any report catalogue: the breakdown, the figures, the order and the page size were all chosen a moment ago. So the body is the query body — same metrics, same dimensions, same filters, same tax presentation, same sort, same comparison — plus a format and a scope. The question is re-run through the same registries and the same company scope rather than re-specified, so the file cannot disagree with the screen it came from, and with a comparison the two periods are paired across the whole filtered set before anything is ordered or paged. scope defaults to page, the rows the reader was looking at; scope=all walks every group behind them, by offset, up to the export row ceiling. Columns are the registries\' own labels in the reader\'s language, each figure brings its earlier period, its change and its percentage change, and an unavailable figure writes its reason rather than a zero. The file carries the period, companies, currency, order, page, comparison window and filters in its own provenance block. Needs reports.export as well as dashboard.view: looking at a ranking and carrying it out of the building are two permissions. The answer is an export record; the bytes come down from /exports/download/{token}, once, before it expires.',
        'api.v1.analytics.forecast' => 'What the measured history of one metric suggests comes next, and which of its buckets it does not explain. The history is read through the same engine as every other question, so a projection of revenue starts from the revenue the dashboard shows. Every method is deterministic arithmetic — a repeated last value, a repeated cycle, a moving average, a least-squares line, or a line fitted to deseasonalised values — and the one used is whichever scored the smallest mean absolute error on held-out buckets of this very series; the others are returned beside it so the choice can be checked. An error is published only where it was measured over at least two held-out windows: a method held out from once was compared on what it scored and publishes none of the three figures, and a method the history was too short to hold anything out from was never scored at all. Both carry `accuracy.reason` in either language, with the observations publishing would take, in place of the figures — on the chosen method and on every candidate — because a blank error column reads as a method that scored badly rather than as one whose figure is withheld. A hole in the series moves the fit onto the run of buckets that ends the history rather than cancelling the answer, and `projection.buckets_excluded` names the measured buckets that took no part in it, with the reason in either language. The band around each point is the spread of those measured errors, widening with distance, and it is omitted rather than invented where the backtest had no errors to measure. A bucket still filling up — the window stops mid-month, or the month is this one — is reported and left out of both the history and the fit, because a part-figure fitted as a whole one projects the missing part forward as a fall. A window holding more buckets than one page of the engine is read from its recent end rather than its oldest, and `buckets_dropped` says how many of the earliest fell off, so a projection is never fitted on a history that stops months before the question. Too little history answers with what it would need rather than with a line. Anomalies are flagged by a median-and-MAD modified z-score against a deseasonalised baseline, and say what was measured and what was expected, never why.',
        'api.v1.analytics.abc.options' => 'What ABC analysis may be run on: the figures whose parts add to a whole, and the entity kinds a ranking classifies. Read from the metrics\' own aggregation classes rather than listed, so a figure offered here is a figure the ranking accepts. Distinct counts and ratios are excluded and the reason is given: a cumulative share is a share of a total, and one customer buying two products is one customer in the total and two in the rows, while a percentage has no parts to apportion at all. The entity list is what a picker offers rather than what the engine permits — any dimension the figure\'s own fact source supports will be ranked.',
        'api.v1.analytics.abc.index' => 'Ranked cumulative contribution over one figure and one kind of entity: which few products, customers, suppliers, brands or categories account for most of it, and which many account for little. The figure is read through the same engine as every other question, so the revenue a product is classified on is the revenue the dashboard shows for it, and the total the shares are shares of is the engine\'s own total rather than one this module added up — a figure the engine will not total, such as quantities in units that do not convert, is not classified either, and comes back with that reason. Thresholds default to the first 80% of contribution for class A and the next 15% for class B, and both are the caller\'s to change. The entity that carries the cumulative across a threshold is inside the class below it, so class A reaches its share rather than stopping short of it, and a run of equal contributions is never split: every member takes the class its first member reached, with the realised share of each class reported beside the threshold asked for. Shares are shares of the positive contribution, because a cumulative share only runs from nought to a hundred when nothing in it subtracts; an entity that contributed nothing, took value out, or whose figure could not be measured is reported in a class of its own with its own reason rather than filed at the bottom of the tail, and the positive, negative and net totals are given together. Classification happens over the whole filtered set before any page is taken, so the first page of a catalogue is not class A by construction. Set compare to classify a second period beside this one and pair the two entity by entity: each period is classified against its OWN contribution, so a class says where an entity stood among its contemporaries rather than how big it was — a product that sold the same amount in both months can move from B to A because the catalogue around it shrank, and measuring this period against last period\'s total would instead report every entity as having declined in a quiet month. Each paired row carries both classes, both shares, both figures and the movement between the letters: improved, declined, unchanged, entered (classified now and not before) or left (classified before and not now), and no movement at all where neither period put the entity in a letter, since a dormant line that is now negative has moved but not between classes a threshold put it in. An entity that appears in only one of the two periods is still a row, which is the whole value of pairing. A balance is refused a comparison: a snapshot source takes no date filter, so two periods of it are the same balance read twice and every entity would report an unchanged class.',
        'api.v1.analytics.subscriptions.coverage' => 'How much subscription history this platform actually has, per connection and for the period in view. Odoo keeps a subscription\'s present state and not its past: there is no table of what a contract was worth last March, so churn, expansion, contraction, retention and cohort retention cannot be read out of the mirror the way revenue can. What exists instead is a record this platform writes for itself — one measurement per subscription per day on which something about it changed — and it begins on the day observation began, never earlier. Nothing is backfilled and nothing is inferred backwards from the state a contract is in now, because a contract that is running today tells you nothing about whether it was running, paused or worth half as much a year ago. So this route exists to be called before the movement and cohort routes rather than after them: it reports the first day observed, the number of days on which the look was taken, the span those days cover, the gap between the two, and how many subscriptions were in the last look. For the period asked about it answers covered, partial or not_covered, with the reason and a sentence in either language naming the first day there is any history for, so a screen can say the period starts before the record does rather than drawing a flat line through months nobody measured. The days observed are counted from the run ledger and not from the measurements, which is what separates a day on which nothing changed from a day on which nobody looked — the two are identical in the data and opposite in meaning. A connection whose Odoo subscriptions live in a model this platform does not mirror is observed not at all and says so. Needs sales.view with dashboard.view.',
        'api.v1.analytics.subscriptions.renewals' => 'Subscriptions billing inside a forward window, soonest first — the one subscription figure that needs no observed history, because `next_invoice_date` is Odoo\'s own field and is mirrored verbatim. No renewal date is computed here from a start date and a cycle length: Odoo\'s scheduler moves that field itself for pauses, manual postponements and plan changes, and a date this platform worked out would disagree with the one the customer is actually invoiced on. It is not a metric because the subscription fact source is a snapshot and takes no date filter, so the registry cannot ask a forward-looking question of it at all; and the period selected on the dashboard is deliberately ignored for the same reason the reorder list ignores it — a renewal due next week is due next week whichever month is in view. Only contracts in Odoo\'s running stage are counted: one already moved to a renewal quotation, to churn or to a pause is not something coming up, and the stage travels on every row. Each monthly amount is converted at the date it bills, through its own company\'s base currency, and a contract with no rate on that date is counted in the number due and left out of the amount rather than converted at a rate nobody recorded. Two things the response says about itself rather than leaving to be inferred: a billing date is the date Odoo expects to invoice on and not a promise, since a customer can cancel the day before; and the amount is what each contract is worth per month, which is not what the next invoice will come to unless it bills monthly, so `billing_cycle_key` travels with every row instead of the figure being multiplied up. A date Odoo has left in the past is reported with a negative `days_until` and counted in `overdue` rather than hidden, because an uninvoiced renewal is worth seeing. Where the contract\'s own term ends inside the window, that is a term finishing and not a renewal, and the end date is on the row. Needs sales.view with dashboard.view; the window defaults to 30 days and reaches at most a year.',
        'api.v1.analytics.subscriptions.series' => 'What the book of recurring revenue has been worth at every date this platform looked, as a series rather than as a bridge. One point per bucket of the grain asked for, taken at the LAST observation inside that bucket, because a book of subscriptions is a balance and a month\'s figure is what it stood at when the month ended rather than an average of its days. Only dates actually observed produce a point: Odoo keeps no history of what a subscription was worth, so a line drawn smoothly through a month nobody looked at would be a picture of data that does not exist, and the space between two observations is therefore left empty. Each point counts the subscriptions in a billing stage with an amount recorded, and the distinct customers behind them, so a book that grew because contracts grew can be told from one that grew because customers were added. Each point is converted at its OWN date\'s exchange rate, which is where this route deliberately disagrees with the bridge: a bridge holds one rate so that a currency moving is not reported as expansion, while a growth line is asking what the book was worth at the time, and what it was worth in March is March\'s rate. A point holding a subscription in a currency with no rate for that date reports no figure at all rather than a total short by that contract, and the currencies that could not be converted are listed beside the series with their counts. A period beginning before observation did is narrowed to the first observation rather than answered from nothing, and a period with no observation in it at all is refused by name. Needs sales.view with dashboard.view.',
        'api.v1.analytics.subscriptions.movement' => 'What recurring revenue did over a period and which contracts did it: the opening book, new subscriptions, expansion, contraction, churn and the closing book, with the five parts guaranteed to reconcile to the two ends. Both ends are read from this platform\'s own observations rather than from Odoo, for the reason the coverage route gives, so a period that begins before observation did is refused by name instead of answered from a shorter history — a period half-covered would report every subscription alive at the first observation as new, which is the single most misleading number this module could produce. Each subscription is classified once and only once by comparing its last measurement at or before the opening date with its last at or before the closing date: absent then and billing now is new, billing then and not now is churn, worth more is expansion, worth less is contraction. A contract that was paused is out of the billing book and leaves it as churn, because a paused contract bills nothing, and it returns as new rather than as expansion if it resumes — which is honest, if blunt, and the stage it is in travels on the row so a reader can see what happened. Both ends are converted at the closing date\'s rate, deliberately: converting each end at its own date would report a currency that moved against the reporting currency as expansion or contraction, and a subscription whose price has not changed since the day it was signed must not appear in either column. A subscription in a currency with no rate on that date is reported apart, per currency, with its count and the rate that is missing, and is left out of all five parts rather than counted as nothing. Retention is published beside the bridge — gross revenue retention, net revenue retention, revenue churn and customer churn — each withheld rather than returned as nought or a hundred where its denominator is nought, because a period that opened with no subscriptions has no retention to report. Every figure is measured; none is projected. Needs sales.view with dashboard.view.',
        'api.v1.analytics.subscriptions.cohorts' => 'How long subscriptions last, grouped by the month they began. The cohort is cut on the first contract date Odoo records, falling back to the subscription start date, so a contract that has been renewed three times belongs to the month it was first signed and not to the month of its current term — the other reading would show every renewal as a new customer and no churn at all. For each cohort the response follows the months after it opened and reports how many of its subscriptions were still billing at the end of each, as a count and as a share of the cohort. A month this platform had not yet begun observing is marked observed=false with null counts rather than nought, because an empty cohort row and a cohort that lost everybody are the same shape and opposite facts; the coverage block says where the record begins, and the first months of an old cohort will legitimately be blank for as long as the platform is younger than the business. Lifetime is published separately and in two parts that are never added or averaged together: subscriptions that have ended, measured between the start and end dates Odoo itself records, with a mean and a median; and subscriptions still running, measured from their start to today, which is a floor on their eventual life and not an estimate of it. Mixing the two understates the lifetime of a healthy book by counting every live contract as though it ended this morning, so each carries its own basis sentence in either language. Needs sales.view_customers as well as dashboard.view: a cohort table is a statement about named groups of customers, which is a different grant from reading the revenue total.',
        'api.v1.analytics.reorder' => 'What to buy, how much of it, when, and the arithmetic that said so — per company and product. A reorder point and an order-up-to level: the point is the demand expected over the supplier\'s wait plus the days until this list is read again, plus a safety stock, and crossing it is what says it is time to buy; the level is the demand expected over the target coverage plus the same safety stock, and the suggested quantity is the difference between it and the inventory position. The position is on hand less what is owed to customers plus what is already coming, with reserved stock counted once rather than subtracted twice, and the definition travels on the payload. Every term is measured rather than assumed: the demand is the same forecast the forecast endpoint publishes, over the last two years of confirmed order lines at a monthly grain, with a month the engine could not measure left out rather than read as a month nobody ordered in and a month still filling up left out of the fit; the wait is measured from this company\'s own completed purchase orders, falling back to that supplier\'s wider history and then to a figure an owner entered; and the safety stock is that forecast\'s own published error scaled to the cover window, combined with the measured spread of the supplier\'s deliveries, at the configured service level. Where the forecast published no error figure no safety stock is published either, the point covers the expected demand alone, and it is labelled a floor rather than a target. Service level, safety stock method, minimum and maximum coverage days, review frequency, lead time, minimum order quantity, packaging multiple and purchase budget are all configurable, each resolved field by field down a chain of product, supplier, brand, company and every company, and the recommendation reports which width each setting came from and which rule. The estimated purchase cost is the last price actually paid for the product in that company, in the currency that order was agreed in, with the date it was placed; no cost is attached where nothing needs ordering, and totals are reported per currency rather than converted. Risk runs out of stock, critical, at risk, adequate, and not assessable — a refusal naming the term that could not be measured, never a quantity computed as though the missing term were nought. A reader holding inventory.view without sales.view is answered with the shelf and the wait and refused the quantity by name. A period chosen on the dashboard does not move any of this: replenishment is a question about today. Name products to ask about any of them; name none and the configured low-stock list is used, which needs a threshold somebody typed. Group by supplier for the report the buying is actually done from. Nothing on this route creates a purchase order, here or in Odoo, and no recommendation is withheld to fit a budget.',
        'api.v1.analytics.reorder.decisions' => 'The decision that stands for each product, per company: what somebody here approved, rejected, marked as ordered or withdrew, who they were, when, and against which figure. Section 34 asks for local approval, rejection and notes, and every word of that is local — nothing on this module is written to Odoo and no status here was ever inferred from a purchase order found there, which section 34 forbids outright. Each decision says so on its own payload rather than only in this documentation, because a field called ordered is the one a reader is most likely to take for a fact about Odoo. The log behind it is append-only, so what stands is the latest entry rather than a column anyone edited, and a decision carries the quantity, the reorder point, the cost and the risk it was taken against: a decision is taken about a number, and the number moves as the shelf and the forecast move. Name products to ask about some of them; name none and every product decided about in the companies in view comes back. Reading needs inventory.view with the rest of the module; taking a decision needs inventory.decide_reorder as well, and meta.can_decide says whether this reader holds it.',
        'api.v1.analytics.reorder.decisions.history' => 'Every decision ever taken about one product in one company, newest first. Both the company and the product are required: a company is never inferred from whatever scope happens to be selected, and a log read across a whole catalogue is a feed rather than an answer. The sequence is the point — approved at two hundred, withdrawn, approved again at two hundred and forty is a different story from approved, and only the log tells it. Nothing in it is edited or deleted; a change of mind is a new entry, which is why a note written months ago still reads as what was thought at the time. Each entry carries the figures the decision was taken against and the person who took it, and says on its face that it is this platform\'s own record and not anything in Odoo.',
        'api.v1.analytics.reorder.decisions.store' => 'Record what somebody decided about one recommendation: approved, rejected, ordered or cleared, with an optional note and an optional reference of their own. Section 34 asks for local approval, rejection and notes and forbids both writing to Odoo and marking a recommendation as ordered without evidence or an explicit local status — this is that explicit local status, and it raises no purchase order anywhere. The company and the product are both required and the company is checked against what the reader was granted rather than defaulted from the scope in view: a decision filed against whichever company happened to be selected is the kind of mistake that is invisible until somebody buys for the wrong branch. The figures the decision is taken against are recomputed here rather than taken from the request, because a quantity a caller supplies is a quantity a caller can invent and the whole value of storing it is that the arithmetic produced it; a cleared decision stores no figures at all, since withdrawing a decision is not a decision about a number. Send against_quantity to name the figure you had on screen and the decision is refused with 409 if it has moved since, with both numbers: an owner clicking approve on two hundred units has not approved two hundred and forty, and filing the larger figure under their name because the page refreshed between the render and the click would forge a decision. Needs inventory.decide_reorder as well as inventory.view, because looking at a recommendation and committing somebody\'s money to it are different acts.',
        'api.v1.analytics.reorder.export' => 'The reorder list as a file. Section 34 asks for an export, and this is the one screen in the platform where a file is the natural end of the work: a buyer takes the list to a supplier and a manager takes it to a meeting, and neither of them does that inside a browser tab. The body is the reorder body — the same products, the same risk filter, the same actionable-only switch — plus a format, re-run through the same engine and the same company scope rather than re-specified, so a file cannot disagree with the table it came from. Every term section 34 names gets a column and the explanation travels with the row, because a file carrying a suggested quantity and nothing else is a figure with no argument behind it and the reader of a spreadsheet three weeks from now has no screen to go back to. A product the engine would not size is a row with its reason rather than a gap, since eleven products quietly dropped would leave a file that looks complete. The local decision travels in it too, labelled as this platform\'s own record in the file\'s notes: a column headed ordered, read by somebody who was not there, is otherwise taken for a purchase order in Odoo, and there is none. Quantities stay in each product\'s own unit and costs in the currency the last purchase was agreed in, neither added across products nor converted. Needs reports.export as well as inventory.view, and the answer is an export record: the bytes come down from /exports/download/{token}, once, before it expires.',
        'api.v1.analytics.cash-flow' => 'Money in, money out, and what is left, day by day, week by week or month by month, over the next thirty, sixty or ninety days and up to a year. Opening cash is the posted bank and cash balance recorded in Odoo, which is not a bank statement balance, and everything after it is a projection from documents that already exist: open customer invoices on the dates each instalment falls due, supplier bills on theirs, and the unbilled part of every confirmed purchase order. No sale is forecast and no revenue is projected. That is the whole design, not an omission: a cash forecast built on projected revenue double counts the moment a forecast month overlaps an invoice already raised, and the duplicate is invisible because the invoice and the same sale both look perfectly reasonable on their own dates. The amount on each open line is its residual as at today rather than its raw balance, so a paid invoice is in no bucket and a part-paid one is in the forecast for exactly what is still owed; only the unbilled fraction of a purchase order is counted, line by line, so an order and the bill it became are never both in the figures. Two bases answer the same question two ways and are never added: confirmed puts every amount on the date its own document gives, expected moves each company\'s receivables by how late that company\'s customers have actually paid, measured from its own settled invoices. The three scenarios are the quartiles of that measured distribution rather than a number somebody moved up or down a tenth, and where a company has fewer than three settled invoices to measure, nothing is shifted and the statement says which companies those are. Outflows never move in any scenario, because this platform measures when customers pay and not when the business pays its own bills, which is also the prudent direction. Money already overdue lands in the first bucket, because the business is still owed it, and is reported separately so the first bucket is not read as this period\'s billing. Comes back with opening cash, inflows, outflows and closing cash per bucket, the minimum expected cash and the bucket it falls in, every bucket that closes below nothing, the records behind each component, and the weakest claim the figures rest on, carried on every bucket rather than in a legend. Needs finance.view; the opening balance, the inflows, the bills and the purchase commitments each need their own grant on top, and a part this reader may not see is refused by name with the balance chain stopped there rather than carried on as though the missing part were nought. Costs that have repeated often enough and regularly enough to be expected again are inferred from the ledger\'s own history, because nothing in Odoo records that a cost recurs, and they are kept in a balance chain of their own: closing cash counts only what is on a document, and closing_cash_with_assumptions adds the rent beside it rather than into it, bucket by bucket. Four occurrences at a steady interval are needed before anything is called recurring, every interval has to fall in one band rather than average out to one, a series that has gone quiet for longer than half a period is treated as finished, and the figure used is the typical charge with the latest published beside it. A projection steps forward from the most recent record, so it can never land on a date a bill already covers. A cost whose next date has passed with no record is reported and put in no bucket, because an overdue invoice is a recorded debt and a missing occurrence is not a record of anything. A planning assumption somebody entered by hand and approved locally rides in that same second chain, published as its own figure beside the inferred one: an inference rests on a history and a plan rests on a person\'s word, and a reader weighing a closing balance needs to see which is which. Only approved plans are counted, the proposals waiting on a decision are counted out loud so nobody wonders where their entry went, and a plan whose day has passed with no document is reported in no bucket for the same reason a missing recurring occurrence is. Amounts planned in another currency are converted at the as-of date\'s rate, because no rate exists for a day that has not happened, and the response says so.',
        'api.v1.analytics.cash-flow.assumptions' => 'Every planning assumption entered for the companies in scope, decided or not. A planning assumption is a cash event somebody expects and no record contains — a loan instalment, a shareholder injection, a deposit promised by hand — entered here, approved here, and counted in the cash flow statement\'s assumed chain rather than beside the documents. Each row carries what was entered, who entered it, who decided on it and when, and says for itself whether it is counted in the statement, which is why the list holds back nothing: a rejected or withdrawn plan is the record of a decision somebody took. Nothing here is written to Odoo and no accounting record is created. Needs finance.view, the same grant the statement needs; changing anything needs finance.plan_cash on top.',
        'api.v1.analytics.cash-flow.assumptions.store' => 'Enter one planned receipt or payment. It starts proposed, which means it is in no statement until somebody with the authority decides on it. The amount is unsigned and the direction carries the sign, so a plan cannot be entered as a negative receipt that reads as money arriving; the date must be today or later, because a plan about a day that has been and gone has no bucket to sit in. Amount, currency, direction, date and label cannot be changed afterwards: approving is the act of putting a figure into a forecast, so the figure has to stay the one the approver saw, and a different plan is a new row and a new decision. Needs finance.plan_cash, which no system role but the owner\'s carries, because adding money to a forecast on nobody\'s evidence but a person\'s word is not the same act as reading one. A company outside the reader\'s scope is refused as not found rather than as forbidden, since naming which ids exist is itself a disclosure.',
        'api.v1.analytics.cash-flow.assumptions.decide' => 'Approve, reject or withdraw one planning assumption, with the decider\'s name and the minute on the row. Approving puts it in the statement\'s assumed chain; rejecting leaves it recorded and counted nowhere; withdrawing takes an approved plan back out, which is the one transition a decided row allows, so a plan that has happened or has changed can leave the forecast without the figure it was approved at being edited. A plan already rejected is not re-approved — it is entered again. Needs finance.plan_cash. A row in another company, or one no decision may touch, is refused as not found.',
        'api.v1.analytics.what-if' => 'The period that has happened, recomputed under assumptions somebody supplied. The baseline column is not a second opinion: it is the same revenue, cost of sales, gross profit, margin, operating expenses and net profit the finance screen shows, read through the same permission guards against the same ledger, so an owner can never be shown a simulator whose starting point disagrees with their dashboard. Every hole propagates for the same reason — a reader without finance.view_profit gets a withheld profit in both columns, a company with no cost of sales posted gets no simulated cost, and nothing is stood in at nought to fill a gap. Five of the thirteen assumptions section 36 names are modelled, because five of them are arithmetic over figures this ledger measures: selling price and discount move revenue, sales volume moves revenue and cost of sales together, purchase cost moves cost of sales, and operating expenses move as a block. The other eight are declared beside them with the reason each is not modelled rather than accepted and quietly ignored, because an assumption the server dropped comes back looking exactly like an answer. A price or discount assumption is refused unless a sales volume assumption arrives with it: section 36 forbids supposing that volume holds unless that is explicitly selected, and nought is a perfectly good answer that is now a stated one. Every figure in the scenario column is marked estimated and carries the sentence saying it is simulated and not an accounting figure, so no client can render it beside a measured one without the difference showing. Comes back with the baseline, the scenario, the change in each figure in money and in share of itself, the margin change in percentage points rather than per cent, a sensitivity row per assumption that moves that one lever to either side of what was asked while holding the rest, a break-even revenue with the assumption that cost of sales moves with revenue and operating expenses do not written beside it, and the undated size of the cash effect. The cash figure carries no date on purpose: a supposed sale writes no invoice, so there is nothing for the cash flow forecast to schedule, and the two assumptions that genuinely move cash — when customers pay and when suppliers are paid — change dates rather than amounts and belong to that forecast instead. Nothing here writes: no historical record is touched, nothing is sent to Odoo, and a simulation lives as long as the request that asked for it. Needs finance.view; profit and expenses each need their own grant on top, which the answer reports.',
        'api.v1.analytics.what-if.levers' => 'What may be supposed, and the reason beside each thing that may not. Thirteen assumptions are declared, in the order section 36 names them, each with the figure it touches, its label in both languages, and whether it is modelled. Five are: selling price, discount, sales volume, purchase cost and operating expenses. Eight are not, and each says why in a sentence an owner can act on rather than a code — an exchange rate assumption would need the currency mix of the period\'s revenue, which no figure here publishes yet; tax is not a line in this profit chain because what is recoverable depends on each company\'s registration; buying more stock changes cash and the warehouse rather than the profit of a period that has already happened; the three subscription assumptions need a subscription source in Odoo, and no subscription may be inferred from repeated invoices; and the two payment-timing assumptions move cash between dates while leaving profit exactly where it was, which is the cash flow forecast\'s work and not this module\'s. Also carries the widest a single assumption may be and the rule that a price or discount assumption needs a volume assumption beside it. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios' => 'Every saved supposition this reader may run: their own first, then the ones somebody chose to share. A saved scenario holds a question and never an answer — the levers, the period it was saved about and the reporting currency — and holds no company list and no permission, because running one resolves every company and every guard against whoever runs it. That is the whole reason sharing one is safe: it shares the supposition and never the money it produced for its author. Each row says whether this reader wrote it and may therefore edit it, when it was last run, and whether it is still runnable: a scenario naming a lever this platform has stopped modelling, or one saved before the rule about volume tightened, comes back with its stored assumptions unchanged and the reason it cannot run, rather than being quietly run with the offending assumption dropped. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.store' => 'Save one supposition under a name. Checked by exactly the rules that run one, so a library cannot fill with scenarios that will not replay: every lever must be modelled, each may appear once, and a selling price or discount assumption must say what it supposes about volume. The period is stored as it was asked for — a preset such as last month, or an explicit pair of dates — and a preset is resolved afresh on every run, so a scenario saved about “last month” follows the calendar while one saved about explicit dates does not. Saving again under a name you have already used overwrites that scenario rather than accumulating a second copy, because the alternative is a library of three scenarios nobody can tell apart a month later. Nothing from a run is stored: no figure, no company list, no permission. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.run' => 'Run one saved scenario, answering in exactly the shape an ad-hoc simulation answers in — baseline, scenario, impact, sensitivity, break-even and the undated cash effect. The period and the reporting currency come from the row, because replaying a supposition under whatever period somebody happens to be looking at now would answer a question nobody saved; the companies and the permissions are the reader\'s own, every time. A scenario saved in a shape this platform no longer runs is refused with the reason named and its stored assumptions returned, so it can be edited rather than guessed at. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.compare' => 'Several saved scenarios side by side. The hard part of a comparison is that two scenarios can look comparable and not be, so three things are done rather than one. Each scenario runs against its own saved period and currency. One measured baseline is published per distinct period and currency, keyed, with every column naming the baseline it was measured against — which makes “these two are about different months” a fact in the shape of the answer rather than a sentence a client might not render. And the answer says whether the set is comparable at all, naming what the columns disagree about: a reader told the columns are not like for like can still read each one, and a reader not told will subtract one from another. Scenarios in different currencies are never converted into one another. A scenario that cannot be run is a column with its reason and no figures, and one that was asked for and is not visible to this reader is reported as not found rather than silently missing. At most five in one comparison. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.update' => 'Change what a saved scenario supposes, or its name, description or sharing. Only what is sent changes, so a rename cannot blank a description by omission, and a replacement set of assumptions is held to the same rules as a new one — editing is not a way around a rule that saving enforces. Unlike a cash planning assumption, whose amount is frozen the moment somebody approves it, a scenario is nobody\'s approval and editing it in place is the right behaviour. Only the author may change one. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.destroy' => 'Remove one saved scenario. Only the author may. A scenario this reader cannot see is reported as not found rather than as forbidden, since naming which ids exist is itself a disclosure. Nothing else is affected: a scenario holds no figure and no record, so removing one removes a question. Needs finance.view.',
        'api.v1.analytics.what-if.scenarios.export' => 'A comparison of suppositions as a file. Every figure appears twice, as it was measured and as it was supposed to be, with the change beside them: a file carrying only the simulated figure is a number with no argument behind it, and whoever reads the spreadsheet three weeks from now has no screen to go back to. A figure this reader was not permitted, or that the ledger could not produce, leaves its cells empty with the reason in the notes column, because dropping those would turn “the profit could not be read” into a file that looks complete. The notes also carry the warnings the comparison carries and, where the columns are not like for like, the plain instruction not to subtract one from another — a file travels much further from its label than a screen does. Built from a fresh run rather than from anything the client sent, so it cannot disagree with the comparison it came from. Two permissions, as with every file this platform writes: finance.view to read the figures and reports.export to take them out of the building.',
        'api.v1.tax.settings' => 'What the owner has said about each company\'s tax, what Odoo holds for it, and which reporting categories each tax could honestly be assigned. The settings decide presentation and grouping only; they never change a recorded amount. Every tax carries both readings — the classification its own Odoo record proves (rated, zero or exempt, fixed, a group of taxes, or unknown) and the reporting category the owner has declared on top of it, if any. A company nobody has configured reads as unknown rather than as registered.',
        'api.v1.tax.consistency' => 'Where the owner\'s statement about tax and Odoo\'s record of it disagree, over one period: tax posted for a company marked as not registered, no tax at all for one marked as registered, tax dated before the registration began, a registration number no fiscal position in Odoo carries, taxes with no reporting category yet, and zero rates not yet distinguished from exemptions. Each finding names what was expected, what was recorded and the evidence for both, in both languages. None of them has changed a figure, and an empty list means the two agree.',
        'api.v1.tax.settings.update' => 'Record what the owner says about one company\'s tax: whether it is registered and between which dates, its registration number, how tax should be presented by default, whether prices are quoted tax-inclusive, the reporting currency, which categories it files under, and whether the tax reports are offered at all. Stored locally and never written to Odoo. Marking a company as not registered does not erase the tax Odoo recorded for it: the amounts stand and the disagreement is reported instead.',
        'api.v1.tax.category.assign' => 'Declare which line of a return one tax is reported on, or withdraw the declaration by sending a null category. Only a category Odoo\'s own record leaves open is accepted — a tax recorded at five per cent cannot be filed here as zero-rated, because that would contradict the books rather than describe them. A tax recorded at exactly zero may be called zero-rated, exempt or out of scope, since Odoo does not distinguish those.',
        // ── V4's Legal & Compliance Center ────────────────────────────────────────────
        'api.v1.legal.fact-keys' => 'The legal facts an entity may carry, and for each one the fields its value requires, the fields it accepts, and whether it is sensitive. Sensitivity is declared per key rather than stored per row, so it cannot drift between two facts of the same kind, and a key this build does not recognise reads as sensitive rather than as open. A client uses this to decide which fields to offer and which values it must be ready to see masked.',
        'api.v1.legal.entities.index' => 'The legal entities this reader may cite: those verified-linked to a company they hold, and those granted to them directly. Each says where its identity comes from — an Odoo-mirrored company, a link somebody has proposed and nobody has verified, two Odoo accounts at once, a standalone entity whose books are kept elsewhere, or a company that does not exist yet. An entity nobody has linked is not hidden by this; it is simply reachable only through a direct grant.',
        'api.v1.legal.entities.show' => 'One legal entity in full: its identity, its dated facts with their provenance and the periods they were true in, its establishments, its registrations with each authority, and its company links with whoever proposed, verified or ended each one. A fact whose key is sensitive comes back masked unless the reader holds the sensitive-parties permission; the mask is applied where the row is presented, not where it is stored, so no copy of the value reaches a client that may not see it. `shareholding` says whether the recorded holdings add up: null means none are recorded, and `withheld` true means some are and the total is kept back with the percentages it is made of. An entity this reader cannot cite answers 404 rather than 403, because a 403 would confirm that it exists.',
        'api.v1.legal.entities.store' => 'Record a legal entity. Two kinds: a registered entity, which may carry a registration number and a tax number, and a planned one, which may not — a planned company has not registered with anybody, so a number on one is either a mistake or a real entity mislabelled. Creating an entity grants its creator direct access to it, so the person who entered it can still read it before anybody links a company. Nothing here touches Odoo, and nothing here creates a company: a legal entity is the canonical legal identity, and an Odoo company is at most one source of its books.',
        'api.v1.legal.entities.update' => 'Change a legal entity\'s own identity fields. Facts, establishments, registrations and company links are not edited here: a fact is superseded rather than rewritten, so what was believed at a past date stays readable. A status of dissolved must arrive with a dissolution date, and that date must not precede formation. The database holds both of those as well, because a constraint violation is not a message anybody can act on.',
        /*
         * §18's governance register. Every description here is written to one rule: say what the
         * platform's record IS, and never let the words imply the world moved. "Recorded" is this
         * platform's record of a decision; "registered" belongs to the proof an authority acted,
         * which is a separate row in a separate table.
         */
        'api.v1.legal.governance-act-kinds' => 'The catalogue of governance act kinds — what each one requires, which of them name parties and are therefore masked, the bodies that may decide, the decision modes, the record states, the registration outcomes and instruments. A vocabulary rather than anybody\'s data, so a client can render a form and a screen can name a masked act by its kind.',
        'api.v1.platform.state' => 'What a client asks for when it resumes: the platform\'s state version, a hash per area, the languages on offer with their direction, whether monitoring is on and the ingest address if it is, and which sign-in providers are live. Most of the time a client needs none of this — every API response carries the version in a header, so a client being used at all hears about a change on its next ordinary request and refetches only the area whose hash moved. This route is for the client that has been asleep: a handset back from the background, a tab left open overnight. Open to any signed-in reader, because needing a permission to learn what language the interface is in would be a permission check standing between a reader and the interface. The monitoring DSN is here by design — it is a write-only ingest address embedded in every browser bundle and app binary, not a credential — which is what lets the owner turn monitoring on from the dashboard and have a browser pick it up on its next request rather than its next deploy. The auth token, which IS a secret, is served nowhere.',
        'api.v1.platform.locales.offered' => 'The languages a client may offer a reader, with the direction each one runs in and how much of it is written. Direction is stored rather than guessed from the code: a maintained list of right-to-left language codes would render the first language it did not know as a left-to-right page in a right-to-left script. Coverage is rounded down, because 99.6% is not 100% and a screen claiming 100% while one label is still English has told the owner the work is finished. A built-in language reports no coverage figure at all rather than 100%, since its words are compiled into the client and this server cannot see them.',
        'api.v1.platform.locales.bundle' => 'One language\'s messages, which a client MERGES over its own compiled dictionary rather than replacing it. Three consequences, all of them wanted: every client works offline and on first run before it has ever reached this endpoint; the owner cannot empty a screen by deleting rows, because the built-in text is always underneath; and the key list stays owned by the code, which is right — a new key means new interface, and new interface is a release whatever happens to its wording. A built-in language\'s bundle is deliberately EMPTY: the client already has every word of it, and sending them again would be sending the largest payload on the platform to say what the client already knew. Served with an ETag, so a client that already holds this dictionary spends one 304 rather than a megabyte.',
        'api.v1.admin.locales.index' => 'Every language, offered or not, with its coverage against the keys the clients ask for. A language in the middle of being translated is listed and not offered, because the owner needs somewhere to keep it while they work — otherwise they do the work in a spreadsheet and lose it. Coverage is counted against the keys the CLIENTS ask for rather than the rows that exist: the question a reader has is whether they will see English on an Arabic screen, and a percentage of rows written would answer a different one.',
        'api.v1.admin.locales.store' => 'Add a language: its tag, its English and native names, and which way it runs. Created switched OFF, because a language with no messages in it would otherwise appear in the menu the moment it exists and the first reader to pick it would get an entirely English screen under its native name.',
        'api.v1.admin.locales.messages' => 'Write messages into a language. A key the clients do not know is refused BY NAME, so the owner learns they are translating something that no longer exists rather than discovering it as a label that never changes however many times they correct it. An empty value removes the row rather than storing a blank: an empty translation renders as an empty label, while a missing one falls back to text that reads. A built-in language is refused entirely — correcting Arabic or English is a code change, which is also where the review happens, and a row here would create two sources for one string with the server\'s copy silently winning on a surface nobody tested.',
        'api.v1.admin.locales.offered' => 'Offer a language to readers, or withdraw it. A language with nothing translated cannot be offered, because that is an entirely English screen under a native name. A built-in language can never be withdrawn: its dictionary is compiled into every client, so the server would be denying a language the screen is already rendering.',
        'api.v1.admin.integrations.index' => 'Every outside service this platform can be connected to — monitoring, sign in with Google, sign in with Apple — whether configured or not, with the fields each one needs, where it stands, and what may be sent to it. Unconfigured providers are listed too, because the screen is how the owner discovers that connecting monitoring is possible at all. A stored secret is NEVER returned: the response carries its last four characters so the owner can tell which key is stored from the one they rotated, and nothing else. Configured, enabled and verified are reported separately, because collapsing them is how a key with a trailing space gets a green tick.',
        'api.v1.admin.integrations.update' => 'Save a provider\'s configuration: the public fields it declared, and optionally a new secret. A field the provider never declared is refused BY NAME — a client secret pasted into the DSN box looks exactly like a typo and would land in the column that is not encrypted. The secret is optional on every save and absent means unchanged rather than cleared, so correcting a typo in a redirect URI does not mean pasting a private key again. Saving does not start sending anything, and un-verifies the row: a new endpoint is one the old round trip proved nothing about.',
        'api.v1.admin.integrations.enabled' => 'Turn a provider on or off. Enabling is a separate act from configuring, with a person and a moment recorded against it, because for monitoring it means consenting to error reports leaving the building — and pasting a key is not that consent. A provider that is not configured cannot be turned on, and the refusal names which field is missing. Turning one off keeps the key: an owner who had to paste the DSN again every time they paused reporting would stop pausing it.',
        'api.v1.admin.integrations.privacy' => 'Change what may be sent to a provider. Monitoring defaults to sending the fault and nothing around it: no request body, no query string, no headers, no cookies, no SQL, no identity, with figures and hostnames scrubbed. Each switch is the owner\'s decision, stored on the row rather than compiled in, and a policy key nothing reads is refused — a switch in the UI that does nothing is one the owner cannot tell apart from one that works. Every change is recorded with what moved, which is the one audit payload where the values matter and are safe: booleans about categories, never the data itself.',
        'api.v1.admin.integrations.verify' => 'Prove a monitoring connection by using it. A deliberate, clearly-labelled test event is posted to the DSN carrying no business data whatsoever — no fault message, no trace, no route, no person — and the owner is told one was sent, because a verification that quietly created a row in their monitoring would be a surprise in somebody else\'s system. Failures are reported by cause rather than collapsed: a refused key, a missing project, a redirect that was not followed, a rate limit and an unreachable host are different problems with different fixes. A sign-in provider cannot be verified this way and says so, rather than passing because nothing failed.',
        'api.v1.admin.errors.index' => 'The platform\'s own faults, grouped by fingerprint rather than listed: one row saying "this, four thousand times, since Tuesday" tells the owner more than four thousand identical rows. Captured by this platform itself, so the explorer works whether or not monitoring is connected and for faults that predate it. Each group carries its occurrence count, how many distinct people it reached — forty occurrences by one person and forty by forty people are different problems with the same count — the releases it was first and last seen on, and whether a resolved fault has happened again since it was resolved. Messages are stored with identifiers, figures, hostnames and names already removed, so a fault reads as a shape rather than as a record.',
        'api.v1.admin.errors.show' => 'One fault with its most recent occurrences: when each happened, on which release and route, with which status, and the stack trace through this application\'s own frames — never a vendor frame, never an argument value, never an absolute path. Who hit it is shown here, inside the platform, because that is the difference between a mystery and asking them what they were doing; sending that name outside is a separate decision with its own switch and its own default.',
        'api.v1.admin.errors.triage' => 'Move a fault to acknowledged, resolved, ignored, or back to open. Only a person does this: a status a machine moved is a status nobody trusts, and a group auto-resolved for going quiet is one that returns on the eighth day having told everybody it was dealt with. Ignoring needs a reason, because it is the one move that silences something nobody has fixed. Resolving is a claim about the future and the explorer checks it: a group resolved on Monday and last seen on Thursday is reported as regressed rather than quietly staying resolved.',
        'api.v1.client-errors.report' => 'A browser or handset reporting its own crash. Open to any signed-in user rather than behind a permission, because requiring one would mean the faults that go unreported are exactly the ones hitting people with the least access; rate limited instead. The payload is treated as untrusted and scrubbed server-side whatever the client did — a report arriving over HTTP is a payload anybody with a token can shape, and a privacy guarantee that depended on a browser would not be one. Answers 202 and says only whether the report was accepted: a client that learned its fault was the four-thousandth occurrence of a known group would be learning this platform\'s internals from a crash handler.',
        'api.v1.legal.simulation-types' => 'The twelve decisions this simulator can study before they are taken: growing sales, forming a company, opening a branch, adding an activity, entering a market, moving revenue between two companies, importing, selling digital services abroad, hiring in a new country, distributing profits, changing the legal or tax form, and passing a registration limit. Each comes with what it is about and the inputs it takes, and `meta` names every input in both languages with whether it is required and what kind of value it is, so a client draws the form from this answer rather than from a copy of it. The list of modelled types and the validator read one constant, so a type offered here is one that can be run. Nobody\'s data, so it costs legal.view alone.',
        'api.v1.legal.simulations.index' => 'The legal scenarios this reader may open: their own, and any somebody chose to share. Each row holds the question, which is the type, the date its rules are read on, the places and the figures supposed, and no part of an answer. A stored answer would go on saying what was true on the day it was worked out under a heading that says what the law requires. These are rows of the table the finance simulator saves to, filtered to those with a legal half: there is no second scenario store, and a name is one slot across both.',
        'api.v1.legal.simulations.show' => 'One scenario with everything that would stop it being answered: a type this platform cannot run, a catalogue version it no longer replays, a place that has gone, and a rule version the last answer rested on that has been replaced since, named with its pack and its successor. It also says where the plan stands: not put up for adoption, waiting, approved, rejected or adopted, with who decided and when. A scenario the reader may not open answers 404 rather than 403, because a 403 would confirm that somebody in this business is thinking about distributing profits or moving revenue.',
        'api.v1.legal.simulations.store' => 'Save a scenario: the type, the date its rules are read on, the places, the figures it supposes and any answers to questions a rule asked. The catalogue version is stamped by the server and never taken from the request. Each problem with an input comes back by code with a sentence in both languages. A request whose words describe concealment, misrepresentation, under-declaration or a structure with no purpose beyond its tax effect is refused, with the refusal recorded, and a request that is not refused is not thereby certified lawful: where planning ends and avoidance begins is a qualified adviser\'s determination on the facts. Saving again under the same name replaces the question and clears both the pinned rule versions and any approval, because each was about the question that has just changed. Nothing here writes to a legal entity, an obligation, a registration, a filing or the Odoo mirror. Needs legal.manage_entities.',
        'api.v1.legal.simulations.outcome' => 'The scenario\'s answer: what the approved rules would require in each place, the tax they would charge, the registration limits it would reach and when, the risks it raises with their potential amounts, the costs researched for it, the planning options an approved rule grants, how the answer moves when one input is moved either way, and the payments it would bring. Every line cites the jurisdiction, the rule, its version and the source behind it, and every amount carries the simulated basis in both languages. What an approved rule does not state is unknown: a place with no approved rule on a question says so rather than answering that nothing is required, a distribution with no rate in force is unknown rather than nought per cent, two approved rates in force are refused rather than chosen between, and a limit in one currency is never held against a figure in another. A rule that needs something the scenario did not say comes back as a question the author can answer. Figures about an entity come from all of its own companies or from none. The answer is recorded with the rule versions and the figures it rested on, for its runner alone, so that it can be worked out again. If a pinned rule has been replaced since, the scenario is refused with the rule, its pack and its successor named. Without finance.view the measured figures are withheld by name, and without legal.view_financial_exposure the modelled amounts are.',
        'api.v1.legal.simulations.approval' => 'Ask for a scenario to be adopted as the plan. This creates the request and decides nothing: the decision is made where every other approval is decided. What a decider signs for is the question and never a figure worked out from it, so editing the scenario invalidates the approval rather than carrying it onto a different question. An adopted plan is a record that somebody adopted it. It is not a finding that the law agrees, not a compliance status, and it enters no compliance count. A scenario that cannot be answered as it stands cannot be put up for a decision.',
        'api.v1.legal.simulations.destroy' => 'Remove a scenario and its author\'s and readers\' own runs of it. Only its author may. The rules, the entities and every other record are untouched, because the scenario never wrote to them.',
        'api.v1.legal.simulations.adoption' => 'Spend an approval that has been given and mark the scenario as the plan. The approval names the operation, the scenario and a digest of the question that was signed for, and it is spent once: a second use, an expired one, or one given for an earlier wording is refused by name. Nothing is formed, moved, filed or paid.',
        'api.v1.legal.simulations.runs.show' => 'Work one past run out again from what it kept, under the rule versions it recorded even where they have been replaced since, and say whether it comes to exactly the same answer. The comparison is of the whole answer by digest and not of a headline figure. A run whose rules no longer say what they said, or whose runner no longer holds a permission it rested on, is refused by name. This is not the same as asking the scenario again, which answers under the law in force today or not at all.',
        'api.v1.legal.simulations.runs' => 'What this reader\'s own runs of a scenario rested on: when each first and last ran, how often, and the rule versions with their packs. Only the runner\'s own, the author of the scenario included, because a run keeps the figures its runner was allowed to see.',
        'api.v1.legal.simulations.comparison' => 'Two to five scenarios beside each other, a row for each thing they have in common: the tax each would bring, the researched cost, the limits passed, the duties of each kind that would apply, the risks named, the duties not settled and the questions no approved rule answers. Nothing is ranked and no column is scored. A row of amounts in more than one currency says that it does not read across, and the last two rows are there because a scenario with fewer duties may only be about a place with fewer approved rules. A scenario that cannot be answered keeps its column and says so in every row.',
        'api.v1.legal.simulation-vocabulary' => 'The codes the approved rules of the places named actually compare against on a date: legal forms, activities and customs headings, each with the places and the rules that use it. A form offers these because a code no rule names gets an honest answer that helps nobody, which is that it is unknown. The list is read from the rules in force and is empty where no approved pack covers a place, which is a statement about this platform and not about the place. A code that is not listed may still be typed. Costs legal.view.',
        'api.v1.legal.expansion-dimensions' => 'The sixteen things §19 asks be compared before operating somewhere new, each with the shape its answer takes — money, a percentage, one of four permission words, a list of requirements, or a list of risks. The shape is what lets a client draw a cost cell, an eligibility answer and a banking requirement differently without knowing which dimension it is looking at, and what makes an engine returning prose where a permission was declared fail a test rather than reach a reader. Nothing in the catalogue carries a weight and nothing is ranked: sixteen incommensurable dimensions have no single number behind them, and a platform publishing one would be publishing its own opinion of what matters to this business dressed as arithmetic. A catalogue rather than anybody\'s data, so it costs legal.view alone.',
        'api.v1.legal.expansion-studies.index' => 'The expansion studies this reader may open. A study about a legal entity is readable by whoever may read that entity; a study about a company nobody has formed is readable by its author alone, because a question about where to put a company next is one an owner may not have asked their staff. Only the latest version of each study is listed. `jurisdiction_id` narrows the list to studies comparing that place and never widens whose studies are in it. Each row holds the question — the business profile and the jurisdictions being compared — and no figures at all.',
        'api.v1.legal.expansion-studies.show' => 'One study, with everything that would stop a comparison being computed from it: a catalogue version this platform no longer replays, a jurisdiction that has since gone, a profile field that no longer parses. Reported on the study itself rather than only when a comparison is asked for, so a reader is told before waiting for a matrix. `versions` lists the studies this one revises and the ones that revise it, oldest first, each with the fields it changed. A study the reader may not open answers 404 rather than 403, because a 403 would confirm it exists.',
        'api.v1.legal.expansion-studies.store' => 'Save a study: the intended activities, the target markets, the owner nationalities and the share intended, whether residence is needed, the headcount, the premises and warehousing, and the expected turnover as a BAND rather than a figure — nobody knows the turnover of a company that does not exist. The catalogue version is stamped by the server and never taken from the request, because a study claiming a version it was not written against would be replayed under rules it never saw. `revises_id` saves it as a new version of an existing study, which is left as it was: a study is revised once, by the author where it names no entity, and never about a different company. Nothing here writes to a registered legal entity, to companies, or to any Odoo-mirrored table.',
        'api.v1.legal.expansion-studies.recommendations' => '§19\'s recommendations for one study (R19.19), derived from that entity\'s own recorded facts and citing every row they rest on: each citation names the fact key, the legal_entity_facts id and the provenance, and never the value, because a citation is checkable without it and some fact kinds are sensitive. Facts whose provenance is ai_proposed are excluded from the derivation and listed separately as awaiting review. Every recommendation is an observation about the record — an activity or market claimed and not verified to §15\'s standard, target markets the study declares with no market or customer-country fact on file, a declared headcount beside a recorded employee count — and none states what any law requires. A study about a company that does not exist yet, or an entity with no fact recorded to the standard a conclusion may be drawn from, says so rather than returning an empty list of recommendations as though none were needed.',
        'api.v1.legal.expansion-studies.comparison' => 'The comparison matrix: sixteen dimensions against two or more jurisdictions, with every cell an honest envelope — a figure with the day it was read, a figure estimated with its basis stated, a band where the schedule gives one, or a refusal with its reason. An unresearched cell says nobody has looked rather than coming back blank, because a blank reads as nothing to pay, as no restriction, or as compliant. A jurisdiction whose coverage is not verified, reviewed or active contributes nothing and says so, so an empty column for that reason is distinguishable from an empty column because the place asks for nothing. Money is normalised into the study\'s reporting currency and a missing rate refuses the cell rather than dropping it, since a comparison missing one jurisdiction\'s formation cost reads as a jurisdiction that charges nothing. Cost totals are built from their items and dated by the OLDEST of them, because a reader takes one figure\'s date to be one date. The four eligibility dimensions are answered against the study\'s own profile beside the general position, with the basis each used. Taxes and reliefs are read from the approved rule versions in force on `rules_as_of` and from nowhere else: `rules.groups` lists each tax as stated, silent or not settled, with the rule version, its sources and the questions it turns on, and every place carries the subjects its packs speak on and the ones they do not. Nothing is ranked, scored or recommended, and every response carries the notice that none of it is legal or tax advice.',
        'api.v1.legal.case-vocabulary' => 'The vocabulary §21\'s case file renders through: the six case types, which of them contest a decision somebody else made, the forums a matter may be before, which side the business is on, and the stages each type may move through. The stages are per type and that is the part a client cannot guess — an objection has no pleadings and a court proceeding has no authority review — so a form built from one shared list would offer stages the server refuses. A catalogue rather than anybody\'s data, so it costs legal.view alone. A case closes decided, settled, withdrawn or lapsed; what a decision said is a document and an amount, never a score.',
        'api.v1.legal.entities.cases.index' => 'The case file for one legal entity: disputes, claims, objections, appeals, proceedings and violations, open matters first and soonest deadline first within them. A reader without legal.view_sensitive_parties gets the type, the forum, the stage, the dates and whether the next-step deadline has passed, and not the title, the counterparty or the reference — a compliance officer still sees that there are three live objections and when each must be answered. Filters are the shape of a matter and deliberately nothing over the counterparty or the title, because a filter over a masked field is a binary search through content the reader may not read.',
        'api.v1.legal.entities.cases.show' => 'One case with the chain it sits in: up through the decision it contests, down through whatever contests it, and sideways to the risks each step concerns with the penalty each risk carries. The penalty is read off the risk rather than copied onto the case — one figure, in one place, with the basis beside it saying whether an authority imposed it — so the exposure permission is applied where the chain reads it. The chain stops at the first step outside the reader\'s access and the response says so, because a chain that simply ended would read as a chain that was complete.',
        'api.v1.legal.entities.cases.store' => 'Open a case. It starts as a draft whatever the body says: a case that could be opened "decided" is a case whose outcome is whatever somebody typed. An objection or an appeal is refused unless it names what it contests — a penalty on a risk, or the decision of another case — because a contest that names nothing is a record that the business disagreed with no record of what with. A forum that is not one this platform holds a record of must name itself, or the file is one nobody can find. A model may propose a case and may not record a decision on it.',
        'api.v1.legal.entities.cases.update' => 'Revise a case that is still a draft. A draft authorises nothing and is freely editable; once it is lodged the file is what was filed, and a correction belongs in a stage note rather than in a rewrite.',
        'api.v1.legal.entities.cases.stage' => 'Move a case along its own type\'s stage list. Forward only, or to any closing stage that list holds: a matter settled during pleadings did not pass through a judgment to get there, and a case that went backwards is a case somebody is rewriting. Each destination insists on what it needs — lodged needs the filing date, a hearing needs its date, and a decision needs the day it was made and what it held in both languages, because a decided case with no date is an outcome nobody can place in time and every deadline running from it would run from nothing. Decided, settled, withdrawn and lapsed are the end; a new matter is a new case.',
        'api.v1.legal.entities.cases.risks.store' => 'Link a case to a risk it concerns, whose penalty it contests, or that it arose from. The link says which way round, which is what a flat "related" link would lose: an objection records the penalty it contests. Both must belong to the same legal entity — the database enforces it with a composite key — so a case of one entity can never cite a risk of another and expose it through the chain. Sending the same link twice returns the first one rather than refusing: a repeated click already said what it was trying to say.',
        'api.v1.legal.entities.cases.contest' => 'Record that this case contests another case\'s decision — the objection-to-appeal step of the chain. Refused if it would close a loop: a row-level constraint can see a case contesting itself and nothing more, so the chain is walked here before the link is written, because the renderer would otherwise follow a tangled file for ever.',
        'api.v1.legal.document-vocabulary' => 'The words the document centre is built from: the twelve categories and an explicit unclassified, which of them expire and which name a party, the states, the clauses a contract is searched for and which of those carry risk, the kinds of record a document can be linked to, and what may be uploaded. unclassified is a recorded answer and never a default: a paper nobody has classified is not filed as the nearest guess.',
        'api.v1.legal.correspondence-vocabulary' => 'The words the correspondence centre is built from: directions, kinds of letter, severities, states and the moves open from each, what a deadline can be known to be, what an item on a checklist can be, and why a statement in a reply can be unsupported. It also says that transmission is blocked: nothing on this platform sends a letter.',
        'api.v1.legal.entities.documents.index' => 'The documents of one legal entity, newest first. Search with q, in the title, the reference, the words read out of the file and the values taken from it; filter by category, state, authority, jurisdiction, expiry position, dates, holds and what still waits for a person. A document of a company the reader has lost is withheld in place on the plain list, and is left out and counted when a search or a filter is used, because a row coming back would say what was in it. A reader without legal.view_sensitive_parties is told how many documents a search could not look inside.',
        'api.v1.legal.entities.documents.show' => 'One document: its file and whether it was scanned and read, every reading of it, the values and clauses found with the page and line of each, the records it is linked to, its versions, and who opened or changed it. A value read by machine is a proposal until a person confirms it, and says so. The words of the document are in no answer: they are read by downloading the original. Text in the file that tries to give instructions is flagged.',
        'api.v1.legal.entities.documents.store' => 'Record a document, with its file or without one. A file goes through the platform\'s one uploader: checked against the list of accepted types, scanned where a scanner is connected, encrypted before it is stored, and read for text, dates, numbers and clauses. Only the file is required: the category is then suggested, with how it was reached, and is a suggestion until a person says. A file identical to one already held answers 409 and names it, unless allow_duplicate is sent. supersedes_id makes this the next version of a document, and the earlier version keeps its file.',
        'api.v1.legal.entities.documents.download' => 'The original file, as it arrived. This is the only way to it: there is no public address and no storage link. Permission, company and legal entity are checked again as it is served, and the stored copy is compared with the hash taken when it arrived. A copy that does not match, one set aside by a scan and one removed at the end of its retention are each refused with 409 and a reason. Every download is recorded.',
        'api.v1.legal.entities.documents.expiry-verification' => 'A person stands behind an extracted expiry date. Until this happens the date is a proposal: the countdown is withheld, the authoritative scope excludes the row, and no deadline, notification or filing may be computed from it. The verifier confirms the date they were shown and a stale screen is refused by name, because confirming a value that has since changed is a confirmation of something nobody read.',
        'api.v1.legal.entities.documents.privilege' => 'Mark a document privileged, with a reason and, where there is one, the case it was written for. It covers every version of the document and any later one. From then on a reader without legal.view_privileged is not told it exists: it is missing from the list, the count and the version chain, and its number answers 404. Each opening by a reader who has the key is recorded. Needs legal.view_privileged and legal.manage_documents.',
        'api.v1.legal.entities.documents.privilege-lift' => 'Lift the privilege from every version of a document, with a reason. The reason is kept in the record of the act, since the marker itself is gone afterwards. Needs legal.view_privileged and legal.manage_documents.',
        'api.v1.legal.entities.cases.history' => 'Everything that has happened to one case, latest first: when it was opened, each stage it moved to, the decision, each risk linked to it, what it was said to contest and each revision of a draft, with who did it and when. It holds no title, no description, no counterparty and no decision text, so it is served to anybody who may read the register.',
        'api.v1.legal.entities.cases.privileged-documents' => 'The privileged papers written for one case, for a reader who holds legal.view_privileged. Without it the route itself is refused, so no answer of it says whether there are any.',
        'api.v1.legal.entities.documents.hold' => 'Place or lift a legal hold. While a hold stands the file cannot be removed by the retention command, by deleting the record or by deleting the upload behind it. Costs legal.manage_settings, and names who placed it, when and why.',
        'api.v1.legal.entities.correspondence.index' => 'The letters to and from authorities for one legal entity. What has to be answered next comes first, and only a deadline a person has confirmed counts. Search with q in the subject, the reference, what is asked and the words of the paper; filter by authority, kind, severity, state, deadline position or a range of days. A letter of a company the reader has lost is withheld in place on the plain list, and left out and counted when a search or a filter is used.',
        'api.v1.legal.entities.correspondence.show' => 'One letter with everything in its file: what was read off the paper and where, the checklist and how much of it has been found, the text of our reply and what each statement rests on, the approval and whether it still covers the letter, the papers that go with it, the tasks, and a timeline of the whole exchange with its next deadline.',
        'api.v1.legal.entities.correspondence.store' => 'Record a letter that came, or open one of ours. A letter that came needs proof that it did: a stamped copy, or a reference with who gave it and when. With the paper attached, what it asks for and by when are read off it, with the page and line, and wait for a person to confirm. One of ours opens as a draft, which claims nothing.',
        'api.v1.legal.entities.correspondence.approval-request' => 'Ask for a letter to be approved exactly as it stands: its words in both languages and every paper that goes with it, by hash. Refused while the text still has a gap in it, and where an enclosure\'s file is missing or was set aside. Asking authorises nothing. Deciding costs legal.approve_actions and a recent password, on the shared approvals gate.',
        'api.v1.legal.entities.correspondence.state' => 'Record what happened to a letter. Sent, received, rejected and accepted each need their proof. Sent also needs an approval of the letter exactly as it stands now, and spends it; a word or an enclosure changed since then is refused with approval:digest_mismatch. It records that a person sent the letter. The platform sends nothing.',
        'api.v1.legal.entities.correspondence.extraction-review' => 'A person settles what a letter asks for, or by when: by confirming what was read, by writing what the letter actually says, or by saying it states no deadline. Until then neither drives a task, a reminder or a grade. saw_value is what was on the screen, so that nobody confirms a value that has since changed.',
        'api.v1.legal.documents.search' => 'The documents of every legal entity the reader reaches, with the same search, filters and withholding as the list of one entity. Each row names its entity.',
        'api.v1.legal.entities.documents.update' => 'Correct what is recorded about a document: its title, reference, category, dates or authority. Saying what a paper is looks through its words again for the clauses and values that kind of paper has. The file itself is never changed.',
        'api.v1.legal.entities.documents.readings.store' => 'Read the stored file again, after a reader or a recognition engine has been added. Answers 202: the reading is done by a worker and adds a version beside the earlier ones. The original, its hash and anything a person confirmed stay as they were.',
        'api.v1.legal.entities.documents.values.confirm' => 'A person stands behind a value read from the document, as read or as corrected. value_sha256 names the value that was on the screen, so a value that has changed since is refused. The confirmed value is a new record beside the proposal, and only it may be relied on.',
        'api.v1.legal.entities.documents.values.reject' => 'Say that a value read from the document is wrong. It is kept, marked as rejected, and is used nowhere.',
        'api.v1.legal.entities.documents.clauses.review' => 'Say whether a clause found in a contract says what it was found to say. Each comes with the sentence it was found in and its page and line. A clause that was looked for and not found is recorded as not found.',
        'api.v1.legal.entities.documents.clauses.obligation' => 'Turn a reviewed clause into a duty on the obligations register, with an owner and a day. The day is one the document states or one a person gives, and the duty points back at the clause. Costs legal.manage_obligations.',
        'api.v1.legal.entities.documents.renewal-obligation' => 'Turn the end date of a document into a duty to renew it. Refused until a person has confirmed the end date. Costs legal.manage_obligations.',
        'api.v1.legal.entities.documents.retention' => 'Say until when a document has to be kept, or take that back. After that day its file and the words copied out of it are removed overnight, unless a legal hold keeps them. Costs legal.manage_settings. No retention period is suggested: how long a law requires something is for a person to say.',
        'api.v1.legal.entities.documents.retirement' => 'Mark a document as no longer in use, with the reason. Its file, its history and its versions stay.',
        'api.v1.legal.entities.documents.links.store' => 'Link a document to a duty, a risk, a case, a letter, an establishment, a registration or another record of the same legal entity. One document can be linked to several. as_evidence files it as evidence for a duty, which checks the file first and changes no status.',
        'api.v1.legal.entities.documents.links.destroy' => 'Take a document off a record. Neither is deleted.',
        'api.v1.legal.entities.documents.link-targets' => 'The records of one kind that a document of this entity could be linked to, for choosing from. Names of people are masked for a reader without legal.view_sensitive_parties.',
        'api.v1.legal.correspondence.search' => 'The letters of every legal entity the reader reaches, with the same order, search, filters and withholding as the inbox of one entity. Each row names its entity.',
        'api.v1.legal.entities.correspondence.update' => 'Correct what is recorded about a letter, or attach the paper to it. A letter that has been approved, or is closed, is not changed. Correcting the day a letter came counts a period given in it again, and asks for that day to be confirmed again.',
        'api.v1.legal.entities.correspondence.reply' => 'Open a reply to a letter, or give back the one already open. Its first version repeats what was asked, quoted from its place in the letter, and leaves a gap for each answer. It answers nothing by itself.',
        'api.v1.legal.entities.correspondence.drafts.store' => 'Save the words of a reply as a new version. Every statement names what it rests on: a document, the letter, or a rule in force. One whose source does not hold it is kept and marked, with the figure that is not there. based_on_version is refused when somebody else saved in between.',
        'api.v1.legal.entities.correspondence.drafts.show' => 'One saved version of a reply. A reader without legal.view_sensitive_parties is given its number, its author and its hash, and none of its words.',
        'api.v1.legal.entities.correspondence.sources' => 'What a statement in a reply may rest on: the letter being answered, the current documents of the legal entity, newest first, and the rules in force where the authority is. A list to choose from. Each source is looked at again when the words are saved.',
        'api.v1.legal.entities.correspondence.revision' => 'Change an approved letter that has not been sent. The approved one is withdrawn, and a new draft opens with the same words, which needs an approval of its own.',
        'api.v1.legal.entities.correspondence.requirements.store' => 'Add something the authority asked to be sent, with the passage of the letter that asks for it where there is one.',
        'api.v1.legal.entities.correspondence.requirements.update' => 'Say that an item was found, by naming the document; that there is none; or that it is still to be looked for. Only a current document whose file is intact counts as found.',
        'api.v1.legal.entities.correspondence.requirements.destroy' => 'Take an item off the list.',
        'api.v1.legal.entities.correspondence.evidence.download' => 'A paper in the file of one letter, handed over as the document centre hands it over: checked for permission, company and entity as it is served, compared with its hash, and recorded. A document that is not in this letter\'s file is not found.',
        'api.v1.legal.entities.correspondence.people' => 'Who a task about this letter could be given to: people with an active account who can open it.',
        'api.v1.legal.entities.correspondence.tasks.store' => 'Open a task about a letter on the shared board, with who does it and by when. The letter\'s own deadline is shown beside it only once a person has confirmed it. Costs legal.manage_obligations.',
        'api.v1.legal.mailboxes.index' => 'Which companies have authorised their mailbox to be read for official letters, and whether any mail service is connected. None is. The address is masked for a reader without legal.view_sensitive_parties.',
        'api.v1.legal.mailboxes.store' => 'Record that one company authorises its mailbox to be read. It connects nothing, and says nothing about any other company\'s. Costs legal.manage_settings. No password is accepted.',
        'api.v1.legal.mailboxes.withdraw' => 'Take back one company\'s authorisation.',
        'api.v1.legal.mailboxes.messages' => 'What has arrived in one authorised mailbox. Answers 409 while no mail service is connected, because an empty list would say that nothing has arrived.',
        'api.v1.legal.risk-vocabulary' => 'The vocabulary §21\'s register renders through: the five severities, the five likelihoods, the three determination classes, the four penalty bases and which of them mean an authority imposed the amount, the six remediation states with the moves open from each, and the evidence kinds. A catalogue rather than anybody\'s data, so it costs legal.view alone. Severity, likelihood and confidence are three independent judgements and nothing multiplies them: a critical risk that is unlikely is still critical.',
        'api.v1.legal.entities.risks.index' => 'The risk register for one legal entity, critical first. Each row says which of three claims it is — a possible risk this platform reached on its own, an established finding a named reviewer attested, or a penalty an authority determined — because merged into one list with a flag they become one claim with a label anybody can type. Filters are the shape of a risk: its severity, likelihood, determination, remediation state, jurisdiction, detection dates and whether its statutory deadline has passed; deliberately nothing over a title or description, because a filter over a masked field is a binary search through content the reader may not read. A reader without legal.view_sensitive_parties gets the shape and not the words; a reader without legal.view_financial_exposure gets every penalty figure withheld by name rather than absent. Whatever the filters, `meta.always_shown` carries every open, confirmed, critical breach of this entity, each saying whether the filters left it out, and `meta.critical_elsewhere` counts those of the reader\'s other entities.',
        'api.v1.legal.entities.risks.show' => 'One risk with its evidence set, the conditions it was raised under and whether each matched, the remediation moves open from where it stands, and the determinations it may be promoted to. The evidence reference and description carry the parties gate — a filing receipt\'s reference is an authority\'s file number — while the content digest and the kind never do, because they are what make the set checkable and neither names anybody.',
        'api.v1.legal.entities.penalty-exposure' => 'What this legal entity might have to pay over a period, rolled up per jurisdiction. Two figures, never one: a potential penalty modelled from approved rules and an amount an authority has actually imposed or the business has agreed are not added together, because the sum is neither. Two penalties the law provides as alternatives are never added either — where one has been established or determined it governs and the rest are named as excluded, and where nobody has decided the answer is the band they bound, which is the only honest figure when the maximum overstates what is owed and the minimum understates it. A rule that states a band is published as a band, with no midpoint, because nobody computed one. Unverified proposals and closed risks are excluded and counted rather than silently dropped. An amount that could not be priced into the reporting currency refuses the total rather than shrinking it. Every figure needs legal.view_financial_exposure and comes back withheld by name without it, and no figure here is a posted amount, an assessment or an admission of fault.',
        'api.v1.legal.entities.risk-heatmap' => 'The risk matrix for one legal entity over a period, counted server-side: severity against likelihood, jurisdiction, determination or remediation state, each cell carrying its count, how many of them are overdue, how many are past being a suspicion, and the filter that drills into exactly those rows on the register. Counted here rather than on a client because a client counts the rows it was allowed, which is a different number from the rows there are, and nothing on the page would say which it was showing. Only cells holding at least one risk are returned, with both axes published beside them: a grid full of noughts reads as a business with nothing wrong, and an absence of findings is not a finding of compliance. A reader outside the entity\'s scope reaches no rows and therefore no cells, rather than a clean grid that would tell them the entity exists and is in order.',
        'api.v1.legal.entities.risks.people' => 'Who can be made responsible for a corrective action or a case of this entity: people with an active account who may open the Legal Center and who reach this entity. Nobody else is listed, because work given to somebody who cannot open it is work nobody is doing.',
        'api.v1.legal.entities.risks.history' => 'Everything that has happened to one risk: which claim was made, each promotion, each remediation move and the closure, with who did it and when. Append-only by construction — the audit model throws on both update and delete, and no route in the platform writes to this table — so it is the register\'s own trail rather than a second copy that could drift from it. It deliberately holds no title, description, penalty figure or closure note: the register\'s two narrower grants do not exist in the audit table, so the acts that write the trail record the shape of each change and never its words. Served on legal.view rather than on the administrative audit-log permission, which opens every subject in the platform; what makes that safe is both that narrowness and that the risk is resolved through its scoped model before the trail is read.',
        'api.v1.legal.entities.penalty-forecast' => 'Where potential penalty exposure is heading, with everything that decided the answer: the input series it was fitted to, the method chosen, every method considered with the error it scored in backtesting, the per-step bands, and the rule versions the amounts came from. The method is chosen by backtesting each candidate over the same held-out windows and taking the smallest error — nothing is fitted iteratively and nothing is random, so running it twice on the same register picks the same method, which is what explainable has to mean. It carries no probability of liability of any kind: a percentage beside a legal risk reads as a chance of losing, and nothing in this platform measures that. The figure is tagged with the weakest stratum there is and the caveat says, in both languages, that it is arithmetic over the penalties already recorded extended forward — not a forecast of what will be imposed, not a probability of fault, and not a liability. Penalties an authority has already imposed are excluded from the series and reported on their own, so a projection and a liability are never added together. A month holding a band contributed its lower bound, and those months are named, because a series is one number per bucket and the honest one is the floor. Every figure needs legal.view_financial_exposure.',
        'api.v1.legal.entities.risks.store' => 'Record a risk. It arrives as a suspicion whatever the body says: the determination is not settable by a writer, because letting one be typed would make the class mean "whatever was in the request". A penalty amount is refused unless it says what it rests on, a band is refused unless both ends and a currency arrive with it, and a band may never carry an imposed or agreed basis — an authority that imposed a penalty imposed a number.',
        'api.v1.legal.entities.risks.evidence.store' => 'Attach a piece of evidence to a risk: a document, a transaction, a filing receipt, correspondence, a calculation or an external reference, each with where it came from and the hash of what was seen. Its own act, before any promotion, because a promotion that attached its own evidence would be one person writing both the finding and the proof of it in a single breath.',
        'api.v1.legal.entities.risks.promotion' => 'Promote a possible risk to an established finding, or an established finding to a determination. Refused without linked evidence and a named reviewer, and refused outright for a risk a model proposed — an AI reviewer role is not human legal sign-off, and the way past it is for a person to record the risk themselves, which changes its provenance too. A determination additionally names the authority\'s own document, because that is the thing nobody in this platform could have written without it.',
        'api.v1.legal.entities.risks.actions.store' => 'Open one step of a risk\'s remediation plan, naming who is doing it. Opened and assigned in a single act because they are one fact: an action with nobody named is a plan that says something will be done by no one, and the database refuses one. A risk may hold several live at once — amend and refile the return, pay the assessed penalty, change the approval step that let it through — which is the one kind of task for which that is true, because nothing opens a corrective action on a schedule and so nothing can bury the first under duplicates. The target date is the team\'s own; the law\'s date is read through the risk rather than copied onto the action, so a deadline that moves moves everywhere at once. A closed risk takes no new work.',
        'api.v1.legal.entities.risks.actions.move' => 'Move a corrective action along the task state machine — open, in progress, blocked, done or cancelled — with whatever the destination insists on: blocked needs a reason, done needs a moment and a person. Done and cancelled are the end; new work is a new action, because the record of what was decided under the rules of the day survives only if the record of the work does too. Progress may be recorded in the same request.',
        'api.v1.legal.entities.risks.remediation' => 'Move the remediation between its open states. Only the moves the state machine declares are accepted, each refusal naming the move it refused. A closed state is refused here: a risk is closed on a second person\'s approval.',
        'api.v1.legal.entities.risks.closure-approval' => 'Ask for a risk to be closed: resolved, accepted or withdrawn, with the reason. Refused while a document the risk declared as required is missing, naming it. The request signs the note, the state it closes to, the documents required and the digest of the evidence as it stands, and an earlier request that no longer matches is replaced. It decides nothing: another person agrees or refuses on the approvals routes, and never the one who asked.',
        'api.v1.legal.entities.risks.closure' => 'Close a risk on the approval it was given. How it closes and the note are read from what was approved, not from this request. If the evidence or the risk has changed since, the answer is 409 with both digests and counts, nothing is closed and the approval is not spent. The approval keeps who agreed, when, and the evidence they agreed to.',
        'api.v1.legal.entities.risks.penalty-rules' => 'The approved penalty rules governing the day of this breach: what each charges, what it still needs to be told, and whether what is on record about the entity settles that it applies. The day is the date it was due if one is given or recorded, and the day the risk was found otherwise. A rule nobody approved is not listed, and one whose own history is unclear is listed as contested.',
        'api.v1.legal.entities.risks.penalty-estimates' => 'Every estimate recorded for a risk, newest first, with the rule version it was worked out under, the day whose law it used and whether working it out again now comes to the same figures. A reader without legal.view_financial_exposure gets the rule and its public terms; the amount is withheld, and so are the days late, the base and the count, which would give it away.',
        'api.v1.legal.entities.risks.penalty-estimates.store' => 'Work out what an approved rule would charge for this breach and keep the working. Refused by name for a rule nobody approved, one of another country, one not in force that day, one that does not apply, or one whose terms cannot be priced. A part of a month the rule does not settle gives a range. The risk takes the figure as an estimate; an imposed or agreed penalty is never replaced.',
        'api.v1.legal.entities.governance-acts.index' => 'The governance register for one legal entity: what its bodies decided, each with the separate record of what an authority did about it. Filters are the shape of an act — its kind, its state, the decision dates, whether a proof stands — and deliberately nothing over a title or particulars, because a filter over a masked field is a binary search through content the reader may not read. An act of a sensitive kind returns its shape and not its words.',
        'api.v1.legal.entities.governance-acts.show' => 'One governance act with its proofs, its supersession chain in both directions, the act that authorised it and the approval that recorded it. Masked for a reader without legal.view_sensitive_parties, both titles together: publishing the Arabic title while withholding the English one would return the protected name a field lower down.',
        'api.v1.legal.entities.governance-standing' => 'What the database would refuse about this entity\'s standing, said before it refuses it. Answers whether an authority\'s record stands behind the company\'s existence — as two separate facts, whether it may be recorded as registered and whether what the record already says still stands — and, for every lifecycle status this entity could move to, whether a recorded act names that move.',
        'api.v1.legal.entities.governance-acts.store' => 'Draft a governance act. A draft is freely editable, authorises nothing and needs no approval; it is the record of a decision being written down, not the decision. Every refusal the database would raise comes back as a key naming what is wrong rather than as a constraint violation.',
        'api.v1.legal.entities.governance-acts.update' => 'Revise a draft. Any pending request to record what it used to say is superseded in the same transaction, because a decider must not be able to approve a description of something that no longer exists.',
        'api.v1.legal.entities.governance-acts.destroy' => 'Discard a draft, and nothing else. A recorded act is never deleted — §18 asks that prior company records be preserved — so it is withdrawn or superseded instead, both of which leave it readable.',
        'api.v1.legal.entities.governance-acts.recording' => 'Raise the approval to record this act. A second person decides it in the approvals queue. The request carries identifiers and digests and never the act\'s own words, so the queue cannot become a way around the masking of sensitive parties; the decider reads the act on its own screen, where the masking applies.',
        'api.v1.legal.entities.governance-acts.record' => 'Spend an approved request and record the act. One way: a recorded act is frozen in every substantive column, and the approval signs the whole of what gets frozen, so a decision changed after the approval cannot be recorded on it. Recording is this platform writing down what a body decided; by §18 it incorporates nothing, authorises nothing, transfers no ownership and dissolves nothing.',
        'api.v1.legal.entities.governance-acts.withdrawal' => 'Raise the approval to take a recorded act back, with the reason it is being taken back. The database gates recording and gates nothing on the way out, so without this one person could remove what two people put on the record.',
        'api.v1.legal.entities.governance-acts.withdraw' => 'Withdraw an act, keeping it readable with its reason, the person and the moment. A draft needs no approval, because abandoning a note nobody has signed is not a correction of the record; a recorded act needs one.',
        'api.v1.legal.entities.governance-acts.supersede' => 'Mark a recorded act superseded by one that replaces it. No approval of its own: the replacement\'s own recording approval is the second person on the correction. The replacement must already be recorded and must already name the act it supersedes, because that column is frozen once recorded.',
        'api.v1.legal.entities.governance-acts.registrations.attestation' => 'Raise the approval to transcribe a proof that an authority acted — a certificate, a gazette notice, a registry extract. The proof is immutable from birth, so everything it will ever say is in this request and there is nothing to revise afterwards. Saying an authority registered something takes a date, a named counterpart, a quoted reference and an instrument kind: four facts about an outside party, not a flag.',
        'api.v1.legal.entities.governance-acts.registrations.attest' => 'Write the proof. This is the only row in the platform that lets its record say a company legally exists or has been dissolved, which is why it costs a second person, the authority to act outside this platform, and a password typed again. A recorded act does not say that and never will.',
        'api.v1.legal.entities.governance-acts.registrations.withdrawal' => 'Raise the approval to retract a transcription — a mistyped certificate number, a filing read from the wrong document. Retracting the claim that an authority acted costs what making it cost.',
        'api.v1.legal.entities.governance-acts.registrations.withdraw' => 'Retract a transcribed proof, keeping it readable with its reason. Where it was the last standing proof behind the company\'s recorded existence, the response says so: the entity\'s recorded kind is not taken back by this and nothing recomputes it, so the owner is told rather than stopped.',
        'api.v1.legal.entities.facts.store' => 'Record a dated legal fact — a shareholder, a beneficial owner, a licence, a bank account, an accounting source. The fact carries the date it became true in law separately from the moment this system learned it, and it carries its provenance: observed from a source, asserted by a person, or verified. A person may not record a fact as though the AI had proposed it; an AI proposal carries a confidence figure and is never authoritative on its own. Recording a fact supersedes the one it replaces by closing that one\'s period the day before, rather than editing it, so the earlier belief is still auditable.',
        'api.v1.legal.entities.access.index' => 'Everybody who reaches one legal entity\'s records and how: the owners, the people each verified company lets in, and every direct grant with what it is for, who gave it, when it ends and how it ended. A company the reader does not hold is counted and not named. Grants that have run out or were taken back stay on the list, because who could read these records last year is a question somebody will ask.',
        'api.v1.legal.entities.access.store' => 'Give one existing account direct access to one legal entity. Named by the name it signs in with, because a list to choose from would show the staff of companies the caller was never given. `kind` is `colleague` or `advisor`; an adviser always needs a last day. Nobody may give access to themselves, for longer than their own lasts, or through a grant they hold as an adviser, and somebody who already reaches the entity through a company is refused a second way in. A standing grant for the same person is replaced and kept. Needs a recent re-authentication.',
        'api.v1.legal.entities.access.revoke' => 'End a direct grant now, with the reason. Every later request by that person is answered as though the entity did not exist, whatever page, link or list it comes from. Needs a recent re-authentication.',
        'api.v1.legal.entities.companies.propose' => 'Propose that this legal entity and one Odoo-mirrored company are the same business. A proposal grants nothing: the entity does not become visible to that company\'s readers until a person verifies it. One company may be claimed by at most one legal entity at a time, which the database holds as well. The reverse is deliberately open — one legal entity may hold companies in two separate Odoo accounts, which is one business keeping two sets of books, and neither account\'s figures are consolidated into the other by this. Needs a recent re-authentication, because a link decides who may read the entity\'s facts.',
        'api.v1.legal.entities.companies.verify' => 'Confirm that a proposed link is correct. This is the act that makes the entity visible to the company\'s readers and its facts citable beside that company\'s figures, so it is recorded with the verifier and the moment. Needs a recent re-authentication. A link in any state but proposed is refused rather than verified again.',
        'api.v1.legal.entities.companies.unlink' => 'End a link, with a reason. The row is kept as history rather than deleted: a link that simply vanished would leave no record that the two were ever connected, and the provenance a reader sees on the entity would silently change. An unlinked company may then be claimed by another legal entity. Needs a recent re-authentication.',
        // §8's source registry: where the law comes from, and which words were in force when.
        'api.v1.legal.obligations.index' => 'What the rules on record say these entities owe: one row per duty, per period, per jurisdiction, keyed so a nightly re-derivation updates it rather than duplicating it. Three independent axes travel with every row — applicability (what the law says: yes, no or unknown), compliance status (what is true of the work) and lifecycle state (how far the work has got) — and none is derived from another, because unknown applicability has no corresponding status but "we do not know". Filterable by entity, jurisdiction, topic, any of the three axes, recurrence, a due-date window, overdue, and undecided. An empty list is not a clean bill: a jurisdiction with no compliance pack contributes nothing here, and §4 forbids reading that silence as compliance.',
        'api.v1.legal.obligations.show' => 'One obligation with everything behind it: the rule and the exact rule version that decided it applies, the separate version that dated it, the period, the deadline with its timezone and the sentence explaining how it was derived, every piece of evidence recorded against it with whether that evidence came from outside this platform, and the full applicability trace — which branches the rule took, which inputs it could not read, and which recorded facts did not answer it. Where there is no deadline there is a named reason instead of a blank. The trace explains the rule\'s reasoning and is not a conclusion about the company: an input listed as missing means nobody recorded it, not that it is zero.',
        'api.v1.legal.obligations.evidence.store' => 'Record evidence against an obligation — a filing receipt, a document, a transaction, an attestation, an external reference or the source version a duty rests on — and, where `mark_compliant` is set, move the obligation to compliant on the strength of it. This is the only route to a compliant status, because §9 requires compliance to rest on evidence and a separate status endpoint would let the two drift. Marking is refused, with the reason, unless the duty actually applies, rests on an approved rule version, and now has evidence. The evidence is kept even where the status move is refused: it is a record of something that happened.',
        'api.v1.legal.obligations.close' => 'Close an obligation with the reason the database insists on. Closing records that the work has stopped, not that the duty was met — the compliance status is deliberately untouched, so an obligation closed without an answer still reads unknown, which is the truth about it. A closed obligation is frozen against later nightly runs, so the history of what was decided under the rules of the day survives a change in the law.',
        'api.v1.legal.entities.compliance-modules.show' => 'One compliance module for one legal entity: where it applies and why, which countries have an approved rule for it, what is required by source, the registers it keeps with their fields, and what is required against what is held. A country whose only rules are drafts reads as not covered.',
        'api.v1.legal.compliance-places.index' => 'The countries and regions a compliance register accepts, with their names in both languages. A choice for a form: it says nothing about any law or about where the business may work.',
        'api.v1.legal.entities.compliance-due-items.index' => 'Every date the registers, controls, cases and workflows of one entity carry, soonest first, with the days left counted in the country\'s own time zone. Dates of a module the reader may not open are counted under `withheld` and described nowhere.',
        'api.v1.legal.entities.compliance-requirements.index' => 'What one entity has to do, whoever asks for it: a law, a contract, a platform, its own policy or guidance. Filter by `module`, `workspace`, `source_class`, `status` or `record_id`. `meta.by_source` counts each kind of source separately and no figure adds them up.',
        'api.v1.legal.entities.compliance-requirements.show' => 'One requirement with its source, whether it applies, its assessments, the documents behind them and the controls that answer it.',
        'api.v1.legal.entities.compliance-requirements.store' => 'Record a requirement that comes from a contract, a platform\'s rules, an internal policy or guidance, or from an approved rule version. Each source has its own required provenance; a platform rule without a document and the date it was read is refused.',
        'api.v1.legal.entities.compliance-requirements.derive' => 'Ask the approved rules again which requirements they place on this entity. Requirements a rule no longer supports are ended and kept; nothing a person assessed is overwritten.',
        'api.v1.legal.entities.compliance-requirements.update' => 'Change a requirement\'s owner, dates, applicability or status. `met`, `not_met` and `partly_met` are refused here: they come only from an assessment with evidence.',
        'api.v1.legal.entities.compliance-requirements.assess' => 'Record where a requirement stands on a date, from which documents, in whose words. `met` without evidence is refused, and a document on file never changes a status by itself.',
        'api.v1.legal.entities.compliance-requirements.evidence.attach' => 'Keep a document beside a requirement. The status does not change.',
        'api.v1.legal.entities.compliance-requirements.evidence.detach' => 'Take a document away from a requirement. One an assessment relied on stays.',
        'api.v1.legal.entities.compliance-requirements.controls.link' => 'Say that an internal control answers this requirement.',
        'api.v1.legal.entities.compliance-requirements.controls.unlink' => 'Say that an internal control no longer answers this requirement.',
        'api.v1.legal.entities.compliance-requirements.review-task' => 'Put the review of a requirement on somebody\'s task list, or hand back the one already open.',
        'api.v1.legal.entities.compliance-records.index' => 'The entries of one entity\'s compliance registers. Filter by `kind`, `module` or `parent_record_id`, search by title, and page. Names of people and money the reader may not see are answered as withheld.',
        'api.v1.legal.entities.compliance-records.show' => 'One register entry with its fields as the register declares them, its dates and clocks, what is worth looking at, its documents, requirements, notices, decision and versions.',
        'api.v1.legal.entities.compliance-records.store' => 'Record an entry in a register. The register\'s own declaration says which fields it takes; one that names people needs `legal.view_sensitive_parties` and a date the personal data is kept until.',
        'api.v1.legal.entities.compliance-records.update' => 'Change an entry. A published version somebody has relied on is not changed: a new version is.',
        'api.v1.legal.entities.compliance-records.supersede' => 'Record the next version of an entry, such as a published policy. The version it replaces keeps its first day and gains a last one.',
        'api.v1.legal.entities.compliance-records.move' => 'Move an entry to another status the register allows from where it is.',
        'api.v1.legal.entities.compliance-records.confirm' => 'Say that a value a machine read from a document was checked by a person. Until then nothing relies on it.',
        'api.v1.legal.entities.compliance-records.decision-request' => 'Ask for a decision on an entry through the approvals list. Whoever asks cannot decide.',
        'api.v1.legal.entities.compliance-records.evidence.attach' => 'Keep a document beside an entry, at the version and fingerprint it has now.',
        'api.v1.legal.entities.compliance-records.evidence.detach' => 'Take a document away from an entry.',
        'api.v1.legal.entities.compliance-records.review-task' => 'Put the review of an entry on somebody\'s task list, or hand back the one already open.',
        'api.v1.legal.entities.compliance-records.notices.store' => 'Draft a notice to an authority or to a person, or an answer to a request. A draft: nothing is delivered from here.',
        'api.v1.legal.entities.compliance-notices.show' => 'One notice with where it stands. The recipient and the text need `legal.view_sensitive_parties`.',
        'api.v1.legal.entities.compliance-notices.update' => 'Change a draft. A changed text needs a new approval.',
        'api.v1.legal.entities.compliance-notices.approval-request' => 'Ask for the approval of this exact text and recipient. The approvals list carries fingerprints of both, and neither of them in words.',
        'api.v1.legal.entities.compliance-notices.handover' => 'Record that a person gave the approved text to whoever it is for, when and by what means. Refused without an approval of that exact text. Nothing is delivered by this call.',
        'api.v1.legal.entities.compliance-notices.withdraw' => 'Withdraw a draft, with a reason.',
        'api.v1.legal.entities.compliance-workflows.index' => 'The workflows one entity has defined, with their steps and the latest runs of each.',
        'api.v1.legal.entities.compliance-workflows.store' => 'Define a workflow: its steps, who does each, how long after the start each is due, the proof it wants and whether somebody else has to agree.',
        'api.v1.legal.entities.compliance-workflows.update' => 'Change a workflow. Runs already started keep the steps they started with.',
        'api.v1.legal.entities.compliance-workflows.runs.start' => 'Start a run of a workflow, about a register entry, a requirement or an obligation, or about nothing in particular.',
        'api.v1.legal.entities.compliance-workflows.runs.show' => 'One run with every step: its state, due date, proof, who carried it out and who agreed.',
        'api.v1.legal.entities.compliance-workflows.runs.stop' => 'Stop a run, with a reason.',
        'api.v1.legal.entities.compliance-workflows.run-steps.complete' => 'Finish the current step. Refused while the proof it wants is missing; where somebody else has to agree it waits on the approvals list, and this call finishes it once they have.',
        'api.v1.legal.entities.compliance-workflows.run-steps.evidence' => 'Attach a document to the current step.',
        'api.v1.legal.entities.invoice-readiness.show' => 'Which details the posted customer invoices of one entity lack, against what approved rules say an invoice needs. Without such a rule the count of what is blank is given and nothing is judged. A detail whose row was never copied from Odoo is counted as not known, never as missing. No invoice is ever called cleared or reported: `clearance` says that no authority\'s network is connected.',
        'api.v1.legal.entities.legal-knowledge.search' => 'Passages of the accepted legal texts and approved rules that hold every word asked for, and separately this entity\'s own documents by title and reference. Each passage is cut from the accepted text and names its source, version and section. `not_searched` says what the answer does not cover, and how much of it.',
        'api.v1.legal.entities.responsible-people.index' => 'The people who may open this entity\'s pages, by id and name, for choosing an owner or giving somebody a review.',
        'api.v1.legal.entities.compliance-reports.index' => 'The compliance reports that can be asked for, with the columns of each, and the ones saved under a name.',
        'api.v1.legal.entities.compliance-reports.show' => 'One compliance report on the screen: requirements, registers, dates, controls or evidence. A cell of words is given in both languages. Rows of a module the reader may not open are counted under `withheld`.',
        'api.v1.legal.entities.compliance-reports.export' => 'The same report as a file, with the same columns, through the one export path: its row, a link that ends with the retention period, and an audit entry on every download. The entity and every permission its rows needed are checked again at the download.',
        'api.v1.legal.entities.compliance-reports.saved.store' => 'Keep a report under a name: the question, its columns and its filters. No row or figure is stored.',
        'api.v1.legal.entities.compliance-reports.saved.destroy' => 'Forget a saved report. Files already made from it are untouched.',
        'api.v1.legal.entities.legal-cost-entries.index' => 'The entries behind the legal cost figures of one entity, newest first: what was spent and what is owed, never a forecast.',
        'api.v1.legal.entities.legal-cost-entries.store' => 'Write down a legal cost that was paid, or one that falls due on a date. It may name an obligation, a case or a registration of the same entity.',
        'api.v1.legal.entities.legal-cost-entries.update' => 'Correct an entry, or turn money owed into money spent on the day it was paid.',
        'api.v1.legal.entities.legal-cost-entries.destroy' => 'Remove an entry recorded by mistake. The audit keeps that it was removed, and never the amount.',
        'api.v1.legal.sanctions-lists.index' => 'The sanctions lists held here, each with its publisher, its publication date and whether it can still be relied on. No feed is connected: every list was uploaded by a person.',
        'api.v1.legal.sanctions-lists.store' => 'Upload a sanctions list as a table with `reference` and `name`, and optionally `aliases` and `type`. Columns this platform must not compare on are ignored and named in the answer.',
        'api.v1.legal.entities.sanctions-runs.index' => 'Every comparison of a name with a list, the likenesses found and what a person decided about each. No answer says that a name is clear.',
        'api.v1.legal.entities.sanctions-runs.store' => 'Compare one name, or everybody the entity\'s file names, with the latest version of every list held. With no list, or a list without names, the run is recorded as blocked.',
        'api.v1.legal.entities.sanctions-matches.decide' => 'Record whether a likeness is the same party, by a named person, with a reason. Costs `legal.approve_actions` and a fresh password.',
        'api.v1.legal.entities.internal-controls.index' => 'One entity\'s internal controls with their tests and failures, and the share of complete controls that are tested and working.',
        'api.v1.legal.entities.internal-controls.store' => 'Define a control. It may be saved incomplete, and then says which parts are missing and is left out of every figure.',
        'api.v1.legal.entities.internal-controls.update' => 'Change a control\'s definition, its owner or whether it is still used.',
        'api.v1.legal.entities.internal-controls.tests.store' => 'Record a test: the period, the result and what was examined. A test that found the control not working opens a failure to put right.',
        'api.v1.legal.entities.internal-controls.exceptions.plan' => 'Say who puts a failure right, how and by when.',
        'api.v1.legal.entities.internal-controls.exceptions.close' => 'Close a failure against a document that proves it was put right. Whoever ran the test cannot close it.',
        'api.v1.legal.compliance-modules.index' => '§24\'s compliance-module directory: the nineteen additional modules, each with its label in both languages, the permission it costs, whether a record store exists behind it, and the reason in both languages where none does. Where legal_entity_id names an entity, each module also carries its applicability — applicable, not_applicable or unknown — with the registration or fact it was decided from; a module nobody has researched is unknown and never not_applicable, and the decided share excludes unknown from its numerator while keeping it in the denominator. Modules that need an external register, sanctions list, e-invoicing network, insurer record, payroll system or IP office carry that source\'s state: none is configured in this platform, and a blocked source is reported as blocked rather than as an empty result.',
        'api.v1.legal.sanctions-screening.show' => 'One legal entity\'s sanctions-screening position (R24.10, R24.11). Unavailable unless a run actually searched a list with a known publication date, with the runs that reached a usable list and the runs that did not counted separately — a screening against an undated or month-old list is reported as stale, never as clear, and this platform publishes no identity conclusion of its own. A potential match waits for a named person with a recorded reason; only a dismissal clears one, and inconclusive is adjudicated without being a clearance. Needs legal.view_sensitive_parties on top of legal.view, and the position is withheld by name without it. No protected characteristic may be a match criterion, at the service and at the database.',
        'api.v1.legal.internal-controls.index' => '§24\'s internal-control framework (R24.26, R24.27): the share of complete, active controls tested within the window and found effective, with the denominator published. A control missing any of its five required parts — objective, the risk or obligation it addresses, an owner, the evidence it requires, a test frequency — is excluded from both halves of the figure and listed separately with the parts it lacks, because an unfinished definition is neither a working control nor a failing one. A test recorded as not_evaluated counts as neither outcome. A scope with no complete control is unavailable rather than nought per cent. An exception cannot be closed without a remediation evidence reference, and not by the person whose test raised it.',
        'api.v1.legal.legal-costs.show' => '§4\'s legal cost outlook (R4.18) and §24\'s cost module (R24.25) for one legal entity, as three keys that are never added: incurred (money already spent, read from the date it was incurred), committed (money owed, read from the date it falls due) and forecast (a projection by the shared forecast engine, returned as an estimate with its method, accuracy, horizon and a basis sentence in both languages). A month with no recorded spend is absent from the history rather than present as nought, and a month whose conversion failed is named rather than silently dropped. Too short a history is unavailable with insufficient_history, never a forecast of nothing. The currency is the one the entity\'s verified books state; an entity with no verified company link reports that instead of a figure. Needs legal.view_financial_exposure.',
        'api.v1.legal.control-tower.show' => '§4\'s Control Tower: every indicator with its state, its reason where it has none, and its denominator. The compliance score is unavailable with no_legal_coverage where no jurisdiction in scope has a published pack — §4\'s rule that no coverage means unknown, never 100% compliance — and is returned as an estimate, badged, where it covers only part of the scope or where any obligation\'s applicability could not be decided. It is ok only when nothing was excluded. Confirmed breaches are their own figure and are never folded into the score. The four money indicators §4 names are not measured yet and say so rather than returning zero; they need legal.view_financial_exposure and are withheld by name without it. Group view and company view are this one route: the company selector decides which.',
        'api.v1.legal.status.index' => 'Whether each legal entity this reader reaches is meeting what applies to it. What is confirmed wrong comes first and is present even when it is empty, so no share can be read without it. Each entity then carries its counts by status and one score: duties with accepted evidence over duties that apply, with the denominator, what was left out and how many could not be decided, in English and Arabic. An entity in a jurisdiction with no published rules has no score at all, and says so.',
        'api.v1.legal.status.show' => 'One entity in full: every open duty with its status, why, since when, the rule version and whether anybody stands behind it, the evidence it rests on with its age and its days left, and what is missing. Breaches come first. Filter by status or topic; the counts and the score always cover everything. At risk and non-compliant are told apart by one sentence served in both languages: a date that passed with nothing recorded is a risk, and only accepted evidence of a failure is a breach.',
        'api.v1.legal.status.missing' => 'What nobody has told the platform about one entity, the piece holding up most duties first. Each piece names the fact, why it could not be read, whose move it is and where to supply it, in English and Arabic, with the duties waiting on it.',
        'api.v1.legal.status.uncovered' => 'Where the platform has nothing approved to say for one entity, by jurisdiction, by subject and by the part of the year it reaches, with the duties whose rule nobody stands behind. Nothing listed here means nothing is owed; it means no approved rule says either way.',
        'api.v1.legal.obligations.evaluations.index' => 'Every answer one obligation was given, newest first: the status, the reason, the day it was judged for, the rule version, and what caused it. Rows are written once and never changed.',
        'api.v1.legal.obligations.evaluations.replay' => 'Works one old answer out again from what was kept with it and says whether it comes out the same, comes out different, or can no longer be worked out. Writes nothing, and never returns the figures the rules read.',
        'api.v1.legal.obligations.evidence.accept' => 'Accept a piece of evidence. The decision goes through the approval gate, bound to a digest of exactly what was decided on, and the status follows it. Whether the person who recorded it was also the one who accepted it is kept and shown.',
        'api.v1.legal.obligations.evidence.reject' => 'Refuse a piece of evidence, with the reason. It stays on record as refused.',
        'api.v1.legal.obligations.evidence.withdraw' => 'Take an acceptance back, with the reason. The status falls with it.',
        'api.v1.legal.obligations.evidence.hold' => 'Put a piece of evidence under legal hold, with the reason. The database then refuses to delete it, even with the duty or the entity above it. A hold changes nothing about what the evidence proves.',
        'api.v1.legal.obligations.evidence.release' => 'Lift a legal hold, with the reason.',
        'api.v1.legal.obligations.overrides.store' => 'Ask for a person\'s judgement to stand in place of the worked-out status, with a reason. It takes effect only once approved, can never say compliant or not applicable, keeps the worked-out status readable beside it, and falls away by itself when that status moves.',
        'api.v1.legal.obligations.overrides.approve' => 'Approve a judgement that replaces a worked-out status.',
        'api.v1.legal.obligations.overrides.reject' => 'Refuse a judgement that would replace a worked-out status, with the reason.',
        'api.v1.legal.obligations.overrides.end' => 'Take a judgement back, with the reason. The worked-out status is what remains.',
        'api.v1.legal.obligations.people' => 'Who this duty could be given to: active people who may open the legal centre and have been granted this entity.',
        'api.v1.legal.obligations.assign' => 'Give a duty to somebody. Refused unless that person may read it: an active account, access to the legal centre and a grant of this entity.',
        'api.v1.legal.obligations.progress' => 'Move the work on a duty one step. It says how far the work is and never whether the duty was met; marking it submitted is a person saying they handed it in themselves.',
        'api.v1.legal.obligations.escalate' => 'Ask somebody to step in on a duty, with the reason. The person who holds it keeps it.',
        'api.v1.legal.obligations.escalations.answer' => 'Say you have it. Only the person who was asked can.',
        'api.v1.legal.obligations.tasks.store' => 'Open a task against an obligation, or hand back the one already open for it — idempotent per subject and kind, because the scheduled run that will open most of these would otherwise bury the first under a week of duplicates. The task takes target_on, the team\'s own target, and no statutory date: that belongs to the obligation, which derived it from a reviewed due_date rule, and a copy on the task drifts the moment an authority moves a deadline. Opening is done from the obligation rather than a generic route because a task\'s scope is derived from its subject.',
        'api.v1.legal.entities.other-taxes' => '§10\'s other tax types — withholding, payroll, customs and corporate_income — over one filing period, for one legal entity. The sales tax is a separate route because it has a recorded figure to compare an estimate against and none of these has one. Most of this payload is an honest unavailable with the reason named, which is the requirement rather than a shortfall: payroll, customs and corporate income answer base_not_mirrored because this platform mirrors no employee records, no payroll runs, no customs values, no tariff codes and no taxable profit. Inferring a payroll base from a wage expense account would be reading an accounting entry as a payroll fact, inferring a customs value from an inventory movement would be inventing a figure, and accounting profit is not taxable profit until adjustments no approved rule here states have been made to it. The approved rules in force are listed for every tax whether or not its base can be measured, because a jurisdiction that states a payroll rate this platform cannot apply is a different answer from a jurisdiction that states none. Withholding is measurable in part: the base is supplier documents whose partner\'s recorded country differs from the entity\'s, returned estimated and never ok because country is a proxy for tax residence and not the legal test — a permanent establishment is invisible here. Suppliers whose country is not recorded are excluded from the base and counted separately rather than assumed resident or foreign. Where several approved rules state a rate for one tax and nothing in the records decides between them, the estimate is rate_not_settled: a supplier payment carries no product, category or fiscal position to decide on, and a guessed tax liability is the most dangerous figure this product could print. Each tax carries a credits block, the same one the tax position publishes for the sales tax: the estimate before credits, the credit applied, what is left, and every credit that did not count with its reasons. A credit against a tax this platform cannot estimate has nothing to be taken from, and is listed all the same. The base needs finance.view_tax, and the estimate and the credits legal.view_financial_exposure; from and to are required and are not defaulted.',
        'api.v1.legal.entities.tax-position' => '§§10 and 12\'s tax position for one legal entity over one filing period. Recorded tax is what Odoo posted on documents in the period, from invoice_taxes, over the entity\'s verified company links only; the count of links excluded as merely proposed travels in the basis. The estimate is each shape of sale at the rate an approved rule version states for it, decided by evaluating that rule\'s own applicability expression against what the mirror records about the goods — never by choosing between several rates. Sales no rule covers, sales several disagreeing rules cover and sales a rule could not be answered about are each left out of the estimate with rate_not_settled and published as base it does not cover, and the estimate says how much of the period it covers. The difference between estimate and record is returned estimated and never ok, and is withheld entirely while any shape of sale is unsettled, because an estimate over part of a period set against tax recorded on all of it is arithmetic about coverage. There are two bases and they are not the same figure: taxable_base is what Odoo\'s tax rows were computed on and exists only where a tax applied, sales_base is read from the sale lines and covers the sale either way. credits is what the register does to that estimate, as separate figures: liability_before_credits, credits_applied, liability_after_credits and credit_unused. Only an approved credit counts, and only where its eligibility is settled, its jurisdiction and currency are the estimate\'s and its whole period is inside the one asked about. One that is not is listed with every reason it was left out: in review_required where nobody has settled whether the business is entitled to it, and in excluded otherwise, so that a credit covering only part of the period is named and neither dropped nor divided. With nothing on the register credits_applied is no_credit_on_register and not a nought. tax_estimated itself is never reduced. The figure left after credits is not the amount payable, because the estimate is tax on sales and does not hold the tax paid on purchases; note says so. The whole block, its lists included, needs legal.view_financial_exposure, and without it the lists are null and not empty. Recorded figures and the classification need finance.view_tax, the modelled ones legal.view_financial_exposure, and a reader holding one of the two gets the other\'s figures named as not_permitted rather than absent. from and to are required and are not defaulted: a figure under a period nobody chose is the first thing anyone copies onto a return.',
        'api.v1.legal.entities.tax-provisions.index' => 'R10.18\'s tax provisions for one legal entity: what this business expects to owe for periods no authority has settled. Every figure is published as an estimate and never as a measurement, because nothing derives it — the accounting mirror does not hold it, no approved rule computes it and no authority has agreed it — and each carries in both languages the basis somebody wrote for it, which is the only thing that makes the number readable. A provision is never added to tax actually recorded: the tax position keeps collected and estimated apart for the same reason. carried_total counts only what the accounts currently carry, approved and not replaced, so a proposal nobody has decided is not in it and a figure is never added to its own replacement; it is an estimated nought when nothing is carried, and unavailable where the entity\'s books have no one currency or a provision is stated in another. supersedes_id on an entry still waiting for a decision is what it asks to replace, and that entry is still carried; superseded_by_id is a replacement that has happened. legal.view_financial_exposure, the same grant the tax position charges for its estimated figure.',
        'api.v1.legal.entities.tax-provisions.store' => 'Propose a tax provision. It carries nothing: a proposal states a figure and waits for a decision, and until one is made it appears in no total. Amount, currency, period, jurisdiction, tax type and a basis in both languages are all required, and the basis has a minimum length in each — a provision whose stated reason is blank is a number somebody typed. A figure is accepted to six decimal places and fourteen digits, because that is what is kept, and a currency only if this installation knows it. A negative amount is refused: a negative provision is a refund position and belongs under its own name. A period that shares a day with a provision already carried for the same tax and jurisdiction is refused, since a second figure for it can only arrive as a revision. Answers with the new row\'s id and status and no figure, because the grant to propose is not the grant to read. legal.manage_obligations.',
        'api.v1.legal.tax-provisions.approval' => 'Ask for the approval that would let a provision be carried. This only requests it; a second call spends it. The approval gate is the only writer of the approvals table and the only thing that leaves an audit row, and an endpoint that requested and consumed in one breath would be an approval nobody could have refused. The approval is bound to everything the entry says — amount, currency, period, jurisdiction, tax type, both bases and what it revises — so it cannot later be spent on a different claim. Refused where the approval could not be used: the entry is already settled, its period is already carried, or what it revises has been replaced. legal.manage_obligations.',
        'api.v1.legal.tax-provisions.approve' => 'Spend a granted approval and carry the provision. Whatever would refuse it is looked for first, so an approval is not used up finding out. Then the entry is locked and compared with what was signed, and if anything in it moved — the figure, the period or the sentence it rests on — nothing is written and the problem says so. Where the entry is a revision, what it replaces is retired in the same transaction and at no other moment. An approved provision is immutable from then on, in the database as well as here. Two carried provisions for one entity, jurisdiction and tax may not share a day; the database holds that, and a clash comes back as a named problem. legal.approve_actions, the permission the operation\'s own catalogue entry names. It is a different grant from proposing, so a business can give the two to different people; somebody holding both may approve what they proposed.',
        'api.v1.legal.tax-provisions.reject' => 'Decline a proposed provision, with a note. No approval is needed to decline one, because declining carries nothing. A declined revision leaves the provision it would have replaced exactly where it was, and any approval request still waiting on the entry is closed with it. legal.approve_actions.',
        'api.v1.legal.tax-provisions.withdraw' => 'Take back a proposed provision before it is decided, with a note. Only a proposal can be withdrawn: once a figure is carried it is superseded and not retracted, so that a past set of accounts citing it stays verifiable. Any approval request still waiting on the entry is closed with it. legal.manage_obligations.',
        'api.v1.legal.tax-provisions.supersede' => 'Propose a revision of a carried provision. The one being revised stays carried, and in the total, until the revision is approved: this grant alone never takes an approved figure out of the accounts, and a revision that is declined or withdrawn changes nothing. When it is approved the old entry is pointed at it and otherwise left alone, because a past set of accounts may cite it. The revision answers the same question as the original, so it states an amount, a currency and a basis; the jurisdiction, the tax and the period may be left out, and sending a different one is refused by name. Only a provision that is currently carried can be revised. legal.manage_obligations.',
        'api.v1.legal.entities.tax-credits.index' => 'R10.16\'s tax credits for one legal entity: what this business claims against a tax, with what it rests on. A credit has two independent answers. status says whether somebody approved putting it on the register; eligibility says whether the business is entitled to it, and uncertain is a complete answer — such a credit stays on the register, reduces nothing and is counted in counts.to_review until somebody settles it. Every amount is an estimate with its eligibility basis in both languages. What a credit does to a liability is on the tax position, beside the figure it reduces, and not here. evidence_kind says what sort of document supports the claim and evidence_is_referenced whether anybody wrote down where it is; the reference itself is never served, because it is usually the number on an authority\'s letter. Several credits may cover one period. legal.view_financial_exposure.',
        'api.v1.legal.entities.tax-credits.store' => 'Propose a tax credit. Required: jurisdiction, tax type, period, amount, currency, whether the business is entitled to it (eligible, uncertain or ineligible) and the basis for that answer in both languages. The kind of evidence and a reference to it are optional, and the document itself is never sent here. The same limits apply as to a provision: six decimal places, fourteen digits, a known currency, no amount below nought. A second credit for a period that already has one is accepted, because credits come from different sources and add up. Answers with the new row\'s id and status and no figure. legal.manage_obligations.',
        'api.v1.legal.tax-credits.approval' => 'Ask for the approval that would put a credit on the register. This only requests it; a second call spends it. The approval is bound to the amount, the period, the tax, the eligibility stated for it, both bases and the evidence it names, so a credit approved as uncertain cannot become eligible under the same approval. The decider is shown the eligibility along with the figure. legal.manage_obligations.',
        'api.v1.legal.tax-credits.approve' => 'Spend a granted approval and put the credit on the register. The entry is locked and compared with what was signed before anything is written, exactly as for a provision, and a revision retires what it replaces in the same transaction. Approving an uncertain credit approves the statement that it exists and that nobody is sure of it: it still reduces nothing. legal.approve_actions.',
        'api.v1.legal.tax-credits.reject' => 'Decline a proposed credit, with a note. A declined revision leaves the credit it would have replaced exactly where it was. legal.approve_actions.',
        'api.v1.legal.tax-credits.withdraw' => 'Take back a proposed credit before it is decided, with a note. Any approval request still waiting on it is closed with it. legal.manage_obligations.',
        'api.v1.legal.tax-credits.supersede' => 'Propose a revision of a credit on the register, which is how a doubt about one is settled: the eligibility is signed with the amount, so moving a credit from uncertain to eligible costs an approval of its own. The original stays as it is until the revision is approved. The jurisdiction, the tax and the period are the original\'s and cannot be changed; the evidence it names is kept unless the revision says something about it. legal.manage_obligations.',
        'api.v1.legal.entities.tax-adjustments.index' => 'What somebody recorded between the accounting profit and the taxable one for one period of one set of books (company_id, from, to): costs put back and income left out, each with what it is, the approved rule it is made under and what it came to in the books. An amount nobody knows yet is null and never nought. rules lists the approved rules an adjustment may be made under on the last day of the period, with the share each states. Books that are not verified as this entity\'s answer 404. legal.view_financial_exposure.',
        'api.v1.legal.entities.tax-adjustments.store' => 'Record an adjustment to the profit for tax: direction added_back or left_out, a name, what it rests on, and, where they are known, the approved rule and the amount in the books\' own currency. Either may be left out and the tax on profit is then unknown rather than final. A rule that is not approved for this direction on the last day of the period is refused, and so is an amount with more decimal places than the currency has. Answers with the row\'s id and no figure. legal.manage_obligations.',
        'api.v1.legal.custom-reports.index' => 'The reports this reader put together for an authority, and the ones colleagues shared: each figure and grouping with its label, the interval, the period, the kind of file, and may_be_run. One that cannot be run lists its problems (code, message, message_ar) and keeps the figure that was withdrawn under the name it was chosen by. A figure this reader\'s role does not open is listed as withheld with no name. reports.view.',
        'api.v1.legal.custom-reports.store' => 'Keep a report under a name: figures (ids from the metrics list, 1 to 12), grouping (ids from the dimensions list, at most 3), grain, range (a preset, or custom with start and end), format (csv, xlsx or pdf) and shared. Saving again under your own name replaces it. Read by the same rules that run one, so what cannot be answered is refused with 422 and the problems. It holds no company and no figure. reports.view.',
        'api.v1.legal.custom-reports.update' => 'Change a report of your own. The whole of it is sent. Somebody else\'s, shared or not, answers 404.',
        'api.v1.legal.custom-reports.destroy' => 'Remove a report of your own. Files already made from it stay in the list of exports until they expire.',
        'api.v1.legal.custom-reports.run' => 'The first 200 rows of what the file would hold, for the companies and figures of whoever asks: columns (key, label, type) and rows as text in the request\'s language. A report that cannot be run answers with no column and no row, and meta.report.problems says why.',
        'api.v1.legal.custom-reports.export' => 'Write the whole report in the kind of file it was set up for. The file is an ordinary export with the same link, expiry and audit entry, and says on it that it is a draft and not a filing. A report that cannot be run answers 422 unrunnable with its problems. reports.export.',
        'api.v1.legal.tax-adjustments.destroy' => 'Take an adjustment out of the working, with a reason. The row is kept with who took it out and why; one already taken out answers 409. legal.manage_obligations.',
        'api.v1.legal.entities.tax-period-results.index' => 'R10.17\'s recorded taxable results for one legal entity: what each period came to for a tax that bears losses. Negative is a loss arising, positive a profit that earlier losses may be set against, and is_loss says which without anybody reading a sign. Each is an estimate with its basis in both languages. None of it is taken from the books: taxable profit is accounting profit after adjustments a tax law makes, and no approved rule here states them. What the losses add up to is the loss schedule\'s, on its own route. legal.view_financial_exposure.',
        'api.v1.legal.entities.tax-period-results.store' => 'Propose the taxable result of a period that has ended. Signed: a loss is sent below nought. Only a tax that bears losses is accepted, which today is corporate_income — a quarter with little output tax is not a loss a later quarter may absorb. The result is the period\'s own, before any loss brought forward is taken off it: the loss schedule does that, and one recorded after it would have the same loss taken twice. A period that has not ended is refused, because what a year is expected to come to is a forecast. A period sharing a day with a result already recorded for the same tax and jurisdiction is refused; correcting one is a revision. Answers with the new row\'s id and status and no figure. legal.manage_obligations.',
        'api.v1.legal.tax-period-results.approval' => 'Ask for the approval that would make a proposed result the one the loss schedule reads. This only requests it; a second call spends it. The approval is bound to the figure, the period, the tax and both bases. legal.manage_obligations.',
        'api.v1.legal.tax-period-results.approve' => 'Spend a granted approval and accept the result. Every later balance of losses is worked out from it, and none is stored, so approving a revision corrects all of them at once and leaves no stale total behind. The entry is locked and compared with what was signed before anything is written, and what a revision replaces is retired in the same transaction. legal.approve_actions.',
        'api.v1.legal.tax-period-results.reject' => 'Decline a proposed result, with a note. A declined revision leaves the result it would have replaced, and every balance worked out from it, exactly where they were. legal.approve_actions.',
        'api.v1.legal.tax-period-results.withdraw' => 'Take back a proposed result before it is decided, with a note. Any approval request still waiting on it is closed with it. legal.manage_obligations.',
        'api.v1.legal.tax-period-results.supersede' => 'Propose a correction to a recorded result. The original goes on being the one the loss schedule reads until the correction is approved. The jurisdiction, the tax and the period are the original\'s and cannot be changed. legal.manage_obligations.',
        'api.v1.legal.entities.tax-loss-schedule' => 'R10.17\'s loss schedule for one legal entity and one tax. For every recorded period in order: the unused losses carried in, the movement — arising, utilised and expired — and what is carried out, with the losses that make it up, the period each arose in and the last day it may be used. Nothing is stored. The balances are worked out on each read from the approved results and from the approved loss_relief rule that governed each period\'s last day, replaced versions included, so asking up_to an earlier year answers with the same rows the longer schedule begins with, and goes on doing so after the rule changes. ceiling is the most of the period\'s profit the rule lets losses absorb, rounded down. relief names the rule versions that said so, and is null where nothing was carried in and nothing arose, because no rule could change that. The schedule stops at the first period it cannot work out, and closing_balance is then unavailable with the reason: taxable_result_not_recorded where a period is missing from the register, no_loss_relief_rule_in_force, loss_relief_not_settled where approved rules disagree or one turns on a fact nobody recorded, and missing_exchange_rate where a result is in another currency. The rows before that point are returned, and stopped says where it was and how many recorded periods have no balance. begins says what the first opening balance leaves out, set against the day the business was formed. A carry-back the rule allows is named, with the profit that losses had not already absorbed in each period within reach, and never applied: doing it means amending both results on the register. closing_as_at is the day the balance is of, which is the end of the last recorded period and not up_to. tax_type is required and has to bear losses, which today is corporate_income; jurisdiction_id is the entity\'s own unless another is asked for, and required where it has none. legal.view_financial_exposure.',
        'api.v1.legal.entities.thresholds.forecast' => 'R10.13\'s projection of when each monitored threshold would be crossed, for one legal entity. Three things are composed here and nothing else does it: a month-by-month series of the same derived figure the position measures, read from the same rows through the same money engine; the forecast engine\'s own projection of that series; and a fold of the projected months into each rule\'s own window. The fold re-sums the window from its own start at every evaluated month rather than carrying a running total — a rolling twelve months drops a month as it gains one, so its total can fall while every projected month is positive, and a calendar, fiscal or quarterly window resets to nought at its boundary. Accumulating instead would date a crossing up to eleven months early. The answer is a month, not a day: a monthly history cannot locate a crossing inside a month, and a precise day printed beside a statutory limit would be a false precision. The engine\'s method, its measured accuracy, its caveat and the coverage the series rested on are published with every date, because §10 qualifies the forecast with appropriate assumptions and coverage and a bare date meets half of that. No band is published on the crossing month: the engine\'s band is a per-step quantity, and summing twelve upper bounds would assert that all twelve months simultaneously land at their own 97.5th percentile, which measured roughly 3.5x too wide and dated the crossing three months early. The engine\'s per-month lower and upper travel untouched inside the projection instead. Refused rather than guessed wherever the ground is not there: a threshold already reached gets no date but still gets its window totals, because a rolling window drops a month as it gains one and a business over the limit today can be under it within months — except on since_inception, which only accumulates, where over is over for good and the projection is refused; a month before the entity was formed is left out of the fitted series rather than counted as a month it sold nothing, and an empty month inside coverage is read as a nought and counted in months_with_no_rows, because nothing in the sync checkpoints distinguishes a month the business did not trade from one whose rows never arrived; where the window total is no longer rising by the end of the horizon the answer says so, since asking for a longer horizon at the same rates would return the same answer, a threshold the position could not compare carries that reason unchanged, a figure with no monthly series gets none, a window measured since inception is not projected at all, and a month the mirror has not finished importing leaves the series with the months before it rather than being summed as a partial month that reads as a dip. horizon defaults to 12 months and is capped at 24. finance.view is required for the whole payload rather than per field: a crossing date without the figure behind it is this business\'s own turnover expressed as a date.',
        'api.v1.legal.entities.thresholds' => '§10\'s registration thresholds for one legal entity, as at today. No period is taken: each approved rule states its own window — twelve rolling months, a fiscal year — and the only question a caller could ask is as at when. Each row carries the limit, the window, the figure it is measured on and a signed headroom, and names the approved rule version it came from. The comparison is refused rather than coerced wherever one of three things is not settled: which figure (the threshold\'s own measures field, or the single derived figure its rule reads, and never a guess), which window, or which unit — a limit in dirhams against turnover in dinars is not converted, because the rate would have to be chosen for a date and a source neither the rule nor the figure names. Nothing in the answer says registered or must-register: a figure over a limit means the figure is over the limit, and whether the business must register depends on residency, activity and exemptions that the obligation engine decides from evidence this route does not gather. These figures are measured, never projected: a projection of when a limit would be reached is served by the separate forecast route, so a screen cannot render a measured figure and an extrapolated date in the same row in the same weight. legal.view reaches the limits, which are public legal knowledge already readable through the rule registry; the figure and the crossing cost finance.view, because one bit saying a business is over a limit is the same disclosure in one character.',
        'api.v1.legal.closing.catalogue' => '§12\'s closing checklist as the platform declares it, per scope, plus the three closed vocabularies a client renders against: the five lifecycle states, the five readiness states and the five artifact classes. The checklist is declared in code and never taken from request input, so a close cannot be passed by submitting a shorter list of steps; each item names the evidence it expects and the permission completing it costs, which is the permission the figure behind it costs on every other screen. A monthly close declares six items, a quarterly eight and an annual twelve. Scopes that need a fiscal anchor say so: a month is a month under any fiscal year, a quarter and a year are not. Costs legal.view and discloses nothing about anybody\'s books.',
        'api.v1.legal.closing.periods.index' => 'The closing periods within this reader\'s company selection, newest span first. Each row carries the span, the fiscal anchor it was resolved against, the lifecycle state and which states it may move to, who opened it and when, and the reason it was reopened where it was. The readiness is not computed here — it reads the checklist, the register and the reconciliation for each period — so ask for one period to see what is holding it.',
        'api.v1.legal.closing.periods.store' => 'Open the close of the period containing a date, for one company. The date is required and is never defaulted to today, because a close is *of* a period and a route that guessed would open the wrong three months for anybody working on last quarter. The span is resolved from the company\'s own fiscal year — the legal entity\'s recorded fiscal-period fact, through a verified link — and pinned onto the period, so a fact superseded next year cannot silently re-span a reviewed close. A quarter or a year for a company with no recorded fiscal period is refused by name rather than resolved against an assumed January: assuming is how twelve months of the wrong revenue end up under a filing window that does not exist. Opening the same span twice returns the one period. Costs legal.manage_obligations.',
        'api.v1.legal.closing.periods.show' => 'One period\'s whole workspace: its span, its lifecycle state, and the readiness — what is holding the close, the declared checklist with what is outstanding, the register of data the accountant does not have, the reconciliation outcome, and the approval chain with whether each entry still binds the state the period is in now. A close is never reported ready while a blocking item is outstanding, and a reconciliation check that did not run is held as its own named reason rather than as an empty findings list: not checked is not clean. There is no readiness score and no percentage — a close is not seventy per cent closed — and the counts the verdict rests on travel beside it instead. No state is named compliant, audited or filed, and the payload carries, in both languages, the sentence saying a readiness view is neither an audited financial statement nor a legally compliant filing.',
        'api.v1.legal.closing.periods.state' => 'Move a period\'s lifecycle state by hand, within the declared transitions only; an undeclared move is refused naming both ends of it, and a move to the state it is already in is refused rather than ignored. Giving the final approval already marks the period approved. Marking one by hand requires that approval to stand against the state the period is in now, so the lifecycle column cannot become a second, cheaper way to say a close was signed off. Reopening is not available here: it is its own act with its own reason. Costs legal.manage_obligations.',
        'api.v1.legal.closing.checklist.complete' => 'Record that a declared checklist item was done, optionally with a reference to the evidence and a note. Only an item the period\'s scope declares, and only by a reader holding that item\'s own permission — the bank item costs finance.view_bank_balances, the tax item finance.view_tax — so a close is not a cheaper address for a disclosure gated elsewhere. The platform records completions only: there is no not-done state to write, because an absent completion already is the unknown one, and the answer is the recomputed readiness.',
        'api.v1.legal.closing.checklist.withdraw' => 'Take a completion back. The item returns to outstanding and the close returns to blocked, and any approval taken against the earlier state stops binding — it is kept and marked, never deleted, so the record still shows what was signed and when the ground moved under it.',
        'api.v1.legal.closing.missing-data.store' => 'Raise an entry in the register of what the accountant does not have: what is missing, what it affects, who it was asked of and when it is due, in both languages. Entries are blocking unless deliberately marked otherwise, because the safe reading of a missing figure is the one that stops the close. The register holds no amount column at all, which is how a missing figure is kept from ever being rendered as nought: there is nothing to render. Costs legal.manage_obligations.',
        'api.v1.legal.closing.missing-data.settle' => 'Record that the missing data arrived, or that the entry should not have been raised. Marking an entry answered requires an answer — clearing a blocking entry in silence is exactly the move that turns a blocked close green — and the answer, its author and its instant are kept. Costs legal.manage_obligations.',
        'api.v1.legal.closing.review.request' => 'Ask for an accountant\'s review of a closing period, and put the period in review. Returns the approval to be decided, never a recorded review. The figures as they stand are stored first, and the request is bound to a digest of them together with the period\'s span, its completions, its register and its explanations, so a review stops binding the moment any of those changes. A period that is still held may be sent for review: reviewing what is outstanding is what a review is for. Costs legal.manage_obligations.',
        'api.v1.legal.closing.review.decide' => 'Record the review a period is waiting for, or send it back with a reason. Open to the reviewer named on the period while they can still read its figures, and to anybody holding legal.manage_obligations. seen_digest is the payload digest of the request the person was looking at. If the period has changed since, nothing is recorded and the answer is 409 with digest_mismatch or state_moved: nothing is wrong with the request, and the thing to do is look again. A review needs the reviewer\'s qualification stated. Also costs a re-typed password.',
        'api.v1.legal.closing.approval.request' => 'Ask for the final approval of a closing period. Refused while anything is holding the close, refused unless the period is in review, and refused unless an accountant review is already standing against this exact state: the two stages are ordered, and an approval of an earlier state does not authorise this one. Returns the approval to be decided, never an approved close. Costs legal.manage_obligations; giving the approval is a grant of its own.',
        'api.v1.legal.closing.approval.decide' => 'Give the final approval of a closing period, or refuse it with a reason. Costs legal.approve_closing, which no role ships with, plus a re-typed password and a stated qualification. One person may hold every key and take both steps, because a business with one owner still has to close its books; the chain names who asked and who decided each time. The state is checked again at this moment, not only when the approval was asked for. Something that has started holding the close since refuses it by name, and a period whose figures moved answers 409. Giving it marks the period approved; refusing it returns the period to whoever is doing the work.',
        'api.v1.legal.closing.reviewers' => 'The people who could be named as the reviewer of this period: active, reaching its company, and able to read the close and its financial figures. Costs legal.manage_obligations.',
        'api.v1.legal.closing.reviewer.assign' => 'Name the person a period\'s review is waiting for, or clear the name with null. Somebody who cannot read the period\'s figures is refused, because their review could not mean anything. Being named lets them record this one review and nothing else. Costs legal.manage_obligations.',
        'api.v1.legal.closing.findings.explain' => 'Say why something a ledger check found is right as it stands. The finding stays in the list with its evidence and is never reported clean; it stops holding the close while it is the finding that was explained. finding_digest names the version the person was reading, and a finding that has changed since answers 409. A check that could not run cannot be explained. Costs legal.manage_obligations and finance.view.',
        'api.v1.legal.closing.findings.withdraw' => 'Take back the explanation of a finding, which holds the close again. Costs legal.manage_obligations and finance.view.',
        'api.v1.legal.closing.packages.index' => 'The packages made from this close and the kinds that can be made, each with what stops this reader from making it: not_permitted, or not_a_year for an annual report of a shorter period. stands says whether the period still says what the package says; when it does not, overtaken_because gives the reason in both languages and the package stays readable. kept is true for a package made from approved figures, which does not expire.',
        'api.v1.legal.closing.packages.store' => 'Put together an audit_package or an annual_report from the figures of this close, in the language of the request. A period with a standing final approval is written from the figures that were approved, and the file is kept; any other is written from the figures as they are, says so in every file, and expires like any export. The same figures give the same content_digest. 403 without the grant for every figure in it.',
        'api.v1.legal.closing.packages.download' => 'The package as a zip of CSV files, a copy for reading and a manifest with the hash of each file. Open to anybody entitled to the figures in it, not only its maker. Recorded in the audit trail with the company. 410 once it has expired.',
        'api.v1.legal.closing.tax-working-paper' => 'The working behind the period\'s tax: one line for each tax, side of the trade, currency and exchange rate, with the rate recorded on the tax, what the tax comes to at the exchange rate held for those days, and the first of the Odoo entries it rests on. declared names the metrics and dimensions asked for. totals are asked for on their own over the whole period and lines_agree_with_totals says whether the lines add up to them. register names the report that lists every entry. Without finance.view_tax the answer is unavailable with not_permitted.',
        'api.v1.legal.closing.bank-and-cash' => 'What each bank and cash journal of the period\'s company holds in the ledger, and what has been posted there that nothing has been matched to. The ledger\'s own record: the bank\'s statement is not read from Odoo, so nothing here says the bank agrees. Without finance.view_bank_balances the answer carries the reason and no figures.',
        'api.v1.legal.closing.tax' => 'The tax the company\'s books recorded for the period beside the tax the approved rules work out to, as two separate sets of figures with the difference as a third. The recorded side says what was charged, what was collected, what is recoverable, what was paid over and what is still owed, each from the posted tax entries, and names what it could not read. Without finance.view_tax or legal.view_financial_exposure the matching half says it is withheld.',
        'api.v1.legal.closing.documents.index' => 'The files that support this period, each with the checklist step it belongs to, who attached it and whether its text could be read. A file the reader may not open says so and does not give its name.',
        'api.v1.legal.closing.documents.store' => 'Attach a file to a period, or to one step of its checklist. A type that is not accepted is refused naming the type and the reason. Refused on a period that is approved: reopen it first. Costs legal.manage_obligations.',
        'api.v1.legal.closing.documents.show' => 'One supporting document. Somebody who attached it and can no longer open it gets a 403 saying it is withheld, with no file name and without saying which grant is missing. Everybody else outside the company gets a 404.',
        'api.v1.legal.closing.documents.download' => 'The stored bytes of a supporting document. Recorded in the audit log.',
        'api.v1.legal.closing.documents.destroy' => 'Take a file off a period and delete its bytes. What stays is the audit entry, with the digest of what was removed. Refused on a period that is approved. Costs legal.manage_obligations.',
        'api.v1.legal.closing.reopen' => 'Reopen an approved period, with a reason that is required and recorded. Every approval that rested on the period is kept and marked as no longer binding, and the instant of the reopening is part of the state fingerprint, so a period reopened and re-reviewed can never land back on a digest an earlier approval already holds. Costs legal.approve_closing and a re-typed password: undoing a sign-off costs what making it cost.',
        'api.v1.legal.entities.filing-draft' => '§13\'s filing draft for one legal entity and period: the tax position shaped like a submission, or the refusal to shape it. A filing is a statement to a government, so a figure the statement needs that is unavailable refuses the whole draft rather than being exported as nought or left as an empty cell — an empty cell in a tax filing reads as nought to every person who has ever opened a spreadsheet. A figure that is a range refuses it too, because a band is not a figure anybody can file and neither of its bounds is the figure. Every refused line is named with its reason in both languages, and the answer is a 200 saying the draft may not be exported rather than an error: a refusal is the honest answer to what the filing would say, and the client\'s job is to show which figures are still missing. Recorded tax and the tax approved rules model are two separate lines with the difference as a third, never netted. The provenance names the period, the legal person that files, the currency and every approved rule version in force with its id and rate, so the figures can be recomputed later; this platform holds no rule-pack version record and no taxonomy record, and says so rather than printing an invented version string. Where the draft is bound to a closing period it carries that close\'s label, lifecycle state, readiness state and state fingerprint, so a reader months later can tell which close the statement was taken from and whether anything was outstanding at the time. Every draft is classed a draft; nothing here writes a file, and nothing in this product submits anything to any authority.',
        'api.v1.legal.entities.audit-runs.index' => '§11\'s continuous financial audit: every historical sweep recorded for one legal entity, newest first, capped at fifty. Each row carries the window the sweep covers, the window the caller asked for before it was widened to whole periods, how many periods were examined, how many could not be checked and how many nobody has reached yet, and what the window was anchored on — the formation date on record and the earliest document the mirror holds. A sweep that is still open is not a sweep that found nothing.',
        'api.v1.legal.entities.audit-runs.store' => 'Open a §11 historical audit over one legal entity and run its first bounded pass. frequency is month, quarter or year; to is required; from is optional and null means from the entity\'s formation date, falling back to the earliest document the mirror holds, with the reply recording which of the two was used — the start is never defaulted to a date, because a default would silently decide how far back the owner\'s audit reaches. The window is widened to whole periods and the reply gives both, because a tax figure for half a month is a figure no return covers. The work is enumerated up front: every period is written as not attempted and promoted as a pass reaches it, so a sweep abandoned half-way presents the periods nobody reached as unreached rather than as periods with nothing wrong. A window longer than four hundred and eighty periods is refused with the count rather than written. Costs legal.manage_obligations.',
        'api.v1.legal.entities.audit-runs.advance' => 'Settle the next bounded batch of periods of an open §11 sweep, oldest first, twelve at a time. Safe to call repeatedly and safe to stop between calls: a period already examined or already recorded as not checked is never revisited, so a finding cannot come or go depending on when a pass happened to run relative to a curator activating a rule. A POST rather than a GET because it advances a stored cursor. Costs legal.manage_obligations.',
        'api.v1.legal.entities.audit-runs.show' => 'One §11 historical sweep: its periods, its findings, and what was withheld from this reader. Each period names the approved rule version that governed it and the date the rule walk was made at — the period\'s own first day, not today\'s — which is what makes a historical conclusion reproducible against the law that applied then rather than the law that applies now. A period before a rate change is judged on the old rate and a period after it on the new one, and a period the law changed inside of is reported as straddling with the change date and both versions named, with no blended rate computed: apportioning across a rate change would be inventing a figure the statute may not state. A period is examined only where the comparison was made: one that has not ended yet, one with no sales, and one where the tax engine could produce no figure are not_checked with their reasons, and where the approved rates reach only part of a period\'s sales the finding is the part they do not reach, with no difference reported. not_checked and not_attempted are separate keys beside findings, with a bilingual reason on every not-checked entry, because a client rendering only the findings would present a sweep over an empty mirror as a clean one. Every finding carries all seven attributes §11 names — type, scope, evidence, methodology, confidence, affected periods and remediation — where evidence is references, counts and rule version identifiers and never a value anybody typed into the accounting source, and confidence says what the finding rests on rather than how likely it is, because a percentage beside a finding would read as a measurement this platform cannot make. The figures inside a finding need both finance.view_tax and legal.view_financial_exposure, since they put tax the source posted beside tax a rule states; a reader holding fewer gets the finding with its numbers named as withheld and the grants that would open them listed, never a finding whose difference silently reads as nothing. Which rule version decided a period is never withheld: it is public legal knowledge already served by the rule registry. Every response states that this is a set of checks and not an audit opinion, an assurance conclusion, a certification or a sign-off.',
        'api.v1.legal.entities.audit-findings.remediation-requests.store' => 'Record a request for somebody to deal with a §11 audit finding. It writes the request and a task on the legal board, both in this platform, and nothing else: no correction is queued, nothing is sent to the accounting source, no document is changed, and there is deliberately no field in which a pending edit could be put — §11 and §35 both require the source to stay read-only. A request always begins as requested and stands from then on where its task stands: done means a person says they dealt with it, and the next sweep is what checks. The reply says in both languages that nothing left this platform. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.show' => 'What the checks on one company\'s books have found and not yet seen put right, and what the last run could not look at. The companies to choose from are the entity\'s verified links this reader may open, one at a time: company_id names one and the first is taken where none is named, and companies_not_open says how many more the entity has. Each check carries what the last run said of it (found, clean, not_checked with a code and a reason in both languages, or not_attempted), how many findings stand open, how many somebody has explained and how many are new since the run before. A check whose permission this reader does not hold is named under withheld and nothing more is said of it. A check that compares two companies answers for the pairs the reader may open, and in the words it uses where there is no second company where there is none. No answer here says that books are audited or in order: every one carries the sentence that these are checks and not an audit opinion.',
        'api.v1.legal.entities.books-audit.checks.show' => 'One check asked now about one company and a period of up to thirty-six months, with its method, the records it found, what it could not judge and, for the checks that compare two sides month by month, the table itself. The kept runs hold counts and records; this works the figures out when somebody opens them. result is null where the check could not look, and not_checked then says why. 403 for a check whose permission the reader does not hold.',
        'api.v1.legal.entities.books-audit.findings.index' => 'The findings in one company\'s books, twenty-five a page, what should not wait first. state is open, explained or gone; check keeps one check\'s and new only what the last run found that the run before it had not. A finding is one record that met one condition, however many runs have seen it, and gone means the last run that looked did not find it, not that somebody confirmed it was put right.',
        'api.v1.legal.entities.books-audit.findings.show' => 'One finding under the seven names every finding carries: type, scope, evidence, method, confidence, affected periods and remediation. Evidence is references, dates and recorded values; a value that needs a permission of its own says it is withheld, and so does the name of the party, which is looked up for a reader who may see parties and is stored in no finding. With it come the explanation somebody gave and whether it still stands for the present amount, the requests to put it right with the state of their tasks, and the people who may be asked, for a reader who may ask. 404 for a finding of another entity\'s company, of a company or a second company the reader may not open, or of a check they may not read: the answer does not say which.',
        'api.v1.legal.entities.books-audit.findings.remediation-requests.store' => 'Ask for a finding to be put right in the accounting source. Writes the request and a task on the legal board, both in this platform, and sends nothing anywhere. A request always begins as requested, and stands from then on where its task stands. assign_to must be somebody who may open the finding themselves. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.findings.explanation.update' => 'Say why a finding is as it should be. It stops being counted as open for as long as its amount is the one it was written about: found again with another amount it is open again, with the words still on it. The words are kept out of the audit log, because they may name people. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.findings.explanation.destroy' => 'Take an explanation back, and the finding is open again. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.sweeps.index' => 'The last runs of the checks over one company\'s books: the daily ones, those somebody asked for and those over the years, each with the days it covers, how many checks were asked and how many have been settled. meta.formed_on is where a run over the years begins if nobody names a day.',
        'api.v1.legal.entities.books-audit.sweeps.store' => 'Look again. span recent covers the current month and the twelve before it; span history goes back a calendar year at a time to from, or else to the day the entity was formed, or else to the first record held, and says which of the three it used. The work is written down first and carried out in the background, so the answer is a run that has settled nothing yet: read it again to see how far it has got. A run of the same kind that is still open is handed back for recent and refused for history. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.sweeps.show' => 'One run: how far it has got, and what each check said about each stretch of it, the latest first. Years before the first record held come back as not checked with that reason, never as years in which nothing was wrong, and what a stopped run never reached stays not_attempted.',
        'api.v1.legal.entities.books-audit.sweeps.stop' => 'Stop a run that is still open. What it had settled is kept and the rest stays not attempted. Costs legal.manage_obligations.',
        'api.v1.legal.entities.books-audit.export' => 'One company\'s findings as a csv, xlsx or pdf, with the method, the evidence, the confidence, the months concerned and what to do on every row, and in its notes what the last run could not check and why. Findings of the checks that need the right to see parties are left out whoever asks, and so is any value inside a finding that needs a permission of its own, because a file is passed on; the file says so. Downloading asks again for every permission its rows relied on, the company and the entity. Costs reports.export.',
        'api.v1.legal.approvals.index' => 'The approval queue: what is waiting for a decision and what has been decided, pending first. Scoped by ApprovalScope, which is three branches rather than one predicate — a global request is visible to anyone who may open the centre, a company-scoped one only inside the reader\'s company selection, an entity-scoped one only inside their legal-entity scope — so changing the company selector changes the answer. Each row carries may_decide, which is per row and not per reader: an operation needing a second person cannot be decided by whoever raised it, whoever they are, so a client that drew the button from the reader\'s permission alone would offer an act the gate refuses. meta.may_decide lists the operations this reader could decide at all, which is how a client tells nothing-is-waiting from things-are-waiting-and-none-are-yours.',
        'api.v1.legal.approvals.show' => 'One request with the payload it is a decision about and the digest of that payload, plus every event in its history. The payload is returned in full deliberately: a decision recorded against something the decider could not read is what the digest exists to prevent, and showing a hash without the text it hashes would be exactly that.',
        'api.v1.legal.approvals.approve' => 'Approve a pending request against seen_digest, the digest the decider was shown. If the payload changed since — a figure corrected, a recipient edited — the digests differ and the decision is refused with digest_mismatch, which is §4\'s "changes invalidate approval". The route carries no permission of its own: the authority is the one the operation names, read through ApprovalOperation::permissionFor, and a middleware here would be a second coarser gate that could only disagree with it. Refusals are the gate\'s own machine keys — not_pending, not_permitted, digest_mismatch, needs_a_second_person, needs_a_stated_qualification — with not_permitted answering 403 and the rest 422. **Approving does not perform the act**: the act is separate, spends the approval, and the payload is checked again at that moment. Signing off a close asks for the password again here too, and answers 403 with reauth_required until it has been typed.',
        'api.v1.legal.approvals.reject' => 'Refuse a pending request against the digest the decider was shown. The digest is checked here too: a rejection recorded against a payload the decider never saw reads afterwards as "this exact thing was turned down", which would be as misleading as an approval.',
        'api.v1.legal.approvals.withdraw' => 'Take back a request nobody has decided. No digest, because withdrawing makes no claim about what the payload said. The requester may always withdraw their own, and so may anybody who could have decided it.',
        'api.v1.legal.tasks.index' => 'The work board: what is open, who holds it, and how it stands against the statute. Every task carries statutory_due_on read through its subject and deadline_absence naming why there is no date — including the_subject_is_out_of_this_callers_reach, which a scoped relation can answer and which must not be rendered as no deadline. Tasks with no target sort last; a null is not an urgent date.',
        'api.v1.legal.tasks.update' => 'Move a task\'s state, record progress, or set the team\'s own target. Blocking states its reason and finishing names the person, both because the database insists. Progress on a live task is capped below complete: an open task reading 100% is the kind of almost-true a reader rounds up. Done and cancelled are the end — new work is a new task, so the record of what was finished under the rules of the day survives a change in the law. Finishing a task is a claim about effort and never about compliance.',
        'api.v1.legal.tasks.assign' => 'Assign a task, recording the assignee, the assigner and the moment — all three, because the database insists an assignment be attributed. The assigner is the signed-in caller and is never defaulted to the assignee: a false attribution is worse than a missing one.',
        'api.v1.legal.authorities.index' => 'Every authority on record in one list, each with the jurisdiction it belongs to. A form that files a letter or a document chooses from it. Public knowledge, so no company scope.',
        'api.v1.legal.guardrail-vocabulary' => 'Every word the guardrail screens use, in both languages: what a policy may do, what may be found, why one policy speaks and not another, and the kinds of release. With them the operations a guardrail may cover, which answers each mode allows in each situation, and how long each kind of release may last.',
        'api.v1.legal.entities.guardrails' => 'What each of this platform\'s own operations would meet for one legal entity if somebody tried it now: whether it would go ahead, be warned about, wait for a person or be refused, which policy says so, why that policy and not another, the seven questions a policy is matched on with their answers, and every record that was weighed. Companies of the entity that a policy treats differently have a line each. Asked of the same evaluator the operations meet, and writes nothing. decided counts what was answered in the last 30 days.',
        'api.v1.legal.guardrails.holds.index' => 'Operations waiting for somebody who may release them, oldest first, across everything the reader has selected. asked carries the approval and the digest to send back with it on legal/approvals; may says what this reader can do about each one. companies_without_an_entity names the selected companies whose registers cannot be read.',
        'api.v1.legal.guardrails.decisions.index' => 'What the guardrails decided, newest first, by entity, operation, effect, finding, policy and date.',
        'api.v1.legal.guardrails.decisions.show' => 'One decision with the trace that was stored when it was made: the policy version and rule version that governed then, whatever they say today, the records that were weighed by id and kind and never by their words, what could not be determined, and every approval, override, correction or emergency release that followed.',
        'api.v1.legal.guardrails.decisions.escalate' => 'Put a held operation nobody has answered on somebody\'s list. Asking twice finds the first request.',
        'api.v1.legal.guardrails.decisions.override' => 'Let the person who was stopped go ahead with exactly this, for a number of hours, the decision standing as right. Takes a written reason. One\'s own hold is for somebody else to lift, except the owner\'s.',
        'api.v1.legal.guardrails.decisions.correct' => 'Record that a decision was wrong. The decision is not edited: everybody may go ahead until the correction ends, and a task is opened to put the record behind it right.',
        'api.v1.legal.guardrails.decisions.emergency' => 'Let one operation through while the check itself cannot be made. Refused with the_check_was_made where it was made and found something, because an override says so honestly.',
        'api.v1.legal.guardrails.releases.revoke' => 'End an override, a correction or an emergency release before its time. The next attempt meets the policy again.',
        'api.v1.legal.guardrails.policies.index' => 'The guardrail policies the reader may see: what each is about, what governs under it, and what is waiting to. state says plainly when a version was approved and is not in force yet, and cannot_run_because when one is no longer applied.',
        'api.v1.legal.guardrails.policies.show' => 'One policy and every version it ever had, newest first, with who proposed, agreed to and put in force each one.',
        'api.v1.legal.guardrails.policies.form' => 'What a policy form may offer this reader: the companies, entities, places and rule versions, and for each rule version whether anything may be refused over it and why not.',
        'api.v1.legal.guardrails.policies.store' => 'Write a policy about something no policy covers yet. It governs nothing until its exact words are approved and it is put in force. An operation outside this platform is refused by name.',
        'api.v1.legal.guardrails.policies.revise' => 'Write the next version of a policy. The version in force goes on governing until the new one is agreed to and put in force.',
        'api.v1.legal.guardrails.policies.rollback' => 'Propose going back to what an earlier version said, as a new version that says it. Decisions made under the versions in between go on naming them.',
        'api.v1.legal.guardrails.policies.end' => 'Ask for a policy to stop applying. It applies until that is agreed.',
        'api.v1.legal.guardrails.versions.activate' => 'Put an approved version in force in place of the one before it, spending the approval of its exact words. Turning a refusal on or off needs a qualified second person and the owner among those who agreed. The rule a refusal rests on is checked again here.',
        'api.v1.legal.guardrails.versions.dry-run' => 'What a saved version would answer now, and what it would have answered to what was really done in the last days days, beside what today\'s policies answer. Writes nothing. Past operations are weighed against the records open at the time, nobody who did them is named, and what the assistant looked up is counted and never listed.',
        'api.v1.legal.guardrails.dry-run' => 'The same for a policy somebody has typed and not saved.',
        'api.v1.legal.jurisdictions.index' => 'The jurisdiction registry: countries, federal levels, states, emirates, free zones and municipalities, each with its parent, its currency, its timezone and the day its fiscal year starts. Overlapping levels are the point rather than a flaw — a federal obligation and a state obligation are siblings beneath a country, not one beneath the other. Every row carries a coverage status, and a jurisdiction present here is a place this platform knows the name of, not a place whose law it holds: coverage starts at unknown and only a sourced, reviewed, approved compliance pack moves it. Public legal knowledge, so no company scope and no company fact.',
        'api.v1.legal.jurisdictions.show' => 'One jurisdiction with its lineage nearest-first, its immediate children, the authorities that issue registrations in it, and a count of everything that would be affected by removing it. The lineage is given rather than left to be derived, so a client can name a place in full without a second request or a guess about depth.',
        'api.v1.legal.jurisdictions.store' => 'Add a jurisdiction. Its code is unique across the registry and its level comes from a closed list, so adding a country is adding rows rather than adding a branch in code. A parent must already exist, must not be the row itself, and its country must agree with the child\'s — an emirate of the UAE is in the UAE. The one exception is an economic bloc, whose children are sovereign countries with codes of their own; a bloc itself may have no parent. Both names are required, because the centre is bilingual and a jurisdiction with no Arabic name renders as English inside an Arabic sentence. A fiscal year start needs both a month and a day or neither, and the day must exist in every year. Coverage cannot be set here at all.',
        'api.v1.legal.jurisdictions.update' => 'Change a jurisdiction\'s own description. The parent may move, and a parent beneath this row is refused: the registry is a tree and every ancestor walk in the centre assumes it is one. Coverage still cannot be set here, and a payload naming it is refused with that reason rather than silently ignored, so a client that tries finds out that it tried.',
        'api.v1.legal.jurisdictions.destroy' => 'Remove a jurisdiction, only while nothing names it. Refused with the counts otherwise, because removing one would detach every dependent record without a word: child jurisdictions would become top-level, authorities would be deleted and their registrations and sources left with no issuing body, and any approval granted for this jurisdiction would stop saying which jurisdiction it was granted for. The same guard sits on the model, so a console script or a queued job meets it too.',
        'api.v1.legal.jurisdictions.authorities.store' => 'Add an authority that issues registrations in this jurisdiction — a tax authority, a registrar, a ministry, a customs or labour body, a court, a central bank. Its code is unique within the jurisdiction. A website, where given, must be an address this platform would be willing to follow: http or https, a real host name, no credentials in it and no bare IP address.',
        'api.v1.legal.jurisdictions.authorities.update' => 'Change an authority\'s description, or move it to another jurisdiction — a registrar reassigned from a country to one of its emirates is a real correction. The code is re-checked for uniqueness against the jurisdiction it moves to.',
        'api.v1.legal.jurisdictions.authorities.destroy' => 'Remove an authority, only while no registration and no legal source names it. Refused with the counts otherwise: each of those records would be left with no issuing body at all, and nothing in the answer would have said so.',
        'api.v1.legal.sources.index' => 'The registry of places the law comes from: an authority\'s own site, a gazette, a government API, an uploaded document, a reviewed expert note. Each says which country it speaks for, what weight a citation from it carries, whether its licence permits storing the text at all, whether this platform has been separately authorised to read it over the network, and when it was last reachable. A source listed here is a place the law is published, not a country that is supported — coverage is decided per jurisdiction, and a source with no accepted version supports nothing. Public legal knowledge, so there is no company scope and no company fact in it.',
        'api.v1.legal.sources.show' => 'One source with its whole version history, newest effective date first. Each version carries both of its digests, both of its clocks and its provenance, because a citation has to be followable rather than merely quotable. The translation and the interpretation come back under their own keys and are never folded into the text: a translation is a rendering and an interpretation is an opinion, and presenting either as the law is the fabrication this centre exists to prevent.',
        'api.v1.legal.sources.store' => 'Register a source. It enters proposed: registering is not accepting, and nothing may cite it until a person with the authority to activate reviewed rules says it counts. Permission to read it over the network is never granted here — that is a separate decision with a separate permission, because describing where a law is published is not a decision to go there. An authority\'s own publication must name a URL; an uploaded document or an expert note legitimately has none, which is exactly why their trust tiers are lower.',
        'api.v1.legal.sources.update' => 'Change a source\'s own description — its name, its address, its licence note, how long it may go unanswered before it counts as stale. If the address moves to a different host, permission to read it over the network is withdrawn in the same breath: the allowlist is a permission for a host, so a new host is a new decision. Versions already recorded are not touched, and an accepted one cannot be touched at all.',
        'api.v1.legal.sources.review' => 'Accept, reject or retire a source, which is what decides whether anything may cite it. Recorded with the reviewer and the moment. A source already in the state being asked for is refused rather than reviewed again, because a second acceptance would overwrite who first decided it.',
        'api.v1.legal.sources.fetch-permission' => 'Permit, or withdraw permission for, reading this source over the network. Its own route, its own permission and its own re-authentication, because this is the moment the platform is allowed onto somebody else\'s infrastructure. Reading only: nothing is ever written to a source. Refused where the source names no host to read, and refused where nobody has accepted the source yet — fetching from a place whose standing is still an open question is the wrong order to do things in.',
        'api.v1.legal.sources.versions.store' => 'Record a version of a source\'s text. It enters draft; nothing is in force. The version carries the words themselves where the licence permits, or a reference to where the evidence snapshot lives where it does not, and the database refuses a version that carries neither — a version citing nothing is an assertion dressed as a citation. Both digests are computed here rather than accepted from the caller, because a checksum somebody else calculated is a claim about a checksum. The date the law speaks from is kept separate from the moment this platform retrieved it.',
        'api.v1.legal.sources.texts.index' => 'Every copy of one source\'s text this platform holds, newest first: read over the network, uploaded or typed, with what came of reading it and its checksum. A scanned file is listed as holding no words. The words themselves are read one copy at a time.',
        'api.v1.legal.sources.texts.show' => 'One copy with its words. They are checked against the checksum taken when they were kept: a copy that no longer matches is reported and its words are not served.',
        'api.v1.legal.sources.texts.store' => 'Bring a copy of an official text: a file, or the words. A file goes through the one uploader and its checks; anything in it that addresses an assistant is taken out and flagged. It puts nothing in force. Where the words differ from what is on record, the difference is opened for a person to read, and its id is returned. Refused where the terms recorded for the source do not allow a copy to be kept.',
        'api.v1.legal.sources.reader' => 'Name the person who reads what changes in this source, or nobody by sending null. The work a scheduled reading opens goes to them, on the authority of whoever named them. Only somebody who may decide a change can be named.',
        'api.v1.legal.sources.requests' => 'Texts a person has to bring, because this platform was refused, found nothing, or could not read what came back. Until one arrives, what the source says today is unknown.',
        'api.v1.legal.sources.coverage' => 'For every jurisdiction: how many sources are on record, how far their texts were checked, how many are overdue, how many differences wait, and whether a qualified person has signed for it. No source reads as unknown. Adding a country signs for nothing.',
        'api.v1.legal.sources.coverage.certification' => 'Ask for a qualified person to sign for one jurisdiction as it stands. Bound to the accepted texts and the published packs, so a signature given for this request does not cover a later change.',
        'api.v1.legal.sources.coverage.certify' => 'Sign for one jurisdiction as it stands, stating the qualification it is signed with. It lapses by itself when a text or a pack changes, and says so.',
        'api.v1.legal.calendar' => 'Every date that stands on a legal record, by day: duties, risks, cases, letters, registrations, documents, evidence, company decisions, rules that start or stop, announced changes, accounting periods, tasks and approvals nobody has used. Read from the records themselves, never from a copy. Each says how far its date can be trusted and why, how many days are left where it falls, and whether that is a working day there. Dates that passed unmet, and records that should have a date and have none, are listed apart. A year at most.',
        'api.v1.legal.inbox' => 'What waits for the person asking: live tasks given to them, requests they may decide, and duties they were asked to step in on, by the date that matters and then by how long each has waited. Narrowed by entity, company, kind, due state or state; the counts are taken before the last three. `elsewhere` counts their work in entities they reach and are not looking at, so choosing a company never reads as having nothing to do.',
        'api.v1.legal.inbox.tasks.progress' => 'Say how far along your own task is: started, stopped with a reason, or done. Only the person holding it, on reading permission alone. Finishing a task is a statement about work and never about compliance.',
        'api.v1.legal.standing-tasks.index' => 'The legal work that comes round again: how often and at what hour where the entity is, who set it, who gets it, the day of its next turn and how the last one went. A refused turn says why.',
        'api.v1.legal.standing-tasks.people' => 'Who recurring work of one entity could be given to: active people who may read the legal centre and were granted that entity.',
        'api.v1.legal.standing-tasks.store' => 'Set up work that comes round every day, week, month, quarter or year. Each turn opens one task, asks again whether whoever set it may still give out work here, and opens nothing while the last one is unfinished.',
        'api.v1.legal.standing-tasks.update' => 'Replace the whole instruction. Whoever saves it is the person it runs for from then on.',
        'api.v1.legal.standing-tasks.destroy' => 'Stop work that comes round again. The tasks it already opened stay.',
        'api.v1.legal.jurisdictions.holidays.index' => 'The official holidays recorded for a jurisdiction in one year, each with where it was read, whether somebody said the list is complete, and the days of the week nobody works. A null completeness means nobody recorded that year, which is not a year without holidays.',
        'api.v1.legal.jurisdictions.holidays.record' => 'Put a year of official holidays on record in place of the list that was there. Names where it was read. A list with no days cannot be called complete. It moves no deadline.',
        'api.v1.legal.jurisdictions.weekend' => 'Record which days of the week nobody works in a jurisdiction, and where that was read, or take the record back.',
        'api.v1.legal.changes.index' => 'Differences found in official texts, those waiting for a decision first by default. Each says how large it is, who is asked to read it and by when, and how many of the reader\'s own entities it concerns.',
        'api.v1.legal.changes.forthcoming' => 'Changes that were announced and are not in force yet, by the day they take effect. None of them applies to today.',
        'api.v1.legal.changes.show' => 'One difference: the two texts, what changed article by article and word by word, what somebody said it is, what could be done about it, and the passes over the reader\'s entities that followed a decision.',
        'api.v1.legal.changes.update' => 'Say what kind of difference it is after reading it, and from which day it applies. A change that is still to come has to name a day in the future. It changes no rule, and it withdraws a decision that was asked for on an earlier reading.',
        'api.v1.legal.changes.impact' => 'Which of the reader\'s entities a change concerns, with the reason for each and the activities a rule names. Entities outside the reader\'s grant are neither listed nor counted. With `entity`, also what a recorded new rate would have come to on that entity\'s own sales, as an estimate in its own currency, or the reason there is no figure.',
        'api.v1.legal.changes.version' => 'Record the new text as a version of its source, from the copy that was kept. It is a draft until it is accepted on the source.',
        'api.v1.legal.changes.recommendations.store' => 'Propose what to do about a change: read a rule again, amend it, end it, write a new one, or record the text. Names the rule version and the article it concerns.',
        'api.v1.legal.changes.recommendations.accept' => 'Take a recommendation up. For an amendment or an end it drafts the next version of the rule in a draft pack, and only once the change itself was accepted. The draft is not in force.',
        'api.v1.legal.changes.recommendations.reject' => 'Decline a recommendation, with a reason. Nothing else changes.',
        'api.v1.legal.changes.decision' => 'Ask for a decision on a change that somebody has read. Bound to the words and to that reading.',
        'api.v1.legal.changes.accept' => 'Accept a difference as a change in the law, of the kind and from the day that was read. Needs a recent sign-in, and a second person where that is switched on. No rule moves because of it. The entities it concerns are looked at again.',
        'api.v1.legal.changes.refuse' => 'Decide that a difference is not a change in the law, with a reason. The difference and both texts stay on record.',
        'api.v1.legal.rules.in-force' => 'The rules that govern one jurisdiction on one day. With `known_at` in the past, the answer this platform would have given then. Two approved versions with nothing saying which replaced which are returned together and neither is chosen.',
        'api.v1.legal.rules.conflicts' => 'Where two approved rules answer one question differently for a day: two versions of one rule with no link between them, or two rules on one condition. Both are returned with their dates and sources.',
        'api.v1.legal.monitoring.runs' => 'Every pass over the reader\'s entities: what was looked at, why, what it found and whether it finished. A pass that failed or was not allowed to run is listed with its reason.',
        'api.v1.legal.restatements.index' => 'What was settled under a version of a rule that another version now governs. The settled record is untouched; this is the question it raises.',
        'api.v1.legal.restatements.answer' => 'Say whether something settled under an earlier version stands or has to be corrected, with a reason. Corrects nothing by itself.',
        'api.v1.legal.sources.versions.acceptance' => 'Ask for permission to put a version in force. Returns the approval to be decided, never an acceptance. The approval is bound to this exact text through both digests, so if the words change between the request and the decision the approval stops matching — which is what makes an approval specific to a payload rather than to an intention. Deciding it needs the authority to activate reviewed rules and a stated qualification.',
        'api.v1.legal.sources.versions.accept' => 'Put a version in force, on an approval granted for exactly this text. The acceptance and the spending of the approval are one transaction, because an approval spent against a version that did not activate, or a version activated on an approval never spent, would leave the record of what authorised the act unable to answer the only question it exists for. From this moment the version\'s content is frozen by the database, not by convention: the text, both digests, the dates, the translation, the interpretation and the provenance all refuse to change, and the way to correct it is a new version that supersedes it. Where it supersedes one, the predecessor is closed in the same transaction and keeps its own frozen text. A version with no date it speaks from is refused rather than defaulted.',
        'api.v1.legal.packs.index' => 'The compliance packs: what this platform holds about one topic of one country\'s law. Real packs only unless `include=synthetic` is given — a reader asking what is held about UAE VAT should not be answered with a fixture. Filterable by jurisdiction and topic. No pagination, because a country has a handful of topics and the Country Builder needs the whole set to show which are covered. Every row carries the jurisdiction\'s derived coverage, so a client never has to decide for itself whether holding a pack means the country is covered.',
        'api.v1.legal.packs.show' => 'One pack with its versions, newest first, each with the number of rule versions it carries. A version reports `is_active` and `is_readable` separately: active means in force now, readable means a figure may still be shown against it, which stays true for a superseded version because a filing made under it must stay answerable.',
        'api.v1.legal.packs.store' => 'Create a compliance pack. It holds nothing: a pack carries no law until a version is recorded under it, its rules cite accepted texts and are reviewed, and somebody with the authority to do so publishes it. Until then the country\'s coverage for this topic stays exactly where it was. The topic comes from a closed list and only one pack may claim a topic in a jurisdiction, so the second attempt is refused rather than silently shadowing the first. Both names are required, because the centre is bilingual. Marking a pack `test_only` makes it synthetic: it exercises the engine against a country nobody has researched and is never counted toward coverage.',
        'api.v1.legal.packs.update' => 'Change a pack\'s own description — its code, its titles, its notes. Not its country, its topic or whether it is synthetic: each of those decides what every version beneath it was reviewed as, and each is refused by name rather than ignored, so a client that sends one is told instead of being left to believe it worked. Coverage cannot be set here or anywhere else.',
        'api.v1.legal.packs.versions.store' => 'Record a version of a pack. It starts as a draft, carries no rules until they are written under it, and shows nothing to anybody as law. The status, the content digest and the approval cannot be set from the payload: a status typed in would be a publication without a decision, and a digest somebody else calculated is a claim about a digest. Where it supersedes an earlier version, that version must exist and must not be the row itself.',
        'api.v1.legal.packs.versions.status' => 'Move a version through its review states. Everything except `active`, which needs an approval and is refused here by name. `unavailable` and `unsupported` are reachable on purpose: recording that a country\'s law could not be obtained is a finding, and the alternative is a gap that reads as nothing to research. A published version cannot be demoted — taking one back is a withdrawal, which records a reason, because demoting it would leave the figures already computed from it with nothing behind them and nothing saying why.',
        'api.v1.legal.packs.versions.publication' => 'Ask for permission to publish a version. Returns the approval to be decided, never a publication. The approval is bound to a checksum of the rules this version actually carries — each by its own expression digest and outcome — so a rule edited between this request and the publication makes it stop matching and the publication is refused. The rules a reviewer saw are the rules that go live, or none do. A pack carrying no rules is refused: an empty pack marked active would move a country\'s coverage on the strength of nothing.',
        'api.v1.legal.packs.versions.publish' => 'Publish a version, on an approval granted for exactly these rules. Costs the password again, because this is the moment a figure starts being shown to somebody as the law. The publication and the spending of the approval are one transaction. Where a version is already live, this one must say that it supersedes it, and the predecessor is closed in the same transaction and stays readable. The country\'s coverage is re-derived from what is now held — it is never set by this request or any other.',
        'api.v1.legal.packs.versions.withdraw' => 'Withdraw a published version. Costs the password again, because this is the moment a figure stops being shown as the law. The reason is required and stored: anything already computed from this pack still cites it, what changes is that nothing new may, and a reader who notices the coverage drop gets an answer rather than a gap. Nothing is deleted; the withdrawal is recorded.',
        'api.v1.admin.odoo.protocol' => 'Choose which protocol and which Odoo version this account speaks, and optionally ask the server which protocols it answers. Three protocols, each with a real adapter behind it: JSON-2 (`/json/2/`, Odoo 19 and later, a Bearer key and no round trip), JSON-RPC (`/jsonrpc`, Odoo 8 and later) and XML-RPC (`/xmlrpc/2/`, every version) — the last two authenticate with the database name, a login and the key together, so switching to one without those is refused with the missing field named rather than discovered from thirty failed datasets. A pairing the endpoint does not exist in is refused outright: `/json/2/` arrived in Odoo 19, so against 18 and earlier it answers 404 to every call. A pairing that merely has not been tested is allowed and warned about, because claiming an untested version works and claiming it does not are both things this platform has no right to say. Changing protocol clears the capability ladder, the verification and the health state — what was verified was verified over the old protocol — so the account reads degraded until it is tested again. Nothing is deleted: the key, the companies, the mirror and the synchronisation history are untouched. Costs the password again.',
        'api.v1.legal.obligations.matrix' => 'What applies, per jurisdiction and per activity — §15\'s matrix. The question an owner of several businesses in several countries actually asks: what does each thing I do, in each place I do it, make me owe? Every row comes from obligations the engine derived and the contributions behind them, and the activity on a row is the activity a contributing rule actually read from a verified fact — never the dashboard business profile. A row with no activity is the honest one for everything owed regardless: a general return is owed whatever the business does. Unknowns are counted under their own name and never folded into anything else, and an activity with no approved rules naming it is reported with a stated reason rather than left out, because an empty cell reads as nothing owed and that is a different sentence. Scoped by the obligation, so a jurisdiction filter narrows what is shown and never widens who may see it.',
        'api.v1.legal.packs.merge-reviews.index' => 'Proposals that two of this pack\'s rules ask for the same filing. §15 asks that similar rules not be treated as identical without review, and both mistakes are expensive: merging two that are not the same filing hides one of them, and leaving two that are duplicates it — the same return counted twice, both due the same day, and filing one leaves the other overdue for ever. Each proposal records who or what raised it, and `ai_proposed` is a way one is raised rather than a way one is decided.',
        'api.v1.legal.packs.merge-reviews.store' => 'Raise a proposal that two rules ask for the same filing, naming which rule\'s identity wins and why they look alike. The basis is required: a proposal with no basis is a reviewer being asked to guess. Nothing merges on this — a pending review is a question. A rule is not merged into itself, two rules of different kinds are not one filing, and the same pair cannot be proposed twice at once in either direction, because two reviewers reaching opposite decisions about one pair is worse than one of them being told to wait.',
        'api.v1.legal.packs.merge-reviews.decision' => 'Ask for permission to merge the pair. Returns the approval to be decided, never a merge. The approval is bound to the two rules and the versions of each in force, so an amendment to either between this request and the decision makes it stop matching and the merge is refused: a reviewer approves two rules as they stood.',
        'api.v1.legal.packs.merge-reviews.approve' => 'Approve the merge, on an approval granted for exactly this pair. Costs the password again and needs a second person, unlike activating one rule version — activating says what one rule requires, this says two rules are one question, and getting it wrong removes a filing from every entity in the jurisdiction at once. Both rules then carry the identity, and the obligations recorded under the superseded key are closed with a reason naming the merge by the next evaluation of each entity, one entity at a time. Nothing is deleted and nothing re-keyed; an obligation already filed is left exactly as it is, because it was owed when it was filed.',
        'api.v1.legal.packs.merge-reviews.reject' => 'Decline the merge. Costs no approval and no password: a reviewer declining to merge leaves the law as they found it, and making that expensive would push people towards the decision that has consequences. The note is required and stored, because why two rules are *not* the same filing is the most useful thing in this record — the next person to notice the resemblance reads it instead of raising the pair again.',
        'api.v1.legal.packs.merge-reviews.withdraw' => 'Take back a proposal nobody has decided. Only a pending one, and the rules are untouched either way.',
        'api.v1.legal.packs.rules.index' => 'The rules of a pack, with the version of each that is in force, if any. A rule key is unique within its pack and means nothing outside it: the same key is a different statement in two countries, which is why these are nested rather than flat.',
        'api.v1.legal.packs.rules.show' => 'One rule with every version, newest first, each with the texts it cites and the article within them. The response also carries the outcome fields this kind of rule may state, with the type of each and whether it is required, so an editor can be built without hard-coding the table.',
        'api.v1.legal.packs.rules.store' => 'Create a rule. It states nothing until a version is recorded under it. The key is a dotted identifier unique within the pack, and the kind — a registration threshold, a rate, a due date, a penalty and so on — decides which outcome fields its versions may state and cannot be changed afterwards, because every version beneath it was reviewed as the kind it was.',
        'api.v1.legal.packs.rules.update' => 'Change a rule\'s own description. Not its kind, which decides what its outcome may say. Not its key once a version is in force, because obligations, filings and explanations cite the key and a citation that resolves to nothing reads as evidence. Both are refused by name rather than ignored.',
        'api.v1.legal.packs.rules.versions.store' => 'Record a version of a rule, written by a person. The expression, the inputs it declares and the outcome it states are validated together before anything is stored, and every problem comes back at once — a curator made to resubmit three times to learn three facts about one form will get it wrong a fourth time. An input declared but never read is refused: it would show a reviewer a question the rule never puts. The expression digest is computed here and refused from the payload. A version cannot be added to a pack version that is already published: its content is what a reviewer approved, and adding a rule afterwards would put a figure in front of a reader on nobody\'s authority.',
        'api.v1.legal.packs.rules.versions.propose' => 'Record a version a model wrote. Validated exactly as a human-authored one is — an invalid proposal is refused rather than stored with a warning beside it, because an interpretation has to stay distinguishable from a verified fact and the way to keep that true is for an invalid one never to become a row. It is stored as a proposal with its confidence score, marked as such everywhere it appears, and it cannot be put in force from this or any other route until a person takes responsibility for it. The score says how sure the model was, not how likely the law is to say this.',
        'api.v1.legal.packs.rules.versions.responsibility' => 'A person takes responsibility for a model\'s proposal, which is what makes it enactable. The confidence score goes with the provenance: a number beside a rule somebody has signed for reads as a measurement of how true the law is. Its own request because it is its own act, not a flag on a form.',
        'api.v1.legal.packs.rules.versions.status' => 'Move a version through its review states. Everything except `active`, which needs an approval and is refused here by name.',
        'api.v1.legal.packs.rules.versions.cite' => 'Cite the text a rule rests on, and the article within it. A rule may cite a draft text while it is being written — somebody has to read the bill before it is law — but it cannot be activated until at least one cited text has been accepted, because a statutory figure computed from an uncited rule is an assertion rather than a calculation. The same text cannot be cited twice. Once the rule is in force no citation may be added: its evidence is what was approved.',
        'api.v1.legal.packs.rules.versions.uncite' => 'Remove a citation while the rule is still a draft. Refused once it is in force: taking the evidence out from under a rule a figure was computed from is a retroactive rewriting of the record, whatever the reason. Answers no body, because a deletion is not a record.',
        'api.v1.legal.packs.rules.versions.activation' => 'Ask for permission to put a rule in force. Returns the approval to be decided, never an activation. Bound to the expression digest, so a threshold edited between this request and the activation makes the approval stop matching. A proposal no person has signed for is refused here, as is a rule citing no accepted text, one nobody has reviewed, one with no date it speaks from, and one whose stored digest has stopped matching its expression — that last is a corruption report, and activating on it would bind an approval to a tree nobody saw.',
        'api.v1.legal.packs.rules.versions.activate' => 'Put a rule in force, on an approval granted for exactly this expression. Costs the password again. From this moment the version\'s content is frozen by the database rather than by convention, and the way to change what it says is a new version that supersedes it — a figure already computed from this one must still read as having been computed from it. Where a version is already live, this one must say that it supersedes it, and the predecessor is closed in the same transaction and stays readable, because a filing made under it has to stay answerable.',
        'api.v1.legal.packs.rules.versions.simulate' => 'Run a version against evidence the caller supplies and report what it would answer. Writes nothing, and is available for a draft on purpose: seeing what a rule would say before it is law is the point of writing it down. The answer is three-valued and the verdict comes back beside the version\'s own status, so a draft\'s answer cannot be mistaken for a determination. An `unknown` is returned as `unknown` with the evidence it lacked named — never as a `no`. A threshold nobody supplied a turnover for is not a turnover under the threshold. Evidence supplied in the wrong unit is reported as refused rather than compared, for the same reason. The trace names how each step was reached.',
        'api.v1.legal.rule-grammar' => 'The closed grammar a rule may be written in: the operators, the comparison symbols, the input types and which of them can be ordered, the rule kinds and the outcome fields each may state with the type of every field, the measurement periods and the date anchors, and for a loss relief how a loss may be carried forward and which taxes bear one. Two of the operators are ordered quantifiers — the first or largest N of a set — and are published separately with the ends an order may be read from and the greatest number of places a rule may ask for, because they are the only ones that need a stated ordering, and they answer unknown where the order is tied at the cut rather than choosing between the tied members. Deliberately small — no arithmetic, no loops, no way to call anything — because a rule is a statement that has to be readable by a reviewer who does not write software and checkable by one who does. A catalogue of what a rule may say, not of anybody\'s data, and the same for every country, which is why a client can fetch it before choosing one.',
        'api.v1.legal.jurisdictions.coverage' => 'What this platform holds for one jurisdiction, topic by topic. Every known topic appears, including the ones with no pack at all: a topic nobody has researched reads as holding nothing, rather than being absent from a list a reader could mistake for complete. No coverage means unknown, not compliance. A synthetic pack is shown with its flag and reports holding no content even while it is active, so a curator can see why a topic looks taken without it counting as law.',
        'api.v1.legal.sources.versions.reject' => 'Refuse a version. Its text stays where it is, because what was rejected and why is part of the history a later reviewer needs. A version already in force is not rejected here — it is withdrawn, which is a different act with a different record.',
        'api.v1.legal.sources.versions.withdraw' => 'Withdraw a version that is in force: it should not have been accepted, or the source has repealed it without a replacement. A status change and never a deletion — anything already filed under this version still cites it, and what changes is that nothing new may. The reason is recorded in the audit trail rather than on the row, because editing a frozen row to say why it was frozen is the retroactive rewriting this design exists to prevent, however well meant. Needs re-authentication, because every statutory figure downstream is computed from what is in force.',
        'api.v1.legal.sources.checks' => 'Every look this platform has taken at one source, newest first: what came back, how long it took to settle, and whether the text served differed from the version in force. The source\'s own health columns say how it is now; this says what happened. Each row records an observation and nothing more — a check accepts no text and puts nothing in force. Read the answered flag before the changed one: where a fetch was refused, or where the source has no accepted version to compare against, the question was not answerable, and that is a third answer rather than a quiet no.',
        'api.v1.legal.sources.pending-changes' => 'Differences nobody has read yet, across every monitored source. A row here means the text served no longer matches the version in force once typography is flattened out — a candidate amendment for a person to read. It is not a finding that the law changed, and nothing downstream has moved: no obligation, no deadline and no figure is altered by a difference being detected. Deciding that the difference is an amendment means recording the new text as a version and taking it through acceptance.',
        'api.v1.legal.sources.checks.reviewed' => 'Record that a person has read a detected difference, so it leaves the queue. An acknowledgement and nothing more: the text that differed is still not a version and still not in force, which is why this costs the curator\'s permission rather than the authority to activate reviewed rules. Refused on a check that reported no difference, and refused a second time on one already acknowledged — the record is of who first read it.',
        'api.v1.legal.sources.normalise' => 'What the change detector compares, shown rather than asserted. Takes a text and returns its two digests and the normalised form: a reviewer told that something is an amendment has to be able to see what was held against what, or the hash is an oracle. Normalisation flattens typography — spacing, letter case, Arabic and Latin digit sets, Arabic diacritics, quotation marks and dashes — and nothing else. Two texts that say the same thing in different words are still reported as different, because deciding they are equivalent is a reading, and a reading needs a person. Reads nothing and writes nothing.',
        'api.v1.legal.product-vocabulary' => 'Every closed list the product screens choose from: roles, kinds of document and their standings, findings, certificates, label elements, verdicts, severities, and the steps a report or a recall may move to from where it is.',
        'api.v1.legal.products.summary' => 'Where the products stand across every market with a file: how many products, how many files, the files by status, what runs out within ninety days soonest first, and the open recalls and reports. The counts are of files, because one product registered in two countries is two standings.',
        'api.v1.legal.products.index' => 'The catalogue against the markets, paged and searched on the server. Each product carries one square for each market column, and each square its files. A square with no file reads `not_recorded`, which is not a permission and not a refusal: nobody has written anything down. A market is a column when a file exists there or the entity is recorded as trading there, eight at most, and `meta.markets_total` says how many there are.',
        'api.v1.legal.products.show' => 'One product as the books hold it, with its file in every market, its formulations, the claims made for it with their verdict market by market, and the recalls and reports about it. The product itself is read from the mirror and is never written here.',
        'api.v1.legal.products.batches' => 'The batches of one product: when each runs out, how much is on hand and in which location, and any recall it is in. Where there is nothing to show, `state` says which of three things is true, because an account that does not track batches and a product that has none look the same in an empty table. Where a batch has been is not mirrored, and `history` says so.',
        'api.v1.legal.products.files.store' => 'Open the file of a product in one market, for one legal entity in one role. The company has to be linked to the entity by a verified link and the product has to be in that company\'s own account. Opening a file that is already open answers with the open one and `meta.already_open`.',
        'api.v1.legal.products.formulations.store' => 'Record what a product is made of now, as a new version. The version before it stays readable, and any approval granted for it stops counting for the product as it now is. Shares are decimal strings and may be left out where they are not known; a number is refused, because a tenth is not one. Every version after the first says why it changed.',
        'api.v1.legal.products.claims.store' => 'Record words said about a product to a buyer. A claim has no verdict of its own: it is judged in each market separately.',
        'api.v1.legal.product-claims.retire' => 'Record that a claim is no longer made. Its verdicts stay, and it takes no new ones.',
        'api.v1.legal.activity-coverage' => 'What this platform holds about each activity in each country, one row for each country on the register and each region with a pack. `coverage` is `none` or `rules_approved`, and `reason` says why it is none: nothing was ever researched, or something was recorded and none of it is approved and in force on `as_of`. It never says complete, because nothing here knows how many rules there should be.',
        'api.v1.legal.entities.activities.index' => 'What a legal entity does and where it deals on a date, and what each activity brings with it. `activities` keeps the licence and the practice apart, each fact with its provenance and its dates. `requirements` are the obligations of the period, each with every rule that asks for it, the version that says so and the activities it names; `group` says whether one of the entity\'s activities brought it, whether it is owed whatever the business does, or whether its rules ask about an activity this entity is not confirmed to have. `coverage` says for each country whether any approved rule names the activity at all. `dashboard` lists what the dashboard profile of its companies names and the record does not, and it decides nothing.',
        'api.v1.legal.entities.activities.store' => 'Record an activity the entity is licensed for or carries on, or a country it sells into or buys from. With `checked_against` it is recorded as confirmed; without it no rule is answered from it until somebody confirms it. An activity is chosen by its code on the platform\'s own list, which is the name a rule uses.',
        'api.v1.legal.entities.activities.confirm' => 'Say that somebody checked a recorded activity or market, and against what. A value a model proposed becomes a fact of the person who confirms it, and the proposal is kept beside it.',
        'api.v1.legal.entities.activities.end' => 'Say on which day an activity or a market stopped. The record stays, and what was true before that day stays true of it.',
        'api.v1.legal.entities.crossings.index' => 'The documents of a legal entity whose two parties are not known to be in one country, over a period, with the direction read from what is recorded, what is missing before the direction is known, the standing answer to each question and how many obligations each one raised. `classes` are the classes of supply and the transfers of data somebody described. Documents between two parties in one country are counted in `meta.same_country` and not listed. Filters: `from`, `to`, `direction`, `search`, `page`, `per_page`. The customer\'s name costs `legal.view_sensitive_parties` and the amount `finance.view`; without them the fields are null and `meta` says so, and a name cannot be found by searching.',
        'api.v1.legal.entities.crossings.documents.show' => 'One document as a supply: each fact with the row it came from, what was recorded about it and by whom, what a model proposed, the products on it beside what each is in law, the standing answer to each question with its reasons and its rule versions, and the obligations it raised. Nothing is filled in with the company\'s own country.',
        'api.v1.legal.entities.crossings.classes.show' => 'One class of supplies, or one transfer of data, in the same shape as a document.',
        'api.v1.legal.entities.crossings.documents.describe' => 'Record what is known about a document in the books: what was supplied, where from, where to, where it was stored and who the customer is. It is always about the document\'s own date, and a second description replaces the first, which stays readable. With `checked_against` it is recorded as confirmed; with `provenance` of `ai_proposed` it is a suggestion no rule reads. The document itself is never written.',
        'api.v1.legal.entities.crossings.documents.determine' => 'Put the questions there are about a document to the approved rules of the countries it names, and keep the answers. Each answer is `determined`, `undetermined` or `review_required`, says why it is not settled and who may settle it, and keeps the facts and the rule versions it was given under. Asking again with nothing changed returns the answer that stands.',
        'api.v1.legal.entities.crossings.classes.describe' => 'Describe a class of supplies, or a transfer of data between countries, or correct one with `replaces_id`.',
        'api.v1.legal.entities.crossings.classes.determine' => 'Put the questions there are about a class of supplies, or a transfer of data, to the approved rules.',
        'api.v1.legal.entities.crossings.records.confirm' => 'Say that somebody checked a description, and against what. A model\'s suggestion becomes a record of the person who confirms it.',
        'api.v1.legal.entities.crossings.records.end' => 'Say on which day a class stopped, or turn down a suggestion. What is recorded about a document is corrected and never ended.',
        'api.v1.legal.entities.crossings.classifications.index' => 'The products of the books behind a legal entity, one page at a time, beside what each is in law on a date. `books_type` is the books\' own setting and is not a classification; a product nobody has classified has none. Filters: `search`, `only` (`classified` or `unclassified`), `as_of`.',
        'api.v1.legal.entities.crossings.classifications.store' => 'Say what a product is in law when it is supplied, on what basis and from when. The product in the books is not written. A later start ends the classification before it.',
        'api.v1.legal.entities.crossings.classifications.confirm' => 'Say that somebody checked a classification, and against what.',
        'api.v1.legal.entities.related-parties.index' => 'Whom a legal entity is related to, as somebody declared it: the basis, the dates, who says so, what is known of its tax residence, and what the books hold with it over a period by kind of movement and currency. Nothing is found by a similar name. A party that is another of the owner\'s entities is named only to somebody who can open that one too.',
        'api.v1.legal.entities.related-parties.transactions' => 'The documents and payments of a period whose counterparty was on the register on the day of the transaction. A party declared from a later day is not listed for what came before it.',
        'api.v1.legal.entities.related-parties.counterparties' => 'Find a contact of this entity\'s books by name or number, to say who a related party is.',
        'api.v1.legal.entities.related-parties.store' => 'Declare a related party on a stated basis from a date. `replaces_id` corrects an entry, and what is known about the party goes with it.',
        'api.v1.legal.entities.related-parties.confirm' => 'Say that somebody checked an entry, and against what.',
        'api.v1.legal.entities.related-parties.end' => 'Say on which day the two stopped being related, or turn down a suggestion.',
        'api.v1.legal.entities.related-parties.facts.store' => 'Record where a party is resident for tax, or whether what it is paid is really its own. Both are dated and both are needed before a treaty rate is considered.',
        'api.v1.legal.entities.related-parties.facts.confirm' => 'Say that somebody checked it, and against what. Only a confirmed one is relied on.',
        'api.v1.legal.entities.related-parties.facts.end' => 'Say on which day it stopped being true.',
        'api.v1.legal.entities.related-parties.ledgers' => 'What this entity\'s books say of a party and, where the two are the owner\'s entities with an approved link and the reader can open both, what the other\'s books say of this one. Each side is totalled by Odoo account and currency, never netted, with the difference in each currency and the rows that have nothing opposite. Otherwise `other_side.is_open` is false, only this side is given, and nothing says why.',
        'api.v1.legal.entities.related-parties.pairs.store' => 'Say that a row of this entity\'s books and a row of the other\'s are one transaction. Neither book is written to. Refused with 403 while the other side is not open to the reader.',
        'api.v1.legal.entities.related-parties.pairs.destroy' => 'Undo a match somebody made.',
        'api.v1.legal.intercompany-links.index' => 'Which two entities may be read side by side, what for, who allowed it and when it was taken back. Only links whose two entities the reader can open.',
        'api.v1.legal.intercompany-links.store' => 'Ask for two entities to be read side by side. It opens nothing until it is approved, and it consolidates nothing.',
        'api.v1.legal.intercompany-links.approve' => 'Put a link in force on an approval granted for exactly these two entities and this purpose. Costs the password again.',
        'api.v1.legal.entities.arrangements.index' => 'Loans, shared costs, management fees, royalties and dividends between a legal entity and its related parties, each with what its file still lacks. An agreement with no evidence for its price is for a person to review, whatever its figures.',
        'api.v1.legal.entities.arrangements.show' => 'One agreement: its terms, what was recorded under it, what that comes to over a period and how it was worked out, the papers behind it from either side, and what is withheld from a payment under it. A paper of the other side keeps its row and loses its content when the two are no longer linked.',
        'api.v1.legal.entities.arrangements.store' => 'Record what two related parties agreed. `drawn_on` records the whole of a loan as drawn on that day.',
        'api.v1.legal.entities.arrangements.update' => 'Correct the terms of an agreement. Its kind cannot be changed.',
        'api.v1.legal.entities.arrangements.entries.store' => 'Record money drawn or repaid, a cost to share and between whom, or what a fee or a royalty is taken of. Nothing is posted.',
        'api.v1.legal.entities.arrangements.entries.destroy' => 'Take out an entry recorded by mistake. The audit trail keeps that it was there.',
        'api.v1.legal.entities.arrangements.evidence.store' => 'Attach a document, an invoice or a payment to an agreement, from this entity\'s file or, while the two are linked and the reader can open both, from the other side\'s.',
        'api.v1.legal.entities.arrangements.evidence.destroy' => 'Take a paper off an agreement. The document itself is not touched.',
        'api.v1.legal.entities.arrangements.withholding' => 'Work out what the paying country withholds from one payment, before and after any treaty: gross, withholding, relief, net, the rule or treaty version each rate came from and the facts relied on. Relief is applied only under an activated treaty version and only on verified facts; otherwise the domestic figures are given and the answer is `review_required`.',
        'api.v1.legal.entities.transfer-pricing.index' => 'The transfer pricing workpapers of a legal entity, by related party, by what was priced and by period, with every version.',
        'api.v1.legal.entities.transfer-pricing.show' => 'One workpaper: the method and why, the comparison and range, the transactions it was drawn up on, the approved rules it cites, and whether the books have moved since. Transactions of companies the reader cannot open are left out and counted.',
        'api.v1.legal.entities.transfer-pricing.store' => 'Draw up a workpaper for a period, on an agreement or on what the two sides bought and sold. Where the last version was approved this starts the next one from it.',
        'api.v1.legal.entities.transfer-pricing.update' => 'Change a draft. The books and the rules are read again each time.',
        'api.v1.legal.entities.transfer-pricing.approval.request' => 'Ask for a workpaper to be approved. Refused while it has no method, comparison or conclusion, cites no approved rule, or was drawn up on books that have since changed.',
        'api.v1.legal.entities.transfer-pricing.approve' => 'Approve a workpaper on an approval granted for exactly its content. It changes no figure in the books. Costs the password again.',
        'api.v1.legal.entities.transfer-pricing.export' => 'The workpaper as CSV, XLSX or PDF, holding what this reader was shown and nothing more.',
        'api.v1.legal.treaties.index' => 'Tax treaties somebody entered from their official text, with every version, its rates by kind of payment and what each rate depends on. The platform supplies none.',
        'api.v1.legal.treaties.coverage' => 'One country against every other on the register: a treaty in force, one recorded and not in force, or none on record. None on record means that nobody has looked, and never that there is no treaty.',
        'api.v1.legal.treaties.store' => 'Open a record for a treaty between two or more countries.',
        'api.v1.legal.treaties.versions.store' => 'Write down a version of a treaty as a draft, with its rates.',
        'api.v1.legal.treaties.versions.update' => 'Write a draft version again. One that has left draft cannot be changed.',
        'api.v1.legal.treaties.versions.verify' => 'Say that a version was compared with the accepted official text it cites.',
        'api.v1.legal.treaties.versions.activation.request' => 'Ask for a verified version to be put in force.',
        'api.v1.legal.treaties.versions.activate' => 'Put a verified version in force on an approval granted for exactly its rates. The version before it stops the day before. Costs the password again.',
        'api.v1.legal.treaties.versions.withdraw' => 'Take a version out of use because it was wrong. Answers already given keep naming it. Costs the password again.',
        'api.v1.legal.intercompany-links.revoke' => 'Take a link back. The next read of either side already finds it closed.',
        'api.v1.legal.entities.presences.index' => 'What a legal entity has on the ground in each country it is not from: one row for each country, with what is recorded there, the addresses nobody has described yet, what the approved rules made of it and the obligations it raised. `answer` is null where nobody has asked. It may say that exposure is indicated and never that an establishment exists; `answer.conclusion` is what a qualified person concluded.',
        'api.v1.legal.entities.presences.store' => 'Record premises, people, an agent or a server in a country, from a date. `replaces_id` corrects one or continues it with new figures.',
        'api.v1.legal.entities.presences.confirm' => 'Say that somebody checked what is recorded there, and against what.',
        'api.v1.legal.entities.presences.end' => 'Say on which day it was last there, or turn down a suggestion.',
        'api.v1.legal.entities.presences.determine' => 'Put what is recorded in every country to that country\'s approved rules, and keep the answers.',
        'api.v1.legal.entities.presences.conclusion.request' => 'Ask for the approval a conclusion on a permanent establishment needs. Costs the password again. It is bound to one answer and to these words, and the platform draws no conclusion of its own.',
        'api.v1.legal.entities.presences.conclusion.store' => 'Record the conclusion of a qualified person on an approval granted for exactly these words. When the records or the rules change, the new answer has no conclusion on it.',
        'api.v1.legal.product-files.show' => 'The file of one product in one market. In order: what restricts it at the border, its status with the document behind it, how it is classified and in which accepted text, what the approved rules of that market ask for and what the file answers to each, and then the documents, parties, site certificates, formulation, label, claims and safety file. `requirements.researched` false means no approved rule exists there, which is not the same as nothing being required. Names of parties need `legal.view_sensitive_parties`.',
        'api.v1.legal.product-files.update' => 'Record what was found out about a market: that it was researched, that nothing is required there and where that was read, or the class the product falls in. A class is saved only with the accepted source text it was read in.',
        'api.v1.legal.product-files.documents.store' => 'Record a registration, a licence or a conformity certificate. An approval needs its number, the authority and the date. It counts for the formulation it was granted for.',
        'api.v1.legal.product-files.documents.update' => 'Correct a document or change its standing. An expiry moved forward counts down again.',
        'api.v1.legal.product-files.parties.store' => 'Say who holds a role for this product in this market: manufacturer, importer, distributor, authorised representative. A manufacturer may name the site it is made at. The same party may hold another role in another market and stays one record.',
        'api.v1.legal.product-files.parties.end' => 'End a role on a date. It stays on the file as history and stops counting the day after.',
        'api.v1.legal.product-files.site-certificates.store' => 'Record that somebody read a site certificate and that its scope reaches this product here. A certificate at the site where a product is made covers nothing until this is said.',
        'api.v1.legal.product-files.labels.store' => 'Record what a label shows: its language, its elements and its words. An edition holds one row for each language. It is reviewed against the approved label rules of the market each time it is read, and every finding cites one.',
        'api.v1.legal.product-files.safety-documents.store' => 'Put a reviewed safety document in the file, with its reviewer, the date and when it is due again. It replaces the one of the same kind before it. Each kind reads `held`, `stale` or `absent`.',
        'api.v1.legal.product-files.import-restrictions.store' => 'Record that a restriction at the border reaches this product, citing the approved import rule that states it. Without a rule in force in that market it is refused, and so is a kind the rule does not state.',
        'api.v1.legal.product-files.verdicts.store' => 'Propose a verdict on a claim in this market, citing the approved rule it rests on. A proposal is shown as one and changes nothing until it is approved.',
        'api.v1.legal.product-files.verdicts.decision-request' => 'Ask for the decision on a proposed verdict. Returns the approval to be decided, never a verdict. It is bound to these words, this market and this rule version.',
        'api.v1.legal.product-files.verdicts.approve' => 'Put a verdict in force on an approval granted for exactly this one. Costs the password again. Refused when the rule behind it has been replaced since.',
        'api.v1.legal.product-files.verdicts.reject' => 'Decline a proposed verdict, with a note.',
        'api.v1.legal.entities.product-parties.store' => 'Record somebody who stands behind products: a manufacturer, an importer, a representative. The same name and registration number typed twice is one record. A contact in the books may be named and is only pointed at.',
        'api.v1.legal.product-parties.index' => 'The parties on record with their production sites and those sites\' certificates. Without `legal.view_sensitive_parties` every name is masked and a search by name is ignored, and `meta.search_ignored` says so, because a search that answered would tell what the mask hides.',
        'api.v1.legal.product-parties.sites.store' => 'Record a place where a party makes things.',
        'api.v1.legal.product-sites.certificates.store' => 'Record a certificate held for a production site, with its standard, number, issuer and dates. It covers no product until somebody reads that its scope does.',
        'api.v1.legal.product-site-certificates.withdraw' => 'Record that a site certificate was withdrawn, and when. Every product it covered stops being covered from that day.',
        'api.v1.legal.product-adverse-events.index' => 'Reports that a product harmed somebody: the product, the market, the date, how serious and where the report stands. Nothing about the person is in this list for anybody.',
        'api.v1.legal.product-adverse-events.show' => 'One report. Who reported it, who was hurt and what is written about them need `legal.view_adverse_events`; without it those fields are masked whether or not anything was written in them. Each time somebody opens them the audit trail says who did.',
        'api.v1.legal.product-adverse-events.store' => 'Record a report. The person\'s details are encrypted, stay out of the audit trail, and are handed to no report, export or assistant.',
        'api.v1.legal.product-adverse-events.update' => 'Move a report along its assessment. An assessment needs its conclusion, and closing a report nobody assessed needs the reason in its place.',
        'api.v1.legal.product-recalls.index' => 'Recalls and field corrective actions, open and settled, each with its markets and batches. A batch the books do not hold is marked.',
        'api.v1.legal.product-recalls.show' => 'One case: why it was opened, every step with who took it and their note, who has what to do, and the drafts written for people outside. `transmission` is `blocked`: nothing in this platform sends any of them.',
        'api.v1.legal.product-recalls.store' => 'Open a case about one product, in the markets and batches named. It tells nobody.',
        'api.v1.legal.product-recalls.update' => 'Move a case to its next step, or widen it to more markets and batches. Both need a note. A case is not closed while somebody still has an open task on it, and it never narrows.',
        'api.v1.legal.product-recalls.tasks.store' => 'Give somebody something to do about a case. It appears on the same work board as everything else.',
        'api.v1.legal.product-recalls.texts.store' => 'Draft words for an authority, customers, distributors or the public. A draft is all it is.',
        'api.v1.legal.product-recalls.texts.approval-request' => 'Ask for approval of a draft. Returns the approval to be decided. It is bound to the words, so a text edited afterwards needs another.',
        'api.v1.legal.product-recalls.texts.approve' => 'Mark a text as approved for a person to use, on an approval granted for exactly those words. Costs the password again. Nothing is sent.',
        'api.v1.legal.product-recalls.texts.withdraw' => 'Take back a text that should no longer be used.',
        'api.v1.ai.status' => 'What state the AI Core is in, answered without touching the gateway so that it still answers when the gateway is stopped. The setup states are reported separately rather than as one on/off word, because each has a different next step: whether an address and a key are stored, whether the integration is switched on, whether the connection has been checked since the configuration last changed, and whether any model has ever actually generated something. The key exists on this side only as a mask. A reader who may use the AI but not configure it is told whether it is ready and what is in the way, and nothing about providers, approvals or spend — an administrative secret stays web-only and stays with the administrator.',
        'api.v1.insights' => 'What stands out about the business this period, computed by deterministic detectors rather than written by a model: significant changes against the preceding period, statistical anomalies in revenue and in operating costs, supplier price increases, customers who have stopped ordering, stock that has run out or is about to, stock that will outlast what the business holds stock for, customer concentration, receivables growth, budget variance, forecast cash shortages and data freshness. Each finding carries the figures it was computed from, the method that decided it, and where to look. The response has three parts and a client needs all three: data is what was found, meta.unavailable is what could not be checked and why, meta.withheld is what this reader\'s permissions do not open. An empty data with both of those empty means nothing is wrong; an empty data with entries in them means we did not look.',
        'api.v1.insights.decisions.index' => 'The decision workspace: the findings this reader saved and the ones they marked for follow-up. Dismissals are left out unless state=dismissed asks for them, because a list of everything a person has ever acknowledged is not a workspace. Each row carries the identity of the finding - its kind, its subject, the companies and the period - and the reader\'s own note, and never a copy of the figures: opening a saved finding measures its period again, so a figure here can never be a stale one under a current heading. What is due on a date sorts before a standing item with no date.',
        'api.v1.insights.decisions.store' => 'Dismiss a finding, save it, or mark it for follow-up - V3 §39\'s three verbs. Insights are computed on every request and stored nowhere, so a decision attaches to the finding\'s identity rather than to a row: kind, subject, companies and period, hashed into the fingerprint the insights endpoint returns beside each card. The consequences are deliberate: dismissing this month\'s finding does not silence next month\'s, and dismissing one customer\'s concentration says nothing about another\'s. One row per reader per finding, so changing your mind replaces the decision rather than filing a second. A follow-up date is kept only on a follow-up; sent with a dismissal it is dropped rather than refused. Decisions are a reader\'s own and invisible to colleagues.',
        'api.v1.insights.decisions.destroy' => 'Undo a decision, so the finding is shown again. Resolved through this reader\'s own rows, so another reader\'s decision answers 404 rather than 403: confirming that the row exists would itself disclose what a colleague has filed.',
        'api.v1.ai.capabilities' => 'What the assistant can look up on this reader\'s behalf: the same tool list the model is given, filtered by the same permissions, so a screen cannot promise something the model would then refuse. Names and purposes only — no callable schema, because nothing a client sends decides which company a tool reads. The call ceiling is included so a client can say how much work one answer may do, and readiness is reported separately: which tools exist is a fact about the reader\'s permissions, not about whether a gateway happens to be up. `ask_about` reports which record kinds this reader may ask the assistant about, which questions each kind offers, and the label for each in the reader\'s language — so a client never draws an action a module it cannot open would refuse, and both clients send a key rather than a sentence.',
        'api.v1.ai.conversations.index' => 'The signed-in reader\'s own AI conversations, newest activity first. Scoped by ownership, not by permission: another reader\'s conversation is not listed and not findable. A title is the first question cut to eighty characters, so it names whatever the reader asked about: it comes back as null with title_withheld true when the companies that question was asked under are no longer in scope. Null is not the same as never named, and a client should say so rather than draw "Untitled".',
        'api.v1.ai.conversations.ask' => 'Ask a business question. Creates a conversation when none is named. Both turns are stored before the answer is returned, and the answer comes back as blocks in a closed vocabulary — paragraph, list, figures, table, note — never as raw model text, so no client has to render anything a model wrote. Send `question` for a typed question, or `context` plus `intent` to ask one of the questions a record\'s screen offers: `context` is `{kind, id, range, currency, tax}` and the server resolves it to a record it has confirmed the reader may open, writes the question itself, and returns it as `data.question` with the label it read off the record. A subject the reader cannot open is refused with one message for every reason it could be refused for, deliberately: a wording that distinguished them would say which record ids exist.',
        'api.v1.ai.conversations.show' => 'One conversation and its turns. Every turn is re-authorised against the reader\'s company access at read time, not at write time: a turn covering a company they have since lost comes back withheld, with no content, no figures and no citations. The stored row is left intact. The title goes with them, on the same all-or-nothing rule, because the subject of a withheld question is itself the thing being withheld. `answered_by` names the specialist that answered a turn, the task it answered it as and the reason it was sent there, in both languages, as recorded when it answered. Null means nothing routed the turn or it was recorded before this was kept, not that the generalist answered.',
        'api.v1.ai.conversations.update' => 'Rename or archive one of the reader\'s own conversations. Those are the only two things a stored conversation lets anyone change.',
        'api.v1.ai.conversations.destroy' => 'Delete a conversation with its turns and its citations. Not a soft delete and not an archive flag: the rows are gone, and no endpoint returns a deleted conversation.',
        'api.v1.ai.conversations.attachments.store' => 'Attach a file to a conversation, starting one when none is named. Multipart; the field is `file`. The extension is checked against the accepted list and then the first bytes are sniffed, so a file that is not what it is named is refused for what it is. Macro-enabled formats, legacy binary formats, archives and images are refused with a sentence saying why — there is no text recognition, so an image would contribute nothing. What was read is reported honestly: a scan with no text layer comes back as a file nothing could be read from rather than as an empty one. Nothing here writes to any business table.',
        'api.v1.ai.conversations.attachments.destroy' => 'Take a file off a conversation and delete its stored bytes. Another reader\'s file is not found rather than forbidden; a file whose company the reader has since lost is forbidden.',
        'api.v1.ai.conversations.attachments.download' => 'The stored file as it was uploaded, streamed, under the name the reader gave it. Authorised at download as well as at upload, and served with `X-Content-Type-Options: nosniff`.',
        'api.v1.ai.conversations.voice.transcribe' => 'Turn a spoken question into text. Multipart; the field is `recording`. It returns a transcript and does not ask the question: the client puts the words in the composer and the reader presses Ask, because a recogniser that hears one customer\'s name as another would otherwise produce a confident answer about the wrong company with no moment at which anyone could notice. The recording goes to Premier\'s own gateway rather than to the browser\'s or the handset\'s recogniser, which ship audio to a provider the owner never approved; it is classified confidential outright, because a waveform cannot be minimised, so where no approved model may hear it the request is refused and says so rather than falling back. Nothing is retained: the audio is streamed from the request\'s own temporary file and no disk of ours is written. Reading an answer aloud needs no endpoint at all — that happens on the device.',
        'api.v1.ai.gateway.save' => 'Save the gateway address, the key and the switch. The key is write-only: it goes in here and comes back, from anywhere, only as a mask. An address on a public network is refused before it is stored, because a LiteLLM instance holds every provider key the owner owns and one on the open internet puts the lot behind a single password; a container name, a private address or a private-use suffix is accepted, which is how the shipped deployment reaches it. Changing either the address or the key withdraws both the connection check and the generation tick, since a gateway that answered yesterday is not evidence about the one configured today. The key may be omitted to leave the stored one alone while the address changes.',
        'api.v1.ai.gateway.probe' => 'Ask the gateway whether it is alive. Free: it reaches LiteLLM itself and no provider, so it cannot cost the owner anything, which is exactly why it is separate from verifying a model. A success records the check against a fingerprint of the configuration it was obtained with and says in the reply that no model has been verified by it. A failure is reported as what it was — a refused destination, unreachable, a rejected key, an error from the gateway — because each has a different fix.',
        'api.v1.ai.gateway.discover' => 'Record the models the gateway lists, under a provider the owner names. Each one is stored as listed and nothing more: disabled, unverified, unpriced, with its capabilities unknown rather than assumed. A catalogue entry is a claim by a provider, not evidence that a model works. Discovering twice adds nothing and quietly disables nothing. An empty catalogue is an answer — nothing is configured in the gateway yet — and is not reported as an error.',
        'api.v1.ai.privacy.save' => 'Choose between protected and approved mode. Protected is the default and the floor: a hosted provider receives internal data at most and names are replaced with references before anything is sent. Approved mode lets each provider receive up to what it has separately been approved for, which is a decision the audit trail records with the person who made it.',
        'api.v1.ai.providers.store' => 'Add a provider. It arrives approved for nothing by default, which means no question can reach it until somebody says what it may receive. A provider marked local is exempt from protected mode\'s ceiling, because nothing leaves the building.',
        'api.v1.ai.providers.update' => 'Change what a provider is, and what it is approved to receive. Raising the ceiling is an approval and is stamped with the person who gave it and when; lowering it is not, so an old approval date cannot be refreshed by narrowing the grant.',
        'api.v1.ai.models.update' => 'Change what is recorded about one model: its names, its context window, its capabilities and its price. Prices and capabilities are nullable on purpose — null means nobody has established the figure, which is neither zero nor no. An unpriced model is refused under a budget rather than treated as free, and a capability nobody has established is not treated as supported.',
        'api.v1.ai.models.verify' => 'Ask a model to generate something, to establish that it can. This is the one call in the application that deliberately spends the owner\'s money at a provider, so it asks for that in writing: an explicit authorisation and the model\'s own gateway name typed back, which makes verifying the wrong model an act rather than a slip. It goes through the budget like any other call, asks for a few tokens rather than an essay, and stores that a model answered, when, and on whose authority — never the answer itself. A mock provider costs nothing, is verified without the ceremony, and says in the reply that nothing was sent.',
        'api.v1.ai.profiles.store' => 'Create a routing profile: which models answer which kind of question, and in what order they are tried. The order is the fallback order, and a fallback is an ordinary step rather than an exception, so the classification ceiling binds it structurally — a model that is not approved for the data at hand is passed over rather than used. A profile arrives switched off. A repeated model is dropped: a fallback to the model that just failed is not a fallback.',
        'api.v1.ai.profiles.update' => 'Redefine a routing profile and the order its models are tried in. Replacing the list replaces the order wholesale, in one transaction, so a profile is never left half-rewritten.',
        'api.v1.ai.budgets.save' => 'Set a spending limit, globally or for one person, by day or by month, with an optional fraction at which to start warning. A limit is checked before a request leaves rather than after it returns, under a row lock, and a reservation counts exactly like settled spend — a budget that is checked after the money is gone is not a budget. One limit per scope and period: saving again replaces it.',
        'api.v1.ai.benchmarks.index' => 'What a benchmark run would be made of before anyone starts one: the evaluation corpus and its version, how many questions each of the thirteen categories holds, the sixteen measures with how each is scored and whether the fixture half or the model half produces it, the models eligible to be asked, and the digests of the tool schemas and the specialist prompts that a run would be recorded against. Sample sizes are published here rather than only in a result, because a reader deciding what to compare should see how thin a category is before the comparison is drawn, not after.',
        'api.v1.ai.benchmarks.store' => 'Plan a benchmark run — one row per model and one row per question, all queued, nothing asked yet. A model at a hosted provider is refused unless the request carries an explicit authorisation and a budget in the owner\'s own currency, because this is the second call in the application that deliberately spends money at a provider and the first one that would spend it hundreds of times. A local provider needs neither, since nothing leaves the building. The corpus version, the metric registry version, the tool schema digest, the prompt digest and the provider settings are stamped on the run at planning time, so a result read next month says what it was obtained from rather than what happens to be configured then. An estimate of the spend is returned with the plan.',
        'api.v1.ai.benchmarks.history' => 'Past runs, newest first, each with what it was asked, what it was recorded against, what it scored and what it cost. A batch key groups the models that were compared together. Nothing here stores a model\'s prose: a run keeps a digest of each answer, the figures it stated, whether those figures were grounded, which tool it chose and how long it took — enough to say what happened and not enough to reconstruct a sentence about somebody\'s business.',
        'api.v1.ai.benchmarks.compare' => 'One batch of runs side by side. Each measure is published as the share that passed with the number scored and a Wilson interval at ninety-five per cent, never as a single confident percentage, because thirty questions in a category is a sample and a reader comparing two models on a sample deserves to see how wide the answer is. `comparable` is false when the runs in the batch were taken against different corpus versions; two models scored on different questions are not a comparison, and the endpoint says so rather than drawing the bars anyway. There is no overall score, deliberately: a single number would let a model that invents figures but answers quickly outrank one that refuses honestly.',
        'api.v1.ai.benchmarks.show' => 'One run in full: its state, what it was recorded against, every measure it scored, the breakdown by category, and each case with the tool it chose against the tool the question expected, whether the figures it stated were grounded, its latency, its tokens, its cost and — where it failed — what failed. Failed cases are listed rather than counted, since a category that passes nineteen of twenty is only useful if somebody can read the twentieth.',
        'api.v1.ai.benchmarks.stop' => 'Stop a run that is under way and keep the scores it has already earned. A stopped run is reported as stopped, with the questions it did not reach counted as not reached rather than as failures — a run cut short is not evidence that a model got anything wrong.',
        'api.v1.ai.benchmarks.promote' => 'Make a benchmark result the basis of a routing change. §40 permits the owner to approve a change on the evidence and forbids promoting an unverified model into sensitive production use, so this call refuses a run that has not finished, a run taken against a corpus that has since changed, and any model that has never actually been verified to generate — and it asks for the approval in writing, as the model verification endpoint does. It changes routing and nothing about the run: a result is a reading, and promoting it is a separate decision with a name attached.',
        'api.v1.statistics.index' => 'The Statistics Centre: the sections of the workspace, the panels this reader may be shown, and how far back the data honestly reaches. Each panel is a declared question for the same engine the dashboard uses, carrying both labels, the figures it shows, how they are cut, the bucket size it wants and how it is drawn. A panel asking for a figure the reader may not see, or a dimension the imported data cannot support, is not returned at all, so the workspace never offers a card that would only answer "not permitted".',
        'api.v1.statistics.panel' => 'Run one declared panel. The reader\'s own period, companies, currency and tax presentation override the panel\'s defaults; the figures, the grouping and the ranking come from the declaration. A panel that asked for an automatic bucket size gets one chosen from the period — hourly for a day, daily for a month, monthly for a year. The response carries the exact definition that was executed, so the Data Explorer can pick the question up where the panel left it.',
        'api.v1.statistics.explore' => 'Run a question built in the browser rather than declared in the registry. It is the same validated structured configuration a panel produces and goes through the identical engine, permission checks and limits — a question is a set of registry identifiers, never SQL, so there is no path from here to arbitrary execution. Asking for an unknown metric is refused by name; asking for one the reader may not see is refused with 403.',
        'api.v1.reports.index' => 'The Reports Centre: every report this reader may run, grouped into categories, each with both labels, what it is for, how it is drawn, which filters it answers to, and whether the data behind it was ever imported. A report whose source records are absent is still listed, marked unavailable with the reason in both languages, so the catalogue says what the system cannot yet answer instead of offering a report that would come back empty. A report the reader has no permission for is not listed at all.',
        'api.v1.reports.run' => 'Run one report. An analytical report is a declared question for the same engine the dashboard and the Statistics Centre use, so the same figure cannot differ between them; a record report reads rows out of the mirror through a declared column set. Sorting and totalling happen across the whole filtered set rather than across the page. Columns needing a permission the reader lacks are dropped from the rows and from the header, since a blank column still discloses that the figure exists. A report whose source data was never imported answers with its columns, no rows and the reason — not an error and not a zero. An unknown report, and one this reader may not run, both answer 404, so the catalogue cannot be mapped by probing it.',
        'api.v1.reports.saved.index' => 'Every report setup this reader saved, plus the ones colleagues chose to share. Each entry carries the stored configuration — which report, how it is cut, over which period, sorted how and how many rows to a page — who saved it, whether it is the reader\'s own, and when it last ran. A setup for a report this reader may not run is left out entirely, so a shared name cannot disclose a report the catalogue would never have offered them.',
        'api.v1.reports.saved.store' => 'Save how a report was set up so it can be reopened. What is stored is the configuration and nothing else: the report, its groupings, the time grain, the tax presentation, the sort, the page size, how it is drawn and the period — each field validated against the catalogue, so an unknown report, a grouping the report does not offer, a sort it cannot honour or a chart asked of a record report is refused by name. No page number, no query and no answer is kept. Saving under a name the reader has used before replaces their own row rather than accumulating duplicates.',
        'api.v1.reports.saved.show' => 'One saved setup, if it is the reader\'s own, or somebody shared it and the reader may run the report behind it.',
        'api.v1.reports.saved.update' => 'Rename, redefine, share or unshare a saved setup. Only the person who saved it may, and the server checks that on every write whatever the interface offered.',
        'api.v1.reports.saved.destroy' => 'Delete a saved setup. Only the person who saved it may.',
        'api.v1.reports.saved.run' => 'Run a saved setup for whoever opened it. The report\'s permission and each figure in it are resolved again here, so a setup shared by somebody who sees two companies answers over one company when a colleague granted one opens it, and a colleague who may not run that report at all is answered 404 rather than with its rows. Sharing shares the question, not the data behind it, which is why nothing is served from a shared cache. A period or any other filter sent with the request reopens the saved setup over a different scope without resaving it.',
        'api.v1.reports.schedules.index' => 'This reader\'s standing deliveries: which report, in which format, how often, at which hour of business time, and how the last attempt went — delivered, skipped with the reason, or failed. Schedules are personal; nobody else\'s is listed or reachable.',
        'api.v1.reports.schedules.store' => 'Ask for a report to be delivered on a cadence — every day, on one weekday, or on a day of the month no later than the 28th so that no month is quietly skipped. The configuration is validated exactly as a direct run is, and the report\'s permission is checked both here and again at every single delivery, so a schedule cannot become a way of reading a report after the access behind it has been withdrawn.',
        'api.v1.reports.schedules.update' => 'Change a standing delivery: its name, its configuration, its cadence, the hour it runs, its format, or whether it runs at all. Only its owner may, and a report they may no longer run is refused.',
        'api.v1.reports.schedules.destroy' => 'Stop and remove a standing delivery. Only its owner may; files already delivered are left where they are.',
        'api.v1.saved-analyses.index' => 'The reader\'s own saved questions of the given kind, plus any that somebody chose to share. Each entry carries the stored definition, who wrote it, whether it is the reader\'s own, and when it last ran.',
        'api.v1.saved-analyses.store' => 'Save a question so it can be asked again. What is stored is a question — registry identifiers, a period, filters, a sort and how to draw it — never an answer and never SQL. The definition is executed once before the row is written, so a saved analysis cannot be a dead end. Saving under a name the reader has already used replaces their own row rather than accumulating duplicates.',
        'api.v1.saved-analyses.show' => 'One saved question, if it is the reader\'s own or somebody shared it.',
        'api.v1.saved-analyses.update' => 'Change a saved question. Only the person who saved it may rename, redefine, share or unshare it; the server checks that on every write regardless of what the interface offered.',
        'api.v1.saved-analyses.destroy' => 'Delete a saved question. Only the person who saved it may.',
        'api.v1.saved-analyses.run' => 'Run a saved question against whoever is running it. Every metric, dimension and company in the stored definition is resolved again here, so a question saved by somebody who can see two companies answers for one company when read by somebody granted one. Sharing shares the question, not the data behind it, which is why no result is cached. A period, currency or company list on the request reopens the saved question over a different scope without resaving it.',
        'api.v1.search' => 'One search box over orders, invoices, customers, suppliers, purchase orders and products. A group the caller has no permission for is not searched at all, and meta.skipped names it with the reason. Results carry identity only — a number, a name, a date, a status — and never an amount.',
        'api.v1.dashboard' => 'The executive summary: headline figures, comparisons, position and freshness.',
        'api.v1.sales' => 'Sales figures, trend and breakdowns.',
        'api.v1.finance' => 'Revenue, profit, collections, receivables, payables and cash.',
        'api.v1.inventory' => 'Stock position, low-stock list, expiring lots, and products with no stock rule set.',
        'api.v1.kpis.definitions' => 'How each figure is produced: source, formula, date basis, currency handling and when it refuses. Filtered to the caller\'s permissions.',
        'api.v1.orders.index' => 'Sales orders. Drafts and cancellations are excluded unless states are named. On a database carrying Odoo subscriptions, `subscriptions=1` narrows the list to them and `subscription_state` to a stage; each order carries `is_subscription` as the mirror holds it, so null means the field was never read rather than that the order is not a subscription.',
        'api.v1.orders.show' => 'One order. Line items need sales.view_order_detail.',
        'api.v1.customers.index' => 'Customers ranked by revenue, orders, balance or name, with a per-customer receivable where finance.view_receivables is held.',
        'api.v1.customers.show' => 'One customer by Odoo commercial partner id: profile, ageing and recent orders, invoices and payments, plus their segment and their settlement history, each carrying the rule or the caveat that produced it.',
        'api.v1.customers.products' => 'What one customer buys: their posted invoice lines grouped by product, biggest by value first, each with the quantity taken in a unit it is honestly in, the value in the reporting currency, its share of the customer\'s spend and when it was last taken. Credit notes subtract through Odoo\'s own sign, so a product bought ten times and returned twice reads as eight; confirmed orders that have not been invoiced are not counted. `basis` is `all_time` by default and `period` to narrow it to the date range. A quantity mixing units that do not convert into each other comes back unavailable rather than summed, a value with no rate on file comes back unavailable rather than converted at parity, and lines that carry no product are counted in meta rather than folded into one.',
        'api.v1.customers.segments' => 'Recency, frequency and monetary segmentation over the configured window, which is its own and does not follow the page filter. Every answer carries the thresholds it used, the full ordered rule table, and per customer the three measurements, the band each fell into and the rule that fired, so a label can be argued with. Revenue is folded into the currency the thresholds are declared in; a customer whose revenue cannot be converted, or who has no contact record, is counted in coverage rather than scored as nothing. Nothing is stored per customer: changing a threshold re-segments on the next read.',
        'api.v1.customers.segments.thresholds' => 'Change the segmentation cut points: the window, four ascending day counts for recency, four ascending order counts for frequency, four ascending amounts for monetary value, and the currency those amounts are in. A set that does not rise is refused by field and nothing is written.',
        'api.v1.customers.payment_behaviour' => 'How long customers actually take to pay, measured from the due date to the reconciliation that closed each fully settled invoice. An open invoice is not counted as late, an invoice with no due date produces no delay, and one closed by a credit note is counted apart from the ones that were paid; each exclusion is reported with its reason. Customers below the minimum number of settled invoices carry measurements without averages and are left out of the ranking. These are recorded settlement dates, not a credit assessment.',
        'api.v1.purchase-orders.index' => 'Purchase orders. Drafts and cancellations are excluded unless states are named. A purchase order is a commitment, not an expense.',
        'api.v1.purchase-orders.show' => 'One purchase order with its lines. Unit prices, discounts and line totals need purchases.view_supplier_pricing; quantities do not.',
        'api.v1.suppliers.index' => 'Suppliers ranked by commitment, orders, payable or name, with a per-supplier payable where finance.view_payables is held. Committed is the value of confirmed purchase orders, not money spent.',
        'api.v1.suppliers.show' => 'One supplier by Odoo commercial partner id: profile, payable ageing, what is ordered but not yet received or billed, and recent orders, bills and payments.',
        'api.v1.invoices.index' => 'Customer invoices and credit notes, posted only by default. Vendor bills need finance.view_payables.',
        'api.v1.invoices.show' => 'One invoice with its lines.',
        'api.v1.products.index' => 'The product catalogue. Cost is withheld without products.view_cost, and so is sorting by cost.',
        'api.v1.products.show' => 'One product: the catalogue entry, quantity on hand where inventory may be seen, and how it has sold. The performance block is assembled from the Business Intelligence engine with a product filter, so every figure matches the same question asked in the Data Explorer: the period beside the one before it, a trend at the grain the period calls for, the customers who bought it, and the stock by warehouse. Profit counts only the lines whose cost Odoo recorded at order time and reports how many did not. A metric the reader may not see is not requested, so the block is shorter rather than refused; a reader without sales.view gets state unavailable.',
        'api.v1.inventory.balances' => 'Stock by product, warehouse and lot. Internal leaf locations only. Values need inventory.view_valuation.',
        'api.v1.inventory.lots' => 'Lots and how long each has left. Negative days mean stock already past expiry.',
        'api.v1.inventory.warehouses' => 'The warehouses that currently hold stock, for the warehouse filter. Not paginated.',
        'api.v1.inventory.by-item' => 'Stock by item: one row per product and company, the item\'s total across every place it is held in, and the warehouses and locations beneath it with their own quantities. Internal locations only, the same definition as inventory/balances. A warehouse absent from an item is a warehouse the mirror holds no position for, which is not zero stock; meta.warehouses_in_scope says how many there are. Stock whose warehouse could not be resolved is a place with a null warehouse rather than a silent omission. Values need inventory.view_valuation and are withheld with a named reason where Odoo priced nothing or priced in several currencies.',
        'api.v1.payments.index' => 'Customer receipts and supplier payments. Settled states and external payments only unless asked otherwise; inbound needs finance.view_receivables, outbound finance.view_payables.',
        'api.v1.ledger.entry-lines' => 'Journal lines behind a financial figure, posted only by default. Rows are narrowed to the ledger segments the caller is permitted to read — expenses, income, receivables, payables, bank — so a total taken from this list totals those segments and not the whole ledger.',
        'api.v1.payments.show' => 'One payment, with the invoices it settled and how much of each, walked out of the reconciliation records.',
        'api.v1.deliveries.index' => 'Deliveries, receipts and internal transfers. Filtered by the scheduled date unless date_basis=completed; the kinds returned follow sales.view, purchases.view and inventory.view.',
        'api.v1.deliveries.show' => 'One movement, with its lines (demanded beside done) and the order it belongs to.',
        'api.v1.notifications.index' => 'This account\'s notifications, re-authorised against the companies the reader holds now rather than the ones they held when each was delivered. A notification carries a figure and often a counterparty, so one for a company since withdrawn is absent from the list and from the unread count; one carrying no company is about the installation rather than a business and stays. Delivered notifications are deleted once past their retention window by premier:prune-notifications — unread ones are kept four times as long, because an owner back from leave should still find what happened while they were away.',
        'api.v1.notifications.read' => 'Mark notifications read.',
        'api.v1.notifications.acknowledge' => 'Take a legal notice on. It answers the event for everybody who was told, stops the second-level notice, and records who and when. A type nobody has to act on answers 422.',
        'api.v1.notifications.destroy' => 'Delete one notification.',
        'api.v1.notifications.rules.index' => 'Alert types available to this account, and the rules set for them.',
        'api.v1.notifications.rules.upsert' => 'Create or update a rule. Alerts about the platform itself cannot be switched off.',
        'api.v1.notifications.rules.destroy' => 'Remove a rule and fall back to the default.',
        'api.v1.targets.index' => 'Sales targets.',
        'api.v1.targets.store' => 'Set a target. The period snaps to real month, quarter or year bounds.',
        'api.v1.targets.update' => 'Change a target\'s amount, currency or note. Metric and period are fixed once set.',
        'api.v1.targets.destroy' => 'Delete a target.',
        'api.v1.budgets.index' => 'Every budget covering the period asked for, each measured against what actually happened. Overlap and not containment: an owner looking at March expects the annual plan that covers March as well as March\'s own row. The actual beside each plan is read through the same engine, the same metric id and the same dimension the explorer screen uses, so a marketing budget\'s actual is the figure the expense breakdown publishes for marketing to the fils, and an owner moving between the two screens never finds two answers to one question. Budgets are grouped by subject and year because the year-end figure is a property of the group and not of any one month in it, and each group is answered with one grained query rather than one query per month. Every period carries the plan, the actual, the variance in money and in share of the plan, the remaining amount, what an even run-rate would have reached by today, and a one-word standing; the group carries the year\'s plan, the year to date and a straight-line run rate to the year end, marked estimated and labelled as a run rate in both languages rather than offered as a forecast. Section 37 asks for both percentage achievement and budget consumption, which are the same division read in opposite directions, so each budget publishes the one that means something for its figure — revenue is achieved, spending is consumed — and says which. Nothing missing is ever reported as nought: a month before the imported history carries before_coverage rather than a hundred per cent underspend, a figure the role does not open is withheld by name, and every figure derived from a withheld one carries that same reason rather than a softer one. A budget whose figure this role does not open is absent from the answer entirely rather than withheld, because a withheld row still says it exists. Needs targets.view, and each budget needs its own figure\'s permission on top.',
        'api.v1.budgets.measures' => 'What can be budgeted, on what, and with which members — enough to build a budget form that cannot offer something the save would then refuse. The figures are every metric in the registry that is money and adds up over a period, derived rather than listed, because those two properties are exactly what a budget needs and both are already declared on every metric: a balance such as stock value cannot be budgeted monthly, since the same stock would be counted again every month, and a percentage is not an amount of money. Each figure says whether exceeding it is good news, read from the registry rather than restated, and which of section 37\'s scopes its own records carry — journal lines carry no brand, so an expense budget by brand is not offered. Six scopes are declared, which is section 37\'s list: company, expense category, revenue category, brand, product category and business activity. Five can be measured. Revenue category is declared, marked unsupported and carries the reason in both languages — income accounts are not classified yet, so there is nothing for such a budget to be compared against — rather than being dropped from the list, because an owner who looks for it deserves to be told why. Members come from the owner\'s own records: the brands that exist, the categories of their own chart, the activities their companies are recorded as doing. The figures are filtered to what this reader may see. Needs targets.view.',
        'api.v1.budgets.store' => 'Set one budget for one period. The four fields that say what a budget is about are checked together rather than one at a time, because individually they are all valid and together they may be nonsense: operating expenses budgeted by brand, or a budget headed by a business activity on a company recorded as doing three kinds of business. An activity budget is a whole-company budget whose heading names the activity, which is exact for a company that does one thing and meaningless for one that does several — no imported record says which activity a sale or a journal line belongs to — so the second case is refused by name rather than answered with the company\'s whole figure. The period snaps to real month, quarter or year bounds, so a budget entered on the fourteenth still covers the month and two budgets for the same March collide instead of both being stored. The figure\'s own permission is enforced here as well as on read, and a payroll-category budget needs the payroll permission besides: a plan to pay salaries discloses as much as the record of having paid them. Nothing is written to Odoo and no accounting entry is created. Needs targets.manage.',
        'api.v1.budgets.update' => 'Change a budget\'s amount, currency, warning share or note. The figure, the scope, the member and the period are what a budget is: changing any of them would rewrite the heading on a comparison somebody has been reading all quarter and silently move a number they have already explained to their accountant, so those need a new budget. A month changed by hand here is recorded as the owner\'s, and a later regeneration of its plan leaves it alone and says so. Needs targets.manage, and the figure\'s own permission.',
        'api.v1.budgets.destroy' => 'Delete one budget. A budget belonging to a company outside this caller\'s scope is reported as not found rather than as forbidden, because confirming that it exists is itself a disclosure. Needs targets.manage, and the figure\'s own permission.',
        'api.v1.budgets.plans.index' => 'The recurring budgets, with the months each of them has written. A plan is the recurrence rule; the months it covers are the rows that get compared against actuals. Each plan reports the twelve amounts it implies, so an annual total and a monthly figure can be told apart at a glance. Filtered to the figures this reader may see. Needs targets.view.',
        'api.v1.budgets.plans.store' => 'A recurring budget for a fiscal year, and the twelve months it writes. Section 37 asks for recurring monthly budgets and annual plans, and these are both: a monthly plan repeats its amount every month, an annual plan divides its total by twelve and puts the remainder on December so the twelve months add back to the year exactly rather than to a rounded approximation of it. The months are written out rather than computed on demand, because a January campaign worth three times the usual is a real plan and a rule with no rows has nowhere to record it. Held to exactly the rules a single budget is held to, so a plan cannot fill a year with months that could never be measured. Needs targets.manage.',
        'api.v1.budgets.plans.update' => 'Change a plan\'s name, amount, cadence, warning share or note, and rewrite the months it wrote. A month the plan itself wrote is rewritten; a month an owner has since changed by hand is left exactly as it is and reported back, because editing an annual figure must not silently discard twelve deliberate decisions — the sort of loss that is noticed a quarter later. Which is which is read from what the plan recorded writing there rather than inferred from what it says now. The subject and the year cannot change, for the reason a single budget\'s cannot. Needs targets.manage, and the figure\'s own permission.',
        'api.v1.budgets.plans.destroy' => 'Delete a recurring budget and the months it wrote. The months cascade with it deliberately: a month left behind with a dangling plan is a budget no screen can reach and no owner can delete. Needs targets.manage, and the figure\'s own permission.',
        'api.v1.budgets.export' => 'Budget against actual as a file: one row per budgeted period, which is the form an accountant asks for. Plan and actual sit in separate columns and both are always there — a variance alone is a number with no argument behind it, and whoever reads the spreadsheet three weeks from now has no screen to go back to. A figure withheld for permission, or one the ledger could not produce, leaves its cells empty with the reason in the notes column; an empty cell is not a nought, and writing one would read as a month in which nothing was spent and the whole budget was saved. The year\'s figures repeat on every row of a group rather than appearing as a row of a different shape, so the sheet can be filtered and pivoted. The notes say in both languages that the budget columns are this platform\'s own management plan, never posted to any ledger and never written to Odoo, that the year-end columns are straight-line run-rate estimates and not a forecast of future trading, and that an empty cell means a figure that could not be read — a file travels much further from its label than a screen does. Built from a fresh measurement rather than from anything the client sent. Two permissions, as with every file this platform writes: the figures\' own to read them and reports.export to take them out of the building.',
        'api.v1.exports.index' => 'Reports this account may export, and its recent exports. Each recent row carries revoked: null while the file is still this reader\'s to fetch, otherwise company_revoked or not_permitted — and download_url is null in that case, so no client offers a link the download itself would refuse. The record stays either way: the owner ran it, and that is history.',
        'api.v1.reports.shape' => 'The shape of a report\'s XML or JSON file: an XML schema or a JSON schema, for the program that will read one. Every file in those formats is checked against it before it counts as made. Figures are written with the digits that were calculated, as decimals in XML and as strings in JSON, because a JSON number would lose a trailing zero. 404 for a report the caller may not run, and for one that is not offered in that format.',
        'api.v1.exports.store' => 'Produce a report file. Columns the caller may not see are absent, not blank. mode decides where it is built: auto, the default, builds it inside the request when the range is a quarter or less and hands anything longer to a worker, because five years of invoice lines is not work a request can wait for; sync and async are the caller insisting. A queued report answers 202 with a row in queued, after a few seconds\' grace in case a worker picks it up at once; watch it at /exports/{id} and stop it at /exports/{id}/cancel. 201 means the file is ready. xml and json are offered by the reports that declare a shape for them, listed under each report\'s formats; asking another report for one is 422 format_not_offered. A file that does not match its declared shape is not kept, and its export is failed.',
        'api.v1.exports.show' => 'One export of your own, for watching a queued report: its status, how many rows have been written so far, whether a stop has been asked for, and when it was queued, started and finished. Another reader\'s export is 404, not 403 — the existence of a file is itself theirs.',
        'api.v1.exports.cancel' => 'Ask a report that is still queued or running to stop. Recorded rather than performed: the worker reads the request between two chunks of rows, which is the only place a streaming aggregate can be interrupted without leaving a partial file behind, so the answer is 202 and the row says cancel_requested until the work actually ends. A report that has already finished answers 409 with its status; a cancelled report keeps its history row and has no file.',
        'api.v1.exports.download' => 'Download by token. Expires after the retention period; the audit record does not. Re-authorised on every fetch, not only when the file was written: the row records the companies the export covered and the figures it was made of — the report it came from, or, for a view the reader assembled themselves, the metrics they asked for — and both are checked against the access held now. A file covering a company the reader has since lost, or drawn from a report their role no longer includes, is refused with 403 and an error of company_revoked or not_permitted. A retention window is not a window in which revoked access still pays out.',
        'api.v1.dashboards.index' => 'Dashboards this reader built, and any somebody shared.',
        'api.v1.dashboards.catalogue' => 'What a dashboard can be built out of: the widget kinds, the starter '
            .'templates, the groupings, the periods and the comparisons. Read from the registries, so the '
            .'builder cannot offer something the renderer would refuse.',
        'api.v1.dashboards.store' => 'Create a dashboard, empty or from a starter template.',
        'api.v1.dashboards.show' => 'One dashboard\'s layout. A question, never an answer.',
        'api.v1.dashboards.update' => 'Rename, re-scope, share or rearrange a dashboard you own.',
        'api.v1.dashboards.destroy' => 'Delete a dashboard you own.',
        'api.v1.dashboards.duplicate' => 'Copy a dashboard you can open into one of your own.',
        'api.v1.dashboards.reset' => 'Put a dashboard back to the template it started from.',
        'api.v1.dashboards.default' => 'Choose which of your dashboards opens first.',
        'api.v1.dashboards.render' => 'Answer every widget, for the reader asking. Each is authorised again '
            .'here and within this request\'s company scope; one that refuses says so in place rather than '
            .'disappearing, and one that fails does not take the others with it.',
        'api.v1.admin.users.index' => 'Accounts, with their roles and companies.',
        'api.v1.admin.users.store' => 'Create an account. Returns a one-time password that must be changed at first sign-in.',
        'api.v1.admin.users.update' => 'Change an account. Narrowing access revokes that person\'s sessions.',
        'api.v1.admin.users.permissions' => 'What one person may actually do, key by key: the role\'s grant, any '
            .'per-user decision, the effective answer and where it comes from, with the companies and '
            .'connections that bound it. A read: it changes nothing and needs no re-authentication.',
        'api.v1.admin.users.destroy' => 'Deactivate an account. The record is kept so the audit trail still names who did what.',
        'api.v1.admin.users.restore' => 'Restore a deactivated account. It must set a new password.',
        'api.v1.admin.users.password.set' => 'Set somebody else\'s password. An account need not carry an e-mail address, because the owner creates accounts by hand and hands them over, so there is no reset link and no mailbox to send one to: this is the only answer to a forgotten password. Needs a recent re-authentication, closes every session the account had open, clears its lockout, and is written to the audit trail. The owner\'s own record may only be changed by the owner.',
        'api.v1.admin.roles.index' => 'Roles and the permission catalogue they are built from.',
        'api.v1.admin.roles.store' => 'Create a role.',
        'api.v1.admin.roles.update' => 'Change a role. Removing a permission revokes its members\' sessions.',
        'api.v1.admin.roles.destroy' => 'Delete a role that no one holds. Roles that ship with the platform cannot be deleted.',
        'api.v1.admin.companies.index' => 'Companies as mirrored from Odoo.',
        'api.v1.admin.companies.update' => 'Change only the local label, colour and ordering. Nothing is sent to Odoo.',
        'api.v1.admin.companies.profile.suggestion' => 'What kind of business this company appears to be, from what the mirror holds, with the counts behind the suggestion and a plain statement of what the mirror cannot tell. Reads only; it decides nothing.',
        'api.v1.admin.companies.profile.set' => "Set which kinds of business this company does. Several at once; a preset expands into activities and is not itself stored. Saving is the owner's confirmation of the type. Narrows what Premier offers and changes no figure.",
        'api.v1.admin.odoo.index' => 'The Integration Center: every connected Odoo account, with its companies, health, key expiry and unresolved errors. No key is ever returned.',
        'api.v1.admin.odoo.store' => 'Add an Odoo account. It starts disabled, on demo data, with no key: adding one must not be what first sends a credential to a third party. The host is checked against the allowlist.',
        'api.v1.admin.odoo.destroy' => 'Remove a connection. Refused with 409 while it still holds mirrored rows, because every foreign key to it cascades. Password and the connection name are required.',
        'api.v1.admin.odoo.hosts' => 'Which hosts this installation may reach at all: the ones an owner has authorised here, and separately the ones the server names in ODOO_ALLOWED_HOSTS, which cannot be changed through the API.',
        'api.v1.admin.odoo.hosts.authorize' => 'Authorise a host for this installation, having first put it through the same guard every outbound request goes through. One exact host name: not a pattern, not an IP address, and not a name that resolves into a private range. Unioned with the environment list and never replacing it. 201 the first time, 200 when it revives a revoked row.',
        'api.v1.admin.odoo.hosts.revoke' => 'Take a host off this installation\'s list. The next outbound request to it is refused. The row is kept, with who authorised it and who revoked it. A host the server names in ODOO_ALLOWED_HOSTS cannot be revoked here and the answer says so.',
        'api.v1.admin.odoo.host.approve' => "Approve the host this connection's base URL names, so requests to it are permitted for this connection. Narrows only: the deployment allowlist and the SSRF checks still decide what the server may reach at all.",
        'api.v1.admin.odoo.host.revoke' => 'Take a host off this connection\'s record. The next request to it is refused; the connection itself is left enabled.',
        'api.v1.admin.odoo.data' => 'What this account holds locally: mirrored rows per table, and separately the configuration that is the owner\'s own work and cannot be re-read from Odoo.',
        'api.v1.admin.odoo.data.purge' => 'Delete this account\'s local data. Local rows only; Odoo is not contacted. Password and the connection name are required, and the account must be disabled first.',
        'api.v1.admin.odoo.show' => 'Connection settings, key expiry and health. The key itself is never returned.',
        'api.v1.admin.odoo.update' => 'Change the server, database or transport settings. The host is checked against the allowlist.',
        'api.v1.admin.odoo.key.install' => 'Install an API key. Encrypted before the response is written; password required.',
        'api.v1.admin.odoo.key.clear' => 'Remove the API key and fall back to demo data.',
        'api.v1.admin.odoo.provider' => 'Switch between demo data and the live server. Live requires an installed, unexpired key.',
        'api.v1.admin.odoo.test' => 'Attempt a live connection. The only endpoint that does, and only when asked.',
        'api.v1.admin.odoo.capabilities' => 'What this Odoo server was found to expose, model by model.',
        'api.v1.admin.odoo.setup' => 'Where this account is in its setup and what to do next: eleven steps, each done, next or waiting on an earlier one, with the reason and the route that advances it, in the reader\'s own language. Derived from the state the other endpoints maintain — there is no stored step, so it moves backwards when a host is revoked or a key is cleared.',
        'api.v1.admin.odoo.diagnostics' => 'Why this account is not synchronising, from the record alone and without contacting Odoo: the setup step standing in the way if one is, the last attempt with the stage it reached, the failures its datasets are currently sitting on grouped by cause, and when it last connected and last synchronised. Each failure says whether it will recur however many times it is tried and what to do about it. Carries no key, no authorization header, no response body and no record contents.',
        'api.v1.admin.odoo.subscriptions' => 'Whether this Odoo database records subscriptions, and under which of the names Odoo has used for them across versions and modules. Reports every candidate that was considered, says plainly when none has been probed yet, and distinguishes a shape that was found from one this platform reads: of the four it recognises, only Odoo 17-and-newer subscription orders are mirrored, and each candidate carries its own answer to that. Reading records is a separate claim from producing figures from them, which nothing does yet.',
        'api.v1.admin.odoo.subscriptions.probe' => 'Ask this Odoo database now whether it exposes a subscription, recurring plan or recurring contract model. Reads field metadata and a count of an id that cannot exist; a model the database does not have answers 404, which is recorded as an answer.',
        'api.v1.admin.sync.status' => 'Per-step freshness, recent runs and unresolved errors.',
        'api.v1.admin.sync.errors' => 'Synchronisation errors.',
        'api.v1.admin.sync.errors.resolve' => 'Acknowledge errors so the count reflects what still needs attention.',
        'api.v1.admin.sync.run' => 'Queue a sync run: incremental, or a confirmed full historical import, backfill or reconciliation. 409 while another run holds the connection.',
        'api.v1.admin.sync.discover' => 'Queue a re-read of every model\'s field map from Odoo (read-only). 409 while another run holds the connection.',
        'api.v1.admin.sync.verify' => 'Queue the read-only source-to-mirror completeness verification. Requires confirm.',
        'api.v1.admin.sync.completeness' => 'The latest completeness verification: per step and company, Odoo count, mirror count, missing and unexpected records.',
        'api.v1.admin.sync.cadence' => "Set or clear how often one synchronisation step runs on one connection. A null interval returns the step to the per-model interval, raised to the connection's own floor.",
        'api.v1.admin.data-quality' => "V3 §30's Data Quality Center: every one of the twenty-four conditions evaluated over the companies you hold, grouped into confirmed discrepancies, warnings, unknowns and healthy checks. Each finding carries its connection, company, dataset, severity, evidence, affected metrics, remediation, whether a retry would help, and when the data it reads was last written. Pass connection_id for the per-connection view or company_ids for an independent company view. No quality percentage is published, and the methodology block says why. Odoo is not contacted.",
        'api.v1.admin.reconciliation.run' => "Queue V3 §31's financial reconciliation: eight measures — sales totals, invoiced revenue, payments, receivables, payables, tax, inventory quantity and inventory value — compared between Odoo and the mirror per company, currency and month. Read-only: Odoo is aggregated with read_group and never written. Bounded and resumable, so an interrupted run continues rather than restarting.",
        'api.v1.admin.reconciliation.show' => 'The latest financial reconciliation: the run, how far it got, and one row per measure, company, currency and period with what each side reported and the difference between them. Neither figure is adjusted to meet the other.',
        'api.v1.admin.reconciliation.export' => "V3 §31's discrepancy report as CSV, one row per comparison, scoped to the companies you hold. Figures are written as stored, unrounded, so the column adds up.",
        'api.v1.admin.brands.index' => 'Brands and the rules that assign products to them. Brands are local; Odoo has no such field.',
        'api.v1.admin.brands.store' => 'Create a brand.',
        'api.v1.admin.brands.update' => 'Change a brand.',
        'api.v1.admin.brands.destroy' => 'Delete an unused brand. One with products must be deactivated instead, so past reports still read correctly.',
        'api.v1.admin.brands.mappings.store' => 'Add a rule that claims products by SKU prefix, category or name.',
        'api.v1.admin.brands.mappings.destroy' => 'Remove a rule.',
        'api.v1.admin.brands.products.assign' => 'Assign products by hand. This wins over every rule, now and later.',
        'api.v1.admin.account-roles.index' => 'One company\'s accounts that could belong to owners, lenders, later income, stock or depreciation, with the role somebody gave each.',
        'api.v1.admin.account-roles.update' => 'Give one account a role, or take it back with null.',
        'api.v1.admin.expense-categories.index' => "One company's expense accounts, the category each carries and which categories nobody has assigned.",
        'api.v1.admin.expense-categories.discover' => "Classify the accounts Odoo's own account types already identify: cost of revenue and depreciation, and nothing else.",
        'api.v1.admin.expense-categories.update' => 'Assign an expense category to one account.',
        'api.v1.admin.revenue-categories.index' => "One company's income accounts, the category each carries and which categories nobody has assigned.",
        'api.v1.admin.revenue-categories.discover' => "Classify the accounts Odoo's own account types already identify: other income, and nothing else. Where trading revenue came from is not in the ledger.",
        'api.v1.admin.revenue-categories.update' => 'Assign a revenue category to one account.',
        'api.v1.admin.thresholds.index' => 'Low-stock and expiry rules, and which products no rule covers.',
        'api.v1.admin.thresholds.store' => 'Add a rule at product, brand or company level.',
        'api.v1.admin.thresholds.update' => 'Change a rule.',
        'api.v1.admin.thresholds.destroy' => 'Remove a rule.',
        'api.v1.admin.audit-log' => 'The audit trail, read-only. There is no endpoint that edits or deletes an entry.',
    ];
}
