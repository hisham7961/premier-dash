<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Models\ConnectAccount;
use App\Models\ConnectDelivery;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStop;
use App\Models\FabricDrift;
use Illuminate\Database\Eloquent\Builder;

/**
 * What to look at before reading goes on that was stopped in an emergency: rights that ended meanwhile, accounts that
 * failed before the stop, what waits and will go on by itself, what was laid aside. It asks nobody and changes nothing;
 * whoever lifts the stop decides.
 */
final readonly class BeforeItGoesOn
{
    public function __construct(private Manifests $manifests) {}

    /** @return list<array{key: string, count: int, look: bool}> `look` says that something of it should be looked at first; the rest is what will happen */
    public function of(ConnectStop $stop): array
    {
        $accounts = ConnectAccount::query()->whereNotIn('state', ConnectAccount::OVER)
            ->when($stop->connect_account_id !== null, static fn (Builder $its): Builder => $its->whereKey($stop->connect_account_id))
            ->when($stop->provider !== null, static fn (Builder $its): Builder => $its->where('provider', $stop->provider))->get();
        $ids = $accounts->pluck('id')->all();
        $sources = ConnectSource::query()->whereIn('connect_account_id', $ids)->pluck('id')->all();
        // One whose last day has passed stands with those that wait already, or will as soon as it is asked: each counts once.
        $over = ConnectSecret::query()->whereIn('connect_account_id', $ids)->whereNull('ended_at')->where('key', '<>', ConnectSecret::SHORT)->where('ends_at', '<=', now())->pluck('connect_account_id')->all();
        $told = [
            'rights_over' => [$accounts->filter(static fn (ConnectAccount $one): bool => $one->state === ConnectAccount::NEEDS_AUTHORITY || in_array($one->id, $over, true))->count(), true],
            'accounts_failing' => [$accounts->whereNotNull('failing_since')->count(), true],
            'connector_gone' => [$accounts->filter(fn (ConnectAccount $one): bool => $this->isGone($one))->count(), true],
            'words_nobody_described' => [FabricDrift::query()->whereIn('connect_source_id', $sources)->where('state', FabricDrift::OPEN)->count(), true],
            'laid_aside' => [ConnectRefused::query()->whereIn('connect_source_id', $sources)->where('state', 'open')->count(), true],
            'readings_that_wait' => [ConnectRun::query()->whereIn('connect_source_id', $sources)->whereIn('state', ConnectRun::LIVE)->count(), false],
            'messages_that_wait' => [ConnectDelivery::query()->whereIn('connect_source_id', $sources)->whereIn('state', ConnectDelivery::LIVE)->count(), false],
        ];

        return array_map(static fn (string $key): array => ['key' => $key, 'count' => $told[$key][0], 'look' => $told[$key][1] && $told[$key][0] > 0], array_keys($told));
    }

    private function isGone(ConnectAccount $account): bool
    {
        if ($account->origin === ConnectAccount::FILE) {
            return false;
        }

        try {
            $this->manifests->of($account);

            return $this->manifests->retired($account) !== null;
        } catch (Refused) {
            return true;
        }
    }
}
