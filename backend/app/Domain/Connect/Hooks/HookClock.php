<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Life\HookDesk;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Jobs\Enterprise\WorkOffMessages;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectHookRefusal;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\FabricEventTurn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What nobody has to ask for: work that is due is sent for, messages that stopped are noticed, and words nobody needs any more go. */
final readonly class HookClock
{
    public function __construct(private LegalEntityContext $entities, private Hub $hub, private HookDesk $hooks) {}

    /** @return array{messages: int, events: int} for how many companies somebody was sent for */
    public function send(): array
    {
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s.uP');
        [$messages, $events] = $this->entities->runUnscoped(static fn (): array => [
            ConnectDelivery::query()->whereIn('state', ConnectDelivery::LIVE)->where('due_at', '<=', $now)->distinct()->pluck('legal_entity_id')->all(),
            FabricEventTurn::query()->whereIn('state', FabricEventTurn::LIVE)->where('due_at', '<=', $now)->distinct()->pluck('legal_entity_id')->all(),
        ]);
        array_map(static fn (int|string $company) => WorkOffMessages::dispatch((int) $company), $messages);
        array_map(static fn (int|string $company) => HearWhatHappened::dispatch((int) $company), $events);

        return ['messages' => count($messages), 'events' => count($events)];
    }

    /**
     * Doors at which nobody knocked for hours, while a reading by rhythm found something newer than the last message. One
     * that is only quiet because nothing happened is not among them.
     *
     * @return int how many were found quiet now
     */
    public function listen(): int
    {
        $before = CarbonImmutable::now()->subHours((int) config('premier.hub.quiet_hours'));
        $open = $this->entities->runUnscoped(static fn () => ConnectHook::query()->where('state', ConnectHook::OPEN)->where('opened_at', '<', $before)
            ->whereDoesntHave('deliveries', static fn ($all) => $all->where('received_at', '>=', $before))->orderBy('id')->get(['id', 'legal_entity_id']));
        $quiet = 0;

        foreach ($open as $hook) {
            $quiet += rescue(fn (): int => $this->entities->runOnly((int) $hook->legal_entity_id, fn (): int => DB::transaction(fn (): int => $this->isQuiet((int) $hook->id) ? 1 : 0)), 0);
        }

        return $quiet;
    }

    private function isQuiet(int $id): bool
    {
        $hook = ConnectHook::query()->lockForUpdate()->findOrFail($id);
        $source = ConnectSource::query()->findOrFail($hook->connect_source_id);
        $told = $hook->state === ConnectHook::OPEN && ! $hook->isQuiet() && $source->state === ConnectSource::GIVEN ? $this->hooks->messagesOf($source) : null;

        if ($told === null) {
            return false;
        }

        // Only a reading that began to look after the last message: what it brought anew, a message should have told.
        $last = $hook->lastAt();
        $since = $last === null || $last->lessThan($hook->opened_at) ? $hook->opened_at : $last;
        $run = ConnectRun::query()->join('connect_streams', 'connect_streams.id', '=', 'connect_runs.connect_stream_id')->where('connect_runs.connect_source_id', $source->id)
            ->whereIn('connect_streams.dataset', array_values(array_unique(array_column($told->means, 'dataset'))))->where('connect_runs.mode', Taking::INCREMENTAL)->where('connect_runs.state', ConnectRun::WHOLE)
            ->where('connect_runs.since_at', '>=', $since)->whereRaw('connect_runs.rows_fresh + connect_runs.rows_changed > 0')->orderByDesc('connect_runs.id')
            ->first(['connect_runs.id', 'connect_runs.rows_fresh', 'connect_runs.rows_changed', 'connect_streams.dataset']);

        if ($run === null) {
            return false;
        }

        $hook->update(['quiet_since' => now()]);
        $this->hub->tell(new EventDraft(
            (int) $hook->legal_entity_id, EventType::MESSAGES_QUIET, "{$source->id}:{$since->utc()->format('U')}", CarbonImmutable::now(),
            ['dataset' => $run->getAttribute('dataset'), 'last_at' => $last?->utc()->format('Y-m-d\TH:i:s\Z'), 'rows' => (int) $run->rows_fresh + (int) $run->rows_changed],
            (int) $source->id, correlation: 'run:'.$run->id,
        ));

        return true;
    }

    /** @return array{words: int, messages: int} */
    public function clear(): array
    {
        $companies = $this->entities->runUnscoped(static fn (): array => ConnectHook::query()->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->all());
        $gone = ['words' => 0, 'messages' => 0];

        foreach ($companies as $company) {
            foreach ($this->entities->runOnly((int) $company, $this->clearHere(...)) as $what => $many) {
                $gone[$what] += $many;
            }
        }

        return $gone;
    }

    /** @return array{words: int, messages: int} */
    private function clearHere(): array
    {
        $now = CarbonImmutable::now();
        $before = $now->subDays((int) config('premier.hub.keep_messages_days'));

        return [
            // Of one that was set aside the words go first. That it came, and why it failed, stays longer.
            'words' => ConnectDelivery::query()->where('state', ConnectDelivery::SET_ASIDE)->whereNotNull('sealed')->where('received_at', '<', $now->subDays((int) config('premier.hub.keep_words_days')))
                ->update(['sealed' => null, 'state' => ConnectDelivery::DROPPED, 'why' => 'waited_too_long']),
            // The last one of a door stays: it is what tells since when nobody knocked there.
            'messages' => ConnectDelivery::query()->whereNotIn('state', ConnectDelivery::LIVE)->where('received_at', '<', $before)
                ->whereRaw('exists (select 1 from connect_deliveries as later where later.connect_hook_id = connect_deliveries.connect_hook_id and later.received_at > connect_deliveries.received_at)')->delete()
                + ConnectHookRefusal::query()->where('on_day', '<', $before->toDateString())->delete(),
        ];
    }
}
