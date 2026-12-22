<?php

declare(strict_types=1);

namespace App\Domain\Legal\Restore;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * A backup that has been restored somewhere beside the database in use, and is only read.
 */
final readonly class RestoredCopy
{
    private function __construct(
        public Connection $connection,
        public string $database,
        public string $schema,
    ) {}

    /** Null when what was named is the database in use itself. */
    public static function in(string $database, string $schema = 'public'): ?self
    {
        $live = DB::connection();
        $same = $database === $live->getDatabaseName();

        if ($same && $schema === $live->scalar('select current_schema()')) {
            return null;
        }

        // Without a name of its own it would be opened under the name of the live one and take its
        // place, and everything after this would be written into the copy.
        $connection = $same ? $live : DB::build(['name' => null, 'url' => null, 'database' => $database] + (array) $live->getConfig());

        return $connection instanceof Connection ? new self($connection, $database, $schema) : null;
    }

    /** Asked of the database itself, so nothing here can write to the copy by mistake. */
    public function onlyRead(): void
    {
        if ($this->connection !== DB::connection()) {
            $this->connection->statement('set default_transaction_read_only = on');
        }
    }

    public function table(string $table): string
    {
        return '"'.str_replace('"', '""', $this->schema).'"."'.$table.'"';
    }

    /** @return array<string, list<string>> every table of the copy and its columns */
    public function columns(): array
    {
        return self::columnsIn($this->connection, $this->schema);
    }

    /** @return array<string, list<string>> */
    public static function columnsIn(Connection $connection, string $schema): array
    {
        $columns = [];

        foreach ($connection->select(
            "select c.table_name, c.column_name from information_schema.columns c join information_schema.tables t using (table_schema, table_name)
             where c.table_schema = ? and t.table_type = 'BASE TABLE' and c.is_generated = 'NEVER' order by c.table_name, c.column_name",
            [$schema],
        ) as $row) {
            $columns[$row->table_name][] = $row->column_name;
        }

        return $columns;
    }
}
