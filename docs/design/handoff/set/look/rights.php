<?php
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$src = file_get_contents($argv[1].'/app/Domain/Intelligence/AnalyticsQuery.php'); preg_match('/use (\S+MetricRegistry);/', $src, $m); $M = $m[1] ?? 'App\\Domain\\Intelligence\\MetricRegistry';
$comp = new ReflectionMethod(App\Domain\Intelligence\AnalyticsQuery::class, 'componentsOf');
foreach (['invoiced_total','settled_amount','outstanding_balance','ledger_revenue','operating_expenses'] as $id) { $d = $M::get($id); $need = App\Domain\Access\Permissions::figuresNeed($d->permission); foreach ($comp->invoke(null, $d) as $c) $need = [...$need, ...App\Domain\Access\Permissions::figuresNeed($M::get($c)->permission)]; echo $id, ' ', json_encode(array_values(array_unique($need))), "\n"; }
