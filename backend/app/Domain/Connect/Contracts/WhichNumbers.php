<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** Which numbers of a company belong to a carrier: by the names he goes by, by the form of his numbers, and how long they are asked about. */
final readonly class WhichNumbers
{
    /**
     * @param  list<string>  $carriers  in small letters
     * @param  ?string  $like  the form of his numbers
     * @param  bool  $isProof  nobody else has numbers of this form, so one alone says whose parcel it is
     */
    public function __construct(public array $carriers, public ?string $like, public bool $isProof, public int $daysBack, public int $afterItsEnd = 3) {}
}
