<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Legal\Tower\BooksMoved;
use App\Domain\Strategy\Ports\StateOfTheBooks;

/** What the kept answers of the legal tower are told apart by, for the figures of the center. */
final readonly class BooksAsTheyStand implements StateOfTheBooks
{
    public function __construct(private BooksMoved $moved) {}

    public function stateOf(array $companyIds): string
    {
        $each = $this->moved->of($companyIds);
        ksort($each);

        return json_encode($each, JSON_THROW_ON_ERROR);
    }
}
