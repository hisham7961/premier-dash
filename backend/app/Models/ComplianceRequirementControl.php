<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * That a control answers a requirement, for one legal entity.
 *
 * It says of a named business which control covers what, so it is a record of that business like the
 * two rows it joins, and is held to the same scope.
 */
class ComplianceRequirementControl extends Pivot
{
    use LegalEntityScoped;

    protected $table = 'compliance_requirement_controls';

    public $incrementing = true;

    protected $guarded = ['id'];
}
