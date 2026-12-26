<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Reading\Unread;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\FabricRecord;
use Closure;

/**
 * Goes over what was told before with the reader that is in force now. No provider is asked. Each state that holds is
 * read once more and taken in like any other row, so a second time over changes nothing; those that held before it
 * stay as they were told then. Of what the source told anew in the meantime nothing is changed.
 */
final readonly class Again
{
    private const PAGE = 250;

    public function __construct(private Manifests $manifests, private Persons $persons) {}

    /**
     * @param  Closure(list<Row>, list<array{key: ?string, why: string, field: ?string, given: ?string}>, array<string, mixed>, bool): void  $take  a page and how far it came
     * @param  Closure(int): bool  $isOver
     * @return bool whether it came to its end
     */
    public function carry(ConnectRun $run, ConnectSource $source, ConnectAccount $account, Reads $reads, Closure $take, Closure $isOver): bool
    {
        if ($run->read_at !== null) {
            return true;
        }

        $days = $run->from_day === null || $run->to_day === null ? null : new Span($run->from_day, $run->to_day);
        $readers = [];
        $left = (array) ($run->told['left'] ?? []);
        $after = (int) ($run->cursor['after'] ?? 0);
        $pages = 0;

        do {
            $facts = Read::of($reads->dataset, [(int) $source->legal_entity_id], $days, withTests: true)->where('connect_source_id', $source->id)->where('id', '>', $after)->orderBy('id')->limit(self::PAGE)->get(['id', 'key', 'fabric_record_id']);
            $records = FabricRecord::query()->whereKey($facts->pluck('fabric_record_id'))->where('read_by', $account->provider)->get()->keyBy('id');
            $sealed = $this->sealed($reads, $facts->pluck('id')->all());
            [$rows, $refused] = [[], []];

            foreach ($facts as $fact) {
                $after = (int) $fact->id;
                $record = $records[$fact->getAttribute('fabric_record_id')] ?? null;
                $reader = $record === null || $record->is_gone ? null : $readers[$record->version] ??= $this->reader($account, $record->version, $reads, $source);

                if (! $reader instanceof Retold || $reader->isTheSame()) {
                    continue;
                }

                try {
                    [$values, $parts] = $reader->of($record->body);
                    // One the source gave no moment for has only ours, and that is not told as if it were the source's.
                    $rows[] = new Row($record->key, $record->seen_at->equalTo($record->taken_at) ? null : $record->seen_at, $values + ($sealed[$after] ?? []), $parts, workedOutFrom: (int) $record->id);
                } catch (Unread $unread) {
                    $refused[] = ['key' => $record->key, 'why' => $unread->why, 'field' => $unread->field, 'given' => null];
                }
            }

            $isLast = $facts->count() < self::PAGE;
            $run->told = ['left' => self::added($left, array_filter($readers, static fn (mixed $one): bool => $one instanceof Retold))] + (array) $run->told;
            $take($rows, $refused, ['after' => $after], $isLast);
            $pages++;
        } while (! $isLast && ! $isOver($pages));

        return $isLast;
    }

    /** @return Retold|false false where the version it was read by is not there any more */
    private function reader(ConnectAccount $account, int $version, Reads $now, ConnectSource $source): Retold|false
    {
        try {
            return new Retold($this->manifests->of($account->replicate()->forceFill(['manifest_version' => $version]))->dataset($now->dataset), $now, $source, $this->persons);
        } catch (Refused) {
            return false;
        }
    }

    /**
     * What is sealed is in no state, and a row that did not carry it would take it away.
     *
     * @param  list<int>  $facts
     * @return array<int, array<string, mixed>> by number of the fact
     */
    private function sealed(Reads $reads, array $facts): array
    {
        $set = Datasets::get($reads->dataset);
        $fields = array_keys(array_filter($set->fields, static fn ($field): bool => $field->type === 'private'));

        return $fields === [] ? [] : $set->model()::query()->whereKey($facts)->get(['id', ...$fields])->mapWithKeys(static fn ($fact): array => [(int) $fact->id => array_filter($fact->only($fields), static fn (mixed $one): bool => $one !== null)])->all();
    }

    /**
     * @param  array<string, int>  $left
     * @param  array<int, Retold>  $readers
     * @return array<string, int>
     */
    private static function added(array $left, array $readers): array
    {
        foreach ($readers as $one) {
            foreach ($one->left() as $field => $times) {
                $left[$field] = ($left[$field] ?? 0) + $times;
            }
        }

        return $left;
    }
}
