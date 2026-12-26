<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Fabric\Contracts\Contradiction;
use App\Domain\Fabric\Contracts\FactChange;
use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\SourceScope;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taken;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Keep\Retention;
use App\Domain\Support\CanonicalJson;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes rows in: each state of a thing once as a record, and the state that holds now as a fact with its parts.
 *
 * Which of two states is newer is said by the moment the source gives. Where it gives none, the one that came later is.
 * Two that are told for one moment contradict each other: the later one stands and the contradiction is written down. An
 * older one that comes late is kept as a record and changes nothing that stands.
 */
final readonly class Intake implements TakesFactsIn
{
    /** A page is one transaction. A longer one goes in as several, each whole. */
    public const PAGE = 500;

    /** Ways of asking the source now. What is in such an answer is there, whatever moment it carries. */
    private const READ_NOW = [Taking::FULL, Taking::INCREMENTAL, Taking::BACKFILL, Taking::RECONCILE];

    public function __construct(
        private Reads $reads,
        private Tables $tables,
        private Retention $retention,
        private LegalEntityContext $entities,
        private EntityClock $clock,
        private TellsWhatHappened $hub,
        private NotesAConflict $conflicts,
    ) {}

    public function take(SourceScope $source, string $dataset, iterable $rows, Taking $how): Taken
    {
        $set = Datasets::get($dataset);

        return $this->entities->runOnly($source->company, function () use ($source, $set, $rows, $how): Taken {
            $zone = $this->zone($source->company);
            $taken = new Taken(0);
            $there = [];
            $page = [];

            foreach ($rows as $row) {
                $page[] = $row;
                $there[] = trim($row->key);

                if (count($page) === self::PAGE) {
                    $taken = $taken->and($this->page($source, $set, $page, $how, $zone));
                    $page = [];
                }
            }

            $taken = $page === [] ? $taken : $taken->and($this->page($source, $set, $page, $how, $zone));

            // Reached only when the rows came to their end: whoever breaks off throws, and then nothing is missing yet.
            return $how->whole === null || in_array('', $there, true) ? $taken : $taken->and($this->missing($source, $set->key, $how->whole, $there, $how));
        });
    }

    /**
     * Marks as gone what stands in these days of the source and is not among the keys it gave. For a reading that brought
     * its pages in one by one and came to its end: only then does it know that something is missing.
     *
     * @param  list<string>  $there  every key the source gave for these days, those that were turned down too
     */
    public function missing(SourceScope $source, string $dataset, Span $whole, array $there, Taking $how): Taken
    {
        $set = Datasets::get($dataset);

        return $this->entities->runOnly($source->company, fn (): Taken => DB::transaction(function () use ($source, $set, $whole, $there, $how): Taken {
            $this->tables->takeTurns($source->source, $set->key);

            if (! $this->tables->isGiven($source)) {
                return new Taken(0);
            }

            $gone = $this->tables->missing($set, $source, $whole->from->toDateString(), $whole->to->toDateString(), array_values(array_unique($there)));
            $taken = new Taken(0);

            foreach (array_chunk($gone, self::PAGE) as $keys) {
                $taken = $taken->and($this->told($source, $set, array_map(static fn (string $key): Told => new Told($key, null, [], isGone: true), $keys), $how, $this->zone($source->company), 0, []));
            }

            return $taken;
        }, 3));
    }

    public function bringBack(SourceScope $source, string $dataset, array $states, Taking $how): Taken
    {
        $set = Datasets::get($dataset);

        return $this->entities->runOnly($source->company, fn (): Taken => DB::transaction(function () use ($source, $set, $states, $how): Taken {
            $this->tables->takeTurns($source->source, $set->key);

            if ($states === [] || ! $this->tables->isGiven($source)) {
                return new Taken(0);
            }

            $before = $this->tables->before($set, $source, array_filter($states, static fn (?int $one): bool => $one !== null));
            $rows = [];

            foreach ($states as $key => $revision) {
                $was = $before[$key] ?? null;

                // A state that is not kept any more cannot hold again, and what holds now is not taken away for it.
                if ($revision === null || $was !== null) {
                    $rows[] = $was === null || $was['is_gone'] ? new Told((string) $key, null, [], isGone: true) : $this->reads->again($source, (string) $key, $was['body'], $was['words']);
                }
            }

            return $this->told($source, $set, $rows, $how, $this->zone($source->company), count($states), []);
        }, 3));
    }

    /** @param  list<Row>  $rows */
    private function page(SourceScope $source, Dataset $set, array $rows, Taking $how, string $zone): Taken
    {
        return DB::transaction(function () use ($source, $set, $rows, $how, $zone): Taken {
            $this->tables->takeTurns($source->source, $set->key);

            if (! $this->tables->isGiven($source)) {
                return new Taken(count($rows), refused: array_map(static fn (Row $row): array => ['key' => self::sayable($row->key), 'why' => 'source_not_given', 'field' => null], $rows));
            }

            $now = CarbonImmutable::now('UTC');
            $from = $this->retention->keptFrom($source->company, $set->key);
            [$told, $refused] = [[], []];

            foreach ($rows as $row) {
                try {
                    $one = $this->reads->row($set, $row, $source, $now);

                    if ($from !== null && ! $one->isGone && self::day($set, $one, $one->at ?? $now->format(Reads::MOMENT), $zone) < $from) {
                        throw new Broken('past_keeping', $set->moment);
                    }

                    $told[] = $one;
                } catch (Broken $broken) {
                    $refused[] = ['key' => self::sayable($row->key), 'why' => $broken->why, 'field' => $broken->field];
                }
            }

            return $this->told($source, $set, $told, $how, $zone, count($rows), $refused);
        }, 3);
    }

    /**
     * @param  list<Told>  $rows
     * @param  list<array{key: ?string, why: string, field: ?string}>  $refused
     */
    private function told(SourceScope $source, Dataset $set, array $rows, Taking $how, string $zone, int $seen, array $refused): Taken
    {
        $now = CarbonImmutable::now('UTC')->format(Reads::MOMENT);
        /** @var array<array-key, Standing> $standing */
        $standing = $rows === [] ? [] : $this->tables->standing($set, $source, array_values(array_unique(array_map(static fn (Told $row): string => $row->key, $rows))));
        $count = ['fresh' => 0, 'changed' => 0, 'same' => 0, 'older' => 0, 'gone' => 0];
        [$records, $over, $changes, $clashes, $states] = [[], [], [], [], []];

        // A state is noted for the end of the page, where all of them are written at once.
        $record = function (Told $row, string $digest, string $at, int $revision, bool $isLast, ?string $person) use (&$records, $source, $set, $how, $now): void {
            $records[$row->key.'#'.$revision] = [
                'legal_entity_id' => $source->company, 'connect_source_id' => $source->source, 'dataset' => $set->key, 'key' => $row->key, 'revision' => $revision,
                'seen_at' => $at, 'taken_at' => $now, 'digest' => $digest, 'body' => (object) $row->body, 'is_gone' => $row->isGone, 'is_last' => $isLast, 'person' => $person,
                'read_by' => $how->readBy, 'version' => $how->version, 'run' => $how->run, 'mode' => $how->mode, 'taken_by' => $how->byUser,
            ];
        };

        foreach ($rows as $row) {
            $stands = $standing[$row->key] ?? null;
            $states[$row->key] = 1;

            if ($stands === null) {
                $digest = self::digest($row);
                $at = $row->at ?? $now;
                $record($row, $digest, $at, 1, true, $row->body[$set->person() ?? ''] ?? null);
                $new = $standing[$row->key] = new Standing(1, 1, $at, $at, $row->at === null, $digest, $row->body, $row->isGone, $row->body[$set->person() ?? ''] ?? null, null, null);
                $count[$row->isGone ? 'gone' : 'fresh']++;

                // Something that is gone and was never seen has nothing to stand with. It is remembered, so that it does not come back late.
                if (! $row->isGone) {
                    [$new->writes, $new->values] = [Standing::WHOLE, $row];
                    $changes[] = [$row->key, 1, $at, null, $row->body, false, false];
                }

                continue;
            }

            $row = self::asItStands($set, $row, $stands->body, $stands->person);
            $digest = self::digest($row);
            $states[$row->key] = $stands->revision;

            if ($digest === $stands->digest && $row->isGone === $stands->isGone) {
                $count['same']++;

                if ($row->at > $stands->confirmedAt && ! $row->isGone) {
                    $stands->confirmedAt = $row->at;
                    $stands->writes = max($stands->writes, Standing::LATER);
                }

                continue;
            }

            // It was missing from a list and is read again: that it was gone was never told by the source itself. Where it was,
            // only a reading that was made to compare says otherwise.
            $isBack = $stands->isGone && ! $row->isGone && ($how->mode === Taking::RECONCILE || ($stands->isOurs && in_array($how->mode, self::READ_NOW, true)));
            $isOld = ! $isBack && $row->at !== null && $row->at < $stands->confirmedAt;
            $isClash = ! $isBack && $row->at === $stands->confirmedAt;

            if (($isOld || ($isClash && $how->mode !== Taking::RECONCILE) || ($row->at === null && $how->mode === Taking::REPLAY)) && ($known = $this->known($source, $set, $row, $records)) !== null) {
                $states[$row->key] = $known;
                $count['same']++;

                continue;
            }

            if ($isOld) {
                $count['older']++;
                $record($row, $digest, $row->at, $states[$row->key] = ++$stands->top, false, $row->body[$set->person() ?? ''] ?? null);

                // It was gone before it was ever seen. Now it is known what it was.
                if ($stands->isGone && $stands->fact === null && $stands->values === null && ! $row->isGone) {
                    [$stands->writes, $stands->values, $stands->goneAt] = [Standing::WHOLE, $row, $stands->at];
                }

                // The same state was told before and after this one. Without a line of its own the older one would seem to have lasted.
                if ($row->at > $stands->at) {
                    self::unset($stands, $row->key, $records, $over);
                    $record(new Told($row->key, $stands->confirmedAt, $stands->body, isGone: $stands->isGone), $stands->digest, $stands->confirmedAt, ++$stands->top, true, $stands->person);
                    [$stands->revision, $stands->at, $stands->record] = [$stands->top, $stands->confirmedAt, null];
                    $stands->writes = max($stands->writes, Standing::LATER);
                }

                continue;
            }

            $at = $isBack || $row->at === null ? max($now, $stands->confirmedAt) : $row->at;
            $person = $row->isGone ? $stands->person : ($row->body[$set->person() ?? ''] ?? null);
            $before = $stands->revision;
            self::unset($stands, $row->key, $records, $over);
            $record($row, $digest, $at, $states[$row->key] = ++$stands->top, true, $person);

            // Read again by a corrected reader it is told differently, and the source did not contradict itself.
            if ($isClash && $how->mode !== Taking::REPLAY && ! $row->isGone && ! $stands->isGone) {
                $clashes[] = [$row->key, $at, [$before, $stands->record], $stands->top, self::differing($stands->body, $row->body)];
            }

            $changes[] = [$row->key, $stands->top, $at, $stands->isGone && $stands->fact === null && $stands->values === null ? null : $stands->body, $row->body, $stands->isGone, $row->isGone];
            $count[$row->isGone ? 'gone' : ($stands->isGone && $stands->fact === null && $stands->values === null ? 'fresh' : 'changed')]++;
            [$stands->revision, $stands->at, $stands->confirmedAt, $stands->isOurs, $stands->digest, $stands->body, $stands->isGone, $stands->person, $stands->record] = [$stands->top, $at, $at, $isBack || $row->at === null, $digest, $row->body, $row->isGone, $person, null];
            $stands->goneAt = $row->isGone ? $at : null;

            if ($row->isGone) {
                $stands->writes = max($stands->writes, Standing::LATER);
            } else {
                [$stands->writes, $stands->values] = [Standing::WHOLE, $row];
            }
        }

        $ids = $this->tables->record($source, $over, array_values($records));
        $this->write($source, $set, $standing, $ids, $now, $zone);
        $this->say($source, $set, $how, $standing, $ids, $changes, $clashes);

        return new Taken($seen, $count['fresh'], $count['changed'], $count['same'], $count['older'], $count['gone'], $refused, $how->mode === Taking::FILE ? $states : []);
    }

    /**
     * @param  array<array-key, Standing>  $standing
     * @param  array<string, int>  $ids
     */
    private function write(SourceScope $source, Dataset $set, array $standing, array $ids, string $now, string $zone): void
    {
        [$whole, $later, $parts] = [[], [], []];

        foreach ($standing as $key => $stands) {
            $key = (string) $key;
            $state = ['key' => $key, 'revision' => $stands->revision, 'fabric_record_id' => $stands->record ?? $ids[$key.'#'.$stands->revision] ?? null, 'seen_at' => $stands->confirmedAt];

            if ($stands->writes === Standing::WHOLE && $stands->values !== null) {
                $body = array_diff_key($stands->values->body, $set->children);
                $whole[] = ['legal_entity_id' => $source->company, 'connect_source_id' => $source->source] + $state
                    + ['taken_at' => $now, 'gone_at' => $stands->goneAt] + $stands->values->sealed + $body + ['on_day' => self::day($set, $stands->values, $stands->confirmedAt, $zone)];

                foreach (array_intersect_key($stands->values->body, $set->children) as $name => $told) {
                    $parts[$name][$key] = $told;
                }
            } elseif ($stands->writes === Standing::LATER && $stands->fact !== null) {
                // Told again, or gone: what it was stays as it was.
                $later[] = $state + ['taken_at' => $stands->record === null ? $now : null, 'gone_at' => $stands->isGone ? $stands->at : null];
            }
        }

        foreach ($whole === [] ? [] : $this->tables->write($set, $source, $whole, $parts) as $key => $id) {
            $standing[$key]->fact = $id;
        }

        $this->tables->touch($set, $source, $later);
    }

    /**
     * @param  array<array-key, Standing>  $standing
     * @param  array<string, int>  $ids
     * @param  list<array{0: string, 1: int, 2: string, 3: ?array<string, mixed>, 4: array<string, mixed>, 5: bool, 6: bool}>  $changes
     * @param  list<array{0: string, 1: string, 2: array{0: int, 1: ?int}, 3: int, 4: list<string>}>  $clashes
     */
    private function say(SourceScope $source, Dataset $set, Taking $how, array $standing, array $ids, array $changes, array $clashes): void
    {
        $told = [];

        foreach ($changes as [$key, $revision, $at, $before, $now, $wasGone, $isGone]) {
            if ($standing[$key]->fact !== null) {
                $told[] = new FactChange($source->company, $source->source, $set->key, $key, $standing[$key]->fact, $ids[$key.'#'.$revision], $revision, CarbonImmutable::parse($at), $how->mode, $before, $now, $wasGone, $isGone);
            }
        }

        if ($told !== []) {
            $this->hub->tell($told);
        }

        foreach ($clashes as [$key, $at, [$before, $record], $revision, $fields]) {
            $this->conflicts->note(new Contradiction($source->company, $source->source, $set->key, $key, CarbonImmutable::parse($at), $record ?? $ids[$key.'#'.$before], $ids[$key.'#'.$revision], $fields));
        }
    }

    /**
     * The row beside what stands. Parts it does not speak of are not gone, so they are those that were told before; and
     * somebody who was forgotten does not come back with the next reading.
     *
     * @param  array<string, mixed>  $body
     */
    private static function asItStands(Dataset $set, Told $row, array $body, ?string $person): Told
    {
        if ($row->isGone) {
            return $row;
        }

        $its = $row->body + array_intersect_key($body, $set->children);
        $about = $set->person();

        if ($about !== null && isset($its[$about]) && $person !== null && $person[0] === 'x') {
            $its[$about] = $person;
        }

        return new Told($row->key, $row->at, $its, $row->sealed);
    }

    /**
     * The number of a state that says the same of the row and was told before, null where there is none.
     *
     * @param  array<string, array<string, mixed>>  $records  those of this page that are not written yet
     */
    private function known(SourceScope $source, Dataset $set, Told $row, array $records): ?int
    {
        $states = $this->tables->states($source, $set->key, $row->key, $row->at);

        foreach ($records as $one) {
            if ($one['key'] === $row->key && ($row->at === null || $one['seen_at'] === $row->at)) {
                $states[] = ['digest' => $one['digest'], 'body' => (array) $one['body'], 'is_gone' => $one['is_gone'], 'revision' => $one['revision']];
            }
        }

        // Read beside each of them, because what the row does not speak of was told by that one.
        return array_find($states, static fn (array $state): bool => $state['is_gone'] === $row->isGone
            && ($state['digest'] === self::digest($row) || $state['digest'] === self::digest(self::asItStands($set, $row, $state['body'], $state['body'][$set->person() ?? ''] ?? null))))['revision'] ?? null;
    }

    /**
     * The state that held so far does not any more.
     *
     * @param  array<string, array<string, mixed>>  $records
     * @param  list<int>  $over
     */
    private static function unset(Standing $stands, string $key, array &$records, array &$over): void
    {
        if ($stands->record !== null) {
            $over[] = $stands->record;
        } else {
            $records[$key.'#'.$stands->revision]['is_last'] = false;
        }
    }

    private static function digest(Told $row): string
    {
        return CanonicalJson::digest($row->isGone ? ['is_gone' => true] : $row->body);
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     * @return list<string>
     */
    private static function differing(array $one, array $other): array
    {
        return array_values(array_filter(array_keys($one + $other), static fn (string $field): bool => self::plain($one[$field] ?? null) !== self::plain($other[$field] ?? null)));
    }

    private static function plain(mixed $value): mixed
    {
        return is_array($value) ? CanonicalJson::encode($value) : $value;
    }

    /** The day it counts for: as told where a day is told, else the day it was then where the company is. */
    private static function day(Dataset $set, Told $row, string $at, string $zone): string
    {
        if (isset($row->body['on_day'])) {
            return $row->body['on_day'];
        }

        $moment = $row->body[$set->moment] ?? $at;

        return strlen($moment) === 10 ? $moment : CarbonImmutable::parse($moment)->setTimezone($zone)->toDateString();
    }

    private function zone(int $company): string
    {
        return $this->clock->zoneOf(LegalEntity::query()->findOrFail($company))['zone'];
    }

    /** A key as it may be repeated where a row is turned down. */
    private static function sayable(string $key): ?string
    {
        try {
            return Reads::key($key);
        } catch (Broken) {
            return null;
        }
    }
}
