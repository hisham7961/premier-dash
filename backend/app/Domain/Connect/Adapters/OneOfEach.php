<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Contracts\ShapesARow;
use App\Domain\Connect\Manifest\Place;

/**
 * Makes a row of each thing in a list that came with a further question for a row: the refunds of an order that only
 * the order itself tells. Each keeps under `of` what it was found in. Where there is no such list the answer is another
 * one than was described, and that is passed on as a row without a number, which is laid aside and seen.
 */
final readonly class OneOfEach implements ShapesARow
{
    public function __construct(private string $list) {}

    public function shape(string $dataset, array $told): array
    {
        $things = Place::read($this->list)->in($told)[1];

        if (! is_array($things) || ! array_is_list($things)) {
            return [['of' => $told]];
        }

        return array_map(static fn (mixed $one): array => ['of' => $told] + (is_array($one) ? $one : []), $things);
    }
}
