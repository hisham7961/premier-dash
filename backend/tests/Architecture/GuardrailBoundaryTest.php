<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Odoo\Exceptions\OdooNotConfiguredException;
use App\Http\Guardrails\GuardedRequest;
use App\Models\Approval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use Tests\TestCase;

/**
 * What the guardrails cover, held to what this platform actually does.
 *
 * A guardrail is a promise that an operation will not happen unless a policy allows it. It is worth
 * exactly as much as the least known way of doing that operation, so these look for the ways and
 * not at the policies: a new route that writes a file, or a second place that grants an approval,
 * fails here until somebody has either guarded it or said why it needs no guard.
 */
final class GuardrailBoundaryTest extends TestCase
{
    /** A controller that is asked what it returns is made first, and some read which account there is. */
    use RefreshDatabase;

    /** @var array<string, array{0: bool, 1: list<array{0: string, 1: string}>}> what `whatItDoes()` found, kept for the next address that comes by */
    private static array $read = [];

    /**
     * Routes that hand somebody a file and carry no guard, each with the reason.
     *
     * @var array<string, string>
     */
    private const OPENS_WHAT_IS_ALREADY_THERE = [
        'api.v1.exports.download' => 'The file was produced under the guard. Its reader\'s permissions and companies are checked again here, which is what decides whether it may still be opened.',
        'api.v1.legal.entities.documents.download' => 'Opens a document somebody put on file. Nothing is produced from the company\'s records, and the entity, the permission and the audit row are the route\'s own.',
        'api.v1.legal.entities.correspondence.evidence.download' => 'The same document, opened from the letter it was sent with.',
        'api.v1.legal.closing.documents.download' => 'Opens a paper somebody attached to a close, as it was attached.',
        'api.v1.legal.portal.documents.download' => 'Gives an adviser back a paper they brought in, or one a person here handed them in answer to their request.',
        'api.v1.legal.portal.reports.file' => 'The file was produced under the guard and assigned to the adviser by somebody who holds it. Whether it still opens to them is asked at each request.',
        'api.v1.legal.portal.reviews.file' => 'The file was produced under the guard and put to the adviser by whoever made it. Its bytes are compared with the digest in the question first.',
        'api.v1.legal.portal.rooms.documents.copy' => 'One paper of a room that was assigned to an adviser with an account, to keep, where the room, the assignment and the engagement allow it.',
        'api.v1.legal.portal.rooms.documents.read' => 'The same paper to read, stamped with their name. What is in the room went out by an approval on the exact list, which met the guard.',
        'api.v1.outside.room.read' => 'What is in a room went out by an approval on the exact list, which met the guard. Somebody with a link and no account opens one paper of it, stamped.',
        'api.v1.outside.room.take' => 'The same paper, to keep, where that was agreed to and copies are left.',
        'api.v1.legal.closing.packages.download' => 'The package was made under the guard. What its reader may have is asked again here.',
        'api.v1.legal.filings.documents.download' => 'The document was made under the guard. Whether its reader may have the figures in it is asked again here.',
        'api.v1.ai.conversations.attachments.download' => 'Gives a person back the file they attached themselves.',
    ];

