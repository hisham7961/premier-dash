<?php

// php tools/navigation/table.php: writes the table of pages out for the tests of the web and of the phone.
// Run it after a row of `backend/app/Domain/Navigation/Pages` was added or changed.
$backend = dirname(__DIR__, 2).'/backend';
require $backend.'/vendor/autoload.php';

$rows = array_map(
    static fn (array $row): string => '    '.json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    App\Domain\Navigation\PageRegistry::written(),
);
file_put_contents($backend.'/resources/js/testing/pages.json', "[\n".implode(",\n", $rows)."\n]\n");
echo count($rows)." pages\n";
