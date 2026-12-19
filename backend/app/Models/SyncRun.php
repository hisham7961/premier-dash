<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One synchronisation cycle across many steps, as the owner (or the scheduler) asked for it.
 *
 * Exists so the control centre can say what is running right now and refuse to start a
 * second run on top of it. A run that stops sending heartbeats (a killed worker, a lost
 * chain) is treated as abandoned after {@see self::STALE_AFTER_MINUTES}, so a crash never
 * locks the owner out of syncing.
 */
class SyncRun extends Model
{
    public const STALE_AFTER_MINUTES = 45;

    public const ACTIVE = ['queued', 'running'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(SyncJob::class);
    }

    /**
     * The run currently holding the connection, if any. Stale runs are closed as abandoned
     * on the way, so they stop blocking.
     */
    public static function active(int $connectionId): ?self
    {
        $cutoff = CarbonImmutable::now()->subMinutes(self::STALE_AFTER_MINUTES);

        self::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('status', self::ACTIVE)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereNotNull('heartbeat_at')->where('heartbeat_at', '<', $cutoff))
                ->orWhere(fn (Builder $q) => $q->whereNull('heartbeat_at')->where('created_at', '<', $cutoff)))
            ->update(['status' => 'abandoned', 'finished_at' => CarbonImmutable::now()]);

        return self::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('status', self::ACTIVE)
            ->latest('id')
            ->first();
    }

    public function beat(?string $currentStep = null): void
    {
        $values = ['heartbeat_at' => CarbonImmutable::now()];

        if ($this->status === 'queued') {
            $values['status'] = 'running';
            $values['started_at'] = $this->started_at ?? CarbonImmutable::now();
        }

        if ($currentStep !== null) {
            $values['current_step'] = $currentStep;
        }

        $this->forceFill($values)->save();
    }
}
