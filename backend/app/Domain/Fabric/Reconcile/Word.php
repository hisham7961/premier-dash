<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;

/**
 * One of the words for the money of a sale: how much, how sure, and which facts say so. Without amounts it is not known,
 * which is another thing than nought.
 */
final readonly class Word
{
    /** Its source says so. */
    public const TOLD = 'told';

    /** It should come and nobody saw it yet. */
    public const EXPECTED = 'expected';

    /** The bank shows it. */
    public const SEEN = 'seen';

    /** What a platform claims for itself. Never money. */
    public const CLAIMED = 'claimed';

    /** Nobody tells of any. */
    public const NONE = 'none';

    /** There is something, and how much of it belongs to this sale is not known. */
    public const UNKNOWN = 'unknown';

    /**
     * @param  list<array{currency: string, amount: string}>  $amounts  one for each currency, never added to one another
     * @param  list<Reference>  $of
     */
    public function __construct(public string $state, public array $amounts = [], public array $of = []) {}

    /** In one currency, or null where it is not known or stands in several. */
    public function amount(): ?string
    {
        return count($this->amounts) === 1 ? $this->amounts[0]['amount'] : null;
    }
}
