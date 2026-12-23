<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * One reason why the books hold less of some days than happened on them.
 *
 * What is held stays certain, so a figure over those days is that much or more. Where what is missing may
 * take something away as well, nothing can be said of it at all.
 */
final readonly class BooksLack
{
    /**
     * @param  string  $from  the first of the days it is about, as a date
     * @param  string  $to  the last of them
     * @param  bool  $isUnknown  whether it can also have made the figure smaller
     * @param  string|null  $day  the day it names, where it names one
     * @param  int|null  $count  how many of them there are, where they are counted
     */
    public function __construct(
        public string $code,
        public string $from,
        public string $to,
        public bool $isUnknown = false,
        public ?string $day = null,
        public ?int $count = null,
    ) {}

    /** @return array{code: string, day: string|null, count: int|null} as it is kept with an answer; it names nobody */
    public function kept(): array
    {
        return ['code' => $this->code, 'day' => $this->day, 'count' => $this->count];
    }
}
