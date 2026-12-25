<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Rhythm\Remedy;
use App\Models\WorkforceOrder;

/**
 * What is tried again by itself, and when: only what may be otherwise next time, only while an attempt is left, and
 * after a pause that grows. The piece that keeps the rhythm of an office answers this contract with more; until then
 * this is the whole of it.
 */
final readonly class Repeats implements Recovery
{
    /** @var list<string> a fault of the moment. What was refused or does not fit stays refused */
    private const OF_THE_MOMENT = ['went_wrong', 'out_of_time', 'the_worker_stopped', 'provider_does_not_answer', 'source_does_not_answer', 'timed_out'];

    public function for(WorkforceOrder $order, string $why): ?Remedy
    {
        $left = (int) ($order->limits['attempts'] ?? config('premier.workforce.ceilings.attempts')) - $order->attempts;

        if ($left <= 0 || ! in_array($why, self::OF_THE_MOMENT, true)) {
            return null;
        }

        $pause = (int) config('premier.workforce.runs.pause_seconds') * 5 ** max(0, $order->attempts - 1);

        // Spread, so that what failed together does not come back together.
        return new Remedy('again', $why, now()->addSeconds($pause + crc32($order->id.'.'.$order->attempts) % max(1, intdiv($pause, 4)))->toImmutable(), $left);
    }
}
