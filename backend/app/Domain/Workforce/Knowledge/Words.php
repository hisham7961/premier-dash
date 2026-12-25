<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Support\Reading\Folded;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Text as it is looked for: words of either language in one spelling, without the article and the small words. What
 * is kept is folded the same way as what is asked, so that both meet.
 */
final class Words
{
    private const AT_MOST = 12;

    /** Said in any sentence and of nothing in particular. Written as they are after folding. */
    private const SMALL = [
        'the', 'and', 'for', 'of', 'to', 'in', 'on', 'at', 'by', 'is', 'are', 'was', 'be', 'or', 'an', 'as', 'it', 'its', 'we', 'our', 'with', 'from', 'this', 'that', 'what', 'which', 'how', 'who', 'when', 'about', 'do', 'does', 'has', 'have',
        'في', 'من', 'علي', 'الي', 'عن', 'مع', 'هذا', 'هذه', 'ذلك', 'ما', 'ماذا', 'هل', 'كيف', 'كم', 'متي', 'او', 'ان', 'هو', 'هي', 'كل', 'بين', 'حول', 'التي', 'الذي',
    ];

    /** @return list<string> each once, in the order they stand */
    public static function in(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower(Folded::text($text)), $found);

        return array_values(array_unique(array_filter(array_map(self::bare(...), array_diff($found[0], self::SMALL)), static fn (string $word): bool => mb_strlen($word) > 1)));
    }

    /** What is searched in: every word with a space before it, so that a word is met at its beginning. */
    public static function line(?string ...$texts): string
    {
        return ' '.implode(' ', self::in(implode(' ', array_filter($texts))));
    }

    /** @return list<string> what is looked for, and no more than anybody asks at once */
    public static function asked(string $about): array
    {
        return array_slice(self::in($about), 0, self::AT_MOST);
    }

    /**
     * How many of the words are met.
     *
     * @param  list<string>  $asked
     */
    public static function met(array $asked, string $line): int
    {
        return count(array_filter($asked, static fn (string $word): bool => str_contains($line, ' '.$word)));
    }

    /** One of a long question is chance, and none is nothing. */
    public static function enough(int $asked): int
    {
        return max(1, intdiv($asked + 2, 3));
    }

    /** Over what is said, whatever its spelling, so that the same is seen to be the same. */
    public static function digest(string $about, string $text): string
    {
        return hash('sha256', self::spelled($about).'|'.self::spelled($text));
    }

    public static function spelled(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(Folded::text($text))) ?? $text);
    }

    public static function language(string $text): string
    {
        return preg_match('/\p{Arabic}/u', $text) === 1 ? 'ar' : 'en';
    }

    /** @param  list<string>  $asked */
    public static function narrow(Builder $query, array $asked, string $column = 'folded'): void
    {
        $query->where(static function (Builder $any) use ($asked, $column): void {
            foreach ($asked as $word) {
                $any->orWhere($column, 'like', '% '.addcslashes($word, '%_\\').'%');
            }
        });
    }

    /** Without what Arabic writes onto a word, and without the plural of English. */
    private static function bare(string $word): string
    {
        if (preg_match('/^(?:[وفبك]?ال|لل)(\p{Arabic}{3,})$/u', $word, $its) === 1) {
            return $its[1];
        }

        return preg_match('/^([a-z]{3,}[^s])s$/', $word, $its) === 1 ? $its[1] : $word;
    }
}