    /**
     * Where an approval is granted, by the code that grants it and the operation the route names.
     *
     * The approvals page grants any of them. The others are pages of the record an approval is
     * about, and what is granted there is the same approval.
     *
     * @var array<string, array<string, string|null>>
     */
    private const GRANTS = [
        'app/Http/Controllers/Api/V1/Workforce/Base/VersionsController.php' => ['api.v1.workforce.offices.versions.approve' => ApprovalOperation::WORKFORCE_VERSION_APPROVE],
        'app/Http/Controllers/Api/V1/Workforce/Gov/ApprovalsController.php' => ['api.v1.workforce.offices.approvals.approve' => null],
        'app/Domain/Workforce/Costs/BudgetDesk.php' => [
            'api.v1.workforce.offices.costs.budgets.approve' => ApprovalOperation::WORKFORCE_BUDGET_RAISE,
            'api.v1.workforce.offices.costs.budgets.ask_and_approve' => ApprovalOperation::WORKFORCE_BUDGET_RAISE,
        ],
        'app/Domain/Strategy/Officer/MandateDesk.php' => ['api.v1.strategy.companies.officer.mandates.approve' => ApprovalOperation::STRATEGY_OFFICER_MANDATE],
        'app/Domain/Strategy/Spend/BudgetDesk.php' => [
            'api.v1.strategy.companies.budgets.approve' => ApprovalOperation::RESEARCH_BUDGET_APPROVE,
            'api.v1.strategy.companies.budgets.ask_and_approve' => ApprovalOperation::RESEARCH_BUDGET_APPROVE,
        ],
        'app/Http/Controllers/Api/V1/Strategy/Chances/OpportunityController.php' => ['api.v1.strategy.companies.opportunities.moves.approve' => ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE],
        'app/Domain/Strategy/Planning/PlanDesk.php' => ['api.v1.strategy.companies.plans.versions.approve' => ApprovalOperation::STRATEGY_PLAN_APPROVE],
        'app/Http/Controllers/Api/V1/Enterprise/Ties/TolerancesController.php' => ['api.v1.enterprise.companies.cases.requests.approve' => null],
        'app/Http/Controllers/Api/V1/Legal/LegalApprovalController.php' => ['api.v1.legal.approvals.approve' => null],
        'app/Http/Controllers/Api/V1/Strategy/Board/RequestsController.php' => ['api.v1.strategy.companies.requests.approve' => null],
        'app/Http/Controllers/Api/V1/Legal/ClosingDecisionController.php' => [
            'api.v1.legal.closing.review.decide' => ApprovalOperation::CLOSING_REVIEW,
            'api.v1.legal.closing.approval.decide' => ApprovalOperation::CLOSING_APPROVE,
        ],
        'app/Http/Controllers/Api/V1/Legal/BookCompletenessController.php' => ['api.v1.legal.entities.books.completeness.approve' => ApprovalOperation::OWN_BOOKS_COMPLETE],
        'app/Http/Controllers/Api/V1/Legal/BookRecordsController.php' => ['api.v1.legal.entities.books.approve' => ApprovalOperation::OWN_BOOKS_RECORD],
        'app/Http/Controllers/Api/V1/Legal/FilingDecisionController.php' => [
            'api.v1.legal.filings.review.decide' => ApprovalOperation::FILING_REVIEW,
            'api.v1.legal.filings.approval.decide' => ApprovalOperation::FILING_APPROVE,
        ],
        'app/Http/Controllers/Api/V1/Consolidation/PaperController.php' => [
            'api.v1.finance.consolidation.groups.structures.approve' => ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE,
            'api.v1.finance.consolidation.groups.policies.approve' => ApprovalOperation::CONSOLIDATION_POLICY_APPROVE,
            'api.v1.finance.consolidation.groups.charts.approve' => ApprovalOperation::CONSOLIDATION_CHART_APPROVE,
            'api.v1.finance.consolidation.groups.entries.approve' => ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE,
        ],
        'app/Domain/Legal/Advisers/EngagementDesk.php' => ['api.v1.legal.entities.engagements.store' => ApprovalOperation::ADVISER_ENGAGE],
        'app/Domain/Legal/Advisers/Reviews.php' => [
            'api.v1.legal.portal.reviews.sign-rule' => ApprovalOperation::ADVISER_RULE_SIGN_OFF,
            'api.v1.legal.portal.reviews.approve-report' => ApprovalOperation::ADVISER_REPORT_APPROVAL,
        ],
        'app/Domain/Legal/DataRooms/RoomReleases.php' => ['api.v1.legal.entities.data-rooms.release' => ApprovalOperation::DOCUMENT_SHARE_EXTERNAL],
        'app/Domain/Legal/Status/StatusOverrides.php' => ['api.v1.legal.obligations.overrides.approve' => ApprovalOperation::STATUS_OVERRIDE],
        'app/Domain/Legal/Status/EvidenceRegister.php' => ['api.v1.legal.obligations.evidence.accept' => ApprovalOperation::EVIDENCE_ACCEPT],
        'app/Providers/Intelligence/PlannedCashDecisions.php' => ['api.v1.analytics.cash-flow.assumptions.decide' => ApprovalOperation::PLANNED_CASH_APPROVE],
        'app/Providers/Intelligence/BuyingDecisions.php' => ['api.v1.analytics.reorder.decisions.store' => ApprovalOperation::REORDER_APPROVE],
    ];

