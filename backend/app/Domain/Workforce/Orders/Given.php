<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Models\WorkforceOrder;

/** What became of a draft: a new order, one that stood there already, or why there is none. */
final readonly class Given
{
    /** @param  list<string>  $problems  keys of `workforce_board.problems` */
    private function __construct(public ?WorkforceOrder $order, public bool $created, public array $problems) {}

    public static function made(WorkforceOrder $order): self
    {
        return new self($order, true, []);
    }

    public static function stoodThere(WorkforceOrder $order): self
    {
        return new self($order, false, []);
    }

    /** @param  list<string>  $problems */
    public static function not(array $problems): self
    {
        return new self(null, false, array_values(array_unique($problems)));
    }
}
