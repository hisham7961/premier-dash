<?php

use Illuminate\Support\Str;

$settings = [

    /*
    |--------------------------------------------------------------------------
    | Horizon Name
    |--------------------------------------------------------------------------
    |
    | This name appears in notifications and in the Horizon UI. Unique names
    | can be useful while running multiple instances of Horizon within an
    | application, allowing you to identify the Horizon you're viewing.
    |
    */

    'name' => env('HORIZON_NAME'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => env('HORIZON_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => env('HORIZON_PATH', 'horizon'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:default' => 60,
        'redis:sync' => 300,          // a long initial pull legitimately holds the queue
        'redis:sync-2' => 300,
        'redis:sync-3' => 300,
        'redis:sync-4' => 300,
        'redis:notifications' => 60,  // an alert that waits minutes is a late alert
        'redis:exports' => 180,
        'redis:legal' => 900,         // the nightly evaluation of every entity stands in one line
        'redis:strategy' => 900,
        'redis:workforce' => 900,
        'redis:hub' => 120,           // messages of providers, and who hears of what happened
        'redis:connect' => 900,       // a first history goes back to the end of the line after each slice
        'redis:research' => 900,      // sites are read one after the other and with pauses between them
        'redis:reading' => 900,       // a long scan is read for minutes, and one stands behind the other
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    /*
    |--------------------------------------------------------------------------
    | Silenced Jobs
    |--------------------------------------------------------------------------
    |
    | Silencing a job will instruct Horizon to not place the job in the list
    | of completed jobs within the Horizon dashboard. This setting may be
    | used to fully remove any noisy jobs from the completed jobs list.
    |
    */

    'silenced' => [
        // App\Jobs\ExampleJob::class,
    ],

    'silenced_tags' => [
        // 'notifications',
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | Here you can configure how many snapshots should be kept to display in
    | the metrics graph. This will get used in combination with Horizon's
    | `horizon:snapshot` schedule to define how long to retain metrics.
    |
    */

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon master
    | supervisor may consume before it is terminated and restarted. For
    | configuring these limits on your workers, see the next section.
    |
    */

    'memory_limit' => 64,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'defaults' => [
        /*
         * sync — Odoo synchronisation, one lane per connected account.
         *
         * This was one process on one queue, and the comment here said why: synchronisation is
         * a chain whose steps depend on one another, and a single Odoo connection should not be
         * hit by several workers at once. Both halves of that were right, and the conclusion
         * stopped being right the moment a second account was connected. A cycle is a chain of
         * 29 steps at up to 1800 seconds each, so one worker meant the second account's cycle
         * sat behind the whole of the first account's chain — and said nothing while it waited.
         *
         * So: a lane per account, every lane read here, and `maxProcesses` equal to the number
         * of lanes. What kept one account's steps in order was never the single process — it
         * was `Bus::chain`, which still does it, inside each lane. `App\Domain\Sync\SyncLane`
         * assigns the lanes and `Tests\Architecture\SyncLaneTest` asserts that every lane it
         * can assign appears in this list, because a job on a queue no worker reads is a job
         * that neither runs nor fails.
         *
         * `balance: auto` so an idle lane gives its process to a busy one: four lanes do not
         * mean four Odoo accounts' worth of load when only one account is syncing. Long timeout
         * because an initial pull can run for many minutes. tries = 1 because SyncRunner records
         * its own failure state and the scheduler retries on the next interval — a blind queue
         * retry would just re-read the same window.
         */
        'supervisor-sync' => [
            'connection' => 'redis',
            'queue' => ['sync', 'sync-2', 'sync-3', 'sync-4'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 4,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 1860,
            'nice' => 5,
        ],

        /*
         * notifications — push delivery and alert evaluation. Short, numerous, retryable.
         */
        'supervisor-notifications' => [
            'connection' => 'redis',
            'queue' => ['notifications'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 4,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 192,
            'tries' => 3,
            'timeout' => 120,
            'nice' => 0,
        ],

        /*
         * exports — PDF and spreadsheet generation. Each PDF launches headless Chromium,
         * so these are memory-hungry and deliberately few.
         */
        'supervisor-exports' => [
            'connection' => 'redis',
            'queue' => ['exports'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 768,
            'tries' => 2,
            'timeout' => 600,
            'nice' => 10,
        ],

        /*
         * legal — evaluating duties, reading official pages and documents, looking through books,
         * and the legal officer's runs. Long and never urgent, so it has workers of its own and
         * cannot stand in front of a sync, a notice or an export. Two at a time: most of it is
         * one entity after another, and all of it reads the same database the screens do. The
         * timeout is above the longest job on it and below `retry_after`.
         */
        'supervisor-legal' => [
            'connection' => 'redis',
            'queue' => ['legal'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 2,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 960,
            'nice' => 10,
        ],

        /*
         * reading — files that are read in the background: photographs and scans, page by page, and
         * what the malware scan has let through. One at a time and after everybody else, because
         * text recognition takes a processor for as long as it runs. On the lane above it, two long
         * scans would hold up every duty and every official page. The programs it starts are counted
         * by nobody here and may take up to 2 GB beside this worker.
         */
        'supervisor-reading' => [
            'connection' => 'redis',
            'queue' => ['reading'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 960,
            'nice' => 15,
        ],

        /*
         * strategy — the unattended turns of the strategic center: guardians, briefs, scores, what follows
         * from a change. Bounded and never urgent, and on no lane that somebody waits for.
         */
        'supervisor-strategy' => [
            'connection' => 'redis',
            'queue' => ['strategy'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 2,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 960,
            'nice' => 10,
        ],

        /*
         * workforce — the runs of AI employees, of all offices together. As many as may be under way at once;
         * which office comes next is settled by whoever takes a run, not by the order of the queue.
         */
        'supervisor-workforce' => [
            'connection' => 'redis',
            'queue' => ['workforce'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => (int) env('WORKFORCE_RUNS_AT_ONCE', 3),
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 960,
            'nice' => 10,
        ],

        /*
         * connect — reading the sources of the connectivity center, one slice at a time. A lane of its own beside the
         * one of Odoo, so that neither waits for the other. Whose turn it is, is settled when a slice is taken.
         */
        'supervisor-connect' => [
            'connection' => 'redis',
            // What a provider told us by itself, and what is told of it here, is short work and does not wait behind a history.
            'queue' => ['connect', 'hub'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => (int) env('CONNECT_READINGS_AT_ONCE', 3),
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 360,
            'nice' => 10,
        ],

        /*
         * research — reading public pages. A lane of its own, because a slow site holds its worker for as
         * long as it likes, and no figure should wait behind it.
         */
        'supervisor-research' => [
            'connection' => 'redis',
            'queue' => ['research'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 2,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 512,
            'tries' => 1,
            'timeout' => 960,
            'nice' => 15,
        ],

        /*
         * default — everything else: audit writes, mail, housekeeping.
         */
        'supervisor-default' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 3,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 192,
            'tries' => 3,
            'timeout' => 120,
            'nice' => 0,
        ],
    ],

    /*
     * Per-environment overrides, MERGED OVER `defaults` supervisor by supervisor.
     *
     * Every one of these blocks used to set `supervisor-sync` to `maxProcesses: 1`, which
     * silently undid the lane-per-account plan above everywhere it is actually deployed: four
     * lanes, one process, and by Horizon's auto-scaling arithmetic three of the four lanes get
     * no process at all while the fourth is busy. The account on one of those lanes reports
     * `queued` in the Integration Center, its mirror stops moving, and nothing is reported as
     * failed — which `SyncLane`'s own docblock calls the worst of the three outcomes.
     *
     * `Tests\Architecture\SyncLaneTest` asserted on `horizon.defaults`, which the merge
     * replaces, so it was green against a plan no deployment used. It now reads the merged
     * `ProvisioningPlan`, which is what Horizon provisions.
     *
     * A supervisor named here must therefore carry at least `count(SyncLane::LANES)`
     * processes, or not be named here at all so that the defaults apply.
     */
    'environments' => [
        'production' => [
            'supervisor-sync' => ['maxProcesses' => 4],
            'supervisor-notifications' => ['maxProcesses' => 4, 'balanceMaxShift' => 1, 'balanceCooldown' => 3],
            'supervisor-exports' => ['maxProcesses' => 2, 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-legal' => ['maxProcesses' => 2, 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-reading' => ['maxProcesses' => 1],
            'supervisor-strategy' => ['maxProcesses' => 2, 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-workforce' => ['maxProcesses' => (int) env('WORKFORCE_RUNS_AT_ONCE', 3), 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-connect' => ['maxProcesses' => (int) env('CONNECT_READINGS_AT_ONCE', 3), 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-research' => ['maxProcesses' => 2, 'balanceMaxShift' => 1, 'balanceCooldown' => 5],
            'supervisor-default' => ['maxProcesses' => 3, 'balanceMaxShift' => 1, 'balanceCooldown' => 3],
        ],

        'staging' => [
            'supervisor-sync' => ['maxProcesses' => 4],
            'supervisor-notifications' => ['maxProcesses' => 2],
            'supervisor-exports' => ['maxProcesses' => 1],
            'supervisor-legal' => ['maxProcesses' => 1],
            'supervisor-reading' => ['maxProcesses' => 1],
            'supervisor-strategy' => ['maxProcesses' => 1],
            'supervisor-workforce' => ['maxProcesses' => 1],
            'supervisor-connect' => ['maxProcesses' => 1],
            'supervisor-research' => ['maxProcesses' => 1],
            'supervisor-default' => ['maxProcesses' => 2],
        ],

        'local' => [
            // Four here too: a developer with two connections configured would otherwise meet
            // the production defect on their own machine and have nothing to see.
            'supervisor-sync' => ['maxProcesses' => 4],
            'supervisor-notifications' => ['maxProcesses' => 1],
            'supervisor-exports' => ['maxProcesses' => 1],
            'supervisor-legal' => ['maxProcesses' => 1],
            'supervisor-reading' => ['maxProcesses' => 1],
            'supervisor-strategy' => ['maxProcesses' => 1],
            'supervisor-workforce' => ['maxProcesses' => 1],
            'supervisor-connect' => ['maxProcesses' => 1],
            'supervisor-research' => ['maxProcesses' => 1],
            'supervisor-default' => ['maxProcesses' => 1],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | File Watcher Configuration
    |--------------------------------------------------------------------------
    |
    | The following list of directories and files will be watched when using
    | the `horizon:listen` command. Whenever any directories or files are
    | changed, Horizon will automatically restart to apply all changes.
    |
    */

    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'public/**/*.php',
        'resources/**/*.php',
        'routes',
        'composer.lock',
        'composer.json',
        '.env',
    ],
];

/*
 * Which of the supervisors run in this container: all of them, unless a server keeps the way to an Odoo
 * inside its own network to a container that does nothing else (docs/PRIVATE_ODOO.md). Then one container
 * runs `odoo` and the other `everything-but-odoo`, and only the first is on that network.
 */
$ofOdoo = static fn (string $supervisor): bool => $supervisor === 'supervisor-sync';
$here = match (env('HORIZON_WORKS')) {
    'odoo' => $ofOdoo,
    'everything-but-odoo' => static fn (string $supervisor): bool => ! $ofOdoo($supervisor),
    default => static fn (): bool => true,
};

$settings['defaults'] = array_filter($settings['defaults'], $here, ARRAY_FILTER_USE_KEY);
$settings['environments'] = array_map(static fn (array $one): array => array_filter($one, $here, ARRAY_FILTER_USE_KEY), $settings['environments']);

return $settings;
