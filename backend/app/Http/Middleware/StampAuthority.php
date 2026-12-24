<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\AuthorityMark;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Says on every signed-in answer, a refusal as well, what its reader may see now: {@see AuthorityMark}.
 *
 * A client that holds another mark reads itself again and draws its menus anew, which is how a role
 * that was changed, a company that was taken back and an engagement that ran out reach a screen that
 * was already open.
 */
final class StampAuthority
{
    public function __construct(private readonly AuthorityMark $mark) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $reader = $request->user();

        if ($reader instanceof User) {
            try {
                $response->headers->set(AuthorityMark::HEADER, $this->mark->of($reader));
            } catch (\Throwable $fault) {
                // The answer itself is good. Its reader hears of a change with the next one.
                report($fault);
            }
        }

        return $response;
    }
}
