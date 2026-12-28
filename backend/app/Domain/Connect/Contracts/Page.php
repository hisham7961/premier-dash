<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Domain\Fabric\Contracts\Row;

/**
 * One page of a dataset, in the words of the fabric. `cursor` is where to go on, kept in the transaction that takes the
 * page in; `isLast` says that the source has nothing more, and only then is a run whole.
 */
final readonly class Page
{
    /**
     * @param  list<Row>  $rows
     * @param  list<array{key: ?string, why: string, field: ?string, given: ?string}>  $refused  rows that could not be read; `given` is a kind of value and never the value
     * @param  array<string, mixed>|null  $cursor
     * @param  array<string, int>  $unknownWords  words of the provider nobody described, by field and word
     * @param  list<string>  $missing  fields of the manifest that no row of this page had
     * @param  bool  $isWaiting  nothing came yet, and only the place is told where it will be
     */
    public function __construct(public array $rows, public array $refused, public ?array $cursor, public bool $isLast, public ?int $toldTotal = null, public array $unknownWords = [], public array $missing = [], public bool $isWaiting = false, public int $notThere = 0) {}
}
