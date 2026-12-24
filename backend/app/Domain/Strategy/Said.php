<?php

declare(strict_types=1);

namespace App\Domain\Strategy;

use App\Domain\Support\PeriodName;
use InvalidArgumentException;
use JsonSerializable;

/**
 * A sentence the center wrote itself: which one, and what stands in it.
 *
 * It is kept like this and put into words when it is read, so that both languages stay right after a
 * correction. What a person or a model wrote is no such sentence: that is kept as it was written, with
 * its language.
 *
 * The key names a line of `lang/<locale>/strategy_<piece>.php`. A value may be `['en' => …, 'ar' => …]`
 * where it reads differently in the two languages, or another sentence. A day or a month is given as the
 * records keep it, `2027-06-12` or `2027-06`, and read as people write it.
 */
final readonly class Said implements JsonSerializable
{
    private const KEY = '/^strategy_[a-z]+(\.[a-z0-9_]+)+$/';

    /** @param  array<string, string|int|array{en: string, ar: string}|self>  $with */
    private function __construct(public string $key, public array $with) {}

    /** @param  array<string, string|int|array{en: string, ar: string}|self>  $with */
    public static function of(string $key, array $with = []): self
    {
        if (preg_match(self::KEY, $key) !== 1) {
            throw new InvalidArgumentException("'{$key}' names no sentence of the center.");
        }

        return new self($key, $with);
    }

    public function in(string $locale): string
    {
        $with = array_map(static fn (mixed $value): string => match (true) {
            $value instanceof self => $value->in($locale),
            is_array($value) => (string) ($value[$locale] ?? $value['en'] ?? ''),
            is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?$/', $value, $found) === 1 => isset($found[2]) ? PeriodName::day($value, $locale) : PeriodName::month($value.'-01', $locale),
            default => (string) $value,
        }, $this->with);

        return (string) __($this->key, $with, $locale);
    }

    /** @return array{key: string, with: array<string, mixed>} what is stored */
    public function toKept(): array
    {
        return [
            'key' => $this->key,
            'with' => array_map(static fn (mixed $value): mixed => $value instanceof self ? $value->toKept() : $value, $this->with),
        ];
    }

    /** @param  array{key: string, with?: array<string, mixed>}  $kept */
    public static function fromKept(array $kept): self
    {
        return self::of($kept['key'], array_map(
            static fn (mixed $value): mixed => is_array($value) && isset($value['key']) ? self::fromKept($value) : $value,
            $kept['with'] ?? [],
        ));
    }

    /**
     * @param  list<self>  $sentences
     * @return list<array{key: string, with: array<string, mixed>}>
     */
    public static function allToKept(array $sentences): array
    {
        return array_map(static fn (self $one): array => $one->toKept(), $sentences);
    }

    /**
     * @param  list<array{key: string, with?: array<string, mixed>}>|null  $kept
     * @return list<self>
     */
    public static function allFromKept(?array $kept): array
    {
        return array_map(self::fromKept(...), $kept ?? []);
    }

    /** @return array{key: string, text: string, text_ar: string} */
    public function jsonSerialize(): array
    {
        return ['key' => $this->key, 'text' => $this->in('en'), 'text_ar' => $this->in('ar')];
    }
}
