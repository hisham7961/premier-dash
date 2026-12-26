<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Work that lies in a table and is taken from there. The job carries nothing but whose work it is: one of it stands in the
 * line for a company however much came in, and what is lost with it the clock sends for again within a minute.
 */
trait OneSliceOfACompany
{
    public int $tries = 1;

    public int $timeout = 170;

    /** So long one in the line keeps others out of it, should it be lost there. */
    public int $uniqueFor = 120;

    private function inTheLine(): void
    {
        $this->onQueue('hub');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->company;
    }

    /** @param  Closure(int): bool  $slice */
    private function carry(Closure $slice): void
    {
        // Only so many workers have the same company in their hands. Those say themselves when more is due.
        for ($nth = 0; $nth < max(1, (int) config('premier.hub.at_once_for_a_company')); $nth++) {
            $lock = Cache::lock('hub:'.class_basename($this).":{$this->company}:{$nth}", $this->timeout + 10);

            if (! $lock->get()) {
                continue;
            }

            try {
                $isMore = $slice($this->company);
            } finally {
                $lock->release();
            }

            if ($isMore) {
                self::dispatch($this->company);
            }

            return;
        }
    }

    /** The rows it had have their lease, and are due again when it ends. */
    public function failed(?Throwable $why): void {}
}
