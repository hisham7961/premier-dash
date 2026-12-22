<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sealing the audit trail, and saying whether it is still whole.
 *
 * An entry's own mark shows that it was changed. It cannot show that an entry has gone, so entries
 * are also sealed in numbered batches, each carrying the seal of the one before it. Sealing is done
 * afterwards by one writer and not by whoever writes an entry: a chain that every act had to extend
 * would put every act in one queue.
 *
 * What it cannot show, and says: an entry removed before it was sealed leaves only a number nobody
 * used, and somebody who removes the newest entries and the newest seals together leaves a shorter
 * trail that adds up. Each seal is written to the security log as well, which is a different place,
 * and {@see check()} takes the last one from there.
 */
final class AuditTrail
{
    private const BATCH = 5000;

    /** Numbers a check names before it only counts. */
    private const NAMED = 50;

    /** Any constant, so long as nothing else locks on it. */
    private const LOCK = 7_032_025;

    /**
     * Seal every entry that no batch covers yet. Returns how many there were.
     *
     * @param  bool  $everywhere  Look through the whole trail and not only its recent end. An entry
     *                            is late when its transaction outlived the last sealing.
     */
    public function seal(bool $everywhere = false): int
    {
        $sealed = 0;

        do {
            $count = DB::transaction(fn (): int => $this->sealOneBatch($everywhere));
            $sealed += $count;
        } while ($count === self::BATCH);

        return $sealed;
    }

    /**
     * Read the whole trail and say whether anything in it was changed, removed or put there by
     * anything but this application.
     *
     * @param  string|null  $lastSeal  The newest seal as the security log has it, `number=seal`.
     */
    public function check(?string $lastSeal = null): AuditTrailCheck
    {
        $altered = $missing = $foreign = $broken = [];
        $unreadable = $unmarked = $entries = 0;
        $previous = null;
        $expected = 1;

        // The entry the first mark was made on. Everything before it was written before there were
        // marks; anything after it without one was not written by this application.
        $marking = AuditLog::query()->whereNotNull('seal')->min('id');

        $inspect = static function (AuditLog $entry) use (&$altered, &$foreign, &$unreadable, &$unmarked, $marking): void {
            if ($entry->getAttributes()['seal'] === null) {
                $marking !== null && $entry->id > $marking ? $foreign[] = (int) $entry->id : $unmarked++;

                return;
            }

            match (AuditSeal::holdsFor($entry)) {
                false => $altered[] = (int) $entry->id,
                null => $unreadable++,
                true => null,
            };
        };

        foreach (DB::table('audit_seals')->orderBy('number')->lazy(100) as $seal) {
            $covered = $this->entriesOf($seal->entries);
            $covered->each($inspect);
            $entries += $covered->count();

            $gone = $covered->count() === (int) $seal->entry_count
                ? []
                : $this->numbersIn($seal->entries)->diff($covered->pluck('id'))->values()->all();
            $missing = [...$missing, ...$gone];

            $holds = AuditSeal::matches(self::sealText($seal), (string) $seal->seal);
            $unreadable += $holds === null ? 1 : 0;

            // A batch that lost an entry cannot add up, and says so once, by the entry's number.
            // One that lost none and does not add up holds an entry written before there were marks
            // that no longer says what it said when it was sealed.
            if ($holds === false
                || (int) $seal->number !== $expected
                || $seal->previous_seal !== $previous
                || ($gone === [] && self::digestOf($covered) !== $seal->entries_digest)) {
                $broken[] = (int) $seal->number;
            }

            // From the seal that is there, so that one lost batch is reported once.
            $expected = (int) $seal->number + 1;
            $previous = $seal->seal;
        }

        $waiting = 0;

        foreach ($this->unsealed(everywhere: true)->lazyById(self::BATCH) as $entry) {
            $inspect($entry);
            $waiting++;
        }

        return new AuditTrailCheck(
            entries: $entries + $waiting,
            altered: count($altered),
            missing: count($missing),
            foreign: count($foreign),
            brokenSeals: count($broken),
            unreadable: $unreadable,
            unmarked: $unmarked,
            waiting: $waiting,
            cutShort: $lastSeal !== null && ! $this->holdsSeal($lastSeal),
            entriesToLookAt: array_slice([...$altered, ...$foreign, ...$missing], 0, self::NAMED),
            sealsToLookAt: array_slice($broken, 0, self::NAMED),
            lastSeal: $previous === null ? null : ($expected - 1).'='.$previous,
        );
    }

