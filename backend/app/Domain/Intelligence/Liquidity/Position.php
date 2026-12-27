<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;

/** One account in one currency: what is there, what of it may be used, and why not the rest. */
final readonly class Position
{
    /**
     * @param  ?string  $day  the day the balance is of, none where none was told
     * @param  Metric  $onItsWay  told as pending by the bank, or held by a payment company until it pays out
     * @param  Metric  $heldBack  reserves and holds
     * @param  Metric  $restricted  what the bank or a person says is not to be used
     * @param  Metric  $credit  a line of credit, which is no money of the company
     * @param  Metric  $free  what may be used, never below nought and never with the line of credit in it
     * @param  Metric  $missing  how far the account is below nought once everything that is held is taken off; nought where it is not
     * @param  Metric  $goingOut  what is pending, goes out, and was taken off what may be used
     * @param  Metric  $kept  all that is held or restricted, each amount once
     */
    public function __construct(
        public string $currency, public ?string $day, public Metric $booked, public Metric $onItsWay, public Metric $heldBack,
        public Metric $restricted, public Metric $credit, public Metric $free, public Metric $missing,
        public Metric $goingOut, public Metric $kept,
    ) {}
}
