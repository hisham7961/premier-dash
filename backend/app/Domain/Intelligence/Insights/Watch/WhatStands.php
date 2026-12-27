<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

/**
 * What became of the earlier answers of one question: the matters that are still open, what happened in them and
 * on which day, and what somebody has judged. A thing of a day that is over stays a matter until it is put right
 * or judged, however many days are looked at.
 */
final readonly class WhatStands
{
    /**
     * @param  list<string>  $subjects  whose matter is still open
     * @param  array<string, ?string>  $open  what happened in these and was not judged, with its day where it has one
     * @param  array<string, bool>  $judged  what somebody judged, and whether nothing came to its matter since
     */
    public function __construct(public array $subjects = [], public array $open = [], private array $judged = []) {}

    /** The first of these days that lies before this one, or null where there is none. */
    public function since(string $before): ?string
    {
        $days = array_filter($this->open, static fn (?string $day): bool => $day !== null && $day < $before);

        return $days === [] ? null : min($days);
    }

    /**
     * What of these there still is to say. What was judged is left out beside something new, and stands by itself only
     * where nothing was added, so that it can still get worse than it was judged.
     *
     * @template T
     *
     * @param  list<T>  $its  of one subject
     * @param  callable(T): string  $id
     * @return list<T>
     */
    public function stillToSay(array $its, callable $id): array
    {
        $new = array_values(array_filter($its, fn (mixed $one): bool => ! isset($this->judged[$id($one)])));

        return $new !== [] ? $new : array_values(array_filter($its, fn (mixed $one): bool => $this->judged[$id($one)]));
    }
}
