<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Http\Support\StrategyDoor;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every address about several companies of the strategic center, `strategy/group/…`.
 *
 * The companies are asked for by name, `?entities=3,7` or `?entities=all`, and never taken from what was
 * chosen elsewhere. One the reader may not know of is not there. One they hold in part, or for which the
 * center is off, is left out, and {@see GroupInView} says which and why.
 */
final readonly class EnterStrategyGroup
{
    public function __construct(private StrategyDoor $door, private StrategySwitch $switch, private GroupInView $group) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reader = $request->user();

        if (! $reader instanceof User) {
            throw new AuthenticationException;
        }

        foreach ([Permissions::STRATEGY_VIEW_PORTFOLIO, Permissions::REPORTS_VIEW_COMBINED] as $permission) {
            if (! $reader->hasPermission($permission)) {
                throw MissingPermission::of($permission, $reader);
            }
        }

        $asked = self::asked($request, $reader);

        if ($asked === []) {
            return StrategyDoor::closed('name_the_companies', 422);
        }

        $why = [];

        foreach ($asked as $id) {
            $why[$id] = CompaniesInReach::whyNot($reader, $id);

            if ($why[$id] === CompaniesInReach::NOT_THERE) {
                throw (new ModelNotFoundException)->setModel(LegalEntity::class, [$id]);
            }
        }

        $open = $this->switch->among(array_keys(array_filter($why, is_null(...))));
        $why = array_map(static fn (?string $one): string => $one ?? StrategySwitch::OFF, array_diff_key($why, array_flip($open)));

        if ($open === []) {
            return StrategyDoor::closed(in_array(StrategySwitch::OFF, $why, true) ? StrategySwitch::OFF : CompaniesInReach::PART_OF_THE_BOOKS);
        }

        // Named while all of them are in scope, and out of it before anything is read of them.
        $this->door->narrowTo($reader, $asked);
        $named = LegalEntity::query()->whereKey($asked)->orderBy('id')->get()->keyBy('id');
        $this->door->narrowTo($reader, $open);

        $this->group->companies = $named->only($open)->values();
        $this->group->leftOut = array_map(static fn (int $id): array => ['company' => $named[$id], 'why' => $why[$id]], array_keys($why));

        return $next($request);
    }

    /** @return list<int> */
    private static function asked(Request $request, User $reader): array
    {
        $raw = $request->query('entities');

        if (is_string($raw) && strtolower(trim($raw)) === 'all') {
            return LegalEntityContext::grantedTo($reader);
        }

        $numbers = array_map(static fn (mixed $one): int => is_scalar($one) ? (int) $one : 0, is_array($raw) ? $raw : explode(',', (string) $raw));

        return array_values(array_unique(array_filter($numbers, static fn (int $one): bool => $one > 0)));
    }
}
