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

    /** Less came than was to be expected. */
    public const SHORT = 'short';

    public const OVER = 'over';

    /** The bank shows another currency than the payer, and no rate for it is part of the payout. */
    public const NOT_COMPARABLE = 'not_comparable';

    /**
     * @param  Metric  $expected  what was taken less what the payer keeps
     * @param  Metric  $told  what the payer says it paid out
     * @param  Metric  $arrived  what the bank shows, only once it is tied to it
     * @param  Metric  $difference  arrived less expected
     */
    public function __construct(public Metric $expected, public Metric $told, public Metric $arrived, public Metric $difference, public string $state, public ?string $link = null) {}

    /** @return array<string, mixed> */
    public function told(): array
    {
        return ['expected' => $this->expected, 'told' => $this->told, 'arrived' => $this->arrived, 'difference' => $this->difference, 'state' => $this->state, 'link' => $this->link];
    }
}
