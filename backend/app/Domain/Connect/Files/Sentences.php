<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Kinds\Kinds;

/** What was found in a file and why something was not done, as sentences in both languages. Codes stay beside them for whoever acts on one. */
final class Sentences
{
    /**
     * @param  array{code: string, level: string, with: array<string, mixed>}  $finding
     * @return array{code: string, level: string, text: string, text_ar: string}
     */
    public static function finding(array $finding): array
    {
        return ['code' => $finding['code'], 'level' => $finding['level'], ...self::both('enterprise_files.findings.'.$finding['code'], static fn (string $language): array => array_map(static fn (mixed $one, string $key): string => match (true) {
            is_array($one) => implode($language === 'ar' ? '، ' : ', ', $one === [] ? [self::nothing($language)] : array_map(static fn (mixed $each): string => $key === 'fields' ? self::field((string) $each, $language) : (string) $each, $one)),
            default => (string) $one,
        }, $finding['with'], array_keys($finding['with'])), array_keys($finding['with']))];
    }

    /** Why a line was turned down, in the words of the reader or of the intake. @return array{text: string, text_ar: string} */
    public static function line(string $why): array
    {
        return self::both(__("enterprise_files.lines.{$why}", locale: 'en') === "enterprise_files.lines.{$why}" ? "enterprise_facts.refused.{$why}" : "enterprise_files.lines.{$why}");
    }

    /** Why a file was refused, broke off or was let go. @return array{text: string, text_ar: string}|null */
    public static function why(?string $why): ?array
    {
        return $why === null ? null : self::both("enterprise_files.refused.{$why}");
    }

    /**
     * What stands in the way of a shape, or of anything else that was asked: a word, or `shape.` and what is wrong with it.
     *
     * @return array{code: string, text: string, text_ar: string}
     */
    public static function problem(string $problem): array
    {
        if (! str_starts_with($problem, 'shape.')) {
            return ['code' => $problem, ...self::both((__("enterprise_files.problems.{$problem}", locale: 'en') === "enterprise_files.problems.{$problem}" ? 'enterprise_files.refused.' : 'enterprise_files.problems.').$problem)];
        }

        [$code, $what] = [...explode(':', substr($problem, 6), 2), ''];
        $isAColumn = in_array($code, ['column_unknown', 'never_taken'], true);

        return ['code' => 'shape.'.$code, 'about' => $what, ...self::both("enterprise_files.shape.{$code}", static fn (string $language): array => [$isAColumn ? $what : self::field($what, $language)], ['what'])];
    }

    /** @return array{name: string, name_ar: string} */
    public static function kind(string $key): array
    {
        $of = Kinds::find($key)?->isPrepared === true ? "enterprise_files.kinds.{$key}" : "enterprise_facts.datasets.{$key}";

        return ['name' => (string) __($of, locale: 'en'), 'name_ar' => (string) __($of, locale: 'ar')];
    }

    /** @return array{name: string, name_ar: string} */
    public static function named(string $field): array
    {
        return ['name' => self::field($field, 'en'), 'name_ar' => self::field($field, 'ar')];
    }

    /** The name of a field, with what it belongs to where that is another thing. */
    public static function field(string $field, string $language): string
    {
        if ($field === 'key') {
            return (string) __('enterprise_files.whole.number', locale: $language);
        }

        $parts = explode('.', $field);
        $name = (string) __('enterprise_facts.fields.'.end($parts), locale: $language);

        return count($parts) === 1 ? $name : __('enterprise_facts.datasets.'.$parts[0], locale: $language).': '.$name;
    }

    private static function nothing(string $language): string
    {
        return (string) __('enterprise_files.none', locale: $language);
    }

    /**
     * @param  (callable(string): list<string>)|null  $with
     * @param  list<string>  $names
     * @return array{text: string, text_ar: string}
     */
    private static function both(string $key, ?callable $with = null, array $names = []): array
    {
        $said = static fn (string $language): string => (string) __($key, $with === null ? [] : array_combine($names, $with($language)), $language);

        return ['text' => $said('en'), 'text_ar' => $said('ar')];
    }
}
