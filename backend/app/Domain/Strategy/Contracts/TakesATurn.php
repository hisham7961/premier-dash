<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * A piece with work nobody has to ask for. Tagged with the name of this interface.
 *
 * It is asked for each company that is on. A step is bounded, can be done again without harm, and never
 * publishes, sends, buys, pays or writes to anything outside.
 */
interface TakesATurn
{
    /** Its lasting name in `work_turns`: `strategy.<piece>.<what>`. */
    public function name(): string;

    /** `strategy`, or `research` for whatever fetches. */
    public function queue(): string;

    /** The slot that is due now, such as `2027-06-01` or `2027-06-01T14`, or null where nothing is. */
    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string;

    public function take(Turn $turn): TurnTold;
}
