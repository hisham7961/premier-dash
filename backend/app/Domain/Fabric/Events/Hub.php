<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\LegalEntityContext;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Models\FabricEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one place where something that happened is told. It stands in the transaction of what it tells of: with the fact it
 * is there, and without it it is not. Told a second time, by another way or by a replay, it is the event that is there
 * already, and nobody hears it twice.
 */
final readonly class Hub
{
    public function __construct(private LegalEntityContext $entities, private Hearers $hearers, private Thread $thread) {}

    public function tell(EventDraft $draft): FabricEvent
    {
        $this->tellAll([$draft]);

        return $this->entities->runOnly($draft->company, static fn (): FabricEvent => FabricEvent::query()->where('key', $draft->key)->firstOrFail());
    }

    /**
     * @param  list<EventDraft>  $drafts
     * @return int how many of them nobody had told yet
     */
    public function tellAll(array $drafts): int
    {
        $new = 0;

        foreach (collect($drafts)->groupBy('company') as $company => $its) {
            foreach ($its->unique('key')->sortBy('key')->chunk(500) as $some) {
                $new += $this->entities->runOnly((int) $company, fn (): int => DB::transaction(fn (): int => $this->write((int) $company, array_values($some->all()))));
            }
        }

        return $new;
    }

    /** @param  list<EventDraft>  $drafts  of one company, in the order of their keys, so that two who tell the same wait for each other and never crosswise */
    private function write(int $company, array $drafts): int
    {
        $now = CarbonImmutable::now();
        $correlation = $this->thread->current();
        $rows = array_map(static fn (EventDraft $one): array => [
            $company, $one->source, $one->type, $one->version(), $one->severity, $one->key, $one->correlation ?? $correlation, self::at($one->occurredAt), self::at($now),
            $one->about, $one->aboutKey, $one->record, json_encode((object) $one->facts, JSON_THROW_ON_ERROR),
        ], $drafts);
        $new = DB::select(
            'insert into fabric_events (legal_entity_id, connect_source_id, type, version, severity, key, correlation, occurred_at, received_at, about, about_key, fabric_record_id, facts) values '
            .implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')).' on conflict (legal_entity_id, key) do nothing returning id, type',
            array_merge(...$rows),
        );

        if ($new === []) {
            return 0;
        }

        $who = $this->hearers->of(array_values(array_unique(array_column($new, 'type'))));
        $turns = [];

        foreach ($new as $event) {
            foreach ($who[$event->type] as $hearer) {
                $turns[] = [$company, $event->id, $hearer, self::at($now), self::at($now), self::at($now)];
            }
        }

        foreach (array_chunk($turns, 500) as $some) {
            DB::insert('insert into fabric_event_turns (legal_entity_id, fabric_event_id, hearer, due_at, created_at, updated_at) values '.implode(', ', array_fill(0, count($some), '(?, ?, ?, ?, ?, ?)')), array_merge(...$some));
        }

        if ($turns !== []) {
            HearWhatHappened::dispatch($company);
        }

        return count($new);
    }

    private static function at(CarbonImmutable $at): string
    {
        return $at->utc()->format('Y-m-d H:i:s.uP');
    }
}
