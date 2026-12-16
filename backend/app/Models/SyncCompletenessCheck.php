<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line of a read-only source-to-mirror verification: a step, optionally one company,
 * what Odoo counts for the equivalent domain and what the mirror holds.
 */
class SyncCompletenessCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'missing_sample' => 'array',
            'unexpected_sample' => 'array',
            'ids_compared' => 'boolean',
            'source_count' => 'integer',
            'local_count' => 'integer',
            'demo_count' => 'integer',
            'missing_count' => 'integer',
            'unexpected_count' => 'integer',
            'checked_at' => 'datetime',
        ];
    }
}
