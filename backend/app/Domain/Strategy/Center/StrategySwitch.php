<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether the center is on: for the installation, and then for each company by itself. It is off until
 * somebody turns it on, and turning it off again keeps every record.
 */
final readonly class StrategySwitch
{
    /** The code of every refusal because of it. */
    public const OFF = 'strategy_is_off';

    private const SETTING = 'strategy.center';

    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities) {}

    public function isOn(): bool
    {
        return ($this->center()['on'] ?? false) === true;
    }

    public function isOnFor(LegalEntity|int $company): bool
    {
        return $this->isOn() && $this->rowOf($company)?->is_on === true;
    }

    /** Whether work nobody asked for may be done for it: it is on, and nobody has paused it. */
    public function worksFor(LegalEntity|int $company): bool
    {
        return $this->isOnFor($company) && $this->rowOf($company)?->rests() === false;
    }

    /** @return array{on: bool, since: string|null, by: int|null, reason: string|null} */
    public function center(): array
    {
        return AppSetting::get(self::SETTING) ?? ['on' => false, 'since' => null, 'by' => null, 'reason' => null];
    }

    /**
     * Those of these companies it is on for.
     *
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    public function among(array $entityIds): array
    {
        return ! $this->isOn() || $entityIds === [] ? [] : $this->entities->runUnscoped(static fn (): array => StrategyCompany::query()
            ->whereIn('legal_entity_id', $entityIds)->where('is_on', true)->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')->map(intval(...))->all());
    }

    /** Whether there is no company this reader could open the center for, as far as the switch goes. */
    public function isOffFor(User $reader): bool
    {
        return ! $this->isOn() || $this->among(CompaniesInReach::of($reader)) === [];
    }

    /**
     * Turn it on or off, for one company or, with none named, for the installation.
     *
     * @return list<string> what stands in the way, in the keys of `strategy_core.problems`
     */
    public function turn(?LegalEntity $company, bool $on, User $by, ?string $reason = null): array
    {
        if (! ($company === null ? $by->hasPermission(Permissions::STRATEGY_ADMINISTER) : CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, (int) $company->id))
            || ($company !== null && CompaniesInReach::whyNot($by, (int) $company->id) !== null)) {
            return ['not_permitted'];
        }

        if ($company !== null && $on && ! $this->isOn()) {
            return ['center_is_off'];
        }

        DB::transaction(fn () => $company === null
            ? $this->turnCenter($on, $by, $reason)
            : $this->entities->runOnly((int) $company->id, fn () => $this->turnCompany($company, $on, $by, $reason)));

        return [];
    }

    private function turnCenter(bool $on, User $by, ?string $reason): void
    {
        // Two at once settle it one after the other, and the second one changes nothing.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::SETTING]);

        if ($this->isOn() === $on) {
            return;
        }

        AppSetting::set(self::SETTING, ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $by->id, 'reason' => $reason], 'strategy', userId: (int) $by->id);
        $this->audit->log($on ? 'strategy.center.turned_on' : 'strategy.center.turned_off', actor: $by);
    }

    private function turnCompany(LegalEntity $company, bool $on, User $by, ?string $reason): void
    {
        StrategyCompany::query()->createOrFirst(['legal_entity_id' => $company->id], ['is_on' => false]);
        $row = StrategyCompany::query()->where('legal_entity_id', $company->id)->lockForUpdate()->firstOrFail();

        if ($row->is_on === $on) {
            return;
        }

        $row->forceFill(['is_on' => $on, 'turned_at' => now(), 'turned_by' => $by->id, 'turned_because' => $reason])->save();
        $this->audit->log($on ? 'strategy.company.turned_on' : 'strategy.company.turned_off', $row, actor: $by);
    }

    /** Asked about a company by whoever knows it already, in a request as in unattended work. */
    private function rowOf(LegalEntity|int $company): ?StrategyCompany
    {
        $id = (int) ($company instanceof LegalEntity ? $company->id : $company);

        return $this->entities->runOnly($id, static fn (): ?StrategyCompany => StrategyCompany::query()->where('legal_entity_id', $id)->first());
    }
}
