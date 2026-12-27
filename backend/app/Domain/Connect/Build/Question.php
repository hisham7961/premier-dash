<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/** One question a system answers, as its documentation tells it, that reads and changes nothing. */
final readonly class Question
{
    /**
     * @param  string  $name  what it is about, in the words of the documentation
     * @param  array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}>  $takes  what may stand in the query, by name
     * @param  array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}>  $body  the same for a body
     * @param  ?string  $rows  where the rows stand in the answer
     * @param  array<string, Leaf>  $fields  the places of one row
     * @param  array<string, string>  $around  the places beside the rows, with their kind
     * @param  list<string>  $rights
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $name,
        public string $source,
        public ?string $says = null,
        public array $takes = [],
        public array $body = [],
        public ?string $rows = null,
        public array $fields = [],
        public array $around = [],
        public array $rights = [],
    ) {}

    /** Whether it is about one thing and has to be told which. */
    public function isAboutOne(): bool
    {
        return preg_match('/\{[^}]+\}\/?$/', $this->path) === 1;
    }
}