    /** Agrees to a law of invention in a place that is always taken back: no door leads to it, and no answer comes of it. */
    private const GRANTS_IN_PRACTICE = 'app/Domain/Workforce/Academy/Place/LawOfInvention.php';

    /**
     * Grants that are about the law, or about somebody's account, and belong to no company and no legal
     * person, which is as far as a policy reaches.
     *
     * @var array<string, array<string, string>>
     */
    private const GRANTS_OF_NO_COMPANY = [
        'app/Domain/Legal/Monitoring/SourceChanges.php' => ['api.v1.legal.changes.accept' => ApprovalOperation::SOURCE_CHANGE_ACCEPT],
        'app/Domain/Legal/Monitoring/SourceCoverage.php' => ['api.v1.legal.sources.coverage.certify' => ApprovalOperation::JURISDICTION_CERTIFY],
        'app/Domain/Legal/SourceRegistry.php' => ['api.v1.legal.sources.versions.accept' => ApprovalOperation::SOURCE_ACCEPT],
        'app/Domain/Legal/Exchange/RateLists.php' => ['api.v1.legal.jurisdictions.exchange-rates.approve' => ApprovalOperation::EXCHANGE_RATES_APPROVE],
        'app/Providers/Access/RecoveryApproval.php' => ['api.v1.admin.recoveries.approve' => ApprovalOperation::ACCOUNT_RECOVER],
    ];

    /** The one grant that takes no password: a clerk accepts the evidence for a duty all day long. */
    private const NEEDS_NO_PASSWORD = ['api.v1.legal.obligations.evidence.accept'];

    /**
     * Code that produces a file without a request, and what stands in for the route's guard.
     *
     * @var array<string, string>
     */
    private const PRODUCES_WITHOUT_A_REQUEST = [
        'app/Providers/Legal/ComplianceReportFiles.php' => 'Writes for the guarded route, or for the job that carries out what that route let through and queued.',
        'app/Providers/Legal/EvidencePackages.php' => 'The same.',
        'app/Jobs/RunReportExport.php' => 'Carries out one export the guarded route let through and queued. Asking again would hold a file somebody has already released.',
        'app/Domain/Enterprise/Views/Files/ViewFile.php' => 'Writes for the guarded route, or for a planned delivery, which asks the guardrails itself before it has one made.',
    ];

    #[Test]
    public function every_operation_a_guardrail_covers_happens_inside_this_platform(): void
    {
        foreach (GuardedOperation::catalogue() as $key => $entry) {
            self::assertSame(GuardedOperation::EFFECT_NONE, $entry['effect'], $key.' reaches outside this platform, and no guardrail may claim to stop that');
            self::assertContains($entry['scope'], [GuardedOperation::PER_COMPANY, GuardedOperation::PER_ENTITY, GuardedOperation::PER_RECORD], $key);
            self::assertNotSame([], $entry['touches'], $key.' does not say what it touches');
            self::assertNull(GuardedOperation::refusal($key));
        }

        foreach (['odoo.write', 'sale.confirm', 'invoice.post', 'payment.send', 'customs.declare', 'authority.submit'] as $elsewhere) {
            self::assertSame('operation_is_outside_this_platform', GuardedOperation::refusal($elsewhere));
        }

        self::assertSame('operation_is_not_one_a_guardrail_may_cover', GuardedOperation::refusal('something.else'));
    }

