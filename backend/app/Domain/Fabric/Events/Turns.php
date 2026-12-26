<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Fabric\Contracts\SaysWhetherToWake;
use App\Models\FabricEvent;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lets each who hears have their turn, once for each event. A turn is taken with a lease and ends in the transaction of
 * its effect, so a worker that was killed leaves neither half of it. One that fails is asked again after a longer and
 * longer while, and then set aside with the reason; the others go on beside it.
 */
final readonly class Turns
{
    /** So long something waits that may not happen now, before it is asked again. */
    private const HELD_SECONDS = 300;

    public function __construct(private LegalEntityContext $entities, private Hearers $hearers, private SaysWhetherToWake $may, private Thread $thread) {}

    /** @return bool whether more is due in this company */
    public function slice(int $company): bool
    {
        return $this->entities->runOnly($company, function () use ($company): bool {
            $until = hrtime(true) + (int) config('premier.hub.slice_seconds') * 1_000_000_000;

            for ($nth = 0; $nth < (int) config('premier.hub.slice'); $nth++) {
                $turn = $this->claim();

                if ($turn === null) {
                    return false;
                }

                $this->take($turn, $company);

                if (hrtime(true) >= $until) {
                    break;
                }
            }

            return self::due()->exists();
        });
    }

    /** @return Builder<FabricEventTurn> */
    private static function due(): Builder
    {
        return FabricEventTurn::query()->where('due_at', '<=', CarbonImmutable::now()->format('Y-m-d H:i:s.uP'))->whereIn('state', [FabricEventTurn::WAITING, FabricEventTurn::HELD_BACK, FabricEventTurn::WORKING]);
    }

    private function claim(): ?FabricEventTurn
    {
        return DB::transaction(static function (): ?FabricEventTurn {
            $turn = self::due()->orderBy('due_at')->orderBy('id')->lock('for update skip locked')->first();

            if ($turn === null) {
                return null;
            }

            // While it is worked it is due again when its lease ends: whoever had it was killed then, and that counts as a failure.
            $until = CarbonImmutable::now()->addSeconds((int) config('premier.hub.lease_seconds'));
            $turn->update(['tries' => $turn->tries + ($turn->state === FabricEventTurn::WORKING ? 1 : 0), 'state' => FabricEventTurn::WORKING, 'lease' => (string) Str::uuid(), 'lease_until' => $until, 'due_at' => $until]);

            return $turn;
        });
    }

    private function take(FabricEventTurn $turn, int $company): void
    {
        $event = FabricEvent::query()->findOrFail($turn->fabric_event_id);
        $hearer = $this->hearers->find($turn->hearer);
        $whyNot = $hearer === null ? 'nobody_of_this_name' : $this->may->whyNot($company, $event->connect_source_id);

        if ($whyNot !== null) {
            $isOver = $hearer === null || $whyNot === SaysWhetherToWake::TAKEN_AWAY;
            $this->end($turn, $isOver ? ['state' => FabricEventTurn::DROPPED, 'why' => $whyNot] : ['state' => FabricEventTurn::HELD_BACK, 'why' => $whyNot, 'due_at' => now()->addSeconds(self::HELD_SECONDS + random_int(0, 60))]);

            return;
        }

        // It was killed again and again with this one in its hands.
        if (Pause::isEnough($turn->tries)) {
            $this->end($turn, ['state' => FabricEventTurn::SET_ASIDE, 'why' => 'the_worker_stopped']);

            return;
        }

        try {
            $this->thread->during($event->correlation, fn () => DB::transaction(function () use ($turn, $event, $hearer, $company): void {
                $held = FabricEventTurn::query()->lockForUpdate()->findOrFail($turn->id);

                if ($held->state !== FabricEventTurn::WORKING || $held->lease !== $turn->lease) {
                    return;
                }

                $heard = $hearer->hear($event);

                // Taken away while it was heard: nothing of it stays.
                if ($this->may->whyNot($company, $event->connect_source_id) === SaysWhetherToWake::TAKEN_AWAY) {
                    throw new TakenAway;
                }

                $this->end($held, $heard->againIn === null ? ['state' => FabricEventTurn::DONE, 'why' => null, 'came' => $heard->told()]
                    : ['state' => FabricEventTurn::HELD_BACK, 'why' => $heard->came, 'due_at' => now()->addSeconds($heard->againIn)]);
            }));
        } catch (TakenAway) {
            $this->end($turn, ['state' => FabricEventTurn::DROPPED, 'why' => SaysWhetherToWake::TAKEN_AWAY]);
        } catch (Throwable $e) {
            report($e);
            $tries = $turn->tries + 1;
            $said = ['tries' => $tries, 'why' => 'it_failed', 'detail' => mb_substr(class_basename($e), 0, 80)];
            $this->end($turn, $said + (Pause::isEnough($tries) ? ['state' => FabricEventTurn::SET_ASIDE] : ['state' => FabricEventTurn::WAITING, 'due_at' => now()->addSeconds(Pause::after($tries))]));
        }
    }

    /**
     * Only while the lease is held; whoever took it over says how it ends.
     *
     * @param  array<string, mixed>  $how
     */
    private function end(FabricEventTurn $turn, array $how): void
    {
        DB::transaction(static function () use ($turn, $how): void {
            $now = FabricEventTurn::query()->where('lease', $turn->lease)->lockForUpdate()->find($turn->id);

            if ($now === null) {
                return;
            }

            $isOver = ! in_array($how['state'], FabricEventTurn::LIVE, true);
            $now->update([...$how, 'lease' => null, 'lease_until' => null, 'ended_at' => $isOver ? now() : null]);

            if ($isOver) {
                FabricEventReplayed::query()->where('fabric_event_id', $now->fabric_event_id)->where('hearer', $now->hearer)->whereNull('came')->update(['came' => $now->state, 'why' => $now->why, 'ended_at' => now()]);
            }
        });
    }
}
