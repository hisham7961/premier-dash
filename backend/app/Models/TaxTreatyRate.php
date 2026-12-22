<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The most a treaty article lets the paying country withhold, and what has to be true first.
 */
class TaxTreatyRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_percent' => 'decimal:4',
            'minimum_shareholding_percent' => 'decimal:4',
            'requires_beneficial_owner' => 'boolean',
        ];
    }
}
