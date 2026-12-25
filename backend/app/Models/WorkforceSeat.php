<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The desk of an employee or a colleague in one office. One who left keeps the row with the moment they went, so that
 * they find their desk when they come back. Written by `Office\Settlement`.
 */
class WorkforceSeat extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['by_hand' => 'boolean', 'since' => 'immutable_datetime', 'left_at' => 'immutable_datetime', 'deployment_id' => 'integer', 'person_id' => 'integer', 'department_id' => 'integer'];
    }

    /** As they are named in the picture. */
    public function key(): string
    {
        return $this->deployment_id === null ? 'u'.$this->person_id : 'd'.$this->deployment_id;
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<WorkforcePerson, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(WorkforcePerson::class, 'person_id');
    }
}
