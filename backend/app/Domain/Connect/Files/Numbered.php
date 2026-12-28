<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectSource;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Holds the numbers of the movements of a file against those that came in before.
 *
 * Banks give a number twice: a standing order has one for every month, a reversal that of what it takes back, and some
 * count anew with each statement. So a number alone is not a movement. Where another one stands under it, the movement
 * goes by its number, amount and day; where the same one stands under either, it goes by that.
 */
final class Numbered
{
    private const PAGE = 1_000;

    /** So many days at most lie between something announced and the same thing booked. The next of every month is further away. */
    private const BECOMES_BOOKED_WITHIN = 15;

    /** @var array<string, string> the key in the file => the one it goes by here */
    private array $are = [];

    /** @var array<string, true> keys of before that a movement of this file goes by */
    private array $met = [];

    /** @var array{rows: int, line: ?int} movements whose number another one has that came in before */
    private array $again = ['rows' => 0, 'line' => null];

    public function __construct(private readonly ConnectSource $source, private readonly Stands $stands) {}

    /** @return array{rows: int, line: ?int} known once the rows were told. A reversal says itself what its number is */
    public function again(): array
    {
        return $this->again;
    }

    /**
     * @param  iterable<Found>  $all
     * @return Generator<int, Found>
     */
    public function settle(iterable $all): Generator
    {
        $page = [];

        foreach ($all as $found) {
            $page[] = $found;

            if (count($page) === self::PAGE) {
                yield from $this->page($page);
                $page = [];
            }
        }

        yield from $this->page($page);
    }

    /**
     * @param  list<Found>  $page
     * @return Generator<int, Found>
     */
    private function page(array $page): Generator
    {
        $keys = [];

        foreach ($page as $found) {
            $found->otherwise === null || array_push($keys, $found->row->key, $found->otherwise);
        }

        $stands = $this->stands->among($this->source, 'movements', array_values(array_unique($keys)));

        foreach ($page as $found) {
            $row = $found->row;

            if ($row === null || ($found->otherwise === null && $found->takesBack === null)) {
                yield $found;

                continue;
            }

            $key = $found->otherwise === null ? $row->key : $this->keyOf($found, $stands);
            $key === $row->key || $this->are[$row->key] = $key;
            $before = $found->takesBack === null ? [] : ['reverses_key' => $this->are[$found->takesBack] ?? $found->takesBack];

            $isTheSame = $key === $row->key && $before === [];

            yield $found->with($isTheSame ? $row : new Row($key, $row->seenAt, [...$row->values, ...$before], $row->children, $row->isGone), $found->otherwise !== null, $stands[$key] ?? null);
        }
    }

    /** @param  array<array-key, array{gone: bool, state: ?string, day: ?string, amount: ?string, currency: ?string}>  $stands */
    private function keyOf(Found $found, array $stands): string
    {
        foreach ([$found->row->key, $found->otherwise] as $key) {
            if (isset($stands[$key]) && ! isset($this->met[$key]) && self::isTheSame($stands[$key], $found->row->values)) {
                $key === $found->row->key || $this->met[$key] = true;

                return $key;
            }
        }

        if (! isset($stands[$found->row->key])) {
            return $found->row->key;
        }

        if (! $found->isReversal && ! $stands[$found->row->key]['gone']) {
            $this->again = ['rows' => $this->again['rows'] + 1, 'line' => $this->again['line'] ?? $found->line];
        }

        return $found->otherwise;
    }

    /**
     * What is booked is the same where amount and day are. What was announced may be booked on another day and for a
     * little more or less, but never the other way round.
     *
     * @param  array{state: ?string, day: ?string, amount: ?string, currency: ?string}  $was
     * @param  array<string, mixed>  $is
     */
    private static function isTheSame(array $was, array $is): bool
    {
        [$before, $now] = [BigDecimal::of((string) $was['amount']), BigDecimal::of((string) ($is['amount'] ?? '0'))];

        if (isset($is['currency']) && $is['currency'] !== $was['currency']) {
            return false;
        }

        if ($was['state'] !== 'pending' && ($is['state'] ?? null) !== 'pending') {
            return $before->isEqualTo($now) && $was['day'] === ($is['booked_on'] ?? null);
        }

        return $before->getSign() === $now->getSign() && abs(CarbonImmutable::parse((string) $was['day'])->diffInDays(CarbonImmutable::parse((string) ($is['booked_on'] ?? $was['day'])))) <= self::BECOMES_BOOKED_WITHIN;
    }
}
