<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Event;

/**
 * Two requests at the same moment, in one process and in the same order every time.
 *
 * What the first has read is read. As it opens its transaction, the whole of the second happens. A write that
 * looks again under a lock inside its transaction sees it, and one that trusts what it read before does not.
 */
trait AtTheSameMoment
{
    protected function meanwhile(Closure $other): void
    {
        $over = false;

        Event::listen(TransactionBeginning::class, static function () use (&$over, $other): void {
            if (! $over) {
                $over = true;
                $other();
            }
        });
    }

    /**
     * The same, later: between the last look at the table and the row that is written into it. There no look
     * helps, and the index of the table decides.
     *
     * @param  class-string<Model>  $model
     */
    protected function asItIsWritten(string $model, Closure $other): void
    {
        $over = false;

        $model::creating(static function () use (&$over, $other): void {
            if (! $over) {
                $over = true;
                $other();
            }
        });
    }
}
