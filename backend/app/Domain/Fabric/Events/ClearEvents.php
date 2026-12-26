<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Fabric\Keep\Retention;
use App\Models\FabricEvent;
use App\Models\FabricEventTurn;
use App\Models\FabricKeepRule;
use Illuminate\Support\Facades\DB;

/** What a company chose to keep of a dataset holds for what is told of it too. Without a rule an event stays. */
final readonly class ClearEvents
{
    public function __construct(private Retention $retention) {}

    /** Inside the company. An event somebody still has to hear stays until they have. */
    public function of(int $company): int
    {
        $went = 0;

        foreach (FabricKeepRule::query()->distinct()->orderBy('dataset')->pluck('dataset') as $dataset) {
            $from = $this->retention->keptFrom($company, (string) $dataset);

            if ($from === null) {
                continue;
            }

            do {
                $some = DB::transaction(static function () use ($dataset, $from): int {
                    DB::statement("set local premier.fabric_clears = 'yes'");
                    $ids = FabricEvent::query()->where('about', $dataset)->where('occurred_at', '<', $from)
                        ->whereDoesntHave('turns', static fn ($turns) => $turns->whereIn('state', FabricEventTurn::LIVE))->orderBy('id')->limit(2_000)->pluck('id');
                    $gone = $ids->isEmpty() ? 0 : FabricEvent::query()->whereKey($ids)->delete();
                    DB::statement('set local premier.fabric_clears to default');

                    return $gone;
                });
                $went += $some;
            } while ($some > 0);
        }

        return $went;
    }
}
