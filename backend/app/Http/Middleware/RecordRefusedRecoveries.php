<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\Recovery\RecoveryTrail;
use App\Models\AccountRecovery;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts every attempt at a recovery that was turned away on the audit trail, whoever turned it away: a
 * permission, a confirmation that was missing or old, a limit, or the recovery itself.
 *
 * Here and not at each of those, because an attempt that is stopped before it reaches the code that
 * keeps the trail is the one worth reading about. It runs behind authentication and ahead of the
 * limits. A form that was filled in wrongly is not an attempt, and is left out.
 */
final class RecordRefusedRecoveries
{
    /** Where a route with no session says whose recovery it turned out to be. */
    private const ABOUT = 'recovery.about';

    public function __construct(private readonly RecoveryTrail $trail) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->isClientError()) {
            $this->record($request, $response);
        }

        return $response;
    }

    public static function itIsAbout(Request $request, AccountRecovery|User|null $about): void
    {
        $request->attributes->set(self::ABOUT, $about);
    }

    private function record(Request $request, Response $response): void
    {
        $said = $response instanceof JsonResponse ? (array) $response->getData(true) : [];

        if (($said['error'] ?? null) === 'validation_failed') {
            return;
        }

        $by = $request->user();
        $step = Str::afterLast((string) $request->route()?->getName(), '.');

        // Once an hour for one person or address: whoever meets a limit can go on meeting it, and the
        // trail is not theirs to fill.
        if ($response->getStatusCode() === 429
            && ! Cache::add('recovery-limit-met:'.($by?->getAuthIdentifier() ?? $request->ip()).':'.$step, true, 3600)) {
            return;
        }

        [$held, $recoveryId] = self::about($request);

        $this->trail->turnedAway(
            $step,
            $by instanceof User ? $by : null,
            $held,
            $recoveryId,
            $response->getStatusCode(),
            array_values(array_filter([...(array) ($said['problems'] ?? []), $said['error'] ?? null], is_string(...))),
        );
    }

    /** @return array{0: User|null, 1: int|null} */
    private static function about(Request $request): array
    {
        $about = $request->attributes->get(self::ABOUT) ?? $request->route('recovery');

        // A limit answers before the number in the address has been looked up.
        if (is_numeric($about)) {
            $about = AccountRecovery::query()->find((int) $about);
        }

        if ($about instanceof AccountRecovery) {
            return [$about->user, (int) $about->id];
        }

        if ($about instanceof User) {
            return [$about, null];
        }

        $named = $request->user() === null ? null : $request->input('user_id');

        return [is_numeric($named) ? User::query()->withTrashed()->find((int) $named) : null, null];
    }
}
