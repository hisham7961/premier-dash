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

    /** Nobody told of what was bought on all of these days: what is counted is the least of it. */
    public const string NOT_TOLD = 'not_told';

    /** Something went back on a paper that does not say of which order, and was taken off. */
    public const string NOTE_WITHOUT_ORDER = 'note_without_order';

    /** What went back stands on papers beside what is counted, and may be in it already. */
    public const string NOTES_BESIDE = 'notes_beside';

    /** What went back stands on papers that this reader may not see. */
    public const string NOTES_NOT_SHOWN = 'notes_not_shown';

    /**
     * @param  ?Money  $earned  worked out, never told by anybody; null where nothing follows from steps
     * @param  Money|null  $open  worked out and not credited, never below nought
     * @param  Money|null  $beyond  credited above what was worked out, where it was
     * @param  list<array{line: Dealt, amount: ?string, pieces: ?string}>  $rests  what it rests on; what went back stands with a minus
     * @param  list<array{line: Dealt, why: string}>  $out  what was left out, and why
     * @param  list<Credited>  $credits
     * @param  list<string>  $because  what keeps it from being sure
     * @param  ?BigDecimal  $short  how much is missing to the least that was agreed; nought where it is reached
     */
    public function __construct(
        public Stretch $stretch, public BigDecimal $amount, public BigDecimal $pieces, public ?Money $earned, public ?Money $credited, public ?Money $open, public ?Money $beyond, public ?Reached $reached,
        public array $rests, public array $out, public array $credits, public array $because, public ?BigDecimal $short = null,
    ) {}
}
