<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** What is known of a piece of work before its first step. Nothing is looked up from here. */
final readonly class Beforehand
{
    /**
     * @param  list<array{key: string, known: bool, held: bool, ready: bool, why: string|null, cost: string, paid_for: bool|null, required: bool, books: bool}>  $skills  what it is done with
     * @param  list<string>  $lacks  permissions it rests on and the person it is done for does not hold
     * @param  int|null  $booksAge  days since the books behind it were last read whole, null where they are kept here or were never read
     * @param  int  $strangeCompanies  companies it names that are not of its office
     */
    public function __construct(
        public Rule $rule,
        public ?string $whyNot = null,
        public ?string $hold = null,
        public array $lacks = [],
        public bool $aimIsSaid = true,
        public bool $aimIsTheSame = true,
        public array $skills = [],
        public bool $booksWereRead = true,
        public ?int $booksAge = null,
        public int $strangeCompanies = 0,
        public string $look = 'checks',
        public int $whoCouldLook = 1,
    ) {}
}
