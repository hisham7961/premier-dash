<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

/** What the other side has really credited or paid for a term, as a person wrote it down with the paper that shows it. */
final readonly class Credited
{
    /** @param  string  $for  a day of the stretch it is for */
    public function __construct(public int $id, public string $on, public string $for, public string $amount, public string $currency, public ?string $number = null, public ?string $link = null) {}
}
