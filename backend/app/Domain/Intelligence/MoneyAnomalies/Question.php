<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\MoneyAnomalies;

use App\Domain\Analytics\Support\Metric;

/** Something about money that somebody should look at. It is a question: what else explains it stands beside it, and it says of nobody that they did wrong. */
final readonly class Question
{
    /**
     * @param  string  $key  the same for the same thing, however often it is asked
     * @param  list<int>  $movements  the records it is about
     * @param  array<string, int|string>  $with  numbers for its sentence
     */
    public function __construct(public string $kind, public string $key, public int $source, public string $day, public ?Metric $amount, public array $movements = [], public array $with = []) {}
}
