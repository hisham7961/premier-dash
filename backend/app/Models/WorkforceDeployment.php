<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Staff\WorksToday;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An employee in one office, with its manager, its reviewer, the person who answers for it, its level and the
 * version it works by. Written by `StaffDesk`.
 */
class WorkforceDeployment extends Model
{
    use KeptInAnOffice;

    public const DRAFT = 'draft';

    public const TESTING = 'testing';

    public const IN_REVIEW = 'in_review';

    public const APPROVED = 'approved';

    public const ACTIVE = 'active';

    /** At work only for what its passed tests cover. */
    public const LIMITED = 'limited';

    public const SUSPENDED = 'suspended';

    public const RETIRED = 'retired';

    /** @var list<string> */
    public const STATES = [self::DRAFT, self::TESTING, self::IN_REVIEW, self::APPROVED, self::ACTIVE, self::LIMITED, self::SUSPENDED, self::RETIRED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::DRAFT, 'level' => 1, 'at_once' => 1];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'begun_from' => 'array', 'employee_id' => 'integer', 'level' => 'integer', 'at_once' => 'integer', 'lock_version' => 'integer', 'state_at' => 'immutable_datetime', 'from_on' => 'immutable_date', 'until_on' => 'immutable_date', 'person_allows' => 'array', 'person_allowed_at' => 'immutable_datetime'];
    }

    /** What a personal assistant needs to be spoken with at all. It reads no figure and no record of a company with these. */
    public const TO_BE_SPOKEN_WITH = [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI, Permissions::AI_USE];

    public function isPersonal(): bool
    {
        return $this->person_allows !== null;
    }

    /**
     * Of some rights those it may use. A personal assistant uses only what its person ticked, whatever its version
     * names and whatever it was lent.
     *
     * @param  list<string>  $rights
     * @return list<string>
     */
    public function allowed(array $rights): array
    {
        return $this->person_allows === null ? $rights : array_values(array_intersect($rights, [...$this->person_allows, ...self::TO_BE_SPOKEN_WITH]));
    }

    /**
     * Who is told of them: of a personal assistant only its person, of the others whoever is in the office.
     *
     * @param  Builder<static>  $employees
     * @return Builder<static>
     */
    public function scopeSeenBy(Builder $employees, User $reader): Builder
    {
        return $employees->where(static fn (Builder $any): Builder => $any->whereNull($any->qualifyColumn('person_allows'))
            ->orWhereHas('employee', static fn (Builder $its): Builder => $its->where('for_user_id', $reader->id)));
    }

    /** Whether somebody set it to work. That it works today as well is asked with {@see isAtWork()}. */
    public function isSetToWork(): bool
    {
        return in_array($this->state, [self::ACTIVE, self::LIMITED], true);
    }

    /**
     * Whether it works today: set to work, within its days, with somebody who answers for it. What a limited one may
     * take on is asked of its tests.
     */
    public function isAtWork(): bool
    {
        return $this->isSetToWork() && app(WorksToday::class)->whyNot($this) === [];
    }

    /** @return BelongsTo<WorkforceEmployee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(WorkforceEmployee::class, 'employee_id');
    }

    /** @return BelongsTo<WorkforceDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class, 'department_id');
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> the version in force */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }

    /** @return HasMany<WorkforceDeploymentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkforceDeploymentVersion::class, 'deployment_id')->orderByDesc('number');
    }

    /** @return BelongsTo<User, $this> */
    public function managerPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id')->withTrashed();
    }

    /** @return BelongsTo<self, $this> */
    public function managerEmployee(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewerPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id')->withTrashed();
    }

    /** @return BelongsTo<self, $this> */
    public function reviewerEmployee(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reviewer_deployment_id');
    }

    /** @return BelongsTo<User, $this> who answers for what it does */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id')->withTrashed();
    }

    /** @return HasMany<WorkforceOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(WorkforceOrder::class, 'deployment_id');
    }
}
