<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The queue as a server has it: what is put on it waits in the database until a worker comes.
 *
 * Elsewhere in the tests a job is done inside the request that asked for it, by whoever asked. Here
 * somebody can look in between, and the worker is nobody in particular.
 */
trait WorksTheQueue
{
    private function workWaits(): void
    {
        config(['queue.default' => 'database']);
    }

    /** @return list<string> what waits, oldest first */
    private function waitingWork(string $queue = 'legal'): array
    {
        return DB::table('jobs')->where('queue', $queue)->orderBy('id')->pluck('payload')
            ->map(static fn (string $payload): string => class_basename((string) (json_decode($payload, true)['displayName'] ?? '')))
            ->values()
            ->all();
    }

    /** Takes what waits, one piece after another. None of it may fail or be left. */
    private function aWorkerComes(string $queue = 'legal'): void
    {
        $this->nobodyIsSignedIn();

        // A job that puts itself back would otherwise be taken for ever.
        for ($taken = 0; $taken < 20 && $this->waitingWork($queue) !== []; $taken++) {
            $this->artisan('queue:work database --once --queue='.$queue)->assertSuccessful();
        }

        self::assertSame([], $this->waitingWork($queue));
        self::assertSame(0, DB::table('failed_jobs')->count());
    }

    /** As it is for the worker and the schedule: no person, no request, nothing chosen. */
    private function nobodyIsSignedIn(): void
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();
        $this->app->instance('request', Request::create('/'));
    }
}
