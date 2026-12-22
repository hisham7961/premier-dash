<?php
// ctorcheck.php — every `new X(...)` in app/ and tests/ whose X needs more arguments than it is given.
require __DIR__.'/../wt/int/backend/vendor/autoload.php';
$root = $argv[1];
$bad = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $f) {
    if ($f->getExtension() !== 'php') continue;
    $src = file_get_contents($f->getPathname());
    if (!preg_match('/^namespace ([^;]+);/m', $src, $ns)) continue;
    $uses = [];
    preg_match_all('/^use ([\w\\\\]+)(?: as (\w+))?;/m', $src, $m, PREG_SET_ORDER);
    foreach ($m as $u) { $uses[$u[2] ?? substr(strrchr('\\'.$u[1], '\\'), 1)] = $u[1]; }
    preg_match_all('/\bnew (\\\\?[A-Z][\w\\\\]*)(\(\s*\)|(?=[,;)\]\s]))/', $src, $n, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($n as $x) {
        $name = $x[1][0];
        $class = $name[0] === '\\' ? ltrim($name, '\\') : ($uses[$name] ?? $ns[1].'\\'.$name);
        if (!str_starts_with($class, 'App\\') && !str_starts_with($class, 'Tests\\')) continue;
        try { if (!class_exists($class)) { $bad[] = [$f->getPathname(), $name, 'no such class']; continue; }
            $c = (new ReflectionClass($class))->getConstructor(); $need = $c ? $c->getNumberOfRequiredParameters() : 0;
            if ($need > 0) $bad[] = [$f->getPathname(), $name, "needs $need"];
        } catch (Throwable $e) { $bad[] = [$f->getPathname(), $name, $e->getMessage()]; }
    }
}
foreach ($bad as $b) { [$p,$n,$w] = $b; echo str_replace($root.'/', '', $p), "  new $n  — $w\n"; }
echo count($bad), " problem(s)\n";
