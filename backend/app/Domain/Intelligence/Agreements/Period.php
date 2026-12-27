<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** What one stretch of days comes to for one term: what counted, what follows by the steps, what was credited, and what is open. */
final readonly class Period
{
    public const string STILL_RUNS = 'still_runs';

    public const string CUT = 'cut';

    public const string RETURNS_NOT_SAID = 'returns_not_said';

    public const string SOME_UNKNOWN = 'some_unknown';

    /**
     * @param  ?Money  $earned  worked out, never told by anybody; null where nothing follows from steps
     * @param  Money|null  $open  worked out and not credited, never below nought
     * @param  Money|null  $beyond  credited above what was worked out, where it was
     * @param  list<array{line: Traded, amount: ?string, pieces: ?string}>  $rests  what it rests on; what went back stands with a minus
     * @param  list<array{line: Traded, why: string}>  $out  what was left out, and why
     * @param  list<Credited>  $credits
     * @param  list<string>  $because  what keeps it from being sure
     * @param  ?BigDecimal  $short  how much is missing to the least that was agreed; nought where it is reached
     */
    public function __construct(
        public Stretch $stretch, public BigDecimal $amount, public BigDecimal $pieces, public ?Money $earned, public ?Money $credited, public ?Money $open, public ?Money $beyond, public ?Reached $reached,
        public array $rests, public array $out, public array $credits, public array $because, public ?BigDecimal $short = null,
    ) {}
}
