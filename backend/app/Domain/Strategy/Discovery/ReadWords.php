<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Support\Reading\Folded;

/**
 * Words as they are compared, in both languages: folded, without punctuation, and without the endings that make
 * two of one word.
 */
final readonly class ReadWords
{
    /** They stand in every sentence and say nothing about it. */
    private const EMPTY = [
        'the', 'and', 'for', 'with', 'from', 'your', 'our', 'company', 'co', 'llc', 'ltd', 'inc', 'of', 'in', 'to', 'by', 'at', 'a', 'an',
        'في', 'من', 'على', 'علي', 'الي', 'عن', 'مع', 'شركه', 'مؤسسه', 'موسسه', 'و',
    ];

    /** @param  list<string>  $words */
    private function __construct(public string $text, public array $words) {}

    public static function of(string $written): self
    {
        $text = trim((string) preg_replace('/[^\p{L}\p{N}%$€£.,]+/u', ' ', mb_strtolower(Folded::text($written))));
        $text = trim((string) preg_replace('/(?<!\d)[.,]|[.,](?!\d)/u', ' ', $text));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return new self($text, $text === '' ? [] : explode(' ', $text));
    }

    public function isEmpty(): bool
    {
        return $this->text === '';
    }

    /** Whether a name stands in it as whole words. */
    public function holds(string $name): bool
    {
        return $name !== '' && str_contains(' '.$this->text.' ', ' '.$name.' ');
    }

    /** @param  list<string>  $names  as they are compared */
    public function without(array $names): self
    {
        $text = ' '.$this->text.' ';

        foreach ($names as $name) {
            $text = str_replace(' '.$name.' ', '  ', $text);
        }

        return self::of($text);
    }

    public function sharesARow(self $other, int $length): bool
    {
        for ($at = 0; $at + $length <= count($other->words); $at++) {
            if ($this->holds(implode(' ', array_slice($other->words, $at, $length)))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the words that say something, each as its root is written */
    public function roots(): array
    {
        return array_values(array_unique(array_map(self::root(...), array_filter($this->words, static fn (string $one): bool => mb_strlen($one) > 1 && ! in_array($one, self::EMPTY, true)))));
    }

    /** @return list<string> the same, only those that stand in it more than once */
    public function repeated(): array
    {
        return array_map(strval(...), array_keys(array_filter(array_count_values(array_map(self::root(...), $this->words)), static fn (int $times): bool => $times > 1)));
    }

    /** Enough to find `cosmetic` under `cosmetics` and العطور under عطور, and no grammar. */
    private static function root(string $word): string
    {
        if (preg_match('/^\p{Arabic}+$/u', $word) === 1) {
            $word = mb_strlen($word) > 4 ? (string) preg_replace('/^(?:وال|بال|لل|ال)/u', '', $word) : $word;

            return mb_strlen($word) > 4 ? (string) preg_replace('/(?:ات|ون|ين|يه)$/u', '', $word) : $word;
        }

        return match (true) {
            strlen($word) > 4 && str_ends_with($word, 'ies') => substr($word, 0, -3).'y',
            strlen($word) > 5 && str_ends_with($word, 'ing') => substr($word, 0, -3),
            strlen($word) > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss') => substr($word, 0, -1),
            default => $word,
        };
    }
}
