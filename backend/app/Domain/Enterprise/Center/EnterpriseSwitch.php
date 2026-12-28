<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\SwitchOfACenter;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use App\Domain\Notifications\CentersThatAreOff;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Whether the connectivity center is on: for the installation, and then for each company by itself. It is off until
 * somebody turns it on. Off, every record is kept, nothing is asked anywhere and everything outside goes on as before.
 */
final readonly class EnterpriseSwitch implements CentersThatAreOff, SaysWhetherToRead
{
    /** The code of every refusal because of it. */
    public const OFF = 'off';

    public const STOPPED = 'stopped';

    private SwitchOfACenter $center;

    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private SaysWhatIsStopped $stops)
    {
        $this->center = new SwitchOfACenter('enterprise', $audit);
    }

    public function isOn(): bool
    {
        return $this->center->isOn();
    }

    public function isOff(string $permission): bool
    {
        return str_starts_with($permission, 'enterprise.') && ! $this->isOn();
    }

    /** Whether it can be opened: a company whose work is stopped is on, and what stands of it is read. */
    public function isOnFor(LegalEntity|int $company): bool
    {
        $id = (int) ($company instanceof LegalEntity ? $company->id : $company);

        return $this->among([$id]) === [$id];
    }

    /** Whether work may begin or go on for it: it is on, and nobody stopped it. Asked again at every step. */
    public function worksFor(LegalEntity|int $company): bool
    {
        return $this->whyNot((int) ($company instanceof LegalEntity ? $company->id : $company)) === null;
    }

    public function whyNot(int $company): ?string
    {
        return match (true) {
            ! $this->isOnFor($company) => self::OFF,
            $this->stops->among([$company]) !== [] => self::STOPPED,
            default => null,
        };
    }

    /** @return array{on: bool, since: string|null, by: int|null, reason: string|null} */
    public function center(): array
    {
        return $this->center->told();
    }

    /**
     * Those of these companies it is on for.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public function among(array $companies): array
    {
        if ($companies === [] || ! $this->isOn()) {
            return [];
        }

        sort($companies);

        return ReadOnce::of('the connectivity center is on among '.implode(',', $companies), fn (): array => $this->entities->runUnscoped(static fn (): array => EnterpriseSwitchRow::query()
            ->whereIn('legal_entity_id', $companies)->where('is_on', true)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all()));
    }

    /**
     * The last moment it was turned on for one of these companies. Null where it is on for none of them.
     *
     * @param  list<int>  $companies
     */
    public function turnedOnAt(array $companies): ?CarbonImmutable
    {
        $on = $this->among($companies);

        if ($on === []) {
            return null;
        }

        $since = $this->center()['since'];
        // Whose switch it is stays with the scope: each is asked within its own company.
        $turned = array_map(fn (int $one): ?string => $this->entities->runOnly($one, static fn (): mixed => EnterpriseSwitchRow::query()->where('legal_entity_id', $one)->toBase()->value('turned_at')), $on);

        return max(array_map(static fn (string $one): CarbonImmutable => CarbonImmutable::parse($one), array_filter([$since, ...$turned])) ?: [null]);
    }

    /**
     * Those of these companies whose work is stopped, whether or not the center is on for them.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public function stoppedAmong(array $companies): array
    {
        return $this->stops->among($companies);
    }

    /** Whether there is no company this reader could open it for. */
    public function isOffFor(User $reader): bool
    {
        return ! $this->isOn() || $this->among(CompaniesInReach::of($reader)) === [];
    }

    /**
     * Turn it on or off, for one company or, with none named, for the installation.
     *
     * @return list<string> what stands in the way, in the keys of `enterprise_base.problems`
     */
    public function turn(?LegalEntity $company, bool $on, User $by, ?string $reason = null): array
    {
        if ($company === null) {
            if (! $by->hasPermission(Permissions::ENTERPRISE_ADMINISTER)) {
                return ['not_permitted'];
            }

            $this->center->turn($on, $by, $reason);

            return [];
        }

        if (! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_ADMINISTER, (int) $company->id) || CompaniesInReach::whyNot($by, (int) $company->id) !== null) {
            return ['not_permitted'];
        }

        if ($on && ! $this->isOn()) {
            return ['center_is_off'];
        }

        $this->entities->runOnly((int) $company->id, fn () => DB::transaction(fn () => $this->turnCompany($company, $on, $by, $reason)));

        return [];
    }

    private function turnCompany(LegalEntity $company, bool $on, User $by, ?string $reason): void
    {
        // One that was never turned is off already, by nobody and at no moment.
        if (! $on && EnterpriseSwitchRow::query()->where('legal_entity_id', $company->id)->doesntExist()) {
            return;
        }

        EnterpriseSwitchRow::query()->createOrFirst(['legal_entity_id' => $company->id], ['is_on' => false]);
        $row = EnterpriseSwitchRow::query()->where('legal_entity_id', $company->id)->lockForUpdate()->firstOrFail();

        if ($row->is_on === $on) {
            return;
        }

        $row->forceFill(['is_on' => $on, 'turned_at' => now(), 'turned_by' => $by->id, 'turned_because' => $reason])->save();
        $this->audit->log($on ? 'enterprise.company.turned_on' : 'enterprise.company.turned_off', $row, actor: $by);
    }
}
