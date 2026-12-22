<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\GroupView;
use App\Domain\Access\LegalEntityContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the legal-entity scope once per request, immediately after the company one.
 *
 * Two middlewares rather than one because the two scopes answer different questions and a request
 * can narrow them independently: `?companies=3` is about whose books, `?entities=7` is about whose
 * legal person. They are not interchangeable — one legal entity can hold two companies, and a
 * standalone entity holds none — so collapsing them would mean one of the two cases §5 requires
 * stops working.
 *
 * Ordering is load-bearing, in both lists, for the reason recorded in `bootstrap/app.php` about
 * `ResolveCompanyContext`: route model binding resolves `/legal/entities/{entity}` by running a
 * query, every legal model carries `LegalEntityScope`, and that scope fails closed to `1 = 0`
 * until the scope has been resolved. Registered after the company one in the priority list, so the
 * company scope this one derives from is already resolved when it runs.
 *
 * **This middleware answers a request; it never stores a choice.** The same rule the owner set for
 * company scope on 2026-12-19, for the same reason: a read naming `entities` is answered for
 * exactly those entities and leaves the reader's other tabs alone. Nothing here writes a
 * preference, and the Legal Center's own selector — M3, with the rest of §3's shell — will be a
 * route of its own that does.
 *
 * `?entities=` accepts ids or `all`. `all` and a list of more than one are a group view, which is
 * its own authority: the same `reports.view_combined` that combining companies costs, because it is
 * the same question. It is refused and not narrowed, with the code a client already falls back on,
 * and {@see GroupView} writes down each one that was taken.
 */
class ResolveLegalEntityContext
{
    public function __construct(
        private readonly LegalEntityContext $context,
        private readonly GroupView $group,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        if (! $request->has('entities')) {
            $this->context->resolve($user);

            return $this->group->recording($request, $next($request));
        }

        $raw = $request->input('entities');

        if (is_string($raw) && strtolower(trim($raw)) === 'all') {
            $this->group->allow($user);

            // Everything this reader may reach, and nothing past it: `resolveAll()` takes the
            // grant itself as the scope, so for a reader with no grants it is still empty.
            $this->context->resolveAll($user);

            return $this->group->recording($request, $next($request));
        }

        $values = is_array($raw) ? $raw : explode(',', (string) $raw);

        $requested = array_values(array_unique(array_filter(
            array_map(static fn ($v) => (int) trim((string) $v), $values),
            static fn (int $v) => $v > 0,
        )));

        // An `entities` parameter that parsed to nothing — `?entities=0`, `?entities=abc` — must
        // not fall through to the default scope. The caller asked a question about a set of
        // entities; the honest answer to a set that contains none of them is none, not "here is
        // everything you would have seen anyway". `resolve()` reads an empty array as the default,
        // so the empty case is sent explicitly as a scope of nothing.
        if (count($requested) > 1) {
            $this->group->allow($user);
        }

        $requested === []
            ? $this->context->resolve($user, [-1])
            : $this->context->resolve($user, $requested);

        return $this->group->recording($request, $next($request));
    }
}
