<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Scopes\OfficeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An office of the workforce: of one company, or of a group that was named when it was made. Everything an
 * employee does belongs to one. Written by `OfficeDesk`; who may open it is asked of {@see OfficesInReach}.
 */
class WorkforceOffice extends Model
{
    use KeptInAnOffice;

    public const COMPANY = 'company';

    public const GROUP = 'group';

    public const OFF = 'off';

    public const ON = 'on';

    /** Nothing new begins, and what runs ends where it can go on again. */
    public const PAUSED = 'paused';

    /** What runs is broken off as well. */
    public const STOPPED = 'stopped';

    /** @var list<string> */
    public const STATES = [self::OFF, self::ON, self::PAUSED, self::STOPPED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::OFF, 'settings' => '{}'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'state_at' => 'immutable_datetime', 'last_seq' => 'integer', 'companies_count' => 'integer', 'lock_version' => 'integer', 'legal_entity_id' => 'integer'];
    }

    public function officeColumn(): string
    {
        return 'id';
    }

    /** An office with its companies as it stands now, for whoever checks something of it. One question that asks it in several parts reads it once. */
    public static function asItIs(int $id): ?self
    {
        return ReadOnce::of('office as it is '.$id, static fn (): ?self => self::query()->whateverTheOffice()->with('members')->find($id));
    }

    /**
     * Offices that were read a moment ago are at hand for whoever enters each of them after.
     *
     * @param  iterable<self>  $offices  with their members
     */
    public static function ahead(iterable $offices): void
    {
        $read = [];

        foreach ($offices as $one) {
            $read[(int) $one->id] = $one;
        }

        ReadOnce::among('office as it is ', array_keys($read), static fn (array $of): array => array_intersect_key($read, array_flip($of)));
    }

    public function isOfAGroup(): bool
    {
        return $this->kind === self::GROUP;
    }

    /** @return list<int> the companies it is of, in the order of their numbers */
    public function companyIds(): array
    {
        return $this->members->pluck('legal_entity_id')->map(intval(...))->sort()->values()->all();
    }

    /** What it is called. The office of a company has the name of the company. Asked where the company is in reach. */
    public function displayName(string $language): string
    {
        return $this->isOfAGroup() ? (string) $this->getAttribute($language === 'ar' ? 'name_ar' : 'name_en') : (string) $this->legalEntity?->displayName($language);
    }

    /** @return HasMany<WorkforceOfficeMember, $this> whoever has the office in hand may know what it is of */
    public function members(): HasMany
    {
        return $this->hasMany(WorkforceOfficeMember::class, 'office_id')->withoutGlobalScope(OfficeScope::class);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return HasMany<WorkforceDepartment, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(WorkforceDepartment::class, 'office_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<WorkforcePerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(WorkforcePerson::class, 'office_id');
    }

    /** @return HasMany<WorkforceDeployment, $this> */
    public function deployments(): HasMany
    {
        return $this->hasMany(WorkforceDeployment::class, 'office_id');
    }

    /** @return BelongsTo<User, $this> */
    public function stateBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'state_by')->withTrashed();
    }
}
