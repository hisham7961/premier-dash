<?php
// pagesunion.php FILE — a conflict in the words of the pages of the center: both sides, one line for each page.
$s = file_get_contents($argv[1]);
$s = preg_replace_callback('/^<<<<<<< [^\n]*\n(.*?)^=======\n(.*?)^>>>>>>> [^\n]*\n/ms', function (array $m): string {
    $read = fn (string $t): array => eval('return ['.$t.'];');
    $q = fn (string $v): string => "'".strtr($v, ['\\' => '\\\\', "'" => "\\'"])."'";
    $one = function (array $words) use (&$one, $q): string {
        return '['.implode(', ', array_map(fn ($k, $v): string => $q((string) $k).' => '.(is_array($v) ? $one($v) : $q($v)), array_keys($words), $words)).']';
    };
    $lines = function (array $all, int $deep) use (&$lines, $one, $q): string {
        $out = '';
        foreach ($all as $k => $v) {
            $in = str_repeat(' ', $deep);
            $holdsLists = is_array($v) && array_filter($v, is_array(...)) !== [];
            $out .= $in.$q((string) $k).' => '.(! is_array($v) ? $q($v) : ($holdsLists ? "[\n".$lines($v, $deep + 4).$in.']' : $one($v))).",\n";
        }

        return $out;
    };
    preg_match('/^( *)/', $m[1], $in);

    return $lines(array_replace_recursive($read($m[1]), $read($m[2])), strlen($in[1]));
}, $s, -1, $n);
echo "$argv[1]: $n\n";
file_put_contents($argv[1], $s);
