<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
                'إصدار التطبيق أقدم مما يقبله هذا الخادم. حدّث التطبيق.',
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
                'هذا الخادم أقدم من التطبيق ويحتاج إلى تحديث.',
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
     * The contract the client claims, read from however the header arrived.
     *
     * A header can reach here more than once, and a proxy in front of this application folds
     * repeats into one comma-separated value: `X-Premier-Contract: 1, 1`. Reading that as a
     * single integer failed, which meant the request went through unchecked — so a genuinely
     * outdated build was served in full, quietly, purely because something on the way added
     * the header a second time. Every piece is read; if they agree, that is the answer.
     *
     * Anything still unreadable is treated as absent rather than as a mismatch, and said so
     * in the log. The policy is deliberate: a request with no header is not checked at all
     * (the web dashboard, curl and anything reading the OpenAPI document send none), so
     * refusing a mangled one would lock the owner out of their own dashboard over a proxy's
     * behaviour while a client that simply omitted the header sailed past. The phone does not
     * rely on this alone — it compares the contract on every response against its own.
     */
    private function clientContract(Request $request): ?int
    {
        $pieces = [];

        foreach ($request->headers->all(self::HEADER) as $value) {
            foreach (explode(',', (string) $value) as $piece) {
                $piece = trim($piece);

                if ($piece !== '') {
                    $pieces[] = $piece;
                }
            }
        }

        if ($pieces === []) {
            return null;
        }

        $claimed = [];

        foreach ($pieces as $piece) {
            if (preg_match('/^\d{1,9}$/', $piece) !== 1) {
                return $this->unreadable($request, 'not a number', $pieces);
            }

            $claimed[(int) $piece] = true;
        }

        if (count($claimed) > 1) {
            // Two different numbers in one request: there is no honest answer to "which build
            // is this", so it is read as absent.
            return $this->unreadable($request, 'disagreeing values', $pieces);
        }

        $value = (int) array_key_first($claimed);

        return $value > 0 ? $value : $this->unreadable($request, 'not a contract number', $pieces);
    }

    /**
     * @param  list<string>  $pieces
     */
    private function unreadable(Request $request, string $why, array $pieces): null
    {
        // Logged because the consequence is that the compatibility check did not run, and a
        // check that silently did not run is the one thing worse than one that refused.
        Log::warning('api.contract_header_unreadable', [
            'reason' => $why,
            // The header's own values, truncated: they are a version number, not a secret,
            // and without them there is no way to tell which proxy is doing this.
            'values' => array_map(static fn (string $p): string => mb_substr($p, 0, 32), array_slice($pieces, 0, 4)),
            'path' => $request->path(),
        ]);

        return null;
    }

    private function mismatch(
        int $status,
        string $error,
        string $message,
        string $arabic,
        int $contract,
        int $oldest,
        int $client,
    ): Response {
        return response()
            ->json([
                'error' => $error,
                'message' => $message,
                'message_ar' => $arabic,
                'contract' => [
                    'server' => $contract,
                    'oldest_supported_client' => $oldest,
                    'client' => $client,
                ],
            ], $status)
            ->withHeaders([self::HEADER => (string) $contract]);
    }
}
