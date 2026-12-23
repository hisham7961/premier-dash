<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Consolidation\Reason;

/**
 * The reasons of one answer in words, read once.
 *
 * One missing rate leaves most lines of a report without a figure, and each reason names companies that
 * have to be looked up. So every reason of an answer is said at the start, and then only repeated.
 */
final readonly class ReasonsInWords
{
    /** @param  array<string, array{code: string, en: string, ar: string}>  $said */
    private function __construct(private array $said) {}

    /** @param  list<array{code: string, with: array<string, scalar|null>}>  ...$lists */
    public static function among(array ...$lists): self
    {
        $reasons = Reason::together(...$lists);

        return new self(array_combine(array_map(self::key(...), $reasons), Reason::said($reasons)));
    }

    /**
     * @param  list<array{code: string, with: array<string, scalar|null>}>  $reasons
     * @return list<array{code: string, en: string, ar: string}>
     */
    public function of(array $reasons): array
    {
        $reasons = Reason::together($reasons);
        $new = array_values(array_filter($reasons, fn (array $one): bool => ! isset($this->said[self::key($one)])));
        $said = $this->said + ($new === [] ? [] : array_combine(array_map(self::key(...), $new), Reason::said($new)));

        return array_map(static fn (array $one): array => $said[self::key($one)], $reasons);
    }

    /** @param  array{code: string, with: array<string, scalar|null>}  $reason */
    private static function key(array $reason): string
    {
        return $reason['code'].json_encode($reason['with']);
    }
}
