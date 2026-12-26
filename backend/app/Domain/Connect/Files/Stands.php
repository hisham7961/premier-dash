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
     * @return array<array-key, array{gone: bool, amount: ?string}>
     */
    public function among(ConnectSource $source, string $dataset, array $keys): array
    {
        $stands = [];

        foreach ($keys === [] ? [] : $this->of($source, $dataset)->whereIn('key', $keys)->get(['key', 'gone_at', ...($dataset === 'movements' ? ['amount'] : [])]) as $one) {
            $stands[(string) $one->key] = ['gone' => $one->gone_at !== null, 'amount' => $one->amount ?? null];
        }

        return $stands;
    }

    /**
     * Which of these numbers are gone because the file that brought them was undone. Brought again they stand again,
     * although what is told of them is older than the undoing.
     *
     * @param  list<string>  $keys
     * @return array<array-key, true>
     */
    public function undone(ConnectSource $source, string $dataset, array $keys): array
    {
        return $keys === [] ? [] : array_fill_keys(ConnectImportRow::query()->where(['connect_source_id' => $source->id, 'dataset' => $dataset, 'was' => ConnectImportRow::FRESH])->whereIn('key', $keys)
            ->whereHas('import', static fn ($import) => $import->where('state', ConnectImport::UNDONE))->pluck('key')->all(), true);
    }

    /** @return list<string> the movements of a reference and an amount, two at most */
    public function movementsOf(ConnectSource $source, string $reference, string $amount): array
    {
        return $this->of($source, 'movements')->whereNull('gone_at')->where('reference', $reference)->where('amount', $amount)->limit(2)->pluck('key')->map(strval(...))->all();
    }

    /**
     * What was still to come in these days, was told before that moment and is not in the file of the import.
     *
     * @return list<string>
     */
    public function pendingWithout(ConnectSource $source, ConnectImport $import, string $from, string $to, CarbonImmutable $before): array
    {
        return $this->of($source, 'movements')->whereNull('gone_at')->where('state', 'pending')->whereBetween('on_day', [$from, $to])->where('seen_at', '<', $before)
            ->whereNotExists(static fn (Builder $its) => $its->from('connect_import_rows')->whereColumn('connect_import_rows.key', 'fabric_movements.key')
                ->where('connect_import_rows.legal_entity_id', $source->legal_entity_id)->where('connect_import_rows.connect_import_id', $import->id)->where('connect_import_rows.dataset', 'movements'))
            ->orderBy('id')->pluck('key')->map(strval(...))->all();
    }

    /**
     * What an import was the first to bring and that still stands, a page at a time.
     *
     * @return Generator<int, list<array{id: int, source: int, key: string, day: string}>>
     */
    public function broughtBy(ConnectSource $source, ConnectImport $import, string $dataset): Generator
    {
        $after = 0;

        do {
            $page = $this->of($source, $dataset)->whereNull('gone_at')->where('id', '>', $after)
                ->whereExists(static fn (Builder $its) => $its->from('connect_import_rows')->whereColumn('connect_import_rows.key', Datasets::get($dataset)->table().'.key')
                    ->where('connect_import_rows.legal_entity_id', $source->legal_entity_id)->where('connect_import_rows.connect_import_id', $import->id)
                    ->where('connect_import_rows.dataset', $dataset)->where('connect_import_rows.was', ConnectImportRow::FRESH))
                ->orderBy('id')->limit(500)->get(['id', 'key', 'on_day']);

            if ($page->isNotEmpty()) {
                yield $page->map(static fn (object $one): array => ['id' => (int) $one->id, 'source' => (int) $source->id, 'key' => (string) $one->key, 'day' => (string) $one->on_day])->all();
                $after = (int) $page->last()->id;
            }
        } while ($page->count() === 500);
    }

    /** Until it counts by itself, the database looks through a table line by line that was nearly empty a minute ago. */
    public function countAnew(string $dataset): void
    {
        DB::statement('ANALYZE fabric_records, connect_import_rows, '.Datasets::get($dataset)->table());
    }

    private function of(ConnectSource $source, string $dataset): Builder
    {
        return DB::table(Datasets::get($dataset)->table())->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id);
    }
}
