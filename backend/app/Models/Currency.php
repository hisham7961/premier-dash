<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Mirror of res.currency. decimal_places drives every rounding decision (KWD/BHD/OMR = 3).
 */
class Currency extends Model
{
    use HasFactory;

    protected $table = 'currencies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'decimal_places' => 'integer',
            'rounding' => 'decimal:10',
            'synced_at' => 'datetime',
        ];
    }
}
