<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectImport;
use App\Models\ConnectImportRow;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What came in from a source before: asked by the numbers a file brings, and never by what stands in it. */
final class Stands
{
    /**
     * Which of these numbers stand already.
     *
     * @param  list<string>  $keys
     * @return array<array-key, array{gone: bool, revision: int, seen: string, state: ?string, day: ?string, amount: ?string, currency: ?string}> the last four of a movement
     */
    public function among(ConnectSource $source, string $dataset, array $keys): array
    {
        $stands = [];

        // The numbers go as one list: hundreds of them, each bound by itself, take longer to be read than to be found.
        foreach ($keys === [] ? [] : $this->of($source, $dataset)->whereRaw('key = any (array(select jsonb_array_elements_text(?::jsonb)))', [json_encode($keys, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)])->get(['key', 'gone_at', 'revision', 'seen_at', ...($dataset === 'movements' ? ['state', 'booked_on', 'amount', 'currency'] : [])]) as $one) {
            $stands[(string) $one->key] = [
                'gone' => $one->gone_at !== null, 'revision' => (int) $one->revision, 'seen' => (string) $one->seen_at,
                'state' => $one->state ?? null, 'day' => $one->booked_on ?? null, 'amount' => $one->amount ?? null, 'currency' => $one->currency ?? null,
            ];
        }

        return $stands;
    }

