<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/**
 * Whether anything may be asked at a provider for a company at this moment: the center is on for it and no stop holds.
 * Answered by the switch of the center (`base`). The gate asks it for the company that holds the account, the reader for the
 * company of the source, both every time. As long as nobody answers it, nothing is asked.
 */
interface SaysWhetherToRead
{
    /** @return string|null `off` or `stopped`, or null where it may */
    public function whyNot(int $company): ?string;
}
