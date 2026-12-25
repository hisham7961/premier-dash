<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Search;

/** What one kind of record had for the words that were looked for: how many, and the first of them. */
final readonly class FoundGroup
{
    /**
     * @param  string  $type  a key of its piece, named by `$label`
     * @param  array{en: string, ar: string}  $label
     * @param  list<array{id: int, title: string, to: string|null, subtitle: string|null}>  $results  in the language of the reader
     */
    public function __construct(public string $type, public array $label, public int $total, public array $results) {}
}
