<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Http\Guardrails\GuardedRequest;
use App\Http\Guardrails\GuardrailAnswer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts a route under the guardrails: `->middleware('guardrail:export.produce,report')`.
 *
 * The first word is the operation, from `GuardedOperation`. The second says what the route is about
 * where the request does not. It goes last on a route, after the permission and the password,
 * because whether somebody may do a thing at all comes before what a policy says about it.
 *
 * It is on the route and not in the client, so a request made by hand meets the same policy.
 */
final class EnforceGuardrail
{
    public function __construct(
        private readonly GuardrailGate $gate,
        private readonly GuardedRequest $requests,
    ) {}

    public function handle(Request $request, Closure $next, string $operation, ?string $subject = null): Response
    {
        $attempt = $this->requests->attempt($operation, $request, $subject);

        if ($attempt === null) {
            return $next($request);
        }

        [$outcome, $response] = $this->gate->run(
            $attempt,
            static fn (): Response => $next($request),
            static fn (Response $answer): bool => $answer->getStatusCode() < 400,
        );

        return $response === null
            ? GuardrailAnswer::stopped($outcome, $attempt->actor)
            : GuardrailAnswer::advise($response, $outcome);
    }
}
