<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Intelligence\Economics\Settled;
use App\Domain\Intelligence\Liquidity\Ageing;

/** One payout as the payer tells it, what should come for it and what the bank shows. */
final readonly class Payout
{
    public const ARRIVED = 'arrived';

    public const ON_ITS_WAY = 'on_its_way';

    public const LATE = 'late';

    public const SHORT = 'short';

    public const OVER = 'over';

    public const HELD = 'held';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** The bank was not read up to the day it was due, or it shows another currency. */
    public const NOT_KNOWN = 'not_known';

    /** A movement like it stands at the bank, and nobody has said yet that it is this one. */
    public const TO_CONFIRM = 'to_confirm';

    /** Somebody looked at the difference and let it stand. */
    public const LET_STAND = 'let_stand';

    /** What presses most stands first. */
    public const STATES = [self::FAILED, self::SHORT, self::LATE, self::HELD, self::TO_CONFIRM, self::NOT_KNOWN, self::OVER, self::ON_ITS_WAY, self::LET_STAND, self::ARRIVED, self::CANCELLED];

    /** Money that has not come. */
    public const OPEN = [self::FAILED, self::LATE, self::HELD, self::NOT_KNOWN, self::ON_ITS_WAY];

    public function __construct(
        public int $id, public int $company, public int $source, public string $payer, public string $key, public string $said, public string $day, public ?string $due,
        public ?string $reference, public Settled $settled, public ?int $case, public ?string $caseReason, public string $state,
    ) {}

    public function late(string $today): ?int
    {
        return in_array($this->state, [self::ARRIVED, self::OVER, self::TO_CONFIRM, self::LET_STAND, self::CANCELLED], true) ? null : Ageing::late($this->due, $today);
    }
}
