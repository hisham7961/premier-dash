<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Work\RunSeen;
use App\Domain\Workforce\Work\Started;
use App\Models\WorkforceOrder;

/**
 * The runs of an order: one alive at a time, by a lease, in steps, each asked for anew. A run ends with a
 * deliverable, a question, a refusal or a failure with its reason, and moves the order itself through `OrderBoard`.
 * Answered by `work`; until then nothing begins, with `runs_are_not_there`.
 */
interface Runner
{
    /** Puts it in the queue. Asked twice, it is one run. */
    public function begin(WorkforceOrder $order, ActingFor $by): Started;

    /**
     * Ends what runs at the next safe place. False where nothing did.
     *
     * Told by the board, with one of its own reasons (`OrderBoard::endsIt`), the run ends there. Told by anybody else,
     * because something is held, it lies by: the work goes back to where it waits, and goes on from its last step once
     * nothing holds it. Whoever holds something moves nothing on the board.
     */
    public function stop(WorkforceOrder $order, ActingFor $by, string $why): bool;

    /** The last run, or null where there was none. */
    public function seen(WorkforceOrder $order): ?RunSeen;
}
