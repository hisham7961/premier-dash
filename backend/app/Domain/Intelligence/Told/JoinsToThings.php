<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Intelligence\FactSource;

/**
 * How a fact of a source is led to the thing it is about, over the links a person or a rule made.
 *
 * Without an answer a figure is divided by what the source itself calls the thing, and the two are never taken for one
 * because their numbers look alike.
 */
interface JoinsToThings
{
    /**
     * @param  string  $kind  `product`, `customer`, `campaign`, `project`
     * @param  string  $source  a source of figures ({@see FactSource}); its row is `f`, the row it belongs to `h`
     * @return array{key: string, label: string, joins?: list<array{alias: string, sql: string}>}|null null where they are not joined
     */
    public function how(string $kind, string $source): ?array;
}
