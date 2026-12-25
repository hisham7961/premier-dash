<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\EmployeeScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An employee of the organisation: its name, its face and its title. What it does, for whom and with which rights
 * is with {@see WorkforceDeployment}. Written by `StaffDesk`.
 */
#[ScopedBy([EmployeeScope::class])]
class WorkforceEmployee extends Model
{
    /** Of one company, a specialist of several offices, of a group, or the assistant of one person. */
    public const DEDICATED = 'dedicated';

    public const SHARED = 'shared';

    public const GROUP = 'group';

    public const PERSONAL = 'personal';

    /** @var list<string> */
    public const KINDS = [self::DEDICATED, self::SHARED, self::GROUP, self::PERSONAL];

    protected $guarded = ['id'];

    protected $attributes = ['look' => '{}'];

    protected function casts(): array
    {
        return ['look' => 'array', 'retired_at' => 'immutable_datetime', 'home_office_id' => 'integer', 'for_user_id' => 'integer', 'template_version' => 'integer'];
    }

    public function displayName(string $language): string
    {
        return (string) ($language === 'ar' ? $this->name_ar : $this->name_en);
    }

    /**
     * Past the office in scope: for the pool a shared one is chosen from, after the right to staff was asked.
     *
     * @param  Builder<self>  $employees
     * @return Builder<self>
     */
    public function scopeWhateverTheOffice(Builder $employees): Builder
    {
        return $employees->withoutGlobalScope(EmployeeScope::class);
    }

    /** @return HasMany<WorkforceDeployment, $this> those in the offices in scope, and no others */
    public function deployments(): HasMany
    {
        return $this->hasMany(WorkforceDeployment::class, 'employee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assistantOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'for_user_id')->withTrashed();
    }
}
