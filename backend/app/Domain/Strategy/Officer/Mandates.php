<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerMandate;
use App\Models\User;

/** The mandate that holds for a company today, and whether the officer may go by it. */
final readonly class Mandates
{
    public function __construct(private EntityClock $clock) {}

    public function of(int $companyId): MandateToday
    {
        $approved = StrategyOfficerMandate::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerMandate::IN_FORCE)->first();

        if ($approved === null) {
            return new MandateToday(Terms::usual(), null, false);
        }

        $today = $this->clock->today(LegalEntity::query()->findOrFail($companyId))->toDateString();

        return new MandateToday($approved->terms(), $approved, $approved->until !== null && $approved->until->toDateString() < $today);
    }

    /** Whether the company lets this be done now without asking anybody. What only waits for a yes is not done. */
    public function letsAlone(int $companyId, string $duty): bool
    {
        return $this->of($companyId)->modeOf($duty) === Terms::ALONE;
    }

    /**
     * Who hears what waits. A name on a mandate opens nothing: whoever lost the right hears no more.
     *
     * @return list<User>
     */
    public static function whoHears(int $companyId, Terms $terms): array
    {
        $holds = static fn (User $one, string $permission): bool => $one->is_active && CompanyAuthority::holdsForEntity($one, $permission, $companyId);
        $named = $terms->hears === [] ? [] : User::query()->with(['role.permissions', 'permissionOverrides'])->whereKey($terms->hears)->orderBy('id')->get()->filter(static fn (User $one): bool => $holds($one, Permissions::STRATEGY_VIEW))->values()->all();

        return $named !== [] ? $named : CompanyAuthority::peopleHoldingAt(Permissions::STRATEGY_ADMINISTER, Book::ofEntity($companyId))
            ->filter(static fn (User $one): bool => $holds($one, Permissions::STRATEGY_ADMINISTER))->sortBy('id')->values()->all();
    }
}
