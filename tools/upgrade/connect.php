<?php

declare(strict_types=1);

/**
 * The scratch database of a rehearsal, for the scripts beside this one. They write what no installation
 * may hold, so the name has to say what it is, and there is no switch that lifts this.
 */
function rehearsal(string $database): PDO
{
    if (! str_contains($database, 'rehearsal')) {
        fwrite(STDERR, "{$database} is not named as a rehearsal.\n");
        exit(1);
    }

    return new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('PGHOST') ?: '127.0.0.1', getenv('PGPORT') ?: '5432', $database),
        getenv('PGUSER') ?: 'postgres',
        getenv('PGPASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
    );
}

/** @return list<string> */
function tables(PDO $pdo): array
{
    return $pdo->query("select table_name from information_schema.tables
        where table_schema = 'public' and table_type = 'BASE TABLE' and table_name <> 'migrations' order by 1")->fetchAll(PDO::FETCH_COLUMN);
}
