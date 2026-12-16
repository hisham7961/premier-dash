<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where incremental synchronisation got to for one model.
 *
 * The cursor is composite — (write_date, odoo_id) — because many Odoo records share a
 * write_date to the second. Ordering by both gives a stable total order, so paging cannot
 * skip or repeat a record at a page boundary.
 */
class SyncCheckpoint extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cursor_write_date' => 'datetime',
            'last_success_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'backfill_complete' => 'boolean',
            'backfill_oldest_date' => 'date',
            'backfill_target_date' => 'date',
            'consecutive_failures' => 'integer',
            'last_failure_kind' => 'string',
            'total_records' => 'integer',
            'interval_seconds' => 'integer',
            'full_import_completed_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * How often this step should run. An administrator's per-checkpoint override wins;
     * otherwise the interval is configured per Odoo model, falling back to the default.
     */
    public function intervalSeconds(): int
    {
        if ($this->interval_seconds) {
            return (int) $this->interval_seconds;
        }

        // Indexed directly rather than through dot notation: the keys are Odoo model
        // names, and config('odoo.intervals.sale.order') would look for intervals.sale.order
        // as a three-level path.
        $intervals = (array) config('odoo.intervals', []);

        return (int) ($intervals[$this->model] ?? $intervals['default'] ?? 600);
    }

    public function ageSeconds(): ?int
    {
        if ($this->last_success_at === null) {
            return null;
        }

        return (int) $this->last_success_at->diffInSeconds(CarbonImmutable::now(), true);
    }

    /**
     * A model is stale once it has gone unsynced for several times its own interval.
     * Stale data is still shown — but it is always labelled, never passed off as live.
     */
    public function isStale(): bool
    {
        $age = $this->ageSeconds();

        if ($age === null) {
            return true;
        }

        return $age > $this->intervalSeconds() * (int) config('odoo.staleness_factor', 3);
    }

    public function isDue(): bool
    {
        $age = $this->ageSeconds();

        return $age === null || $age >= $this->intervalSeconds();
    }
}
