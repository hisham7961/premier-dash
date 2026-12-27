<?php
// Which legal routes run without the company scope being resolved.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$router = $app->make('router');
$n = 0; $by = [];
foreach ($router->getRoutes() as $r) {
    $name = (string) $r->getName();
    if (! str_starts_with($name, 'api.v1.')) continue;
    $mw = $router->gatherRouteMiddleware($r);
    $has = array_filter($mw, fn ($m) => is_string($m) && str_contains($m, 'ResolveCompanyContext'));
    $hasE = array_filter($mw, fn ($m) => is_string($m) && str_contains($m, 'ResolveLegalEntityContext'));
    if ($has === [] || $hasE === []) { $by[($has === [] ? 'no company' : '').' '.($hasE === [] ? 'no entity' : '')][] = $name; }
    $n++;
}
echo $n, " routes\n";
foreach ($by as $k => $names) { echo "== $k: ", count($names), "\n"; if (str_contains($k, 'no company')) echo '   ', implode("\n   ", array_slice($names, 0, 60)), "\n"; else echo '   ', implode(', ', array_slice(array_filter($names, fn ($x) => str_starts_with($x, 'api.v1.legal')), 0, 40)), "\n"; }