    #[Test]
    public function every_operation_is_met_somewhere_and_every_guard_names_one(): void
    {
        $met = array_values(array_unique(array_map(
            static fn (string $guard): string => explode(',', substr($guard, strlen('guardrail:')))[0],
            array_filter(array_map(self::guardOf(...), $this->routes())),
        )));

        // The one that is not a route: the assistant's lookups, met in the registry every tool goes through.
        self::assertStringContainsString('ToolGuard', (string) (new ReflectionClass(ToolRegistry::class))->getConstructor());
        $met[] = GuardedOperation::TOOL_CALL;

        self::assertEqualsCanonicalizing(GuardedOperation::keys(), $met, 'an operation in the catalogue that nothing meets is a promise nobody keeps, and a guard for one that is not there is a guard over nothing');

        $reader = self::source(new ReflectionMethod(GuardedRequest::class, 'attempt'));

        foreach (array_diff($met, [GuardedOperation::TOOL_CALL]) as $operation) {
            $constant = array_search($operation, (new ReflectionClass(GuardedOperation::class))->getConstants(), true);
            self::assertStringContainsString('GuardedOperation::'.$constant.' =>', $reader, 'nobody has taught GuardedRequest to read '.$operation);
        }
    }

    /**
     * After everything that decides who may, and with nothing after it.
     *
     * A guardrail that answered before the permission would tell somebody with no right to a thing
     * that a policy covers it.
     */
    #[Test]
    public function the_guard_is_the_last_thing_a_request_meets(): void
    {
        $guarded = 0;

        foreach ($this->routes() as $route) {
            if (self::guardOf($route) === null) {
                continue;
            }

            $guarded++;
            $middleware = array_values(array_filter($route->gatherMiddleware(), is_string(...)));
            self::assertStringStartsWith('guardrail:', (string) end($middleware), $route->getName().' puts something after its guard');
            self::assertContains('auth:sanctum', $middleware, (string) $route->getName());
        }

        self::assertGreaterThanOrEqual(10, $guarded);
    }

