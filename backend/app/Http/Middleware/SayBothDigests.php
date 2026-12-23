<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Approvals\DifferingDigests;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts both fingerprints beside a refusal to act on an approval that was given for something else.
 *
 * Here and not at each address that acts on one, because the one forgotten would be the one where somebody
 * is told that what they approved is not what is there, and is shown neither. An address that has already
 * said which two differ is left as it is.
 */
final readonly class SayBothDigests
{
    public function __construct(private DifferingDigests $differing) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->differing->forget();

        /** @var Response $response */
        $response = $next($request);

        if ($response instanceof JsonResponse && $response->isClientError() && ($both = $this->differing->both()) !== null) {
            $said = $response->getData();

            if (is_object($said) && ($said->problems ?? []) !== [] && ! isset($said->digests)) {
                $said->digests = $both;
                $response->setData($said);
            }
        }

        return $response;
    }
}
