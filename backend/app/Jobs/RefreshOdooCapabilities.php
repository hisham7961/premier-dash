<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Support\Redactor;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Re-read the field map of every supported model (fields_get plus a zero-row search_count).
 *
 * Read-only, like everything the sync does. A model Odoo could not be asked about keeps its
 * previous map; the sync step for it then fails visibly rather than guessing.
 */
class RefreshOdooCapabilities implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly int $connectionId,
        public readonly ?int $syncRunId = null,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    public function uniqueId(): string
    {
        return "capabilities:{$this->connectionId}";
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);
        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($connection === null || ! $connection->is_active) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            return;
        }

        $discovery = new CapabilityDiscovery(app(ProviderFactory::class)->for($connection), $connection);
        $models = array_keys(ModelRegistry::all());
        $failed = 0;

        $run?->forceFill(['steps_total' => count($models)])->save();

        foreach ($models as $model) {
            $run?->beat($model);

            try {
                $discovery->discover($model);
            } catch (OdooException $e) {
                $failed++;
                Log::channel('odoo')->warning('capabilities.refresh_failed', [
                    'model' => $model,
                    'error' => Redactor::string($e->getMessage()),
                ]);
            }

            $run?->increment('steps_done');
        }

        // The subscription candidates were among those models, so what they answered is now
        // known: record the conclusion on the account while it is (V3 §17).
        app(SubscriptionSource::class)->record($connection);

        $run?->forceFill([
            'status' => $failed === 0 ? 'succeeded' : ($failed >= count($models) ? 'failed' : 'partial'),
            'steps_failed' => $failed,
            'current_step' => null,
            'finished_at' => now(),
        ])->save();
    }
}
