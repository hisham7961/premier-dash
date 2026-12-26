<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** How something went over time: up to three lines of one unit, with what happened on a day marked on it. */
final readonly class Course extends Block
{
    /**
     * @param  list<string>  $steps  the first day of each step
     * @param  list<array{key: string, title: Said, values: list<Metric>}>  $lines  a value for every step; one that is not known breaks the line
     * @param  list<array{day: string, said: Said, link: ?string}>  $marks
     * @param  list<array{low: ?string, high: ?string}>|null  $band  what was expected, for every step
     */
    public function __construct(string $key, Said $title, public string $every, public array $steps, public array $lines, public array $marks = [], public ?array $band = null, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    public function kind(): string
    {
        return 'course';
    }

    protected function holds(): array
    {
        return ['every' => $this->every, 'steps' => $this->steps, 'lines' => $this->lines, 'marks' => $this->marks, 'band' => $this->band];
    }
}
