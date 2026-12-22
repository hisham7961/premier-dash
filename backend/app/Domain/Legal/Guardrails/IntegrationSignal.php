<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use Closure;

/**
 * Whether the accounts behind some companies are still arriving.
 *
 * This module may not know how accounts arrive, so the answer is handed to it as a question it can
 * ask. Unwired, it says that nobody told it, and nothing is concluded from that.
 */
final readonly class IntegrationSignal
{
    /** @var list<string> What may be wrong with the accounts, in the words a trace keeps. */
    public const TROUBLES = [
        'accounts_are_failing_to_arrive',
        'accounts_have_never_arrived',
        'accounts_have_stopped_arriving',
    ];

    /** @param  (Closure(list<int>): ?string)|null  $ask  why the accounts cannot be relied on, or null */
    public function __construct(private ?Closure $ask = null) {}

    /** @param  list<int>  $companyIds */
    public function troubleWith(array $companyIds): ?string
    {
        return $companyIds === [] || $this->ask === null ? null : ($this->ask)($companyIds);
    }
}
