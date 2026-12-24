<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** How much a piece of research may still take. Once something is used up, nothing more is given. */
interface Allowance
{
    public const PAGES = 'pages';

    public const BYTES = 'bytes';

    public const SECONDS = 'seconds';

    public const RENDERS = 'renders';

    public const SEARCHES = 'searches';

    public const MONEY = 'money';

    /** Takes so much of a unit, or says no. What was taken is not given back. */
    public function take(string $unit, int $amount): bool;

    /** What is used up, or null while there is something left of everything. */
    public function why(): ?string;
}
