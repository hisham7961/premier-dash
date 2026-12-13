<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a mobile build and this backend from disagreeing in silence.
 *
 * The web dashboard ships inside this application, so it is always in step. A phone is not:
 * the owner can be carrying a build from three months ago while the server moved on. If a
 * response shape changes, that old build does not crash — it reads a field that is no longer
 * there, renders a dash, and the owner sees a dashboard that looks fine and is wrong. A wrong
 * figure presented calmly is the worst failure this system has, so the mismatch is made loud.
 *
 * The contract number is bumped only for a change an existing client cannot survive: a field
 * removed or renamed, a type changed, an envelope reshaped. Adding a field does not bump it,
 * because a client that does not know about a field ignores it.
 *
 * A client that sends no contract header is not checked. That covers the dashboard, curl, and
 * anything reading the OpenAPI document, none of which can drift the way a shipped binary can.
 */
final class ApiContract
{
    public const HEADER = 'X-Premier-Contract';

    public function handle(Request $request, Closure $next): Response
    {
        $contract = (int) config('premier.api.contract', 1);
        $oldest = (int) config('premier.api.oldest_supported_client', 1);
        $client = $this->clientContract($request);

        if ($client !== null && $client < $oldest) {
            return $this->mismatch(
                426,
                'client_outdated',
                'This version of the app is too old for this server. Please update it.',
                $contract,
                $oldest,
                $client,
            );
        }

        // The app is newer than the server — the owner updated the phone before the server.
        // It expects fields this build does not send, so it is refused for the same reason.
        if ($client !== null && $client > $contract) {
            return $this->mismatch(
                409,
                'server_outdated',
                'This server is older than the app. The server needs updating.',
                $contract,
                $oldest,
                $client,
            );
        }

        $response = $next($request);
        $response->headers->set(self::HEADER, (string) $contract);

        return $response;
    }

    /**
     * Anything that is not a positive integer is treated as absent rather than as a mismatch:
     * a proxy that mangles a header should not lock the owner out of their own dashboard.
     */
    private function clientContract(Request $request): ?int
    {
        $raw = $request->header(self::HEADER);

        if (! is_string($raw) || preg_match('/^\d{1,6}$/', trim($raw)) !== 1) {
            return null;
        }

        $value = (int) trim($raw);

        return $value > 0 ? $value : null;
    }

    private function mismatch(
        int $status,
        string $error,
        string $message,
        int $contract,
        int $oldest,
        int $client,
    ): Response {
        return response()
            ->json([
                'error' => $error,
                'message' => $message,
                'contract' => [
                    'server' => $contract,
                    'oldest_supported_client' => $oldest,
                    'client' => $client,
                ],
            ], $status)
            ->withHeaders([self::HEADER => (string) $contract]);
    }
}
