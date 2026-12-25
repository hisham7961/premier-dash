<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Rhythm\Remedy;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRunStep;

/**
 * What is tried again by itself, and when: only what may be otherwise next time, only while an attempt is left, after
 * a pause that grows, and not before whatever did not answer has had its rest. What was refused stays refused, and
 * what has no attempt left stands with its cause until a person decides ({@see StuckWork}).
 */
final readonly class AfterAFailure implements Recovery
{
    /** @var list<string> a fault of the moment */
    public const OF_THE_MOMENT = ['went_wrong', 'out_of_time', 'the_worker_stopped', 'provider_does_not_answer', 'source_does_not_answer', 'timed_out'];

    public function __construct(private Breakers $breakers) {}

    public function for(WorkforceOrder $order, string $why): ?Remedy
    {
        $left = (int) ($order->limits['attempts'] ?? config('premier.workforce.ceilings.attempts')) - $order->attempts;

        if ($left <= 0 || ! in_array($why, self::OF_THE_MOMENT, true)) {
            return null;
        }

        $pause = (int) config('premier.workforce.runs.pause_seconds') * 5 ** max(0, $order->attempts - 1);
        // Spread, so that what failed together does not come back together.
        $spread = crc32($order->id.'.'.$order->attempts) % max(1, intdiv($pause, 4));
        $rests = $this->breakers->closedUntil(WorkforceRunStep::query()->whateverTheOffice()->whereHas('run', static fn ($run) => $run->withoutGlobalScopes()->where('order_id', $order->id))->where('state', WorkforceRunStep::FAILED)->orderByDesc('id')->value('skill_key'));
        $at = now()->addSeconds($pause)->toImmutable();

        return new Remedy($why === 'the_worker_stopped' ? 'from_checkpoint' : 'again', $why, ($rests !== null && $rests->greaterThan($at) ? $rests : $at)->addSeconds($spread), $left);
    }
}
