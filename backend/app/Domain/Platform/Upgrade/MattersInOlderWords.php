<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Illuminate\Support\Facades\DB;

/**
 * A matter that a guardian of before and one of the connected areas both see, as an older release can read it.
 *
 * Here it is one incident with a part for each guardian, told by the gravest. An older release knows neither the parts nor
 * the newer guardians. While it runs the matter is told by the part of its own guardian and is that guardian's, and
 * afterwards by whoever told it before, unless that release told it anew meanwhile.
 *
 * One that a newer guardian took over is as its own last said, and over where that one saw it no more.
 *
 * A matter none of its guardians ever had a part in waits beside it whole. It may find the same by itself meanwhile, under the
 * same key. Then both become one again: as that release left it, with everything that was said of either.
 */
final readonly class MattersInOlderWords
{
    /** What a matter says of itself, taken over from the part it is told by. */
    private const TOLD = ['severity', 'urgency', 'direction', 'titled', 'told', 'confidence', 'diagnosis', 'impact', 'missing', 'objective', 'on_day', 'data_as_of', 'needs', 'digest'];

    /** What is changed for an older release besides. */
    private const WHOSE = ['guardian_id', 'guardian', 'detectors', 'events'];

    /** And where none of its guardians saw it any more when one of the newer took it over: it was over. */
    private const OVER = ['state', 'closed_at', 'closed_why', 'quiet_until', 'news'];

    private const GRAVEST_FIRST = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    /** Where this waits: a name of its own, because what was judged of a matter stands under the name of the table. */
    private const HERE = 'strategy_incidents.told';

    public function __construct(private string $kept) {}

    public function say(): void
    {
        foreach (self::inOlderWords() as $id => [$was, $became]) {
            self::put($id, $became);
            // As the database writes it, to be held against that afterwards.
            $became = self::only(self::rows([$id])[$id], array_keys($became));
            DB::table($this->kept)->insert(['what' => 'words', 'kept_in' => self::HERE, 'record_id' => $id, 'record' => json_encode(['was' => $was, 'became' => $became], JSON_THROW_ON_ERROR), 'set_aside_at' => now()]);
        }
    }

    /** For good, where the schema goes back too and the parts with it. */
    public static function forGood(): void
    {
        foreach (self::inOlderWords() as $id => [, $became]) {
            self::put($id, $became);
        }
    }

    public function sayAsBefore(): void
    {
        foreach (DB::table($this->kept)->where('what', 'words')->where('kept_in', self::HERE)->pluck('record', 'record_id') as $id => $record) {
            $now = self::rows([(int) $id])[(int) $id] ?? null;

            if ($now === null) {
                continue;
            }

            ['was' => $was, 'became' => $became] = array_map(static fn (mixed $one): array => (array) $one, self::read((string) $record));
            $isAsItWasLeft = self::only($now, array_keys($became)) == $became;
            self::put((int) $id, $isAsItWasLeft ? $was : [
                'guardian_id' => $was['guardian_id'], 'guardian' => $was['guardian'],
                'detectors' => array_values(array_unique([...$was['detectors'], ...$now['detectors']])), 'events' => self::together($was['events'], $now['events']),
                // That release said something newer of it, and the columns hold that now.
                'as_before' => null,
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> what an older release found again by itself, by the number of the matter that waits. Its key is lent to that one */
    public function foundAgainMeanwhile(): array
    {
        $twice = [];
        $waiting = DB::table("{$this->kept} as aside")->where('what', 'record')->where('kept_in', 'strategy_incidents')
            ->join('strategy_incidents as its', static fn ($on) => $on->whereRaw("its.key = aside.record ->> 'key' and its.legal_entity_id = (aside.record ->> 'legal_entity_id')::bigint"))->pluck('its.id', 'aside.record_id');

        foreach ($waiting as $waits => $found) {
            $twice[(int) $waits] = self::rows([(int) $found])[(int) $found];
            DB::table('strategy_incidents')->where('id', $found)->update(['key' => hash('sha256', 'given to '.$waits)]);
        }

        return $twice;
    }

    /** @param  array<int, array<string, mixed>>  $twice */
    public function makeOneOf(array $twice): void
    {
        foreach ($twice as $id => $found) {
            $old = (int) $found['id'];

            foreach (['strategy_findings', 'strategy_incident_steps', 'strategy_remedies'] as $table) {
                WorkSetAside::pastHistory($table, static fn (): int => DB::table($table)->where('incident_id', $old)->update(['incident_id' => $id]));
            }

            DB::update("update notifications set deep_link = regexp_replace(deep_link, '^/strategy/incidents/{$old}(?=[?]|$)', '/strategy/incidents/{$id}') where deep_link ~ '^/strategy/incidents/{$old}([?]|$)'");
            DB::table('workforce_heard')->where('subject_type', 'strategy_incident')->where('subject_id', $old)->update(['subject_id' => $id]);
            $waited = self::rows([$id])[$id];
            DB::table('strategy_incidents')->where('id', $old)->delete();

            self::put($id, [
                'opened_at' => $waited['opened_at'], 'created_at' => $waited['created_at'], 'first_severity' => $waited['first_severity'],
                // What was found there is the part of the guardian that found it.
                'parts' => (array) $waited['parts'] + [$found['guardian'] => ['at' => $found['last_seen_at'], 'size' => null, 'is_whole' => false] + self::only($found, self::TOLD)], 'as_before' => null,
                'seen_times' => $waited['seen_times'] + $found['seen_times'], 'reopened_times' => $waited['reopened_times'] + $found['reopened_times'],
                'detectors' => array_values(array_unique([...$waited['detectors'], ...$found['detectors']])), 'events' => self::together($waited['events'], $found['events']),
                'judged_before' => [...$waited['judged_before'], ...$found['judged_before']],
            ] + array_diff_key($found, ['id' => true, 'key' => true]));
        }
    }

    /** @return array<int, array{array<string, mixed>, array<string, mixed>}> what each says, and what it is to say */
    private static function inOlderWords(): array
    {
        $new = array_map(static fn (string $one): string => trim($one, " '"), explode(',', trim(WordsOfThisRelease::GUARDIANS, '()')));
        $ids = DB::table('strategy_incidents')->whereRaw('(('.WordsOfThisRelease::seen('in').' and '.WordsOfThisRelease::seen('not in').') or '.WordsOfThisRelease::TAKEN_OVER.')')->orderBy('id')->pluck('id')->all();
        $says = [];

        foreach (self::rows($ids) as $id => $one) {
            $before = (array) ($one['as_before'] ?? []);
            $theirs = $before !== [] ? [$before['guardian'] => $before] : array_map(static fn (mixed $part): array => (array) $part, array_diff_key((array) $one['parts'], array_flip($new)));
            uasort($theirs, static fn (array $a, array $b): int => (self::GRAVEST_FIRST[$a['severity']] ?? 9) <=> (self::GRAVEST_FIRST[$b['severity']] ?? 9));
            $guardian = (string) array_key_first($theirs);
            $itsId = DB::table('strategy_guardians')->where('legal_entity_id', $one['legal_entity_id'])->where('guardian', $guardian)->value('id');
            // What only a newer guardian asked. The questions of one of before stand behind a look of its own.
            $asked = DB::table('strategy_findings')->join('strategy_guard_runs as run', 'run.id', '=', 'run_id')->join('strategy_guardians as its', 'its.id', '=', 'run.guardian_id')
                ->where('incident_id', $id)->distinct()->pluck('its.guardian', 'detector')->filter(static fn (string $by): bool => in_array($by, $new, true))->keys()->all();

            $columns = [...self::TOLD, ...self::WHOSE, ...(isset($before['state']) ? self::OVER : [])];

            $says[$id] = [self::only($one, $columns), self::only(self::only($theirs[$guardian], self::TOLD) + array_intersect_key($before, array_flip(self::OVER)) + [
                'guardian_id' => $itsId, 'guardian' => $guardian, 'detectors' => array_values(array_diff($before['detectors'] ?? $one['detectors'], $asked)),
                'events' => array_values(array_filter($before['events'] ?? $one['events'], static fn (object $of): bool => ! in_array($of->part ?? null, $asked, true))),
            ] + $one, $columns)];
        }

        return $says;
    }

    /**
     * @param  list<object>  $some
     * @param  list<object>  $others
     * @return list<object>
     */
    private static function together(array $some, array $others): array
    {
        return array_values(array_column([...$some, ...$others], null, 'id'));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private static function only(array $row, array $columns): array
    {
        return array_replace(array_fill_keys($columns, null), array_intersect_key($row, array_flip($columns)));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private static function rows(array $ids): array
    {
        return DB::table('strategy_incidents')->whereIn('id', $ids)->selectRaw('id, to_jsonb(strategy_incidents) as said')->pluck('said', 'id')
            ->map(self::read(...))->all();
    }

    /** @return array<string, mixed> what is empty inside stays what it was, a list or none */
    private static function read(string $said): array
    {
        return (array) json_decode($said, flags: JSON_THROW_ON_ERROR);
    }

    /** @param  array<string, mixed>  $columns  as the database writes them */
    private static function put(int $id, array $columns): void
    {
        $names = implode(', ', array_keys($columns));
        DB::update("update strategy_incidents set ({$names}) = (select {$names} from jsonb_populate_record(null::strategy_incidents, ?::jsonb)) where id = ?", [json_encode($columns, JSON_THROW_ON_ERROR), $id]);
    }
}
