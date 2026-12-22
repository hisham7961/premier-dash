<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooPermissionException;

/**
 * A stand-in Odoo that answers from tables it holds, per model.
 *
 * It evaluates the prefix domains the engine sends (leaves, `&`, `|`), sorts as asked, and
 * pages — so a test about completeness can hold "what Odoo has" and compare it with what the
 * mirror ends up holding. Many2one values are stored as Odoo returns them, `[id, name]`, and
 * compared by id. `fields_get` answers from the Odoo 19 field fixture.
 *
 * It never stands in for the owner's real database: it is the shape of the protocol only.
 */
final class TableOdooProvider implements OdooProvider
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $fixture = null;

    /** @var list<array{model:string, domain:list<mixed>, fields:list<string>, options:array<string,mixed>}> */
    public array $reads = [];

    /**
     * @param  array<string, list<array<string, mixed>>>  $tables
     * @param  list<string>  $forbidden  models the integration user may not read
     */
    public function __construct(
        public array $tables = [],
        private readonly string $name = 'json2',
        private readonly int $pageSize = 2,
        private readonly array $forbidden = [],
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function isDemo(): bool
    {
        return $this->name === 'mock';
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
        self::$fixture ??= json_decode((string) file_get_contents(base_path('tests/Fixtures/odoo19/fields_get.json')), true);

        return self::$fixture[$model] ?? FakeFieldsGet::for($model);
    }

    public function searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): OdooPage
    {
        $this->guard($model);
        $this->reads[] = ['model' => $model, 'domain' => $domain, 'fields' => $fields, 'options' => $options];

        $rows = $this->matching($model, $domain);

        $byId = str_starts_with((string) ($options['order'] ?? ''), 'id');
        usort($rows, static fn (array $a, array $b): int => $byId
            ? $a['id'] <=> $b['id']
            : [$a['write_date'] ?? '', $a['id']] <=> [$b['write_date'] ?? '', $b['id']]);

        $size = min($limit, $this->pageSize);
        $page = array_slice($rows, $offset, $size);

        return new OdooPage(records: $page, offset: $offset, limit: $size, totalCount: count($rows));
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        $this->guard($model);

        return count($this->matching($model, $domain));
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
        return $operation === 'read' && ! in_array($model, $this->forbidden, true);
    }

    private function guard(string $model): void
    {
        if (in_array($model, $this->forbidden, true)) {
            throw new OdooPermissionException("Access denied on {$model}.", ['model' => $model, 'http_status' => 403]);
        }
    }

    /**
     * @param  list<mixed>  $domain
     * @return list<array<string, mixed>>
     */
    private function matching(string $model, array $domain): array
    {
        return array_values(array_filter($this->tables[$model] ?? [], static fn (array $row): bool => self::matches($row, $domain)));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<mixed>  $domain
     */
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

            // Related paths (`move_id.move_type`) are read from a flattened key of the same name.
            $actual = $row[$field] ?? null;

            if (is_array($actual) && array_is_list($actual) && isset($actual[0]) && is_int($actual[0]) && count($actual) === 2 && is_string($actual[1])) {
                $actual = $actual[0];
            }

            if ($actual === null && $value === false) {
                $actual = false;
            }

            return match ($operator) {
                '=' => $actual === $value,
                '!=' => $actual !== $value && ! ($value === false && $actual === null),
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
}
