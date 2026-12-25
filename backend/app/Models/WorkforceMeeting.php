<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * People and employees of one office who work one matter out together. Written by `Talk\MeetingDesk` alone. What came
 * of it stands in its items and in the work that was given in it; its minutes are read from there and kept nowhere.
 *
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $opened_at
 * @property ?CarbonImmutable $ended_at
 */
final class WorkforceMeeting extends Model
{
    use KeptInAnOffice;

    /** @var list<string> */
    public const KINDS = ['work', 'review', 'planning'];

    /** An employee wants one. There is none until a person says so. */
    public const ASKED = 'asked';

    public const PLANNED = 'planned';

    public const OPEN = 'open';

    public const ENDED = 'ended';

    public const CALLED_OFF = 'called_off';

    public const DECLINED = 'declined';

    /** @var list<string> */
    public const STATES = [self::ASKED, self::PLANNED, self::OPEN, self::ENDED, self::CALLED_OFF, self::DECLINED];

    /** Nobody did anything in it for long, and nobody ended it. */
    public const WENT_QUIET = 'went_quiet';

    protected $guarded = ['id'];

    protected $attributes = ['agenda' => '[]', 'evidence' => '[]', 'limits' => '{}', 'keeps_words' => false, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'project_id' => 'integer', 'order_id' => 'integer', 'department_id' => 'integer', 'called_by' => 'integer', 'asked_by_deployment_id' => 'integer', 'confirmed_by' => 'integer', 'lock_version' => 'integer',
            'agenda' => 'array', 'evidence' => 'array', 'limits' => 'array', 'keeps_words' => 'boolean',
            'starts_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'last_did_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<WorkforceMeetingPerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(WorkforceMeetingPerson::class, 'meeting_id')->orderBy('id');
    }

    /** @return HasMany<WorkforceMeetingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WorkforceMeetingItem::class, 'meeting_id')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_by')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'asked_by_deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }
}
