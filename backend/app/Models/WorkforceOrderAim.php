<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a piece of work was for at one time, by its number. Only added to, and written by `OrderBoard`. */
class WorkforceOrderAim extends Model
{
    use KeptInAnOffice;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input' => 'array', 'expects' => 'array', 'sources' => 'array', 'limits' => 'array', 'due_on' => 'immutable_date', 'created_at' => 'immutable_datetime', 'office_id' => 'integer', 'number' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'by_deployment_id');
    }
}