    private function sealOneBatch(bool $everywhere): int
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);

        $entries = $this->unsealed($everywhere)->orderBy('id')->limit(self::BATCH)->get();

        if ($entries->isEmpty()) {
            return 0;
        }

        $last = DB::table('audit_seals')->orderByDesc('number')->first(['number', 'seal']);

        $seal = (object) [
            'number' => (int) ($last->number ?? 0) + 1,
            'entries' => self::rangesOf($entries->pluck('id')->map(intval(...))->all()),
            'entry_count' => $entries->count(),
            'entries_digest' => self::digestOf($entries),
            'previous_seal' => $last->seal ?? null,
            'sealed_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:sO'),
        ];

        $seal->seal = AuditSeal::of(self::sealText($seal));

        DB::table('audit_seals')->insert((array) $seal);

        // Out of the database, where whoever could shorten both the trail and its seals cannot
        // reach. This is what `--last-seal` is read from.
        Log::channel('security')->info('audit.sealed', [
            'last_seal' => "{$seal->number}={$seal->seal}",
            'entries' => $seal->entry_count,
        ]);

        return $entries->count();
    }

    /** @return Builder<AuditLog> */
    private function unsealed(bool $everywhere): Builder
    {
        $entries = AuditLog::query()->whereNotExists(static fn (QueryBuilder $seals) => $seals
            ->selectRaw('1')
            ->from('audit_seals')
            ->whereRaw('audit_seals.entries @> audit_logs.id'));

        if ($everywhere) {
            return $entries;
        }

        $newest = DB::table('audit_seals')->orderByDesc('number')->selectRaw('upper(entries) AS upto')->value('upto');

        return $entries->where('id', '>', (int) $newest - 2 * self::BATCH);
    }

    /** @return Collection<int, AuditLog> */
    private function entriesOf(string $ranges): Collection
    {
        return AuditLog::query()
            ->whereRaw('id >= lower(?::int8multirange) AND id < upper(?::int8multirange) AND ?::int8multirange @> id', [$ranges, $ranges, $ranges])
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, int> */
    private function numbersIn(string $ranges): Collection
    {
        return collect(DB::select(
            'SELECT generate_series(lower(piece), upper(piece) - 1) AS id FROM unnest(?::int8multirange) AS piece',
            [$ranges],
        ))->map(static fn (object $row): int => (int) $row->id);
    }

    private function holdsSeal(string $lastSeal): bool
    {
        [$number, $seal] = array_pad(explode('=', $lastSeal, 2), 2, '');

        return DB::table('audit_seals')->where('number', (int) $number)->where('seal', $seal)->exists();
    }

    /** @param Collection<int, AuditLog> $entries */
    private static function digestOf(Collection $entries): string
    {
        $digest = hash_init('sha256');

        foreach ($entries as $entry) {
            hash_update($digest, $entry->id.' '.($entry->getAttributes()['seal'] ?? AuditSeal::digestOf($entry))."\n");
        }

        return hash_final($digest);
    }

    private static function sealText(object $seal): string
    {
        return implode('|', [
            (int) $seal->number,
            (string) $seal->entries,
            (int) $seal->entry_count,
            (string) $seal->entries_digest,
            (string) $seal->previous_seal,
            CarbonImmutable::parse($seal->sealed_at)->utc()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * `{[1,4),[7,8)}`, as PostgreSQL writes it back.
     *
     * @param  non-empty-list<int>  $ids  In order.
     */
    private static function rangesOf(array $ids): string
    {
        $ranges = [];
        $from = $previous = array_shift($ids);

        foreach ([...$ids, null] as $id) {
            if ($id === $previous + 1) {
                $previous = $id;

                continue;
            }

            $ranges[] = '['.$from.','.($previous + 1).')';
            $from = $previous = $id;
        }

        return '{'.implode(',', $ranges).'}';
    }
}
