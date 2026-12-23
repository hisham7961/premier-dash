<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One file of the schema an authority published for its layout, kept as it was published. */
class LegalFormLayoutFile extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
