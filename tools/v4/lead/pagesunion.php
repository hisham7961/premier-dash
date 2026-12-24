<?php
// pagesunion.php FILE — a conflict in the words of the pages of the center: both sides, one line for each page.
$s = file_get_contents($argv[1]);
$s = preg_replace_callback('/^<<<<<<< [^\n]*\n(.*?)^=======\n(.*?)^>>>>>>> [^\n]*\n/ms', function (array $m): string {
    $read = fn (string $t): array => eval('return ['.$t.'];');
    $both = array_replace_recursive($read($m[1]), $read($m[2]));
    $q = fn (string $v): string => "'".strtr($v, ['\\' => '\\\\', "'" => "\\'"])."'";
    $out = '';
    foreach ($both as $key => $pages) {
        $out .= '        '.$q($key)." => [\n";
        foreach ($pages as $page => $words) {
            $out .= '            '.$q($page).' => ['.implode(', ', array_map(fn ($k, $v): string => $q($k).' => '.$q($v), array_keys($words), $words))."],\n";
        }
        $out .= "        ],\n";
    }
    return $out;
}, $s, -1, $n);
echo "$argv[1]: $n\n";
file_put_contents($argv[1], $s);