    /**
     * Those of these numbers that a file told which was taken back since, with the last moment another file told of
     * them. What was told for that moment or a later one holds again when it is brought again, although it is older than
     * the taking back.
     *
     * @param  list<string>  $keys
     * @return array<array-key, ?CarbonImmutable> null where no file is left that told of it
     */
    public function takenBack(ConnectSource $source, string $dataset, array $keys): array
    {
        // Most sources never had one taken back, and then there is nothing to look for behind each of the rows.
        $wasOne = $keys !== [] && DB::table('connect_imports')->where('connect_source_id', $source->id)->where('legal_entity_id', $source->legal_entity_id)->where('state', ConnectImport::UNDONE)->exists();
        $rows = ! $wasOne ? [] : DB::select("select r.key, max(r.said_at) filter (where i.state in ('taking', 'taken', 'stopped')) as said_at from connect_import_rows r join connect_imports i on i.id = r.connect_import_id
            where r.connect_source_id = ? and r.legal_entity_id = ? and r.dataset = ? and r.was <> 'refused' and r.key in (select jsonb_array_elements_text(?::jsonb)) group by r.key having bool_or(i.state = 'undone')",
            [$source->id, $source->legal_entity_id, $dataset, json_encode($keys, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);

        return array_map(static fn (?string $at): ?CarbonImmutable => $at === null ? null : CarbonImmutable::parse($at)->utc(), array_column($rows, 'said_at', 'key'));
    }

    /**
     * The movements that carry a number or a reference, and an amount.
     *
     * @return list<string> two at most
     */
    public function movementsOf(ConnectSource $source, ?string $number, ?string $reference, string $amount): array
    {
        return $this->of($source, 'movements')->whereNull('gone_at')->where('amount', $amount)
            ->when($number !== null, static fn (Builder $query) => $query->where('key', mb_substr((string) $number, 0, 150)))->when($reference !== null, static fn (Builder $query) => $query->where('reference', $reference))
            ->limit(2)->pluck('key')->map(strval(...))->all();
    }

    /**
     * How many movements stand on each of these days with the same amount.
     *
     * @return Generator<int, array{day: string, amount: string, currency: string, rows: int}>
     */
    public function movementsByDay(ConnectSource $source, string $from, string $to): Generator
    {
        foreach ($this->of($source, 'movements')->whereNull('gone_at')->whereBetween('booked_on', [$from, $to])->groupBy('booked_on', 'amount', 'currency')->selectRaw('booked_on, amount, currency, count(*) as rows')->cursor() as $one) {
            yield ['day' => (string) $one->booked_on, 'amount' => (string) $one->amount, 'currency' => (string) $one->currency, 'rows' => (int) $one->rows];
        }
    }

    /**
     * What is told of these numbers now, by field.
     *
     * @param  list<string>  $keys
     * @return array<array-key, array<string, mixed>>
     */
    public function said(ConnectSource $source, string $dataset, array $keys): array
    {
        return $keys === [] ? [] : array_map(static fn (string $body): array => (array) json_decode($body, true), DB::table('fabric_records')->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)
            ->where('dataset', $dataset)->where('is_last', true)->where('is_gone', false)->whereIn('key', $keys)->pluck('body', 'key')->all());
    }

    /**
     * What other files told of these days and still stands, by the table each was read by.
     *
     * @param  list<string>  $days
     * @return list<array{body: array<string, mixed>, rows: int}>
     */
    public function byShape(ConnectSource $source, ConnectImport $but, string $dataset, array $days): array
    {
        $rows = $days === [] ? [] : DB::select('select m.body, x.rows from (
                select i.connect_mapping_id, count(distinct f.id) as rows from '.Datasets::get($dataset)->table().' f
                join connect_import_rows r on r.connect_source_id = f.connect_source_id and r.legal_entity_id = f.legal_entity_id and r.dataset = ? and r.key = f.key and r.was <> \'refused\'
                join connect_imports i on i.id = r.connect_import_id
                where f.connect_source_id = ? and f.legal_entity_id = ? and f.gone_at is null and f.on_day = any (?::date[]) and i.id <> ? and i.state in (\'taking\', \'taken\', \'stopped\')
                group by i.connect_mapping_id
            ) x join connect_mappings m on m.id = x.connect_mapping_id order by m.id', [$dataset, $source->id, $source->legal_entity_id, '{'.implode(',', $days).'}', $but->id]);

        return array_map(static fn (object $one): array => ['body' => (array) json_decode($one->body, true), 'rows' => (int) $one->rows], $rows);
    }

    /** By which it is known whether another file of the source was taken in, broke off or was taken back since. */
    public function markOf(ConnectSource $source, ConnectImport $but): string
    {
        return hash('xxh128', ConnectImport::query()->where('connect_source_id', $source->id)->whereKeyNot($but->id)->whereIn('state', [ConnectImport::TAKING, ConnectImport::TAKEN, ConnectImport::STOPPED, ConnectImport::UNDOING, ConnectImport::UNDONE])
            ->orderBy('id')->get(['id', 'state'])->map(static fn (ConnectImport $one): string => $one->id.$one->state)->implode(' '));
    }

    /**
     * What was still to come in these days, was told before that moment and is not in the file of the import.
     *
     * @return list<string>
     */
    public function pendingWithout(ConnectSource $source, ConnectImport $import, string $from, string $to, CarbonImmutable $before): array
    {
        return $this->of($source, 'movements')->whereNull('gone_at')->where('state', 'pending')->whereBetween('on_day', [$from, $to])
            ->whereNotExists(static fn (Builder $its) => $its->from('connect_import_rows as told')->join('connect_imports as by', 'by.id', '=', 'told.connect_import_id')->whereColumn('told.key', 'fabric_movements.key')
                ->where('told.legal_entity_id', $source->legal_entity_id)->where('told.connect_source_id', $source->id)->where('told.dataset', 'movements')->where('told.was', '<>', ConnectImportRow::REFUSED)
                ->whereIn('by.state', [ConnectImport::TAKING, ConnectImport::TAKEN, ConnectImport::STOPPED])->where('told.said_at', '>=', $before))
            ->whereNotExists(static fn (Builder $its) => $its->from('connect_import_rows')->whereColumn('connect_import_rows.key', 'fabric_movements.key')
                ->where('connect_import_rows.legal_entity_id', $source->legal_entity_id)->where('connect_import_rows.connect_import_id', $import->id)->where('connect_import_rows.dataset', 'movements'))
            ->orderBy('id')->pluck('key')->map(strval(...))->all();
    }

    /**
     * What holds of the things an import told of once it is taken back: the last state that another file told, or none.
     * Only what would be another state than now, a page at a time.
     *
     * @return Generator<int, list<array{id: int, source: int, key: string, day: string, state: ?int}>>
     */
    public function without(ConnectSource $source, ConnectImport $import, string $dataset): Generator
    {
        $after = 0;
        $table = Datasets::get($dataset)->table();

        do {
            $ids = DB::table('connect_import_rows')->where('connect_import_id', $import->id)->where('legal_entity_id', $source->legal_entity_id)->where('dataset', $dataset)->where('was', '<>', ConnectImportRow::REFUSED)
                ->where('id', '>', $after)->orderBy('id')->limit(500)->pluck('id')->all();
            $after = (int) end($ids);
            $page = $ids === [] ? [] : DB::select(<<<SQL
                select f.id, f.key, f.on_day, o.revision as state, o.revision is not null and r.id is null as is_lost
                from connect_import_rows m
                join {$table} f on f.connect_source_id = m.connect_source_id and f.key = m.key and f.legal_entity_id = m.legal_entity_id
                join fabric_records n on n.id = f.fabric_record_id
                left join lateral (
                    select b.revision from connect_import_rows b join connect_imports i on i.id = b.connect_import_id
                    where b.connect_source_id = m.connect_source_id and b.dataset = m.dataset and b.key = m.key and b.connect_import_id <> m.connect_import_id and b.was <> 'refused' and i.state in ('taking', 'taken', 'stopped')
                    order by b.said_at desc nulls last, b.id desc limit 1
                ) o on true
                left join fabric_records r on r.connect_source_id = m.connect_source_id and r.dataset = m.dataset and r.key = m.key and r.revision = o.revision
                where m.id = any (?::bigint[]) and (case when o.revision is null then f.gone_at is null else r.digest is distinct from n.digest end)
                order by f.id
                SQL, ['{'.implode(',', $ids).'}']);

            if (array_any($page, static fn (object $one): bool => $one->is_lost)) {
                throw new ImportRefused('earlier_state_not_kept');
            }

            if ($page !== []) {
                yield array_map(static fn (object $one): array => ['id' => (int) $one->id, 'source' => (int) $source->id, 'key' => (string) $one->key, 'day' => (string) $one->on_day, 'state' => $one->state], $page);
            }
        } while (count($ids) === 500);
    }

    /**
     * Until it counts by itself, the database looks through a table line by line that was nearly empty a minute ago.
     * Counted is what is looked by here; the rest of a row is long, and is counted when the database gets to it.
     */
    public function countAnew(string $dataset): void
    {
        DB::statement('ANALYZE fabric_records (legal_entity_id, connect_source_id, dataset, key, revision, is_last), connect_import_rows (legal_entity_id, connect_import_id, connect_source_id, dataset, key, was), '
            .Datasets::get($dataset)->table().' (legal_entity_id, connect_source_id, key)');
    }

    private function of(ConnectSource $source, string $dataset): Builder
    {
        return DB::table(Datasets::get($dataset)->table())->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id);
    }
}
