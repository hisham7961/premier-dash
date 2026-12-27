<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * What one case of a scenario supposes: a value for each lever, of the whole and of each of its parts, and who said it.
 *
 * `read` came from the facts, `said` from a person, `usual` holds because nobody said anything. `was` is what the facts
 * told where a person said something else.
 *
 * @phpstan-type Value array{value: ?string, by: string, was: ?string}
 */
final readonly class Supposed
{
    public const string READ = 'read';

    public const string SAID = 'said';

    public const string USUAL = 'usual';

    /**
     * @param  array<string, Value>  $whole
     * @param  array<string, array{name: string, values: array<string, Value>, is_learned?: true}>  $parts  `is_learned` where the past showed how it works
     */
    public function __construct(public array $whole, public array $parts = []) {}

    /**
     * For a test and for one model that hands to another: everything as said.
     *
     * @param  array<string, string|int|null>  $whole
     * @param  array<string, array<string, string|int|null>>  $parts
     */
    public static function plain(array $whole, array $parts = []): self
    {
        $as = static fn (array $values): array => array_map(static fn (string|int|null $one): array => self::value($one === null ? null : (string) $one, self::SAID), $values);

        $made = [];

        foreach ($parts as $key => $values) {
            $made[(string) $key] = ['name' => (string) $key, 'values' => $as($values)];
        }

        return new self($as($whole), $made);
    }

    /** @return Value */
    public static function value(?string $value, string $by, ?string $was = null): array
    {
        return ['value' => $value, 'by' => $by, 'was' => $was];
    }

    public function number(string $lever): Number
    {
        return Number::of($this->whole[$lever]['value'] ?? null, $lever);
    }

    public function of(string $part, string $lever): Number
    {
        return Number::of($this->parts[$part]['values'][$lever]['value'] ?? null, $lever);
    }

    /** Whether a person moved it away from what the facts tell. */
    public function isMoved(string $lever, ?string $part = null): bool
    {
        $one = ($part === null ? $this->whole : ($this->parts[$part]['values'] ?? []))[$lever] ?? null;

        return $one !== null && $one['by'] === self::SAID && $one['was'] !== null && $one['value'] !== null && ! Number::of($one['value'])->minus($one['was'])->value?->isZero();
    }

    /** The same values as what stands, so that whatever is laid over them counts as moved away from them. */
    public function asItStands(): self
    {
        $as = static fn (array $values): array => array_map(static fn (array $one): array => self::value($one['value'], self::READ, $one['value']), $values);

        return new self($as($this->whole), array_map(static fn (array $part): array => [...$part, 'values' => $as($part['values'])], $this->parts));
    }

    /** @param  ?string  $part  of the whole where it is null */
    public function with(string $lever, ?string $value, ?string $part = null, string $by = self::SAID): self
    {
        [$whole, $parts] = [$this->whole, $this->parts];

        if ($part === null) {
            $whole[$lever] = self::value($value, $by, $whole[$lever]['was'] ?? null);
        } else {
            $parts[$part]['values'][$lever] = self::value($value, $by, $parts[$part]['values'][$lever]['was'] ?? null);
        }

        return new self($whole, $parts);
    }

    /** @return array{whole: array<string, Value>, parts: array<string, array{name: string, values: array<string, Value>}>} */
    public function toKept(): array
    {
        return ['whole' => $this->whole, 'parts' => $this->parts];
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        return new self($kept['whole'], $kept['parts']);
    }
}
