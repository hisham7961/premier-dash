<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Queue;

/**
 * Work is done as soon as it is sent, and what was sent for later waits until then. The queue the tests have knows no
 * later: a reading that is put off for an hour would be taken up at once, and put off again, without an end.
 */
final class QueueWithAClock extends SyncQueue
{
    /** @var list<array{int, mixed, mixed, ?string}> */
    private array $later = [];

    public static function isTheQueue(): self
    {
        $queue = new self;
        Queue::extend('clock', static fn (): ConnectorInterface => new class($queue) implements ConnectorInterface
        {
            public function __construct(private readonly QueueWithAClock $queue) {}

            public function connect(array $config): QueueWithAClock
            {
                return $this->queue;
            }
        });
        config(['queue.default' => 'clock', 'queue.connections.clock' => ['driver' => 'clock']]);

        return $queue;
    }

    public function later($delay, $job, $data = '', $queue = null): int
    {
        $at = $this->availableAt($delay);

        if ($at <= $this->currentTime()) {
            return $this->push($job, $data, $queue);
        }

        $this->later[] = [$at, $job, $data, $queue];

        return 0;
    }

    /** Does what has come due by now. What that puts off again waits for the next time. */
    public function whatIsDue(): void
    {
        [$due, $this->later] = [array_filter($this->later, fn (array $one): bool => $one[0] <= $this->currentTime()), array_values(array_filter($this->later, fn (array $one): bool => $one[0] > $this->currentTime()))];

        foreach ($due as [, $job, $data, $queue]) {
            $this->push($job, $data, $queue);
        }
    }
}
