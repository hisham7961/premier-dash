<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Support\Reading\Folded;

/** The words of one search: whether they may leave, and how well a title or an address answers to them. */
final readonly class Words
{
    private const LONGEST = 200;

    /** What Arabic writes in front of a word and joins to it: "and", "for", "with" and "the". */
    private const JOINED = '(?:[وف]?(?:[بك]?ال|لل|[بلك])?)';

    /** @param  list<string>  $parts */
    private function __construct(private array $parts) {}

    public static function of(string $written): self
    {
        $parts = array_map(static fn (string $one): string => (string) preg_replace('/^ال(?=\p{L}{3})/u', '', $one), preg_split('/[^\p{L}\p{N}]+/u', self::folded($written), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return new self(array_values(array_unique(array_filter($parts, static fn (string $one): bool => mb_strlen($one) > 1))));
    }

    /**
     * Whoever asks chooses words that are public. This is the last door all the same: no address of a
     * person, no telephone or account number and no amount goes out with a search.
     */
    public static function mayGoOut(string $written): bool
    {
        $folded = Folded::text($written);

        return trim($written) !== '' && mb_strlen($written) <= self::LONGEST
            && preg_match('/[\x00-\x1F\x7F]/', $written) !== 1
            && preg_match('/@|\/\/|\d(?:[\s.,\'-]?\d){5,}/u', $folded) !== 1;
    }

    /** From nought to one: how many of the words stand there. Two words have to be there both. */
    public function in(?string ...$texts): float
    {
        $folded = ' '.implode(' ', array_map(static fn (?string $one): string => self::folded(rawurldecode((string) $one)), $texts));
        $there = count(array_filter($this->parts, static fn (string $one): bool => preg_match('/(?<![\p{L}\p{N}])'.self::JOINED.preg_quote($one, '/').'/u', $folded) === 1));
        $share = $this->parts === [] ? 0.0 : $there / count($this->parts);

        return $share >= (count($this->parts) > 2 ? 0.6 : 1.0) ? $share : 0.0;
    }

    private static function folded(string $written): string
    {
        return mb_strtolower(Folded::text($written));
    }
}
