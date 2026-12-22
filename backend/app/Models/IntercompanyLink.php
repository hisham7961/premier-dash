<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Two documents a person says are one transaction, seen from each side.
 */
class IntercompanyLink extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];
}
