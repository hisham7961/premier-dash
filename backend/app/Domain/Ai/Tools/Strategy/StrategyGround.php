<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Officer\Duties;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/** Whose strategic center a tool reads, and what a reader has to hold for what it reads. */
final readonly class StrategyGround
{
    public function __construct(private LegalEntityContext $entities, private StrategySwitch $switch) {}

    /** The one company in view. With several of them nothing is read, because it would not say whose it is. */
    public function one(User $reader): LegalEntity
    {
        $open = $this->all($reader);

        return match ($open->count()) {
            0 => throw ToolRefused::noStrategicCenter(),
            1 => $open->first(),
            default => throw ToolRefused::nameOneCompany(),
        };
    }

    /** @return Collection<int, LegalEntity> */
    public function all(User $reader): Collection
    {
        $open = array_filter(
            array_intersect($this->entities->ids(), CompaniesInReach::of($reader)),
            fn (int $id): bool => $this->whyNot($reader, $id) === null,
        );

        return LegalEntity::query()->whereKey($open)->orderBy('id')->get()->toBase();
    }

    /** Why this reader may not ask the assistant about that company, or null. */
    public function whyNot(User $reader, int $company): ?string
    {
        return match (true) {
            CompaniesInReach::whyNot($reader, $company) !== null => CompaniesInReach::whyNot($reader, $company),
            ! $this->switch->isOnFor($company) => StrategySwitch::OFF,
            ! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, $company),
            ! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_USE_AI, $company) => 'not_permitted',
            default => null,
        };
    }

    /**
     * What an answer may rest on, for as far as this reader holds it. Whoever loses one of them later is not
     * shown the answer any more, whatever it was about, because what it says is written in its words.
     *
     * @return list<string>
     */
    public static function mayRestOn(): array
    {
        return array_values(array_unique([
            Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_VIEW_PORTFOLIO, ...Duties::EVERY_FIGURE,
            Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::TARGETS_VIEW, Permissions::SALES_VIEW, Permissions::PURCHASES_VIEW, Permissions::INVENTORY_VIEW, Permissions::LEGAL_VIEW,
        ]));
    }
}
