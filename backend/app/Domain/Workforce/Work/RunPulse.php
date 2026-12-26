<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Workforce\Contracts\Pulse;
use App\Models\WorkforceRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The heartbeat of one run while somebody has its lease. Each beat keeps the lease and reads whether the run is to
 * end: because somebody said so, because its time is over, or because another took it up.
 */
final class RunPulse implements Pulse
{
    /** Seconds for what is done between the end of a call and the next beat. */
    private const BETWEEN_TWO = 60;

    private readonly int $began;

    private bool $isLost = false;

    private bool $isOver = false;

    /** @param  int  $before  seconds it worked before it was taken up this time */
    public function __construct(private readonly int $run, private readonly string $lease, private readonly int $atMost, private readonly int $before = 0)
    {
        $this->began = (int) hrtime(true);
    }

    public function beat(?string $step = null, ?int $done = null, ?int $known = null): bool
    {
        $now = now();
        $seconds = $this->before + $this->seconds();
        $row = DB::selectOne(
            "UPDATE workforce_runs SET heard_at = ?, lease_until = ?, seconds = ? WHERE id = ? AND lease = ? AND state <> 'ended' RETURNING state",
            [$now->utc()->toIso8601String(), self::leaseEnds()->utc()->toIso8601String(), $seconds, $this->run, $this->lease], false,
        );
        $this->isLost = $row === null;
        $this->isOver = $this->seconds() >= $this->atMost;

        return ! $this->isLost && ! $this->isOver && $row->state === WorkforceRun::RUNNING;
    }

    /** From now. No single question to a model may outlast it, or a second worker takes the run up while the first still waits. */
    public static function leaseEnds(): CarbonInterface
    {
        return now()->addSeconds(max((int) config('premier.workforce.runs.lease_seconds'), array_sum(AiGateway::timeouts()) + self::BETWEEN_TWO));
    }

    /** Another worker has it. Nothing may be written any more. */
    public function isLost(): bool
    {
        return $this->isLost;
    }

    /** One attempt has worked as long as it may. */
    public function isOver(): bool
    {
        return $this->isOver;
    }

    private function seconds(): int
    {
        return intdiv((int) hrtime(true) - $this->began, 1_000_000_000);
    }
}
