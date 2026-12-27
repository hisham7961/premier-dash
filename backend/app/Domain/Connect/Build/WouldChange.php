<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Connect\Reading\Unread;
use App\Domain\Connect\Runs\Retold;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\FabricRecord;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/**
 * What another way of reading would change of what was read already: how many facts, in which fields, in which months,
 * and by how much. It works out and writes nothing. What stands stays until somebody asks for it to be read again.
 */
final readonly class WouldChange
{
    /** So many facts are looked at, the newest first. More of them is told and not guessed at. */
    public const MOST = 20_000;

    private const PAGE = 500;

    public function __construct(private LegalEntityContext $entities, private Manifests $manifests, private Persons $persons) {}

    /**
     * @param  array<string, mixed>  $told  the description it would be read by
     * @return array{looked_at: int, all: int, changed: int, refused: int, fields: array<string, int>, months: array<string, int>, money: list<array{field: string, currency: string, before: string, after: string}>, not_known: array<string, int>}
     *
     * @throws NotBuilt
     */
    public function of(LegalEntity $company, ConnectSource $source, string $dataset, array $told): array
    {
        $manifest = self::readable($told, $dataset);
        $now = $manifest->dataset($dataset);
        $set = Datasets::get($dataset);

        return $this->entities->runOnly((int) $company->id, function () use ($company, $source, $dataset, $now, $set): array {
            $account = $this->entities->runOnly((int) $source->held_by, static fn (): ?ConnectAccount => ConnectAccount::query()->find($source->connect_account_id)) ?? throw NotBuilt::because('nothing_read_yet');
            $facts = static fn () => Read::of($dataset, [(int) $company->id], withTests: true)->where('connect_source_id', $source->id);
            $told = ['looked_at' => 0, 'all' => $facts()->count(), 'changed' => 0, 'refused' => 0, 'fields' => [], 'months' => [], 'money' => [], 'not_known' => []];
            [$sums, $readers, $before] = [[], [], null];

            while ($told['looked_at'] < self::MOST) {
                $page = $facts()->when($before !== null, static fn ($its) => $its->where('id', '<', $before))->orderByDesc('id')->limit(self::PAGE)->get();

                if ($page->isEmpty()) {
                    break;
                }

                $records = FabricRecord::query()->whereKey($page->pluck('fabric_record_id'))->get()->keyBy('id');

                foreach ($page as $fact) {
                    $before = (int) $fact->id;
                    $told['looked_at']++;
                    $record = $records[$fact->getAttribute('fabric_record_id')] ?? null;
                    $reader = $record === null || $record->is_gone || $record->read_by !== $account->provider ? null : $readers[$record->version] ??= $this->reader($account, (int) $record->version, $dataset, $now, $source);
                    [$reader, $old] = $reader ?: [null, null];

                    if ($reader === null || $reader->isTheSame()) {
                        continue;
                    }

                    try {
                        [$values, $parts] = $reader->of($record->body);
                    } catch (Unread) {
                        $told['refused']++;

                        continue;
                    }

                    $fields = [...array_keys(array_filter($values, static fn (mixed $value, string $field): bool => self::isAnother($value, $record->body[$field] ?? null), ARRAY_FILTER_USE_BOTH)), ...array_keys(array_filter($parts, static fn (array $rows, string $part): bool => $rows != ($record->body[$part] ?? []), ARRAY_FILTER_USE_BOTH))];

                    if ($fields === []) {
                        continue;
                    }

                    $told['changed']++;
                    $day = $fact->getAttribute($set->moment) ?? $fact->getAttribute('on_day');
                    $month = $day === null ? 'unknown' : substr((string) (is_object($day) && method_exists($day, 'format') ? $day->format('Y-m-d') : $day), 0, 7);
                    $told['months'][$month] = ($told['months'][$month] ?? 0) + 1;

                    foreach ($fields as $field) {
                        $told['fields'][$field] = ($told['fields'][$field] ?? 0) + 1;
                    }

                    $was = $record->body['currency'] ?? $source->currency;
                    $is = $values['currency'] ?? $source->currency;
                    self::addChanged($sums, $set, '', [$old->map, $now->map], $record->body, $values, $was, $is);

                    foreach ($parts as $part => $rows) {
                        foreach ($rows as $nth => $row) {
                            self::addChanged($sums, $set->children[$part], "{$part}.", [(array) ($old->with[$part]['map'] ?? []), (array) ($now->with[$part]['map'] ?? [])], $record->body[$part][$nth] ?? [], $row, $was, $is);
                        }
                    }
                }
            }

            foreach (array_column(array_filter($readers), 0) as $reader) {
                foreach ($reader->left() as $field => $times) {
                    $told['not_known'][$field] = ($told['not_known'][$field] ?? 0) + $times;
                }
            }

            arsort($told['fields']);
            ksort($told['months']);
            ksort($sums);
            $told['money'] = array_values(array_map(static fn (array $one): array => ['field' => $one[2], 'currency' => $one[3], 'before' => (string) $one[0], 'after' => (string) $one[1]], $sums));

            return $told;
        });
    }

    /** @return array{0: Retold, 1: Reads}|false with how it was read then */
    private function reader(ConnectAccount $account, int $version, string $dataset, mixed $now, ConnectSource $source): array|false
    {
        try {
            $then = $this->manifests->of($account->replicate()->forceFill(['manifest_version' => $version]))->dataset($dataset);

            return [new Retold($then, $now, $source, $this->persons), $then];
        } catch (Refused) {
            return false;
        }
    }

    /**
     * The amounts of one row that are others than before. One in another currency is another amount, though its number
     * is the same: both sides are told in their own.
     *
     * @param  array<string, array{0: BigDecimal, 1: BigDecimal, 2: string, 3: string}>  $sums
     * @param  array{0: array<string, mixed>, 1: array<string, mixed>}  $maps  how it was read and how it would be
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $now
     */
    private static function addChanged(array &$sums, Dataset $set, string $of, array $maps, array $before, array $now, ?string $was, ?string $is): void
    {
        foreach ($set->fields as $field => $its) {
            if ($its->type !== 'money') {
                continue;
            }

            // Some amounts have a currency of their own beside that of the row.
            [$first, $then] = [$before[$maps[0][$field]['of'] ?? 'currency'] ?? $was, $now[$maps[1][$field]['of'] ?? 'currency'] ?? $is];

            if ($first !== $then || self::isAnother($now[$field] ?? null, $before[$field] ?? null)) {
                self::add($sums, $of.$field, $first, $before[$field] ?? null, 0);
                self::add($sums, $of.$field, $then, $now[$field] ?? null, 1);
            }
        }
    }

    /** @param  array<string, array{0: BigDecimal, 1: BigDecimal, 2: string, 3: string}>  $sums */
    private static function add(array &$sums, string $field, mixed $currency, mixed $amount, int $side): void
    {
        if (! is_string($currency) || ! is_scalar($amount)) {
            return;
        }

        $sums["{$field}|{$currency}"] ??= [BigDecimal::zero(), BigDecimal::zero(), $field, $currency];
        $sums["{$field}|{$currency}"][$side] = $sums["{$field}|{$currency}"][$side]->plus(BigDecimal::of((string) $amount));
    }

    private static function isAnother(mixed $now, mixed $before): bool
    {
        if (is_scalar($now) && is_scalar($before) && preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $now) === 1 && preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $before) === 1) {
            return ! BigDecimal::of((string) $now)->isEqualTo(BigDecimal::of((string) $before));
        }

        return $now != $before;
    }

    /** @param  array<string, mixed>  $told */
    private static function readable(array $told, string $dataset): Manifest
    {
        isset($told['datasets'][$dataset]) || throw NotBuilt::because('not_asked_about:other');
        $problems = Steps::problems($told);
        $problems === [] || throw NotBuilt::because(...array_map(static fn (array $one): string => "fault:{$one['at']}:{$one['why']}", array_slice($problems, 0, 20)));

        return Manifest::of($told);
    }
}
