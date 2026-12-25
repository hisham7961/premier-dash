<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one version of an employee came to in one month that is over. Only added to, so that a month stays what it was. */
class WorkforceMeasure extends Model
{
    use KeptInAnOffice;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_on' => 'immutable_date', 'until_on' => 'immutable_date', 'numerator' => 'integer', 'denominator' => 'integer', 'sample' => 'integer', 'of_all' => 'integer', 'least_sample' => 'integer', 'extra' => 'array',
            'office_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }
}
