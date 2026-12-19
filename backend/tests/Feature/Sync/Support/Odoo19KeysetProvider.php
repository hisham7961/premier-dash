<?php

declare(strict_types=1);

namespace Tests\Feature\Sync\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use Tests\Support\FakeFieldsGet;

/**
 * A stand-in Odoo 19 that is faithful on exactly the two points the keyset cursor depends on:
 *
 *  1. write_date is stored with PostgreSQL microsecond precision (cr.now()), and ORDER BY
 *     sorts on those microseconds, but the value put on the wire is truncated to the second
 *     (odoo/orm/fields_temporal.py:256-265, DEFAULT_SERVER_DATETIME_FORMAT '%Y-%m-%d %H:%M:%S').
 *
 *  2. A datetime comparison in a domain is rewritten before it reaches SQL
 *     (odoo/orm/domains.py:1617-1670, _optimize_type_datetime):
 *       '>'  v  ->  '>=' v+1s   (microseconds of v zeroed first)
 *       '<=' v  ->  '<'  v+1s
 *       '='  v  ->  'in' [v]    ->  (>= floor(v) AND < floor(v)+1s)
 *       '>=' v  ->  unchanged   (so it admits the WHOLE of v's second)
 *
 * Fixture only. No live Odoo was contacted to build it; the two behaviours above were read
 * from the upstream 19.0 sources named.
 */
final class Odoo19KeysetProvider implements OdooProvider
{
    /** @var list<array{domain:list<mixed>, offset:int, returned:list<int>}> */
    public array $calls = [];

    /**
     * @param  list<array<string, mixed>>  $rows  each row carries `write_date_us` with microseconds
     */
    public function __construct(
        private readonly array $rows,
        private readonly int $pageSize = 1,
    ) {}

    public function name(): string
    {
        return 'json2';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_version' => '19.0+e'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return FakeFieldsGet::for($model);
    }

    public function searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): OdooPage
    {
        $rows = $this->matching($domain);

        usort($rows, static fn (array $a, array $b): int => [$a['write_date_us'], $a['id']] <=> [$b['write_date_us'], $b['id']]);

        $size = min($limit, $this->pageSize);
        $page = array_slice($rows, $offset, $size);

        $this->calls[] = [
            'domain' => $domain,
            'offset' => $offset,
            'returned' => array_map(static fn (array $r): int => (int) $r['id'], $page),
        ];

        return new OdooPage(
            records: array_map(self::onTheWire(...), $page),
            offset: $offset,
            limit: $size,
            totalCount: count($rows),
        );
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return count($this->matching($domain));
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        return [];
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return true;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }

    /** Truncate write_date to the second, exactly as Odoo serialises it. */
    private static function onTheWire(array $row): array
    {
        $row['write_date'] = substr((string) $row['write_date_us'], 0, 19);
        unset($row['write_date_us']);

        return $row;
    }

    /** @param list<mixed> $domain */
    private function matching(array $domain): array
    {
        return array_values(array_filter($this->rows, static fn (array $row): bool => self::matches($row, $domain)));
    }

    private static function matches(array $row, array $domain): bool
    {
        $position = 0;

        $evaluate = function () use (&$evaluate, &$position, $domain, $row): bool {
            $token = $domain[$position++] ?? null;

            if ($token === '|' || $token === '&') {
                $left = $evaluate();
                $right = $evaluate();

                return $token === '|' ? ($left || $right) : ($left && $right);
            }

            if (! is_array($token)) {
                return true;
            }

            [$field, $operator, $value] = $token;

            if ($field === 'write_date') {
                return self::datetimeLeaf((string) $row['write_date_us'], $operator, (string) $value);
            }

            $actual = $row[$field] ?? null;

            if (is_array($actual) && isset($actual[0]) && is_int($actual[0])) {
                $actual = $actual[0];
            }

            return match ($operator) {
                '=' => $actual === $value,
                '!=' => $actual !== $value,
                '>' => $actual > $value,
                '>=' => $actual >= $value,
                '<' => $actual < $value,
                '<=' => $actual <= $value,
                'in' => in_array($actual, (array) $value, true),
                'not in' => ! in_array($actual, (array) $value, true),
                default => true,
            };
        };

        while ($position < count($domain)) {
            if (! $evaluate()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Odoo 19's _optimize_type_datetime, applied to one leaf.
     *
     * $stored carries microseconds; $bound is the second-precision string the engine sent.
     */
    private static function datetimeLeaf(string $stored, string $operator, string $bound): bool
    {
        $second = new \DateTimeImmutable(substr($bound, 0, 19));
        $next = $second->modify('+1 second');
        $at = new \DateTimeImmutable($stored);

        return match ($operator) {
            '>' => $at >= $next,                       // '>' v  ->  '>=' v+1s
            '>=' => $at >= $second,                    // unchanged
            '<' => $at < $second,
            '<=' => $at < $next,                       // '<=' v -> '<' v+1s
            '=' => $at >= $second && $at < $next,      // '=' v  -> whole second
            default => true,
        };
    }
}
