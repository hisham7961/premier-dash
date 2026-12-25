#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What the server of one release offers, as JSON.
 *
 *   php tools/release/offers.php BACKEND_DIRECTORY
 *
 * Every address with what it asks for, the permissions and what each role is given, and whatever else
 * somebody may have written down by its name: a figure on a dashboard, a report on a schedule, a
 * notice they set a limit for, a command in a crontab, a key in an environment file. The release at
 * that directory is started and asked, so nothing here is a list somebody typed. It asks no database.
 *
 * `fixture.sh` runs it over the release before and keeps the answer; `ReleaseBeforeTest` compares it
 * with what stands here.
 */

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Dashboards\DashboardTemplates;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\StatisticsRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Navigation\DrilldownRegistry;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Sync\MapperRegistry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route;

$backend = realpath($argv[1] ?? '') ?: exit("Usage: php tools/release/offers.php BACKEND_DIRECTORY\n");

// Nothing that other work on this machine shares.
foreach (['CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'null'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

/** What each of a list is behind, by its name. */
$behind = static fn (array $all, string $permission = 'permission'): array => array_map(
    static fn (mixed $one): ?string => is_array($one) ? ($one[$permission] ?? null) : ($one->{$permission} ?? null),
    $all,
);
$keyed = static fn (iterable $all, string $id = 'id'): array => array_column([...$all], null, $id);

$addresses = [];

foreach ($app['router']->getRoutes()->getRoutes() as $route) {
    /** @var Route $route */
    // Whatever may turn a reader away. How often somebody may ask is no right of theirs.
    $gates = array_values(array_unique(preg_grep('/^((api|web)$|throttle:)/', $route->gatherMiddleware(), PREG_GREP_INVERT)));
    sort($gates);

    foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
        $addresses[$verb.' '.preg_replace('#^api/#', '', $route->uri())] = ['name' => $route->getName(), 'asks' => $gates];
    }
}

$permissions = [];

foreach (array_keys(Permissions::catalogue()) as $key) {
    $permissions[$key] = Permissions::refines($key);
}

$reports = [];

foreach (ReportCatalogue::all() as $report) {
    $reports[$report->id] = [
        'category' => $report->category,
        'permission' => $report->permission,
        'also' => $report->alsoRequires,
        'columns' => array_map(static fn (object $column): string => $column->id, $report->columns),
        'metrics' => $report->metrics,
        'dimensions' => array_values(array_unique([...$report->dimensions, ...$report->optionalDimensions])),
        'formats' => $report->formats,
    ];
}

$tools = [];
$registry = $app->make(ToolRegistry::class);

foreach ($registry->keys() as $key) {
    $tools[$key] = $registry->permissionOf($key);
}

$commands = [];

foreach ($kernel->all() as $name => $command) {
    // What the framework brings is the framework's to keep.
    if (str_starts_with($command::class, 'App\\')) {
        $commands[$name] = [
            'arguments' => array_keys($command->getDefinition()->getArguments()),
            'options' => array_keys($command->getDefinition()->getOptions()),
        ];
    }
}

$environment = [];

foreach (glob($backend.'/config/*.php') ?: [] as $file) {
    preg_match_all("/\\benv\\(\\s*'([A-Z][A-Z0-9_]*)'/", (string) file_get_contents($file), $found);
    $environment = [...$environment, ...$found[1]];
}

preg_match_all('/^#?\s*([A-Z][A-Z0-9_]*)=/m', (string) file_get_contents($backend.'/.env.example'), $found);

$offers = [
    'addresses' => $addresses,
    'before_every_address' => array_values($app['router']->getMiddlewareGroups()['api']),
    'permissions' => $permissions,
    // What nobody but an owner hands on. A release that did not say so handed on what it could.
    'only_an_owner_gives' => method_exists(Permissions::class, 'givenByAnOwnerOnly') ? Permissions::givenByAnOwnerOnly() : [],
    'roles' => array_map(static fn (array $role): array|string => $role['permissions'], Roles::catalogue()),
    'metrics' => $behind(MetricRegistry::all()),
    'metric_dimensions' => array_map(static fn (object $metric): array => $metric->supportedDimensions(), MetricRegistry::all()),
    'dimensions' => array_keys(DimensionRegistry::all()),
    'definitions' => $behind(KpiDefinitions::all()),
    'reports' => $reports,
    'panels' => array_keys($keyed(StatisticsRegistry::all())),
    'widgets' => $behind(WidgetKind::catalogue()),
    'templates' => array_keys(DashboardTemplates::catalogue()),
    'drilldowns' => $behind(DrilldownRegistry::all()),
    'checks' => array_map(static fn (object $check): ?string => $check->permission(), array_combine(QualityRegistry::keys(), array_map(QualityRegistry::find(...), QualityRegistry::keys()))),
    'notices' => array_map(static fn (array $type): array => ['permission' => $type['permission'], 'configurable' => $type['configurable'], 'thresholds' => $type['thresholds']], NotificationTypes::catalogue()),
    'readings' => MapperRegistry::keys(),
    'approvals' => array_combine(ApprovalOperation::keys(), array_map(ApprovalOperation::permissionFor(...), ApprovalOperation::keys())),
    'facts' => LegalFactKey::all(),
    'tools' => $tools,
    'commands' => $commands,
    'environment' => ['read' => array_values(array_unique($environment)), 'documented' => array_values(array_unique($found[1]))],
];

array_walk($offers, static function (array &$part): void {
    array_is_list($part) ? sort($part) : ksort($part);
});
array_walk($offers['environment'], static function (array &$keys): void {
    sort($keys);
});

echo json_encode($offers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
