<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * How current the figures are, and where they came from.
 *
 * Every analytics response carries this. The dashboard's "last updated" line renders it
 * directly, so the owner never has to guess whether a number is live, an hour old, or
 * frozen because synchronisation is failing.
 *
 * `demo` is part of the contract, not an afterthought: while the mock provider is serving,
 * every response says so and the interface shows a Demo Data badge.
 */
final class Freshness implements JsonSerializable
{
    public const FRESH = 'fresh';

    public const STALE = 'stale';

    public const FAILING = 'failing';

    public const NEVER_SYNCED = 'never_synced';

    private function __construct(
        public readonly string $state,
        public readonly ?CarbonImmutable $dataAsOf,
        public readonly bool $demo,
        /** @var list<string> */
        public readonly array $staleModels,
        /** @var list<string> */
        public readonly array $failingModels,
        public readonly ?int $nextSyncInSeconds,
    ) {}

    /**
     * Build the freshness state for a set of registry steps.
     *
     * `data_as_of` is the OLDEST successful sync among the steps a figure depends on, not
     * the newest: a dashboard card built from sales and invoices is only as current as
     * whichever of the two last succeeded. Reporting the newest would overstate it.
     *
     * @param  list<string>  $stepKeys
     */
    public static function forSteps(
        array $stepKeys,
        OdooConnection $connection,
        OdooProvider $provider,
    ): self {
        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('step_key', $stepKeys)
            ->get();

        if ($checkpoints->isEmpty() || $checkpoints->every(fn (SyncCheckpoint $c) => $c->last_success_at === null)) {
            return new self(self::NEVER_SYNCED, null, $provider->isDemo(), $stepKeys, [], null);
        }

        $oldest = null;
        $stale = [];
        $failing = [];
        $soonest = null;

        foreach ($checkpoints as $checkpoint) {
            if ($checkpoint->last_success_at === null) {
                $stale[] = $checkpoint->step_key;

                continue;
            }

            $asOf = CarbonImmutable::parse($checkpoint->last_success_at);

            if ($oldest === null || $asOf->lessThan($oldest)) {
                $oldest = $asOf;
            }

            if ($checkpoint->consecutive_failures >= 3) {
                $failing[] = $checkpoint->step_key;
            } elseif ($checkpoint->isStale()) {
                $stale[] = $checkpoint->step_key;
            }

            $due = $asOf->addSeconds($checkpoint->intervalSeconds());
            $seconds = max(0, (int) CarbonImmutable::now()->diffInSeconds($due, false));

            if ($soonest === null || $seconds < $soonest) {
                $soonest = $seconds;
            }
        }

        $state = match (true) {
            $failing !== [] => self::FAILING,
            $stale !== [] => self::STALE,
            default => self::FRESH,
        };

        return new self($state, $oldest, $provider->isDemo(), array_values(array_unique($stale)), array_values(array_unique($failing)), $soonest);
    }

    /**
     * Every step the platform syncs — for the dashboard's overall freshness line.
     */
    public static function overall(OdooConnection $connection, OdooProvider $provider): self
    {
        return self::forSteps(
            SyncCheckpoint::query()
                ->where('odoo_connection_id', $connection->id)
                ->pluck('step_key')
                ->all(),
            $connection,
            $provider,
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'state' => $this->state,
            'data_as_of' => $this->dataAsOf?->toIso8601String(),
            'age_seconds' => $this->dataAsOf !== null
                ? (int) $this->dataAsOf->diffInSeconds(CarbonImmutable::now(), true)
                : null,
            'next_sync_in_seconds' => $this->nextSyncInSeconds,
            'demo' => $this->demo,
            'stale_models' => $this->staleModels,
            'failing_models' => $this->failingModels,
        ];
    }
}
