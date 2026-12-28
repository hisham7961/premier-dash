<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

/** One service as whoever watches it told it over some days. Where nobody counted calls or errors they are null. */
final readonly class WatchedService
{
    /**
     * @param  int  $whole  seconds there were in the days asked about, watched or not
     * @param  ?int  $judged  the calls of days on which it was also told how many failed: a share of errors is of these
     */
    public function __construct(public string $id, public int $source, public string $key, public string $name, public ?int $project, public int $whole, public int $watched, public int $down, public ?int $calls, public ?int $errors, public ?int $middleMs, public ?int $slowMs, public ?int $judged = null) {}
}
