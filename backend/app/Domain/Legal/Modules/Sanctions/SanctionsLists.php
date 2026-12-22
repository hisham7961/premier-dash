<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\SanctionsListEntry;
use App\Models\SanctionsListVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Taking in a sanctions list somebody downloaded from its publisher.
 *
 * There is no feed, so a list is as good as the file and what the person says about it: who
 * published it and on which day. A file with no publication day is taken in and every comparison
 * with it reads as out of date, because nobody can say what it is missing.
 */
final readonly class SanctionsLists
{
    /** The columns read. `aliases` holds several names separated by a semicolon. */
    public const COLUMNS = ['reference', 'name', 'aliases', 'type'];

    public const MOST_ROWS = 100000;

    private const KINDS = [
        'person' => 'person', 'individual' => 'person', 'organisation' => 'organisation',
        'organization' => 'organisation', 'entity' => 'organisation', 'company' => 'organisation',
        'vessel' => 'vessel', 'ship' => 'vessel',
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{list_key: string, publisher: string, publisher_ar: string, published_on?: string|null, notes?: string|null}  $about
     * @return array{0: SanctionsListVersion|null, 1: list<string>, 2: array{names: int, ignored_columns: list<string>}}
     */
    public function takeIn(string $path, array $about, User $by): array
    {
        $empty = ['names' => 0, 'ignored_columns' => []];
        $digest = hash_file('sha256', $path);

        if ($digest === false) {
            return [null, ['unreadable:file'], $empty];
        }

        $known = SanctionsListVersion::query()
            ->where('list_key', $about['list_key'])
            ->where('content_digest', $digest)
            ->exists();

        if ($known) {
            return [null, ['already_uploaded:file'], $empty];
        }

        [$names, $entries, $ignored, $problems] = $this->read($path);

        if ($problems !== []) {
            return [null, $problems, ['names' => 0, 'ignored_columns' => $ignored]];
        }

        $list = DB::transaction(function () use ($about, $digest, $names, $entries, $by): SanctionsListVersion {
            $list = SanctionsListVersion::query()->create([
                'source_key' => ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS,
                'list_key' => $about['list_key'],
                'publisher' => $about['publisher'],
                'publisher_ar' => $about['publisher_ar'],
                'published_at' => $about['published_on'] ?? null,
                'retrieved_at' => CarbonImmutable::now(),
                'entry_count' => $entries,
                'content_digest' => $digest,
                'notes' => $about['notes'] ?? null,
            ]);

            foreach (array_chunk($names, 1000) as $chunk) {
                SanctionsListEntry::query()->insert(array_map(static fn (array $row): array => [
                    ...$row, 'sanctions_list_version_id' => $list->id, 'created_at' => now(), 'updated_at' => now(),
                ], $chunk));
            }

            $this->audit->log('legal.sanctions_list.uploaded', $list, [], [
                'list_key' => $list->list_key, 'entries' => $entries, 'names' => count($names),
                'published_on' => $about['published_on'] ?? null,
            ], $by);

            return $list;
        });

        return [$list->refresh(), [], ['names' => count($names), 'ignored_columns' => $ignored]];
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: int, 2: list<string>, 3: list<string>}
     */
    private function read(string $path): array
    {
        $file = fopen($path, 'rb');

        if ($file === false) {
            return [[], 0, [], ['unreadable:file']];
        }

        try {
            $header = fgetcsv($file, escape: '');
            $columns = $this->columns(is_array($header) ? $header : []);
            $ignored = array_values(array_diff(array_keys($columns), self::COLUMNS));

            foreach (['reference', 'name'] as $needed) {
                if (! isset($columns[$needed])) {
                    return [[], 0, $ignored, ['missing_column:'.$needed]];
                }
            }

            $names = [];
            $references = [];
            $line = 1;

            while (($row = fgetcsv($file, escape: '')) !== false) {
                $line++;

                if ($row === [null]) {
                    continue;
                }

                if (count($references) >= self::MOST_ROWS) {
                    return [[], 0, $ignored, ['too_many_rows:'.self::MOST_ROWS]];
                }

                $cell = static fn (string $column): string => isset($columns[$column])
                    ? trim((string) ($row[$columns[$column]] ?? '')) : '';
                $reference = $cell('reference');
                $name = $cell('name');

                if ($reference === '' || $name === '' || ! mb_check_encoding($reference.$name.$cell('aliases'), 'UTF-8')) {
                    // A list with a hole in it is not taken in short: the missing line could be the one.
                    return [[], 0, $ignored, ['unreadable_line:'.$line]];
                }

                $references[$reference] = true;
                $kind = self::KINDS[mb_strtolower($cell('type'))] ?? 'unstated';

                foreach ([$name, ...array_map(trim(...), explode(';', $cell('aliases')))] as $index => $one) {
                    $compared = NameComparison::reduce($one);

                    if ($compared === '') {
                        continue;
                    }

                    $names[$reference."\0".$compared] ??= [
                        'entry_reference' => mb_substr($reference, 0, 160),
                        'entry_kind' => $kind,
                        'name' => mb_substr($one, 0, 255),
                        'compared_name' => $compared,
                        'is_alias' => $index > 0,
                    ];
                }
            }
        } finally {
            fclose($file);
        }

        return $names === []
            ? [[], 0, $ignored, ['empty:file']]
            : [array_values($names), count($references), $ignored, []];
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function columns(array $header): array
    {
        $columns = [];

        foreach ($header as $index => $title) {
            $title = mb_strtolower(trim(str_replace("\u{FEFF}", '', (string) $title)));

            if ($title !== '') {
                $columns[$title] = $index;
            }
        }

        return $columns;
    }
}
