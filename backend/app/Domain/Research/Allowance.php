<?php

declare(strict_types=1);

namespace App\Domain\Research;

/**
 * How much a piece of research may still take.
 *
 * Once its pages, bytes or seconds are used up, nothing more is given. Renders, searches and money end only
 * what needs them: whoever has no money left goes on reading what is free.
 */
interface Allowance
{
    public const PAGES = 'pages';

    public const BYTES = 'bytes';

    public const SECONDS = 'seconds';

    public const RENDERS = 'renders';

    public const SEARCHES = 'searches';

    /** In millionths of a US dollar, which is what providers charge in. */
    public const MONEY = 'money';

    /** Takes so much of a unit, or says no. What was taken is not given back. */
    public function take(string $unit, int $amount): bool;

    /** The unit the last refusal was for, or the one that ended everything. Null while there is something left. */
    public function why(): ?string;
}
