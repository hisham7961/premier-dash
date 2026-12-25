<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** What holds for one kind of work in one office: who looks, how much of it is drawn, how old it may be and how much it takes to say something. */
final readonly class Rule
{
    /**
     * @param  array{routine: string, moderate: string, sensitive: string}  $look  of `Terms::REVIEWS`
     * @param  array{routine: int, moderate: int, sensitive: int}  $sample  of a hundred finished pieces of work
     */
    public function __construct(
        public array $look,
        public array $sample,
        public int $leastSample,
        public int $booksDays,
        public int $publicDays,
        public int $number = 0,
    ) {}

    /** @param  list<string|null>  $asked  what a version, a skill or a person asked for besides */
    public function lookAt(string $risk, array $asked = []): string
    {
        return array_reduce($asked, WhoLooks::stricter(...), $this->look[$risk] ?? 'person');
    }
}
