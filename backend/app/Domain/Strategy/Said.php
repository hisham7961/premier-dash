<?php

declare(strict_types=1);

namespace App\Domain\Strategy;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * A sentence the center wrote itself: which one, and what stands in it.
 *
 * It is kept like this and put into words when it is read, so that both languages stay right after a
 * correction. What a person or a model wrote is no such sentence: that is kept as it was written, with
 * its language.
 *
 * The key names a line of `lang/<locale>/strategy_<piece>.php` or `enterprise_<piece>.php`. A value may be `['en' => …, 'ar' => …]`
 * where it reads differently in the two languages, or another sentence.
 */
final readonly class Said implements JsonSerializable
{
    private const KEY = '/^(?:strategy|enterprise)_[a-z]+(\.[a-z0-9_]+)+$/';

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

    /** As a person reads it, on a page, in a notice and in a file: a day in it is said as a person says it, 26 August 2026. */
    public function in(string $locale): string
    {
        return $this->with($locale, static fn (string $value, bool $isWritten): string => $isWritten ? self::daysInWords($value, $locale) : self::day($value, $locale));
    }

    /** With its days as they are kept, for a model that words it: what comes back is compared with these. */
    public function withItsDaysAsKept(string $locale): string
    {
        return $this->with($locale, static fn (string $value): string => $value);
    }

    /** @param  \Closure(string, bool): string  $written  what a value is written as, and whether it is a text of its own */
    private function with(string $locale, \Closure $written): string
    {
        $values = array_map(static fn (mixed $value): string => match (true) {
            $value instanceof self => $value->with($locale, $written),
            is_array($value) => $written((string) ($value[$locale] ?? $value['en'] ?? ''), true),
            default => $written((string) $value, false),
        }, $this->with);

        // A sentence with one form for one and another for several says the one that fits its count.
        return is_int($this->with['count'] ?? null) && preg_match('/^(?:\{\d|\[\d)/', (string) __($this->key, [], $locale)) === 1
            ? trans_choice($this->key, $this->with['count'], $values, $locale)
            : (string) __($this->key, $values, $locale);
    }

    /**
     * A text another part of the platform wrote, with each day in it as a person says it. An address keeps its own.
     * A day that was fenced off as a figure loses the fence: in words it runs as the sentence does.
     */
    public static function daysInWords(string $text, string $locale): string
    {
        $text = (string) preg_replace('~\x{2066}(\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?)\x{2069}~u', '$1', $text);

        return (string) preg_replace_callback('~(?<![\w/.-])\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?(?![\w/-]|\.\w)~u', static fn (array $day): string => self::day($day[0], $locale), $text);
    }

    private static function day(string $value, string $locale): string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?: (\d{2}:\d{2}))?$/', $value, $at) !== 1 || ! strtotime($at[1])) {
            return $value;
        }

        $day = CarbonImmutable::parse($at[1])->locale($locale)->isoFormat('D MMMM YYYY');

        return isset($at[2]) ? $day.($locale === 'ar' ? '، ' : ', ').$at[2] : $day;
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
