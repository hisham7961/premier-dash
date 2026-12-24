<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

/**
 * Where one month of the books a company keeps here stands: how far it is known to be all there, and what
 * says so.
 *
 * It is worked out from what is on record each time and kept nowhere.
 */
final readonly class MonthStanding
{
    /** No entry counts in it, and nobody's word that there was none. */
    public const NO_DATA = 'no_data';

    /** Something is known to be missing, or does not agree with a paper. */
    public const PARTIAL = 'partial';

    /** There is something, and nothing says that it is all. */
    public const UNVERIFIED = 'unverified';

    /** All that is expected is there, and what the books hold is what the papers say. */
    public const RECONCILED = 'reconciled';

    /** Somebody else has said yes to that. */
    public const APPROVED = 'approved';

    /** From the least that is known to the most. */
    public const STATES = [self::NO_DATA, self::PARTIAL, self::UNVERIFIED, self::RECONCILED, self::APPROVED];

    /** What a month can still be put to somebody with, who takes it on by saying yes. */
    public const TAKEN_ON = ['before_the_rule', 'without_paper'];

    /**
     * @param  string  $month  as `2026-03`
     * @param  list<array{code: string, count: int}>  $reasons  why it stands no higher, and what was taken on
     * @param  array{expected: int, answered: int, balances: int, agreed: int, gaps_accepted: int, accounts: int, accounts_shown: int}  $evidence
     * @param  list<array<string, mixed>>  $items  what was expected and what was shown, each with whether it was met
     * @param  bool  $isClosed  whether what makes it approved is the close of its period
     */
    public function __construct(
        public string $month,
        public string $state,
        public array $reasons,
        public array $evidence,
        public array $items,
        public string $digest,
        public ?int $attestationId = null,
        public bool $isClosed = false,
    ) {}

    /** Whether it can be put to somebody to say that it is complete. */
    public function mayBePut(): bool
    {
        return $this->state === self::RECONCILED
            || ($this->state === self::UNVERIFIED && array_diff(array_column($this->reasons, 'code'), self::TAKEN_ON) === []);
    }

    /** How sure it is, so that the least sure month can speak for a span. */
    public static function rank(string $state): int
    {
        return (int) array_search($state, self::STATES, true);
    }
}
