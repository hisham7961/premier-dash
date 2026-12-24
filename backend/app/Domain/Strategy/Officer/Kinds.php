<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

/** What must never be taken for one another: a thought, a forecast, a draft, a yes, a deed and what came of it. */
final class Kinds
{
    public const SUGGESTION = 'suggestion';

    public const FORECAST = 'forecast';

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const CARRIED_OUT = 'carried_out';

    public const MEASURED = 'measured';

    /** Something the company has on record, and nobody concluded. */
    public const RECORDED = 'recorded';

    /** Something that was seen in public. That it was seen is certain, what it means is not. */
    public const SEEN = 'seen';

    public const ALL = [self::SUGGESTION, self::FORECAST, self::DRAFT, self::APPROVED, self::CARRIED_OUT, self::MEASURED, self::RECORDED, self::SEEN];
}
