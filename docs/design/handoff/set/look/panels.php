<?php
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Domain\Intelligence\StatisticsRegistry; use App\Domain\Metrics\MetricRegistry;
$reg = null; foreach (get_declared_classes() as $c) {}
$src = file_get_contents($argv[1].'/app/Domain/Intelligence/AnalyticsQuery.php'); preg_match('/use (\S+MetricRegistry);/', $src, $m); $M = $m[1] ?? 'App\\Domain\\Intelligence\\MetricRegistry';
$comp = new ReflectionMethod(App\Domain\Intelligence\AnalyticsQuery::class, 'componentsOf'); $comp->setAccessible(true);
foreach (['company_trend','collection_trend','customer_activity','category_ranking','revenue_by_country','sales_by_salesperson','company_comparison','invoicing_trend'] as $p) { $g = StatisticsRegistry::get($p); $need = [];
 foreach ($g->metrics as $id) { $d = $M::get($id); $need[$id] = $d->permission ?? null; foreach ($comp->invoke(null, $d) as $c) $need[$id.'<'.$c] = $M::get($c)->permission ?? null; } echo $p, ' ', json_encode($g->dimensions ?? []), ' ', json_encode($need), "\n"; }
