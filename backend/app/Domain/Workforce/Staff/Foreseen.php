<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

/**
 * What an act would change, found out by doing it and taking it back. What stands in the way is in the same words as
 * when it is done.
 */
final readonly class Foreseen
{
    /**
     * @param  list<string>  $problems  keys of `workforce_staff.problems`
     * @param  list<array{what: string, from: mixed, to: mixed}>  $changes  what of {@see StaffDesk::picture()} is different afterwards
     * @param  int  $openOrders  work in hand, which stays with the employee and has to be handed over before it retires
     */
    public function __construct(public array $problems, public array $changes, public int $openOrders) {}
}
