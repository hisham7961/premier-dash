<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One file of a taxonomy, kept as it was published. */
class LegalTaxonomyFile extends Model
{
    public const SCHEMA = 'schema';

    public const CALCULATION = 'calculation';

    public const ROLES = [self::SCHEMA, self::CALCULATION, 'presentation', 'label', 'definition', 'reference'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
