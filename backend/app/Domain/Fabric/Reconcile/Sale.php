<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;

/**
 * One sale with its different words. It was ordered once. That it was invoiced, paid, paid out and claimed says something
 * else of the same money each time, and none of them is added to another.
 */
final readonly class Sale
{
    /**
     * @param  Reference  $order  the order that is counted for it
     * @param  list<Reference>  $same  other orders that are the same sale and counted nowhere
     * @param  Word  $paid  what was taken from the customer, before anything was given back
     * @param  Word  $paidOut  what of it comes to the company, after what was kept back
     * @param  Word  $claimed  what platforms claim for the campaign it came from, on its day and for all it brought
     */
    public function __construct(public int $company, public Reference $order, public array $same, public ?string $day, public Word $ordered, public Word $invoiced, public Word $paid, public Word $givenBack, public Word $paidOut, public Word $claimed) {}

    /** @return array<string, Word> */
    public function words(): array
    {
        return ['ordered' => $this->ordered, 'invoiced' => $this->invoiced, 'paid' => $this->paid, 'given_back' => $this->givenBack, 'paid_out' => $this->paidOut, 'claimed' => $this->claimed];
    }
}
