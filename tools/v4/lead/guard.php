<?php
// guard.php BACKEND CLASS [METHOD…] — asks a static guard by hand (no database): prints what it would name.
chdir($argv[1]); require 'vendor/autoload.php';
// The words of a failure ask the settings of a run that was never started.
(function () { $r = new ReflectionClass(PHPUnit\TextUI\Configuration\Registry::class); $r->getProperty('instance')->setValue(null, (new PHPUnit\TextUI\Configuration\Builder)->build(['phpunit', '--no-configuration'])); })();
$class = $argv[2]; $r = new ReflectionClass($class); $only = array_slice($argv, 3);
foreach ($r->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
    if ($m->getDeclaringClass()->getName() !== $class || $m->isStatic() || $m->isConstructor()) continue;
    if (!$m->getAttributes(PHPUnit\Framework\Attributes\Test::class)) continue;
    if ($only && !in_array($m->getName(), $only)) continue;
    $args = [[]];
    foreach ($m->getAttributes(PHPUnit\Framework\Attributes\DataProvider::class) as $a) $args = iterator_to_array((function () use ($class, $a) { yield from $class::{$a->getArguments()[0]}(); })(), false);
    foreach ($m->getAttributes(PHPUnit\Framework\Attributes\TestWith::class) as $i => $a) { if ($i === 0) $args = []; $args[] = $a->getArguments()[0]; }
    foreach ($args as $with) {
        $t = $r->newInstanceArgs([$m->getName()]);
        try { if ($r->isSubclassOf(Illuminate\Foundation\Testing\TestCase::class)) { $s = $r->getMethod('setUp'); $s->invoke($t); } $m->invokeArgs($t, array_values((array) $with)); if (!getenv('QUIET')) echo "holds  ", $m->getName(), "\n"; }
        catch (Throwable $e) { $wants = $t instanceof PHPUnit\Framework\TestCase ? (new ReflectionProperty(PHPUnit\Framework\TestCase::class, 'expectedException'))->getValue($t) : null; if ($wants !== null && $e instanceof $wants) { if (!getenv('QUIET')) echo "holds  ", $m->getName(), "\n"; continue; }
            echo "NAMES  ", $m->getName(), ' ', substr(json_encode($with), 0, 160), ': ', substr($e->getMessage(), 0, 700), "\n", $e instanceof PHPUnit\Framework\ExpectationFailedException && $e->getComparisonFailure() ? substr($e->getComparisonFailure()->getDiff(), 0, 1200) : '', "\n"; }
    }
}
