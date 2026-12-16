<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One execution of one model's synchronisation, with its counters and outcome.
 */
class SyncJob extends Model
{
    use HasFactory;

    protected $table = 'sync_jobs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'window_start' => 'datetime',
            'window_end' => 'datetime',
            'progress_at' => 'datetime',
            'truncated' => 'boolean',
            'skipped_sample' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(SyncError::class, 'sync_job_id');
    }
}
