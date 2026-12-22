<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Http\Guardrails\GuardedRequest;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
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
    /**
     * Routes that hand somebody a file and carry no guard, each with the reason.
     *
     * @var array<string, string>
     */
    private const OPENS_WHAT_IS_ALREADY_THERE = [
        'api.v1.exports.download' => 'The file was produced under the guard. Its reader\'s permissions and companies are checked again here, which is what decides whether it may still be opened.',
        'api.v1.legal.entities.documents.download' => 'Opens a document somebody put on file. Nothing is produced from the company\'s records, and the entity, the permission and the audit row are the route\'s own.',
        'api.v1.ai.conversations.attachments.download' => 'Gives a person back the file they attached themselves.',
    ];

    /**
     * Code that produces a file without a request, and what stands in for the route's guard.
     *
     * @var array<string, string>
     */
    private const PRODUCES_WITHOUT_A_REQUEST = [
        'app/Jobs/RunReportExport.php' => 'Carries out one export the guarded route let through and queued. Asking again would hold a file somebody has already released.',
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

            if (! self::producesAFile(self::reach($class, $method), (string) file_get_contents((string) (new ReflectionClass($class))->getFileName()))) {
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

    /** One place grants an approval, so one guard and one password question are enough. */
    #[Test]
    public function an_approval_is_granted_in_one_place_and_that_place_is_guarded(): void
    {
        $granting = [];

        foreach (self::files('app') as $path => $source) {
            if (! str_contains($source, 'use '.ApprovalGate::class.';')) {
                continue;
            }

            preg_match_all('/ApprovalGate \$(\w+)/', $source, $names);

            foreach (array_unique($names[1]) as $name) {
                if (preg_match('/\$(?:this->)?'.$name.'->approve\(/', $source) === 1) {
                    $granting[] = $path;
                }
            }
        }

        self::assertSame(['app/Http/Controllers/Api/V1/Legal/LegalApprovalController.php'], array_values(array_unique($granting)));

        $route = Route::getRoutes()->getByName('api.v1.legal.approvals.approve');
        self::assertNotNull($route);
        self::assertSame('guardrail:approval.grant', self::guardOf($route));
        self::assertContains('reauth', $route->gatherMiddleware());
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

    /** An action and every method of its own class it goes through. */
    private static function reach(string $class, string $method): string
    {
        $seen = [];
        $queue = [$method];
        $source = '';

        while ($queue !== []) {
            $next = array_shift($queue);

            if (isset($seen[$next]) || ! method_exists($class, $next)) {
                continue;
            }

            $seen[$next] = true;
            $body = self::withoutComments("<?php\n".self::source(new ReflectionMethod($class, $next)));
            $source .= $body;

            preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $body, $called);
            $queue = [...$queue, ...$called[1]];
        }

        return $source;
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
