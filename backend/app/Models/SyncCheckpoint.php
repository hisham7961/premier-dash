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

    /**
     * The account's cadence floor, once read.
     *
     * `isStale()` calls `intervalSeconds()`, and callers often call both, so without this a
     * checkpoint whose connection was not handed to it would fetch the same row twice.
     */
    private ?int $floor = null;

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * How often this step should run.
     *
     * Three things can have an opinion, and they are not all the same kind of opinion:
     *
     *  1. The **per-checkpoint override**, `interval_seconds`. The most specific statement
     *     there is — this model, on this account, at this cadence — so it wins outright.
     *  2. The **per-model interval** from `config/odoo.php`, 60 seconds for `sale.order` up to
     *     600 for product data. This is the shape of the data, not a property of any account.
     *  3. The account's **floor**, `min_sync_interval_seconds`. "Never check this account more
     *     often than this." A floor rather than a replacement, because replacing the per-model
     *     intervals with one number would either slow the hot models to the speed of the slow
     *     ones or poll all 29 of them at the speed of the fastest.
     *
     * So: the override if there is one, otherwise the per-model interval raised to the
     * account's floor.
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

        $interval = (int) ($intervals[$this->model] ?? $intervals['default'] ?? 600);

        return max($interval, $this->connectionFloor());
    }

    /**
     * The slowest cadence this account has asked for, or nothing.
     *
     * Read off the already-loaded relation where there is one, so a status page listing every
     * checkpoint does not fetch the same connection once per row.
     */
    private function connectionFloor(): int
    {
        if ($this->floor !== null) {
            return $this->floor;
        }

        $connection = $this->relationLoaded('connection')
            ? $this->getRelation('connection')
            : $this->connection()->first();

        return $this->floor = (int) ($connection?->min_sync_interval_seconds ?? 0);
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
