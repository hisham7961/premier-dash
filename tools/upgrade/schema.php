<?php

declare(strict_types=1);

/**
 * What of the schema is not as it was.
 *
 *   php tools/upgrade/schema.php DATABASE FILE      the first time writes the schema down
 *                                                   every later time says what is another one now
 *
 * Columns, rules, indexes, triggers, functions and extensions, each by its name. How something is written
 * is no difference: the space between words, a remark in a function, a list of words PostgreSQL gives back
 * with other brackets. It names what it finds and ends with 0, because a way back may leave something on
 * purpose, and docs/UPGRADE.md §6 says what.
 */
require __DIR__.'/connect.php';

[, $database, $file] = $argv + [1 => '', 2 => ''];
$pdo = rehearsal($database);
$is = [];

foreach ([
    'extension' => "select extname as named, '' as said from pg_extension",
    'column' => "select table_name || '.' || column_name as named, concat_ws(' ', data_type, character_maximum_length, numeric_precision, numeric_scale, case is_nullable when 'NO' then 'not null' end, column_default) as said
        from information_schema.columns where table_schema = 'public'",
    'rule' => "select conrelid::regclass || '.' || conname as named, pg_get_constraintdef(oid) as said from pg_constraint where connamespace = 'public'::regnamespace and conrelid <> 0",
    'index' => "select indexname as named, indexdef as said from pg_indexes where schemaname = 'public'",
    'trigger' => "select tgrelid::regclass || '.' || tgname as named, pg_get_triggerdef(oid) as said from pg_trigger where not tgisinternal",
    'function' => "select p.oid::regprocedure::text as named, prosrc as said from pg_proc p where pronamespace = 'public'::regnamespace
        and not exists (select 1 from pg_depend d where d.objid = p.oid and d.deptype = 'e')",
] as $kind => $sql) {
    foreach ($pdo->query($sql) as $one) {
        $is[$kind.' '.$one['named']] = plainly((string) $one['said']);
    }
}

ksort($is);

if (! is_file($file)) {
    file_put_contents($file, json_encode($is, JSON_THROW_ON_ERROR));
    printf("   %s parts of the schema written down\n", number_format(count($is)));
    exit(0);
}

$was = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$told = [];

foreach (array_keys($is + $was) as $name) {
    if (! isset($is[$name]) || ! isset($was[$name])) {
        $told[] = (isset($is[$name]) ? 'stays: ' : 'gone: ').$name;
    } elseif ($is[$name] !== $was[$name]) {
        [$more, $fewer] = [array_diff(words($is[$name]), words($was[$name])), array_diff(words($was[$name]), words($is[$name]))];
        $unheld = str_ends_with($is[$name], 'notvalid') && ! str_ends_with($was[$name], 'notvalid');
        $told[] = 'another: '.$name
            .($more === [] ? '' : ', allows besides '.implode(', ', $more))
            .($fewer === [] ? '' : ', no longer '.implode(', ', $fewer))
            .($unheld ? ', holds for new records and not for those there are' : '')
            .($more === [] && $fewer === [] && ! $unheld ? ', the same words written another way' : '');
    }
}

sort($told);
echo $told === [] ? "   the schema is as it was, in every part\n" : '   the schema is as it was, apart from '.count($told)." parts:\n     ".implode("\n     ", $told)."\n";

/** The same text for the same meaning, as far as space, remarks, casts and brackets around a word go. */
function plainly(string $said): string
{
    // A number in quotes with its kind behind it is the number.
    $said = (string) preg_replace("/'(-?[0-9.]+)'::(numeric|smallint|integer|bigint)/", '$1', $said);
    $said = strtolower((string) preg_replace(['/--[^\n]*/', '/::(character varying|text)(\[\])?/', '/\s+/'], '', $said));

    do {
        $before = $said;
        $said = (string) preg_replace(["/\\(('[^']*')\\)/", '/\((array\[[^\]]*\])\)/'], '$1', $said);
    } while ($said !== $before);

    return $said;
}

/** @return list<string> */
function words(string $said): array
{
    preg_match_all("/'([a-z0-9_]+)'/", $said, $quoted);

    return $quoted[1];
}
