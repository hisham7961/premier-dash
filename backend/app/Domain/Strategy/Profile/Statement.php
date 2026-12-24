<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Strategy\Standing;
use JsonSerializable;

/**
 * One thing the profile of a company says, and what it rests on.
 *
 * What stands in `value` depends on the section ({@see Section}). Anything with a name has it under
 * `name` and `name_ar`, and `id` where a table holds more about it.
 */
final readonly class Statement implements JsonSerializable
{
    /**
     * @param  string  $key  lasting name inside the profile, `brand:12` or `goal:growth`
     * @param  string|int|array<string, mixed>|null  $value  null where it is known that nobody knows
     * @param  string  $standing  one of {@see Standing}
     * @param  list<int>  $evidenceIds  of `strategy_evidence`
     * @param  string|null  $language  the language it was written in, where a person or a page wrote it
     * @param  string|null  $market  the country it is said of, by its two letters, or null for all of them
     * @param  string|null  $on  the day it was true
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  bool  $isPublic  somebody of the company said that it may be named outside. Nothing else enters a search
     */
    public function __construct(
        public string $key,
        public string|int|array|null $value,
        public string $standing,
        public array $evidenceIds = [],
        public ?string $language = null,
        public ?string $market = null,
        public ?string $on = null,
        public array $needs = [],
        public bool $isPublic = false,
    ) {
        Standing::known($standing);
    }

    /** What it is called in a language, or null for something that has no name in it. */
    public function name(string $language): ?string
    {
        if (is_array($this->value)) {
            $name = $this->value[$language === 'ar' ? 'name_ar' : 'name'] ?? null;

            return is_string($name) && trim($name) !== '' ? $name : null;
        }

        return is_string($this->value) && $this->language === $language ? $this->value : null;
    }

    public function saysSomething(): bool
    {
        return $this->value !== null && $this->value !== [] && $this->value !== ''
            && in_array($this->standing, Standing::SAYS_SOMETHING, true);
    }

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        return new self(...$kept);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'value' => $this->value, 'standing' => $this->standing, 'evidence_ids' => $this->evidenceIds,
            'language' => $this->language, 'market' => $this->market, 'on' => $this->on, 'is_public' => $this->isPublic,
        ];
    }
}
