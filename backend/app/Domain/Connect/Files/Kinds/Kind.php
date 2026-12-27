<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Kinds;

/** A kind of table somebody brings: what its lines are, what a person is asked for, and how its columns tend to be called. */
final readonly class Kind
{
    /** Nothing numbers its lines: what they say of themselves together does (`Shape::NATURAL`). */
    public const TOGETHER = 'together';

    /**
     * @param  string  $source  the kind of source it is brought to
     * @param  ?string  $number  the field whose column numbers the whole of it, `line` where each line has a number of its own
     * @param  list<string>  $asks  what a person says where no column does; `key` is the number of the whole
     * @param  array<string, mixed>  $fixed
     * @param  array<string, string>  $columns  field => an invented example
     * @param  list<string>  $needs
     * @param  list<array{dataset: string, fixed: array<string, mixed>, about?: array<string, string>, columns: array<string, array{0: list<string>, 1: string, 2?: array<string, mixed>}>}>  $children
     * @param  array<string, string|array{sum: string, of: string, minus?: bool}>  $sums
     */
    public function __construct(
        public string $key,
        public string $dataset,
        public string $source,
        public ?string $number,
        public array $asks,
        public array $fixed,
        public array $columns,
        public array $needs,
        public array $children,
        public array $sums,
        public bool $isPrepared,
    ) {}

    /** Whether one thing of it stands on several lines. */
    public function isTogether(): bool
    {
        return $this->children !== [];
    }
}
