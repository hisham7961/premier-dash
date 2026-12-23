<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Jobs\RunReportExport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Horizon\ProvisioningPlan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A job must be dispatched to a queue a worker reads.
 *
 * A job on a queue no supervisor reads neither runs nor fails. Nothing is logged, nothing lands
 * in `failed_jobs`, and the row the request created sits at `queued` until the pruner deletes
 * it — so the owner is told the work was accepted and never told it did not happen.
 *
 * `RunReportExport` was in exactly that state: it takes its queue from
 * `premier.exports.queue`, whose default is `reports`, while the only export supervisor reads
 * `exports`. Every asynchronous export — any request with no date range, a range wider than 93
 * days, or an explicit `mode=async` — was accepted with 202 `queued`, waited three seconds, and
 * then sat there until `premier:prune-exports` removed it 48 hours later. No file was ever
 * produced and no failure was ever recorded.
 *
 * Reading the MERGED environment plan and not only `horizon.defaults` is load-bearing: Horizon
 * merges `environments.<env>` over `defaults` supervisor by supervisor, so a queue list a
 * deployment narrows is not visible in the defaults at all.
 */
final class QueueNameTest extends TestCase
{
    /** A job of one account asks which lane that account is on, and that stands in the database. */
    use RefreshDatabase;

    #[Test]
    public function every_job_is_dispatched_to_a_queue_a_worker_reads(): void
    {
        $read = $this->queuesWorkersRead();
        $stranded = [];

        foreach ($this->jobClasses() as $class) {
            $queue = $this->queueOf($class);

            if ($queue === null || in_array($queue, $read, true)) {
                continue;
            }

            $stranded[] = $class.' -> '.$queue;
        }

        self::assertSame([], $stranded, implode("\n", [
            'These jobs name a queue no Horizon supervisor reads, so they neither run nor fail:',
            ...$stranded,
            '',
            'Queues a worker reads: '.implode(', ', $read),
            '',
            'For RunReportExport the fix is config/premier.php, the `exports.queue` default:',
            "    'queue' => env('EXPORT_QUEUE', 'exports'),",
            'so that the default names the supervisor that exists.',
        ]));
    }

    #[Test]
    public function the_guard_reads_a_non_empty_set_of_queues_and_jobs(): void
    {
        // A structural guard that finds nothing passes forever. Both halves are pinned.
        self::assertContains('default', $this->queuesWorkersRead());
        self::assertContains('exports', $this->queuesWorkersRead());
        self::assertContains(RunReportExport::class, $this->jobClasses());
        self::assertNotNull($this->queueOf(RunReportExport::class));
    }

    #[Test]
    public function the_horizon_snapshot_is_scheduled(): void
    {
        // Horizon's Metrics page is drawn from snapshots and from nothing else, so without
        // this command on the schedule it is empty graphs for ever. Grouped with the queue-name
        // guard because it is the same class of defect: a queue affordance configured and never
        // wired up.
        $commands = array_map(
            static fn (object $event): string => (string) ($event->command ?? ''),
            app(Schedule::class)->events(),
        );

        $matched = array_values(array_filter(
            $commands,
            static fn (string $command): bool => str_contains($command, 'horizon:snapshot'),
        ));

        self::assertNotSame([], $matched, implode("\n", [
            'No scheduled command runs horizon:snapshot, so Horizon has no metrics to draw.',
            'Add to backend/routes/console.php:',
            "    Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();",
            'Scheduled commands found: '.implode(' | ', $commands),
        ]));
    }

    /**
     * Every queue name a Horizon supervisor reads, in the defaults and in every environment of
     * the merged plan.
     *
     * @return list<string>
     */
    private function queuesWorkersRead(): array
    {
        $read = [];

        foreach ((array) config('horizon.defaults', []) as $supervisor) {
            foreach ((array) ($supervisor['queue'] ?? []) as $queue) {
                $read[] = (string) $queue;
            }
        }

        foreach (ProvisioningPlan::get('master')->parsed as $supervisors) {
            foreach ($supervisors as $options) {
                // SupervisorOptions keeps the queue list as one comma-joined string.
                foreach (explode(',', implode(',', (array) $options->queue)) as $queue) {
                    $read[] = trim($queue);
                }
            }
        }

        return array_values(array_unique(array_filter($read)));
    }

    /** @return list<class-string> */
    private function jobClasses(): array
    {
        $classes = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Jobs/*.php') ?: [] as $path) {
            $class = 'App\\Jobs\\'.basename($path, '.php');

            if (class_exists($class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The queue an instance of this job would be dispatched to, or null if it names none.
     *
     * The name is set in the constructor for most of these, so the job is built rather than
     * reflected: a constructor that calls `onQueue()` is exactly what has to be read.
     *
     * @param  class-string  $class
     */
    private function queueOf(string $class): ?string
    {
        $parameters = (new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
        $arguments = [];

        foreach ($parameters as $parameter) {
            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();

                continue;
            }

            $type = $parameter->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : 'string';

            $arguments[] = match ($name) {
                'int' => 1,
                'float' => 1.0,
                'bool' => false,
                'array' => [],
                default => 'x',
            };
        }

        $job = (new \ReflectionClass($class))->newInstanceArgs($arguments);
        $queue = $job->queue ?? null;

        return is_string($queue) && $queue !== '' ? $queue : null;
    }
}
