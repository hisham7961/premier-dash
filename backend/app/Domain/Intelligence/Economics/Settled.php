<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;

/** What should come for what was taken, what the payer says and what the bank shows. */
final readonly class Settled
{
    /** Nothing at the bank is tied to it, whatever the payer says. */
    public const UNVERIFIED = 'unverified';

    public const VERIFIED = 'verified';

    /** Less came than was to be expected, or than the payer says where that is what it was held against. */
    public const SHORT = 'short';

    public const OVER = 'over';

    /** The bank shows another currency than the payer, and no rate for it is part of the payout. */
    public const NOT_COMPARABLE = 'not_comparable';

    /** Something was taken off that nobody told for sure, and the payer does not say what it paid out: it is neither short nor right. */
    public const NOT_ENOUGH_TOLD = 'not_enough_told';

    public const AGAINST_EXPECTED = 'expected';

    public const AGAINST_TOLD = 'told';

    /**
     * @param  Metric  $expected  what was taken less what the payer keeps
     * @param  Metric  $told  what the payer says it paid out
     * @param  Metric  $arrived  what the bank shows, only once it is tied to it
     * @param  Metric  $difference  arrived less what it was held against
     * @param  ?string  $against  what the state was found by: what was to be expected, or what the payer told
     */
    public function __construct(public Metric $expected, public Metric $told, public Metric $arrived, public Metric $difference, public string $state, public ?string $link = null, public ?string $against = null) {}

    /** @return array<string, mixed> */
    public function told(): array
    {
        return ['expected' => $this->expected, 'told' => $this->told, 'arrived' => $this->arrived, 'difference' => $this->difference, 'state' => $this->state, 'link' => $this->link, 'against' => $this->against];
    }
}
