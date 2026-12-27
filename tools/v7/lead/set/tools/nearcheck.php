<?php
// nearcheck.php BACKEND DIR… : names used without an import must be classes of the file's own namespace.
$root = $argv[1]; require $root.'/vendor/autoload.php';
$bad = 0;
foreach (array_slice($argv, 2) ?: ['app', 'database', 'tests', 'routes'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php') continue;
        $code = file_get_contents($f); $t = array_values(array_filter(PhpToken::tokenize($code), fn ($x) => ! $x->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $ns = preg_match('/^namespace\s+([^;{]+)/m', $code, $m) ? trim($m[1]) : '';
        preg_match_all('/^use\s+(?!function|const)([^;]+);/m', $code, $u); $known = [];
        foreach ($u[1] as $line) {
            if (str_contains($line, '{')) { preg_match('/^(.*?)\{(.*)\}$/s', $line, $g); foreach (explode(',', $g[2] ?? '') as $p) { $p = trim($p); if ($p !== '') { $a = preg_split('/\s+as\s+/i', $p); $known[strtolower(basename(str_replace('\\', '/', $a[1] ?? $a[0])))] = 1; } } continue; }
            $a = preg_split('/\s+as\s+/i', trim($line)); $known[strtolower(basename(str_replace('\\', '/', $a[1] ?? $a[0])))] = 1;
        }
        $said = [];
        foreach ($t as $i => $x) {
            if (! $x->is(T_STRING)) continue;
            $next = $t[$i + 1] ?? null; $prev = $t[$i - 1] ?? null;
            $isClass = ($next?->is(T_DOUBLE_COLON) && ! $prev?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) || $prev?->is([T_NEW, T_INSTANCEOF, T_EXTENDS]);
            $n = strtolower($x->text);
            if (! $isClass || isset($known[$n]) || isset($said[$n]) || in_array($n, ['self', 'static', 'parent'], true)) continue;
            $said[$n] = 1; $full = ltrim($ns.'\\'.$x->text, '\\');
            if (! class_exists($full) && ! interface_exists($full) && ! trait_exists($full) && ! enum_exists($full) && ! str_contains($code, "class {$x->text}")) { $bad++; echo substr($f, strlen($root) + 1).':'.$x->line.' '.$full.PHP_EOL; }
        }
    }
}
echo $bad === 0 ? 'every near name is a class' : "$bad name(s) lead nowhere", PHP_EOL;
