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
use App\Domain\Fabric\Datasets\Field;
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
 * older one that comes late is kept as a record and changes nothing that stands. What was worked out from a state that was
 * told before takes the place of that state and of no other.
 */
final readonly class Intake implements TakesFactsIn
{
    /** A page is one transaction. A longer one goes in as several, each whole. */
    public const PAGE = 1_000;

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
            // What a message brings in while this is read is not in the answer, and is not missing from it.
            $before = $how->whole === null ? 0 : $this->tables->last();

            foreach ($rows as $row) {
                $page[] = $row;
                $there[] = $row->key;

                if (count($page) === self::PAGE) {
                    $taken = $taken->and($this->page($source, $set, $page, $how, $zone));
                    $page = [];
                }
            }

            $taken = $page === [] ? $taken : $taken->and($this->page($source, $set, $page, $how, $zone));

            // Reached only when the rows came to their end: whoever breaks off throws, and then nothing is missing yet.
            return $how->whole === null || in_array('', array_map(trim(...), $there), true) ? $taken : $taken->and($this->absent($source, $set, $how->whole, $there, $how, null, $before));
        });
    }

    /**
     * Marks as gone what stands in these days of the source and is not among the keys it gave. For a reading that brought
     * its pages in one by one and came to its end: only then does it know that something is missing.
     *
     * @param  list<string>  $there  every key the source gave for these days, those that were turned down too
     * @param  ?CarbonImmutable  $began  when the source was asked: what came in since then, by a message or a file, could not be named
     */
    public function missing(SourceScope $source, string $dataset, Span $whole, array $there, Taking $how, ?CarbonImmutable $began = null): Taken
    {
        return $this->absent($source, Datasets::get($dataset), $whole, $there, $how, $began?->utc()->format(Reads::MOMENT), null);
    }

    /** @param  list<string>  $there */
    private function absent(SourceScope $source, Dataset $set, Span $whole, array $there, Taking $how, ?string $since, ?int $after): Taken
    {
        // Nothing stands under a number that cannot be one, so it says nothing of what is missing.
        $there = array_values(array_unique(array_filter(array_map(self::keyOf(...), $there), is_string(...))));

        return $this->entities->runOnly($source->company, fn (): Taken => DB::transaction(function () use ($source, $set, $whole, $there, $how, $since, $after): Taken {
            $this->tables->takeTurns($source->source, $set->key);

            if (! $this->tables->isGiven($source)) {
                return new Taken(0);
            }

            $gone = $this->tables->missing($set, $source, $whole->from->toDateString(), $whole->to->toDateString(), $there, $since, $after);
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
                    $rows[] = $was === null || $was['is_gone'] ? new Told((string) $key, null, [], isGone: true) : $this->reads->again($set, $source, (string) $key, $was['body'], $was['words']);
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
                return new Taken(count($rows), refused: array_map(static fn (Row $row): array => ['key' => self::keyOf($row->key), 'why' => 'source_not_given', 'field' => null], $rows));
            }

            $now = CarbonImmutable::now('UTC');
            $from = $this->retention->keptFrom($source->company, $set->key);
            [$told, $refused, $past] = [[], [], []];

            foreach ($rows as $row) {
                try {
                    $one = $this->reads->row($set, $row, $source, $now);

                    if ($from !== null && ! $one->isGone && self::isPast($set, $one, $from, $now->format(Reads::MOMENT), $zone)) {
                        $past[$one->key] = true;
                    }

                    $told[] = $one;
                } catch (Broken $broken) {
                    $refused[] = ['key' => self::keyOf($row->key), 'why' => $broken->why, 'field' => $broken->field];
                }
            }

            // What stands here goes on hearing how it went, however long ago it began.
            $past = $past === [] ? [] : array_diff_key($past, array_fill_keys($this->tables->among($set, $source, array_map(strval(...), array_keys($past))), true));

            foreach ($told as $nth => $one) {
                if (isset($past[$one->key])) {
                    $refused[] = ['key' => $one->key, 'why' => 'past_keeping', 'field' => $set->moment];
                    unset($told[$nth]);
                }
            }

            return $this->told($source, $set, array_values($told), $how, $zone, count($rows), $refused);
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
        $record = function (Told $row, string $digest, string $at, int $revision, bool $isLast, ?string $person, bool $isOurs) use (&$records, $source, $set, $how, $now): void {
            $records[$row->key.'#'.$revision] = [
                'legal_entity_id' => $source->company, 'connect_source_id' => $source->source, 'dataset' => $set->key, 'key' => $row->key, 'revision' => $revision,
                'seen_at' => $at, 'taken_at' => $now, 'digest' => $digest, 'body' => (object) $row->body, 'is_gone' => $row->isGone, 'is_ours' => $isOurs, 'is_last' => $isLast, 'person' => $person,
                'read_by' => $how->readBy, 'version' => $how->version, 'run' => $how->run, 'mode' => $how->mode,
            ];
        };

        foreach ($rows as $row) {
            $stands = $standing[$row->key] ?? null;
            $states[$row->key] = 1;

            if ($row->workedOutFrom !== null) {
                // Something else was told of it since, and that was not read again here.
                if ($stands?->record !== $row->workedOutFrom) {
                    $count['older']++;

                    continue;
                }

                // It is told for as long as the state it was worked out from was.
                $row = new Told($row->key, $row->at === null ? null : $stands->confirmedAt, $row->body, $row->sealed, emptied: $row->emptied, assumed: $row->assumed, workedOutFrom: $row->workedOutFrom);
            }

            if ($stands === null) {
                $digest = self::digest($row);
                $at = $row->at ?? $now;
                $record($row, $digest, $at, 1, true, $row->body[$set->person() ?? ''] ?? null, $row->at === null);
                $new = $standing[$row->key] = new Standing(1, 1, $at, $at, $row->at === null, $digest, $row->body, $row->isGone, $row->body[$set->person() ?? ''] ?? null, null, null);
                $count[$row->isGone ? 'gone' : 'fresh']++;

                // Something that is gone and was never seen has nothing to stand with. It is remembered, so that it does not come back late.
                if (! $row->isGone) {
                    [$new->writes, $new->values] = [Standing::WHOLE, $row];
                    $changes[] = [$row->key, 1, $at, null, $row->body, false, false, $row->at !== null, false];
                }

                continue;
            }

            $said = $row;

            try {
                $row = self::asItStands($set, $said, $stands->body, $stands->person, $how, $stands->values->sealed ?? []);
            } catch (Broken $broken) {
                $refused[] = ['key' => $said->key, 'why' => $broken->why, 'field' => $broken->field];

                continue;
            }

            $digest = self::digest($row);
            $states[$row->key] = $stands->revision;

            if ($digest === $stands->digest && $row->isGone === $stands->isGone) {
                $count['same']++;

                // Gone, and told so again for a later moment: nothing from in between brings it back.
                if ($row->at !== null && $row->at > $stands->confirmedAt) {
                    // Where no fact holds the moment, or the source says itself now what we only concluded, it is a state of its own.
                    if ($row->isGone && ($stands->isOurs || ($stands->fact === null && $stands->values === null))) {
                        self::unset($stands, $row->key, $records, $over);
                        $record($row, $digest, $row->at, ++$stands->top, true, $stands->person, false);
                        [$stands->revision, $stands->at, $stands->isOurs, $stands->record] = [$stands->top, $row->at, false, null];
                        $stands->goneAt = $row->at;
                    }

                    $stands->confirmedAt = $row->at;
                    $stands->writes = max($stands->writes, Standing::LATER);
                }

                continue;
            }

            // It was missing from a list and is read again: that it was gone was never told by the source itself. Where it was,
            // only a reading that was made to compare says otherwise.
            $isNow = in_array($how->mode, self::READ_NOW, true) || ($how->mode === Taking::FILE && $how->whole !== null);
            $isBack = $stands->isGone && ! $row->isGone && ($how->mode === Taking::RECONCILE || ($stands->isOurs && $isNow));
            $isOld = ! $isBack && $row->at !== null && $row->at < $stands->confirmedAt;
            $isClash = ! $isBack && $row->at === $stands->confirmedAt;

            if (($isOld || ($isClash && $how->mode !== Taking::RECONCILE) || ($row->at === null && $how->mode === Taking::REPLAY)) && ($known = $this->known($source, $set, $said, $records, $how)) !== null) {
                $states[$row->key] = $known;
                $count['same']++;

                continue;
            }

            if ($isOld) {
                // What it is silent of was then what was told before it, and not what is known since.
                try {
                    $row = $this->asItWasThen($source, $set, $said, $records, $how);
                } catch (Broken $broken) {
                    $refused[] = ['key' => $said->key, 'why' => $broken->why, 'field' => $broken->field];

                    continue;
                }

                $count['older']++;
                $record($row, self::digest($row), $said->at, $states[$row->key] = ++$stands->top, false, $row->body[$set->person() ?? ''] ?? null, false);

                // It was gone before it was ever seen. Now it is known what it was.
                if ($stands->isGone && $stands->fact === null && $stands->values === null && ! $row->isGone) {
                    [$stands->writes, $stands->values, $stands->goneAt, $stands->body] = [Standing::WHOLE, $row, $stands->at, $row->body];
                }

                // The same state was told before and after this one. Without a line of its own the older one would seem to have lasted.
                if ($row->at > $stands->at) {
                    self::unset($stands, $row->key, $records, $over);
                    $record(new Told($row->key, $stands->confirmedAt, $stands->isGone ? [] : $stands->body, isGone: $stands->isGone), $stands->digest, $stands->confirmedAt, ++$stands->top, true, $stands->person, $stands->isOurs);
                    [$stands->revision, $stands->at, $stands->record] = [$stands->top, $stands->confirmedAt, null];
                    $stands->writes = max($stands->writes, Standing::LATER);
                }

                continue;
            }

            $at = $isBack || $row->at === null ? max($now, $stands->confirmedAt) : $row->at;
            $person = $row->isGone ? $stands->person : ($row->body[$set->person() ?? ''] ?? null);
            $before = $stands->revision;
            self::unset($stands, $row->key, $records, $over);
            $isOurs = $isBack || $row->at === null;
            $record($row, $digest, $at, $states[$row->key] = ++$stands->top, true, $person, $isOurs);

            // Read again by a corrected reader it is told differently, and the source did not contradict itself.
            if ($isClash && $how->mode !== Taking::REPLAY && ! $row->isGone && ! $stands->isGone) {
                $clashes[] = [$row->key, $at, [$before, $stands->record], $stands->top, self::differing($stands->body, $row->body)];
            }

            $changes[] = [$row->key, $stands->top, $at, $stands->isGone && $stands->fact === null && $stands->values === null ? null : ($stands->isGone ? [] : $stands->body), $row->body, $stands->isGone, $row->isGone, ! $isOurs, $row->workedOutFrom !== null];
            $count[$row->isGone ? 'gone' : ($stands->isGone && $stands->fact === null && $stands->values === null ? 'fresh' : 'changed')]++;
            [$stands->revision, $stands->at, $stands->confirmedAt, $stands->isOurs, $stands->digest, $stands->body, $stands->isGone, $stands->person, $stands->record] = [$stands->top, $at, $at, $isOurs, $digest, $row->isGone ? $stands->body : $row->body, $row->isGone, $person, null];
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
        [$whole, $later, $parts, $isNew] = [[], [], [], true];
        $closed = $this->closed($source, $set, $standing);

        foreach ($standing as $key => $stands) {
            $key = (string) $key;
            $state = ['key' => $key, 'revision' => $stands->revision, 'fabric_record_id' => $stands->record ?? $ids[$key.'#'.$stands->revision] ?? null, 'seen_at' => $stands->confirmedAt];

            if ($stands->writes === Standing::WHOLE && $stands->values !== null) {
                $body = array_diff_key($stands->values->body, $set->children);
                $isNew = $isNew && $stands->fact === null;
                $whole[] = ['legal_entity_id' => $source->company, 'connect_source_id' => $source->source] + $state
                    + ['taken_at' => $now, 'gone_at' => $stands->goneAt] + $stands->values->sealed + ($closed[$key] ?? []) + $body + ['on_day' => self::day($set, $stands->values, $stands->confirmedAt, $zone)];

                foreach (array_intersect_key($stands->values->body, $set->children) as $name => $told) {
                    $parts[$name][$key] = $told;
                }
            } elseif ($stands->writes === Standing::LATER && $stands->fact !== null) {
                // Told again, or gone: what it was stays as it was.
                $later[] = $state + ['taken_at' => $stands->record === null ? $now : null, 'gone_at' => $stands->isGone ? $stands->at : null,
                    // What has no day of its own counts for the one it was last told on.
                    'on_day' => $stands->isGone || isset($stands->body['on_day']) || isset($stands->body[$set->moment]) ? null : self::day($set, new Told($key, null, $stands->body), $stands->confirmedAt, $zone)];
            }
        }

        foreach ($whole === [] ? [] : $this->tables->write($set, $source, $whole, $parts, $isNew) as $key => $id) {
            $standing[$key]->fact = $id;
        }

        $this->tables->touch($set, $source, $later);
    }

    /**
     * @param  array<array-key, Standing>  $standing
     * @param  array<string, int>  $ids
     * @param  list<array{0: string, 1: int, 2: string, 3: ?array<string, mixed>, 4: array<string, mixed>, 5: bool, 6: bool, 7: bool, 8: bool}>  $changes
     * @param  list<array{0: string, 1: string, 2: array{0: int, 1: ?int}, 3: int, 4: list<string>}>  $clashes
     */
    private function say(SourceScope $source, Dataset $set, Taking $how, array $standing, array $ids, array $changes, array $clashes): void
    {
        [$told, $moments] = [[], []];

        foreach ($changes as [$key, $revision, $at, $before, $now, $wasGone, $isGone, $isSaid, $isReadAgain]) {
            if ($standing[$key]->fact !== null) {
                $told[] = new FactChange($source->company, $source->source, $set->key, $key, $standing[$key]->fact, $ids[$key.'#'.$revision], $revision, $moments[$at] ??= CarbonImmutable::parse($at), $how->mode, $before, $now, $wasGone, $isGone, $isSaid, $isReadAgain);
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
     * The row beside what stands. Whatever it does not speak of, a field, a part or a field of a part, is what was told
     * before; what it tells empty is not known any more. An amount is only kept in the currency it was told in. And
     * somebody who was forgotten does not come back with the next reading.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $sealed
     */
    private static function asItStands(Dataset $set, Told $row, array $body, ?string $person, Taking $how, array $sealed = []): Told
    {
        if ($row->isGone) {
            return $row;
        }

        $its = self::beside($set, $row->body, $body, $row->emptied, $row->assumed, $how, null, null);

        foreach ($set->children as $name => $part) {
            if (! isset($row->body[$name]) && ! isset($body[$name])) {
                continue;
            }

            $was = array_column($body[$name] ?? [], null, 'key');
            $its[$name] = array_map(
                static fn (array $one): array => ['key' => $one['key']] + self::beside($part, $one, $was[$one['key']] ?? [], $row->emptied[$name][$one['key']] ?? [], $row->assumed[$name][$one['key']] ?? [], $how, $its['currency'] ?? null, $body['currency'] ?? null),
                $row->body[$name] ?? array_map(static fn (array $one): array => ['key' => $one['key']], $body[$name]),
            );
        }

        $about = $set->person();

        if ($about !== null && isset($its[$about]) && $person !== null && $person[0] === 'x') {
            $its[$about] = $person;
        }

        return new Told($row->key, $row->at, $its, $row->sealed + array_intersect_key($sealed, $its), workedOutFrom: $row->workedOutFrom);
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, mixed>  $was
     * @param  array<string, mixed>  $emptied
     * @param  array<string, mixed>  $assumed
     * @param  ?string  $above  the currency of what it belongs to, and the one that had before
     * @return array<string, mixed>
     */
    private static function beside(Dataset $set, array $told, array $was, array $emptied, array $assumed, Taking $how, ?string $above, ?string $aboveBefore): array
    {
        $its = $told;

        foreach ($set->fields as $name => $field) {
            if (isset($assumed[$name])) {
                // What the source says of all its things gives way to what it said of this one. Whether tax is inside is asked anew where everything is.
                $its[$name] = match (true) {
                    $name === 'is_tax_inside' && in_array($how->mode, [Taking::RECONCILE, Taking::REPLAY], true) => $told[$name],
                    isset($was[$name]) && ($name !== 'currency' || $above === null || $was[$name] !== $aboveBefore) => $was[$name],
                    $name === 'currency' && $above !== null => $above,
                    default => $told[$name],
                };
            } elseif (! isset($told[$name]) && ! isset($emptied[$name]) && isset($was[$name])) {
                $its[$name] = $was[$name];
            }
        }

        foreach ($set->fields as $name => $field) {
            $in = isset($its[$name]) ? Reads::currencyOf($field) : null;

            if ($in === null) {
                continue;
            }

            [$now, $before] = isset($set->fields[$in]) ? [$its[$in] ?? null, $was[$in] ?? null] : [$above, $aboveBefore];

            if (! isset($told[$name]) && $now !== $before) {
                unset($its[$name]);
            } elseif (isset($assumed[$in]) && ! isset($was[$in]) && $in !== 'currency' && isset($its['currency']) && $its['currency'] !== $now) {
                throw new Broken('currency_unknown', $in);
            }
        }

        return $its;
    }

    /**
     * The older row beside what was known when it was told. Whoever was forgotten in any state of this thing is not brought
     * back by it, although somebody else stands there since.
     *
     * @param  array<string, array<string, mixed>>  $records  those of this page that are not written yet
     */
    private function asItWasThen(SourceScope $source, Dataset $set, Told $row, array $records, Taking $how): Told
    {
        if ($row->isGone) {
            return $row;
        }

        $states = array_filter($this->states($source, $set, $row->key, null, $records), static fn (array $state): bool => ! $state['is_gone']);
        $before = array_filter($states, static fn (array $state): bool => $state['seen_at'] <= $row->at);
        usort($before, static fn (array $one, array $other): int => $one['seen_at'] <=> $other['seen_at']);
        $its = $row->body[$set->person() ?? ''] ?? null;
        $persons = array_filter(array_column($states, 'person'), is_string(...));
        $forgotten = $its === null || in_array($its, $persons, true) ? null : array_find($persons, static fn (string $one): bool => $one[0] === 'x');
        $last = $before === [] ? [] : $before[count($before) - 1]['body'];

        return self::asItStands($set, $row, $last, $forgotten ?? $last[$set->person() ?? ''] ?? null, $how);
    }

    /**
     * The number of a state that says the same of the row and was told before, null where there is none.
     *
     * @param  array<string, array<string, mixed>>  $records  those of this page that are not written yet
     */
    private function known(SourceScope $source, Dataset $set, Told $row, array $records, Taking $how): ?int
    {
        // Read beside each of them, because what the row does not speak of was told by that one.
        return array_find($this->states($source, $set, $row->key, $row->at, $records), static function (array $state) use ($set, $row, $how): bool {
            try {
                return $state['is_gone'] === $row->isGone
                    && ($state['digest'] === self::digest($row) || $state['digest'] === self::digest(self::asItStands($set, $row, $state['body'], $state['body'][$set->person() ?? ''] ?? null, $how)));
            } catch (Broken) {
                return false;
            }
        })['revision'] ?? null;
    }

    /**
     * Every state of a thing, or those of a moment, with what this page has not written yet.
     *
     * @param  array<string, array<string, mixed>>  $records
     * @return list<array{digest: string, body: array<string, mixed>, is_gone: bool, person: ?string, seen_at: string, revision: int}>
     */
    private function states(SourceScope $source, Dataset $set, string $key, ?string $at, array $records): array
    {
        $states = $this->tables->states($source, $set->key, $key, $at);

        foreach ($records as $one) {
            if ($one['key'] === $key && ($at === null || $one['seen_at'] === $at)) {
                $states[] = ['digest' => $one['digest'], 'body' => (array) $one['body'], 'is_gone' => $one['is_gone'], 'person' => $one['person'], 'seen_at' => $one['seen_at'], 'revision' => $one['revision']];
            }
        }

        return $states;
    }

    /**
     * The closed texts of facts whose row was silent of them: they stay as they are. Without one there is none, and what
     * stands for it in a record is never written in its place.
     *
     * @param  array<array-key, Standing>  $standing
     * @return array<array-key, array<string, ?string>>
     */
    private function closed(SourceScope $source, Dataset $set, array $standing): array
    {
        $fields = array_keys(array_filter($set->fields, static fn (Field $field): bool => $field->type === 'private'));
        $silent = $fields === [] ? [] : array_filter($standing, static fn (Standing $one): bool => $one->writes === Standing::WHOLE && $one->values !== null
            && array_diff_key(array_intersect_key($one->values->body, array_flip($fields)), $one->values->sealed) !== []);
        $keys = array_map(strval(...), array_keys($silent));

        return $keys === [] ? [] : $this->tables->closed($set, $source, $keys, $fields) + array_fill_keys($keys, array_fill_keys($fields, null));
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

    /** Whether a thing nobody has here yet is older than what is kept. One that goes on is not, and one that is over counts from its end. */
    private static function isPast(Dataset $set, Told $row, string $from, string $now, string $zone): bool
    {
        if ($set->goesOn !== null && $set->goesOn->isOn($row->body)) {
            return false;
        }

        $ended = $set->goesOn === null ? null : $set->goesOn->endOf($row->body) ?? $row->at;
        $day = self::day($set, $row, $row->at ?? $now, $zone);

        return $day < $from && ($ended === null || (strlen($ended) === 10 ? $ended : CarbonImmutable::parse($ended)->setTimezone($zone)->toDateString()) < $from);
    }

    private function zone(int $company): string
    {
        return $this->clock->zoneOf(LegalEntity::query()->findOrFail($company))['zone'];
    }

    /** The number of a thing as it is kept and may be repeated, or null for one that cannot be. */
    public static function keyOf(string $key): ?string
    {
        try {
            return Reads::key($key);
        } catch (Broken) {
            return null;
        }
    }
}
