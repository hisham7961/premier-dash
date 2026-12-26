<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Fabric\Contracts\SaysWhetherToWake;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Models\FabricEvent;
use App\Models\FabricEventReplay;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Events are played again to those who hear of them, or to one of them. Whoever had one, and something came of it, does
 * not get it a second time: playing again repairs what was missed and doubles nothing. Who asked, why, what they were told
 * would happen and what came of it stays.
 */
final readonly class Again
{
    public function __construct(private LegalEntityContext $entities, private Hearers $hearers, private SaysWhetherToWake $may, private AuditLogger $audit) {}

    /**
     * Says what would happen and does nothing.
     *
     * @param  list<int>  $events  of one company
     * @param  ?string  $hearer  only this one, or all who hear of them
     * @return list<Foreseen>
     */
    public function foresee(int $company, array $events, ?string $hearer = null): array
    {
        return $this->entities->runOnly($company, fn (): array => $this->look($company, $events, $hearer, false));
    }

    /** @param  list<int>  $events */
    public function of(int $company, array $events, string $why, User $by, ?string $hearer = null): FabricEventReplay
    {
        $by->hasPermission(Permissions::ENTERPRISE_REPROCESS) || throw new AgainRefused('not_yours_to_play', 403);
        $why = trim($why);
        $why !== '' && mb_strlen($why) <= 300 || throw new AgainRefused('say_why');

        return $this->entities->runOnly($company, function () use ($company, $events, $why, $by, $hearer): FabricEventReplay {
            $replay = DB::transaction(function () use ($company, $events, $why, $by, $hearer): FabricEventReplay {
                // Looked at once more under a lock: what somebody was shown a minute ago may have happened meanwhile.
                $all = $this->look($company, $events, $hearer, true);
                $replay = FabricEventReplay::query()->create(['legal_entity_id' => $company, 'hearer' => $hearer, 'why' => $why, 'asked_by' => $by->id, 'asked_at' => now()]);
                $now = now();
                $fresh = array_map(static fn (Foreseen $one): array => ['legal_entity_id' => $company, 'fabric_event_id' => $one->event, 'hearer' => $one->hearer, 'due_at' => $now], array_values(array_filter($all, static fn (Foreseen $one): bool => $one->what === FabricEventReplayed::FIRST)));

                foreach (array_chunk($fresh, 500) as $some) {
                    FabricEventTurn::query()->insertOrIgnore(array_map(static fn (array $one): array => $one + ['created_at' => $now, 'updated_at' => $now], $some));
                }

                foreach (array_chunk(array_column(array_filter($all, static fn (Foreseen $one): bool => $one->what === FabricEventReplayed::AGAIN), 'turn'), 500) as $some) {
                    FabricEventTurn::query()->whereKey($some)->update(['state' => FabricEventTurn::WAITING, 'why' => null, 'detail' => null, 'tries' => 0, 'due_at' => $now, 'came' => '{}', 'ended_at' => null]);
                }

                foreach (array_chunk($all, 500) as $some) {
                    FabricEventReplayed::query()->insert(array_map(static fn (Foreseen $one): array => [
                        'legal_entity_id' => $company, 'fabric_event_replay_id' => $replay->id, 'fabric_event_id' => $one->event, 'hearer' => $one->hearer, 'foreseen' => $one->what,
                        ...($one->happens() ? ['came' => null, 'ended_at' => null] : ['came' => FabricEventReplayed::UNCHANGED, 'ended_at' => $now]),
                    ], $some));
                }

                $this->audit->log('enterprise.hub.played_again', $replay, context: ['legal_entity_id' => $company, 'events' => count(array_unique(array_column($all, 'event'))), 'hearer' => $hearer ?? 'all', 'happen' => count(array_filter($all, static fn (Foreseen $one): bool => $one->happens()))], actor: $by);

                return $replay;
            });
            HearWhatHappened::dispatch($company);

            return $replay;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<Foreseen>
     */
    private function look(int $company, array $ids, ?string $hearer, bool $isDone): array
    {
        $ids = array_values(array_unique($ids));
        $ids !== [] || throw new AgainRefused('choose_events');
        count($ids) <= (int) config('premier.hub.again_at_once') || throw new AgainRefused('too_many_at_once');
        $hearer === null || $this->hearers->find($hearer) !== null || throw new AgainRefused('nobody_of_this_name');

        $events = FabricEvent::query()->whereKey($ids)->orderBy('id')->get(['id', 'type', 'connect_source_id']);
        $events->count() === count($ids) || throw new AgainRefused('event_not_there', 404);
        $turns = FabricEventTurn::query()->whereIn('fabric_event_id', $ids)->orderBy('id')->when($isDone, static fn ($all) => $all->lockForUpdate())->get()->groupBy('fabric_event_id');
        $who = $this->hearers->of($events->pluck('type')->unique()->values()->all());
        $gone = $events->pluck('connect_source_id')->unique()->filter()->mapWithKeys(fn (int $source): array => [$source => $this->may->whyNot($company, $source) === SaysWhetherToWake::TAKEN_AWAY])->all();
        $told = [];

        foreach ($events as $event) {
            $its = ($turns[$event->id] ?? collect())->keyBy('hearer');

            // Whoever once heard of it and is not interested any more is asked all the same: it had a turn and lost it.
            foreach (array_unique([...$who[$event->type], ...$its->keys()->all()]) as $one) {
                if (($hearer !== null && $one !== $hearer) || $this->hearers->find($one) === null) {
                    continue;
                }

                $turn = $its->get($one);
                $told[] = new Foreseen((int) $event->id, $one, match (true) {
                    $turn !== null && in_array($turn->state, FabricEventTurn::LIVE, true) => FabricEventReplayed::UNDER_WAY,
                    $turn !== null && $turn->state === FabricEventTurn::DONE && ($turn->came[Heard::NOTHING] ?? 0) !== 1 => FabricEventReplayed::HAD_ITS_EFFECT,
                    $gone[$event->connect_source_id] ?? false => FabricEventReplayed::NOT_ANY_MORE,
                    $turn === null => FabricEventReplayed::FIRST,
                    default => FabricEventReplayed::AGAIN,
                }, $turn?->id);
            }
        }

        return $told;
    }
}
