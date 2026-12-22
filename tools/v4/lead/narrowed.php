<?php
// php narrowed.php BACKEND_DIR: numbers a legal page is narrowed by that LegalEntityIsolationTest does not know
$b = rtrim($argv[1], '/'); chdir($b); require $b.'/vendor/autoload.php';
$app = require $b.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require_once $b.'/tests/TestCase.php';
$t = new ReflectionClass(Tests\Feature\Legal\LegalEntityIsolationTest::class);
$known = array_keys($t->getConstant('NARROWED_BY')); $many = $t->getConstant('HOW_MUCH');
$seen = [];
foreach (Illuminate\Support\Facades\Route::getRoutes() as $r) {
    if (! in_array('GET', $r->methods(), true) || ! str_starts_with($r->uri(), 'api/v1/legal/')) continue;
    $a = new ReflectionMethod(...array_slice([...explode('@', $r->getActionName()), '__invoke'], 0, 2));
    $s = implode('', array_slice(file($a->getFileName()), $a->getStartLine() - 1, $a->getEndLine() - $a->getStartLine() + 1));
    preg_match_all("/'([a-z_]+)'\s*=>\s*\[[^\]]*'(?:integer|exists)/", $s, $c);
    preg_match_all("/->(?:query|integer|input)\('([a-z_]+)'/", $s, $d);
    foreach (array_unique([...$c[1], ...array_filter($d[1], fn ($n) => str_ends_with($n, '_id'))]) as $n) {
        if (! in_array($n, $known, true) && ! in_array($n, $many, true)) $seen[$n][] = $r->uri();
    }
}
foreach ($seen as $n => $u) echo $n, "\t", implode(' ', $u), "\n";
