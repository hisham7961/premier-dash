<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** How often a part of the center was right, counted over what was checked and never estimated. */
final readonly class Account implements JsonSerializable
{
    /**
     * @param  string  $key  lasting
     * @param  array<string, int>  $counts  how many of each, by a key that has its words
     * @param  string  $words  where the names of the counts stand, `strategy_guard.account.incidents`
     * @param  string|null  $value  a decimal that sums it up, where there is one
     * @param  Said|null  $whyNone  why nothing can be said about it yet
     */
    public function __construct(
        public string $key,
        public Said $title,
        public array $counts,
        public string $words,
        public ?string $value = null,
        public ?Said $whyNone = null,
        public ?string $link = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'title' => $this->title, 'value' => $this->value, 'why_none' => $this->whyNone, 'link' => $this->link,
            'counts' => array_map(fn (string $one, int $count): array => ['key' => $one, 'name' => Said::of($this->words.'.'.$one), 'count' => $count], array_keys($this->counts), array_values($this->counts)),
        ];
    }
}
