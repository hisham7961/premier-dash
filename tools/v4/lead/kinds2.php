<?php
// Parameters of the legal routes that the isolation walk would not know what to offer for.
$root = $argv[1];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$test = new ReflectionClass(Tests\Feature\Legal\LegalEntityIsolationTest::class);
$hand = $test->getConstant('LOOKED_UP_BY_HAND'); $public = $test->getConstant('PUBLIC_KNOWLEDGE');
$source = file_get_contents($test->getFileName());
$uses = [];
preg_match_all('/^use (App\\\\Models\\\\(\w+));/m', $source, $m, PREG_SET_ORDER);
foreach ($m as [, $full, $short]) { $uses[$full] = $short; }
$words = []; preg_match('/function words\(\): array\s*\{\s*return \[(.*?)\];/s', $source, $w); preg_match_all("/'(\w+)' =>/", $w[1], $ww); $words = $ww[1];
$start = strpos($source, 'function strangersRecords'); $end = strpos($source, "\n    }\n", $start); $body = substr($source, $start, $end - $start);
$m = $test->getMethod('scopedModels'); $m->setAccessible(true); $have = [];
foreach ($m->invoke(null) as $row) { $have[] = $row[0]; }
preg_match_all('/^            (\w+)::class =>/m', $body, $k); foreach ($k[1] as $short) { $have[] = array_search($short, $uses, true) ?: 'App\\Models\\'.$short; }
preg_match_all("/^            '(\w+)' =>/m", $body, $k); foreach ($k[1] as $name) { $have[] = $name; }
foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/v1/legal/') || $route->parameterNames() === []) continue;
    [$class, $method] = explode('@', $route->getActionName()) + [1 => '__invoke'];
    $sig = [];
    foreach ((new ReflectionMethod($class, $method))->getParameters() as $p) { $t = $p->getType(); $sig[$p->getName()] = $t instanceof ReflectionNamedType ? $t->getName() : null; }
    foreach ($route->parameterNames() as $name) {
        if (! array_key_exists($name, $sig)) { echo $route->uri()."  NOT LOOKED AT: $name\n"; continue; }
        if ($sig[$name] === 'string') { if (! in_array($name, $words, true)) echo $route->uri()."  WORD: $name\n"; continue; }
        $kind = class_exists((string) $sig[$name]) ? $sig[$name] : ($hand[$name] ?? $name);
        if (in_array($kind, $public, true)) continue;
        if (! in_array($kind, $have, true)) echo "KIND: $name => $kind   e.g. ".$route->uri()."\n";
    }
}
