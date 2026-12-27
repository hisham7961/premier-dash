<?php

declare(strict_types=1);

namespace World;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\SourceScope;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Broken;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Fabric\Intake\Reads;
use App\Domain\Support\CanonicalJson;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Writes what a source told as the intake would leave it, and round the intake: read by the same strict reader, then
 * written with COPY. Only for things that were never told before, by somebody who writes alone.
 */
final class ByCopy
{
    private const RECORD = ['id', 'legal_entity_id', 'connect_source_id', 'dataset', 'key', 'revision', 'seen_at', 'taken_at', 'digest', 'body', 'is_gone', 'is_ours', 'is_last', 'person', 'read_by', 'version', 'run', 'mode', 'taken_by'];

    private const FACT = ['id', 'legal_entity_id', 'connect_source_id', 'key', 'revision', 'fabric_record_id', 'seen_at', 'taken_at', 'gone_at', 'on_day'];

    private const AT_ONCE = 5_000;

    private readonly Reads $reads;

    private readonly CarbonImmutable $now;

    /** The next number of each table, as nobody else writes here. @var array<string, int> */
    private array $next = [];

    /** @var array<string, array{0: list<string>, 1: list<string>}> table => its columns, and the lines that wait */
    private array $waiting = [];

    /** @var array<string, int> dataset => things */
    public array $counted = [];

    /** @var array<string, string> */
    private array $digests = [];

    public function __construct()
    {
        $this->reads = app(Reads::class);
        $this->now = CarbonImmutable::now('UTC');
    }

    /**
     * One thing in all its states, the oldest first.
     *
     * @param  list<array{0: string, 1: string, 2: int, 3: array<string, mixed>, 4: array<string, list<array<string, mixed>>>}>  $states
     */
    public function take(ConnectSource $source, ?int $run, array $states): void
    {
        $set = Datasets::get($states[0][0]);
        $scope = $source->asScope('invented');
        $records = [];

        foreach ($states as [, $key, $at, $fields, $below]) {
            if (str_starts_with((string) ($fields['customer'] ?? ''), 'person:')) {
                $fields['customer'] = $this->digests[$scope->company.$fields['customer']] ??= app(Persons::class)->digest($scope->company, 'customer', str_replace(':', '', $fields['customer']).'@people.example');
            }

            try {
                $told = $this->reads->row($set, new Row($key, CarbonImmutable::createFromTimestampUTC($at), array_filter($fields, static fn (mixed $one): bool => $one !== null), $below), $scope, $this->now);
            } catch (Broken $broken) {
                throw new RuntimeException("{$set->key} {$key}: {$broken->why} {$broken->field}", previous: $broken);
            }

            $digest = CanonicalJson::digest($told->body);

            // Told again as it was, a thing has no new state: it is only known for longer.
            if ($digest !== ($records === [] ? null : $records[count($records) - 1]['digest'])) {
                $records[] = ['id' => $this->number('fabric_records'), 'legal_entity_id' => $scope->company, 'connect_source_id' => $scope->source, 'dataset' => $set->key, 'key' => $told->key, 'revision' => count($records) + 1, 'seen_at' => $told->at,
                    'taken_at' => $this->now->toIso8601String(), 'digest' => $digest, 'body' => (object) $told->body, 'is_gone' => false, 'is_ours' => false, 'is_last' => false, 'person' => $told->body[$set->person() ?? ''] ?? null,
                    'read_by' => 'invented_copy', 'version' => 1, 'run' => $run, 'mode' => Taking::FULL, 'taken_by' => null];
            }
        }

        if ($records === [] || ! isset($told)) {
            throw new LogicException('A thing is told in one state at least.');
        }

        $last = count($records) - 1;

        foreach ($records as $which => $record) {
            $this->line('fabric_records', self::RECORD, ['is_last' => $which === $last] + $record);
        }

        $this->fact($set, $scope, $records[$last]['id'], $last + 1, $told->key, (string) $told->at, $told->sealed + $told->body);
        $this->counted[$set->key] = ($this->counted[$set->key] ?? 0) + 1;
    }

    /** @param  array<string, mixed>  $body */
    private function fact(Dataset $set, SourceScope $scope, int $record, int $revision, string $key, string $at, array $body): void
    {
        $day = $body['on_day'] ?? $body[$set->moment] ?? $at;
        $id = $this->number($set->table());
        $this->line($set->table(), array_values(array_unique([...self::FACT, ...array_keys($set->fields)])), [
            'id' => $id, 'legal_entity_id' => $scope->company, 'connect_source_id' => $scope->source, 'key' => $key, 'revision' => $revision, 'fabric_record_id' => $record, 'seen_at' => $at, 'taken_at' => $this->now->toIso8601String(), 'gone_at' => null,
            'on_day' => strlen($day) === 10 ? $day : CarbonImmutable::parse($day)->setTimezone($scope->zone)->toDateString(),
        ] + $body);

        foreach ($set->children as $name => $part) {
            foreach ($body[$name] ?? [] as $one) {
                $this->line($part->table(), ['legal_entity_id', 'connect_source_id', 'parent_id', 'key', ...array_keys($part->fields)], ['legal_entity_id' => $scope->company, 'connect_source_id' => $scope->source, 'parent_id' => $id] + $one);
            }
        }
    }

    private function number(string $table): int
    {
        return $this->next[$table] = ($this->next[$table] ?? (int) DB::table($table)->max('id')) + 1;
    }

    /** @param  list<string>  $columns  @param  array<string, mixed>  $values */
    private function line(string $table, array $columns, array $values): void
    {
        $this->waiting[$table] ??= [$columns, []];
        $this->waiting[$table][1][] = implode("\t", array_map(static function (string $column) use ($values): string {
            $value = $values[$column] ?? null;

            return match (true) {
                $value === null => '\\N',
                is_bool($value) => $value ? 't' : 'f',
                default => strtr(is_scalar($value) ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ['\\' => '\\\\', "\t" => '\\t', "\n" => '\\n', "\r" => '\\r']),
            };
        }, $columns));

        if (count($this->waiting[$table][1]) >= self::AT_ONCE) {
            $this->flush();
        }
    }

    /** The records first, then the facts that name them, then their parts: in the order they were first written to. */
    public function flush(): void
    {
        foreach ($this->waiting as $table => [$columns, $lines]) {
            $lines === [] || DB::connection()->getPdo()->pgsqlCopyFromArray($table, $lines, "\t", '\\\\N', implode(',', array_map(static fn (string $one): string => '"'.$one.'"', $columns)));
            $this->waiting[$table][1] = [];
        }
    }

    /** From here on somebody else may write again. */
    public function end(): void
    {
        $this->flush();

        foreach ($this->next as $table => $next) {
            DB::select('select setval(pg_get_serial_sequence(?, ?), ?)', [$table, 'id', $next]);
        }
    }
}