    #[Test]
    public function every_route_that_produces_a_file_is_guarded_or_says_why_not(): void
    {
        $producing = [];

        foreach ($this->routes() as $route) {
            [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');

            if (! class_exists($class) || ! str_starts_with($class, 'App\\') || ! method_exists($class, $method)) {
                continue;
            }

            if (! self::endsInAFile($class, $method)) {
                continue;
            }

            $producing[(string) $route->getName()] = self::guardOf($route);
        }

        self::assertGreaterThanOrEqual(9, count($producing), 'the sweep still recognises what produces a file');

        $unguarded = array_keys(array_filter($producing, static fn (?string $guard): bool => $guard === null || ! str_starts_with($guard, 'guardrail:export.produce')));

        self::assertEqualsCanonicalizing(
            array_keys(self::OPENS_WHAT_IS_ALREADY_THERE),
            $unguarded,
            'A route produces a file and no guardrail can hold it. Put `guardrail:export.produce,<what>` last on the route, or list it here with why it needs none.',
        );
    }

    #[Test]
    public function every_place_that_produces_a_file_without_a_request_asks_the_guardrails_itself(): void
    {
        $asking = [];
        $silent = [];

        foreach (self::files('app') as $path => $source) {
            $code = self::withoutComments($source);

            if (str_starts_with($path, 'app/Http/') || str_starts_with($path, 'app/Domain/Reporting/') || ! self::producesAFile($code, $code)) {
                continue;
            }

            preg_match('/GuardrailGate::class\)->run\(|\$(?:this->)?guardrails?->run\(/', $code) === 1 ? $asking[] = $path : $silent[] = $path;
        }

        self::assertContains('app/Console/Commands/DeliverScheduledReports.php', $asking);
        self::assertEqualsCanonicalizing(array_keys(self::PRODUCES_WITHOUT_A_REQUEST), $silent);
    }

    /** A signature that can be given at several doors is as strong as the weakest of them. */
    #[Test]
    public function an_approval_is_granted_only_where_a_policy_and_the_password_are_met(): void
    {
        $granting = [];

        foreach (self::files('app') as $path => $source) {
            if (! str_contains($source, 'use '.ApprovalGate::class.';')) {
                continue;
            }

            preg_match_all('/ApprovalGate \$(\w+)/', $source, $names);

            foreach (array_unique($names[1]) as $name) {
                if (preg_match('/\$(?:this->)?'.$name.'->approve\(/', $source) === 1) {
                    $granting[$path] = true;
                }
            }
        }

        self::assertEqualsCanonicalizing(
            [...array_keys(self::GRANTS), ...array_keys(self::GRANTS_OF_NO_COMPANY), self::GRANTS_IN_PRACTICE],
            array_keys($granting),
            'Code grants an approval at a door nobody listed. Put `guardrail:approval.grant,<operation>` on its route and teach GuardedGrant to read it.',
        );

        self::assertEqualsCanonicalizing(
            ['app/Domain/Workforce/Academy/Place/LawOfInvention.php', 'app/Domain/Workforce/Academy/Place/PlaceOfPractice.php'],
            array_keys(array_filter(iterator_to_array(self::files('app')), static fn (string $source): bool => str_contains($source, 'LawOfInvention'))),
            'The law of invention is agreed to in the place of practice alone.',
        );

        foreach (array_merge(...array_values(self::GRANTS)) as $name => $operation) {
            $route = Route::getRoutes()->getByName($name);
            self::assertNotNull($route, $name);
            self::assertSame('guardrail:approval.grant'.($operation === null ? '' : ','.$operation), self::guardOf($route), $name);
            self::assertSame(! in_array($name, self::NEEDS_NO_PASSWORD, true), in_array('reauth', $route->gatherMiddleware(), true), $name);
        }

        foreach (array_merge(...array_values(self::GRANTS_OF_NO_COMPANY)) as $name => $operation) {
            $route = Route::getRoutes()->getByName($name);
            self::assertNotNull($route, $name);
            self::assertContains('reauth', $route->gatherMiddleware(), $name);
            self::assertFalse(GuardrailGate::coversApproval(new Approval(['operation' => $operation, 'scope_kind' => Approval::SCOPE_GLOBAL])), $operation);
        }
    }

    /**
     * It decides from what is stored here. It asks no other system, calls no model, sends nothing
     * and starts nothing.
     */
    #[Test]
    public function the_guardrails_reach_nothing_outside_and_ask_no_model(): void
    {
        $read = 0;

        foreach (self::files('app') as $path => $source) {
            if (preg_match('~^app/(Domain/Legal/Guardrails/|Http/Guardrails/|Http/Middleware/EnforceGuardrail|Jobs/EscalateGuardrail|Console/Commands/EscalateGuardrail|Http/Controllers/Api/V1/Legal/Guardrail|Models/LegalGuardrail)~', $path) !== 1) {
                continue;
            }

            $read++;
            $code = self::withoutComments($source);

            foreach ([
                'Odoo\\', 'Http::', 'Guzzle', 'curl_', 'Mail::', 'Process::', 'Symfony\\Component\\Process', 'shell_exec', 'proc_open',
                'Domain\\Ai\\', 'fsockopen', 'stream_socket', 'file_get_contents(', 'Notification::', 'Redis::',
            ] as $outside) {
                self::assertStringNotContainsString($outside, $code, $path);
            }
        }

        self::assertGreaterThan(35, $read);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Whether this code writes or streams a file: through the one runner, whatever the variable that
     * holds it is called, or by hand.
     */
    private static function producesAFile(string $code, string $whole): bool
    {
        preg_match_all('/Report(?:Runner|Writer) \$(\w+)/', $whole, $held);

        foreach (array_unique($held[1]) as $name) {
            if (preg_match('/\$(?:this->)?'.$name.'->(?:run|runView|queue|write)\(/', $code) === 1) {
                return true;
            }
        }

        return preg_match('/streamDownload\(|->download\(|response\(\)->(?:file|stream)\(|ReportWriter::write\(|new BinaryFileResponse/', $code) === 1;
    }

    /** @return list<RoutingRoute> */
    private function routes(): array
    {
        return array_values(array_filter(
            iterator_to_array(Route::getRoutes()),
            static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'),
        ));
    }

    private static function guardOf(RoutingRoute $route): ?string
    {
        foreach ($route->gatherMiddleware() as $entry) {
            if (is_string($entry) && str_starts_with($entry, 'guardrail:')) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Whether an action comes to a file: itself, through the methods of its own class, or through
     * whatever it hands the work to. A controller that says no more than `$this->packages->make(…)`
     * makes one as surely as a controller that writes it.
     */
    private static function endsInAFile(string $class, string $method): bool
    {
        $seen = [];
        $queue = [[$class, $method]];

        while ($queue !== []) {
            [$of, $next] = array_shift($queue);

            if (isset($seen[$of.'::'.$next])) {
                continue;
            }

            $seen[$of.'::'.$next] = true;
            [$makes, $asks] = self::$read[$of.'::'.$next] ??= self::whatItDoes($of, $next);

            if ($makes) {
                return true;
            }

            array_push($queue, ...$asks);
        }

        return false;
    }

    /**
     * Whether a method makes a file itself, and whom it hands work to. Hundreds of actions come through the same ones.
     *
     * @return array{0: bool, 1: list<array{0: string, 1: string}>}
     */
    private static function whatItDoes(string $of, string $method): array
    {
        if (! method_exists($of, $method) || ! str_starts_with((string) ($made = new ReflectionMethod($of, $method))->getFileName(), base_path('app'))) {
            return [false, []];
        }

        $body = self::withoutComments("<?php\n".self::source($made));

        if (self::producesAFile($body, (string) file_get_contents((string) (new ReflectionClass($of))->getFileName()))) {
            return [true, []];
        }

        preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $body, $own);
        $asks = array_map(static fn (string $called): array => [$of, $called], $own[1]);

        preg_match_all('/\$(this->)?(\w+)->(\w+)\(/', $body, $handed, PREG_SET_ORDER);

        foreach ($handed as [, $kept, $name, $called]) {
            $to = $kept === '' ? self::typeOfGiven($made, $name) : self::typeOfKept($of, $name);

            if ($to !== null) {
                $asks[] = [$to, $called];
            }
        }

        preg_match_all('/(?<![\\\\\w$>])([A-Z]\w+)::(\w+)\(/', $body, $asked, PREG_SET_ORDER);

        foreach ($asked as [, $name, $called]) {
            if (($to = self::classCalled($name, $made)) !== null) {
                $asks[] = [$to, $called];
            }
        }

        return [false, array_values(array_unique($asks, SORT_REGULAR))];
    }

    /** The class of this application that a file means by a short name. */
    private static function classCalled(string $name, ReflectionMethod $in): ?string
    {
        $file = (string) file_get_contents((string) $in->getFileName());

        foreach (['/^use (App\\\\(?:\w+\\\\)*'.$name.');$/m', '/^use (App\\\\[\w\\\\]+) as '.$name.';$/m'] as $said) {
            if (preg_match($said, $file, $used) === 1) {
                return class_exists($used[1]) ? $used[1] : null;
            }
        }

        $beside = $in->getDeclaringClass()->getNamespaceName().'\\'.$name;

        return class_exists($beside) ? $beside : null;
    }

    private static function typeOfGiven(ReflectionMethod $method, string $name): ?string
    {
        foreach ($method->getParameters() as $parameter) {
            if ($parameter->getName() === $name) {
                return self::ownClass($parameter->getType());
            }
        }

        return null;
    }

    private static function typeOfKept(string $class, string $name): ?string
    {
        return property_exists($class, $name) ? self::ownClass((new ReflectionProperty($class, $name))->getType()) : null;
    }

    /** One of this application's own classes, or what stands behind one of its interfaces. */
    private static function ownClass(?ReflectionType $type): ?string
    {
        if (! $type instanceof ReflectionNamedType || ! str_starts_with($type->getName(), 'App\\')) {
            return null;
        }

        if (! interface_exists($type->getName()) || ! app()->bound($type->getName())) {
            return $type->getName();
        }

        try {
            return app($type->getName())::class;
        } catch (OdooNotConfiguredException) {
            // Which class reads an Odoo account is the account's to say, and none is set up here. None
            // of them hands a file to anybody.
            return null;
        }
    }

    private static function source(ReflectionMethod $method): string
    {
        return implode('', array_slice(
            (array) file((string) $method->getFileName()),
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1,
        ));
    }

    private static function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    /** @return iterable<string, string> */
    private static function files(string $under): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($under), \FilesystemIterator::SKIP_DOTS));

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield str_replace(base_path().'/', '', $file->getPathname()) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
