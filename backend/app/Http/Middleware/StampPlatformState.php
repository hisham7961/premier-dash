<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Platform\PlatformState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the platform's state version on every API response — V4-OPS.
 *
 * This is how the apps and the websites hear what the dashboard changes, and the mechanism is the
 * point. A client that is being used at all makes requests; each answer tells it the current state
 * version; a client whose number has moved refetches only the area that moved. No polling, no
 * websocket, no extra request when nothing has changed.
 *
 * ## Why a header and not the body
 *
 * The body of every response belongs to the endpoint that wrote it, and threading a version field
 * through three hundred JSON shapes would mean three hundred chances to forget one — and the one
 * forgotten is on the endpoint a client happens to call most. A header is outside the payload, so
 * it is on every response including the ones that are errors, and a client reading it needs to know
 * nothing about what it asked for.
 *
 * ## It never fails the request
 *
 * The stamp is cached and cheap, but it reads the database on a miss. If that read fails, the
 * response goes out without the header rather than becoming a 500 — the client then simply does not
 * learn about a change until its next request, which is the mild failure. A middleware that could
 * turn a working endpoint into an error because a version could not be computed would be a worse
 * bargain than the feature is worth.
 */
final class StampPlatformState
{
    public function __construct(private readonly PlatformState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        try {
            $response->headers->set(PlatformState::HEADER, $this->state->version());
        } catch (\Throwable) {
            /*
             * Silent. A client that does not learn about a change until its next request is a mild
             * failure; a working endpoint turned into a 500 because a version could not be computed
             * is not.
             */
        }

        return $response;
    }
}
