<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use InvalidArgumentException;

/**
 * Where a value stands in what a provider told: `customer.email`, `items[0].sku`, `items[*].sku`, `items[-1].id` for the last,
 * `"Net, KWD"` for a
 * name with a sign in it, `^.id` for what the row stands in, `$.currency` for the answer as a whole. It is a way to
 * walk and nothing else: no condition, no function, nothing that is worked out.
 */
final readonly class Place
{
    private const STEP = '/\G(?:"((?:[^"\\\\]|\\\\.)+)"|([^.\[\]"{}]+)|\[(\d{1,4}|\*|-1)\])(?:\.(?=.)|(?=\[)|$)/u';

    public const MOST_STEPS = 12;

    /** @param  list<string|int>  $steps  a name, a number, or `*` told by `$every` */
    private function __construct(public string $written, public int $up, public bool $isOfTheWhole, public array $steps, private array $every) {}

    public static function read(string $written): self
    {
        [$rest, $up, $isWhole] = [$written, 0, false];

        while (str_starts_with($rest, '^')) {
            $rest = substr($rest, 1);
            $up++;
        }

        if ($up > 0) {
            $rest = $rest === '' ? '' : (str_starts_with($rest, '.') ? substr($rest, 1) : throw new InvalidArgumentException("The place {$written} cannot be read."));
        } elseif ($rest === '$' || str_starts_with($rest, '$.')) {
            [$rest, $isWhole] = [substr($rest, 2), true];
        }

        [$steps, $every, $at] = [[], [], 0];

        while ($at < strlen($rest)) {
            if (preg_match(self::STEP, $rest, $met, PREG_UNMATCHED_AS_NULL, $at) !== 1 || count($steps) >= self::MOST_STEPS) {
                throw new InvalidArgumentException("The place {$written} cannot be read.");
            }

            $every[] = ($met[3] ?? null) === '*';
            $steps[] = match (true) {
                ($met[1] ?? null) !== null => stripslashes($met[1]),
                ($met[2] ?? null) !== null => $met[2],
                $met[3] === '*' => '*',
                default => (int) $met[3],
            };
            $at += strlen((string) $met[0]);
        }

        return new self($written, $up, $isWhole, $steps, $every);
    }

    public static function isOne(mixed $written): bool
    {
        try {
            return is_string($written) && $written !== '' && self::read($written) instanceof self;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Whether it reaches into lists, so that it finds several. */
    public function findsSeveral(): bool
    {
        return in_array(true, $this->every, true);
    }

    /**
     * @param  list<mixed>  $around  what the row stands in, the nearest first
     * @return array{0: bool, 1: mixed} whether the place is there, and what stands in it; there and empty is not the same as not there
     */
    public function in(mixed $row, array $around = [], mixed $whole = null): array
    {
        if ($this->isOfTheWhole) {
            return $this->walk($whole, 0);
        }

        if ($this->up > 0) {
            return array_key_exists($this->up - 1, $around) ? $this->walk($around[$this->up - 1], 0) : [false, null];
        }

        return $this->walk($row, 0);
    }

    /** @return array{0: bool, 1: mixed} */
    private function walk(mixed $in, int $from): array
    {
        for ($nth = $from, $steps = count($this->steps); $nth < $steps; $nth++) {
            if ($this->every[$nth]) {
                if (! is_array($in) || ! array_is_list($in)) {
                    return [false, null];
                }

                $found = array_filter(array_map(fn (mixed $one): array => $this->walk($one, $nth + 1), $in), static fn (array $one): bool => $one[0]);

                return [$found !== [] || $in === [], array_values(array_column($found, 1))];
            }

            // The last one of a list, however many there are.
            $step = $this->steps[$nth] === -1 && is_array($in) && array_is_list($in) ? array_key_last($in) : $this->steps[$nth];

            if (! is_array($in) || $step === null || ! array_key_exists($step, $in)) {
                return [false, null];
            }

            $in = $in[$step];
        }

        return [true, $in];
    }

    /**
     * The rows at this place, each with what it stands in.
     *
     * @return list<array{0: mixed, 1: list<mixed>}>|null null where there is no list at the place
     */
    public function rowsIn(mixed $answer): ?array
    {
        $rows = [[$answer, []]];

        foreach ($this->steps as $nth => $step) {
            $next = [];

            foreach ($rows as [$in, $around]) {
                if ($this->every[$nth]) {
                    if (! is_array($in) || ! array_is_list($in)) {
                        return null;
                    }

                    foreach ($in as $one) {
                        $next[] = [$one, $around];
                    }

                    continue;
                }

                if (! is_array($in) || ! array_key_exists($step, $in)) {
                    // Below a list, one that has none of them has none. At the top it is another shape.
                    if (in_array(true, array_slice($this->every, 0, $nth), true)) {
                        continue;
                    }

                    return null;
                }

                $next[] = [$in[$step], [$in, ...$around]];
            }

            $rows = $next;
        }

        $all = [];

        foreach ($rows as [$list, $around]) {
            if ($list === null && $this->findsSeveral()) {
                continue;
            }

            if (! is_array($list) || ! array_is_list($list)) {
                return null;
            }

            foreach ($list as $one) {
                $all[] = [$one, $around];
            }
        }

        return $all;
    }
}
