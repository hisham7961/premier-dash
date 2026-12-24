<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Http\Support\StrategyDoor;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every address about one company of the strategic center, `strategy/companies/{entity}/…`.
 *
 * In this order: a company the reader may not know of is not there, whoever may not open the center is
 * told that, whoever holds only part of its books is told why it is closed to them, and last that the
 * center is off for it. Behind it exactly one company is in scope.
 *
 * It runs ahead of route binding, which then finds the records of this company alone.
 */
final readonly class EnterStrategyCompany
{
    /** For the addresses that turn the center on, which are asked while it is off. */
    public const WHILE_OFF = 'while_off';

    public function __construct(private StrategyDoor $door, private StrategySwitch $switch) {}

    public function handle(Request $request, Closure $next, ?string $evenIf = null): Response
    {
        $reader = $request->user();
        $id = (int) $request->route('entity');
        $why = $reader instanceof User ? CompaniesInReach::whyNot($reader, $id) : CompaniesInReach::NOT_THERE;

        if ($why === CompaniesInReach::NOT_THERE) {
            throw (new ModelNotFoundException)->setModel(LegalEntity::class, [$id]);
        }

        if (! $reader->hasPermission(Permissions::STRATEGY_VIEW)) {
            throw MissingPermission::of(Permissions::STRATEGY_VIEW, $reader);
        }

        if ($why !== null) {
            return StrategyDoor::closed($why);
        }

        if ($evenIf !== self::WHILE_OFF && ! $this->switch->isOnFor($id)) {
            return StrategyDoor::closed(StrategySwitch::OFF);
        }

        $this->door->narrowTo($reader, [$id]);

        return $next($request);
    }
}
