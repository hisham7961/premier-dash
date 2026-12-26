<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Models\ConnectHookRefusal;
use Carbon\CarbonImmutable;

/** Whether a message was signed by whoever holds the secret, and for when. */
final readonly class Judged
{
    /** @param  ?string  $why  a reason of {@see ConnectHookRefusal}, or null where it may come in */
    public function __construct(public ?string $why, public ?CarbonImmutable $saidAt = null, public ?int $offBy = null) {}
}
