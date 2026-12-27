<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use Brick\Math\BigDecimal;

/** The parcels of one carrier that are alike: the same promise, country, class of weight, and paid at the door or not. */
final readonly class CarrierCell
{
    /**
     * @param  ?string  $service  the days it promised, as a class; null where nothing was promised
     * @param  int  $closed  of those sent, how many came to an end, one way or the other
     * @param  int  $returned  of those closed, how many came back; one that is still on its way back has not come to an end
     * @param  int  $tried  of those delivered, how many say how often it was tried
     * @param  int  $timed  of those delivered, how many say when they set out and arrived
     * @param  string  $days  the days all of these took together
     * @param  int  $promised  of those delivered, how many had a day promised
     * @param  int  $priced  of those closed, how many say what they cost
     * @param  string  $cost  what these cost together, the way back in it
     * @param  int  $pricedThere  of those priced, how many were delivered: what the cost is told for
     * @param  int  $backUntold  of those priced, how many came back and nobody says what the way back cost
     */
    public function __construct(
        public ?string $service, public ?string $country, public ?string $weight, public bool $isPaidAtTheDoor, public int $sent, public int $closed, public int $delivered, public int $returned,
        public int $first = 0, public int $tried = 0, public int $timed = 0, public string $days = '0', public int $promised = 0, public int $onTime = 0, public int $priced = 0, public string $cost = '0', public int $pricedThere = 0, public int $backUntold = 0,
    ) {}

    public function mark(): ?string
    {
        return $this->service === null || $this->country === null || $this->weight === null ? null : implode('|', [$this->service, $this->country, $this->weight, $this->isPaidAtTheDoor ? 'cod' : 'paid']);
    }

    public function by(string $side): string
    {
        return match ($side) {
            'service' => $this->service ?? '', 'country' => $this->country ?? '', 'weight' => $this->weight ?? '', default => $this->isPaidAtTheDoor ? 'cod' : 'paid',
        };
    }

    /** Two of the same kind, told apart only by who told of them or in which currency. */
    public function plus(self $other): self
    {
        return new self($this->service, $this->country, $this->weight, $this->isPaidAtTheDoor, $this->sent + $other->sent, $this->closed + $other->closed, $this->delivered + $other->delivered, $this->returned + $other->returned,
            $this->first + $other->first, $this->tried + $other->tried, $this->timed + $other->timed, (string) BigDecimal::of($this->days)->plus($other->days), $this->promised + $other->promised, $this->onTime + $other->onTime,
            $this->priced + $other->priced, (string) BigDecimal::of($this->cost)->plus($other->cost), $this->pricedThere + $other->pricedThere, $this->backUntold + $other->backUntold);
    }
}
