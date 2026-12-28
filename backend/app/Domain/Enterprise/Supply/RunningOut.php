<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Articles that will be gone soon at the pace they go now, each with what is still to come for it. No order is proposed here: that is the work of the reorder page. */
final readonly class RunningOut
{
    /** Days ahead that are looked at. */
    public const SOON = 21;

    public function __construct(private Stock $stock) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<Purchase>  $purchases  those that are open
     * @return list<array{company: int, article: string, name: string, thing: ?int, free: string, a_day: string, days: int, gone_on: string, counted_on: string, is_counted: bool, coming: string, next_on: ?string, is_too_late: ?bool}> the first to go first. `is_counted` is false where the last count does not have it any more and an earlier one did
     */
    public function of(array $companies, bool $withBooks, array $purchases): array
    {
        [$pace, $by, $unsure] = [Pace::of($companies, $withBooks), [], []];

        foreach ($this->stock->of($companies, $withBooks) as $one) {
            if (! $one->isSold()) {
                continue;
            }

            // An old count says nothing of today, and of goods in a unit without a size nobody knows how many pieces they are.
            if ($one->isOld() || $one->isApart()) {
                $unsure[$one->company.'|'.($one->apartFrom ?? $one->article)] = true;
            }

            if (! $one->isOld()) {
                $by[$one->company.'|'.$one->article] ??= ['one' => $one, 'free' => BigDecimal::zero(), 'is_counted' => true];
                $by[$one->company.'|'.$one->article]['free'] = $by[$one->company.'|'.$one->article]['free']->plus($one->atMostSellable());
            }
        }

        $known = array_fill_keys(array_map(static fn (string $key): string => substr($key, (int) strpos($key, '|') + 1), array_keys($by + $unsure)), true);
        $silent = array_values(array_filter(array_map(strval(...), array_keys(array_filter($pace, static fn (array $one): bool => BigDecimal::of($one['a_day'])->isPositive()))), static fn (string $one): bool => ! isset($known[$one])));

        foreach ($this->stock->goneOf($companies, $withBooks, $silent) as $one) {
            $one->isOld() || $by[$one->company.'|'.$one->article] ??= ['one' => $one, 'free' => BigDecimal::zero(), 'is_counted' => false];
        }

        [$coming, $found, $today] = [self::coming($purchases), [], BusinessTime::today()];

        foreach ($by as $key => ['one' => $one, 'free' => $free, 'is_counted' => $isCounted]) {
            $aDay = BigDecimal::of($pace[$one->article]['a_day'] ?? '0');

            if (! $aDay->isPositive() || isset($unsure[$key])) {
                continue;
            }

            $days = $free->isPositive() ? $free->dividedBy($aDay, 0, RoundingMode::Down)->toInt() : 0;

            if ($days <= self::SOON) {
                [$goneOn, $next] = [$today->addDays($days)->toDateString(), $coming[$key] ?? null];
                $found[] = ['company' => $one->company, 'article' => $one->article, 'name' => $one->name, 'thing' => $one->thing, 'free' => (string) $free, 'a_day' => (string) $aDay, 'days' => $days, 'gone_on' => $goneOn, 'counted_on' => $one->on, 'is_counted' => $isCounted, 'coming' => (string) ($next['pieces'] ?? '0'), 'next_on' => $next['on'] ?? null,
                    'is_too_late' => $next === null ? true : ($next['on'] === null ? null : $next['on'] > $goneOn)];
            }
        }

        usort($found, static fn (array $one, array $other): int => [$one['days'], $one['name']] <=> [$other['days'], $other['name']]);

        return $found;
    }

    /**
     * @param  list<Purchase>  $purchases
     * @return array<string, array{pieces: BigDecimal, on: ?string}> by company and article; a day that has passed is no day to count on
     */
    private static function coming(array $purchases): array
    {
        $today = BusinessTime::today()->toDateString();
        $found = [];

        foreach ($purchases as $one) {
            foreach ($one->isOpen() ? $one->lines : [] as $line) {
                $open = BigDecimal::of($line['ordered'])->minus($line['received'] ?? '0');

                if ($open->isPositive()) {
                    $key = $one->company.'|'.$line['article'];
                    $on = $one->promisedOn !== null && $one->promisedOn >= $today ? $one->promisedOn : null;
                    $was = $found[$key] ?? ['pieces' => BigDecimal::zero(), 'on' => null];
                    $found[$key] = ['pieces' => $was['pieces']->plus($open), 'on' => $was['on'] === null ? $on : ($on === null ? $was['on'] : min($was['on'], $on))];
                }
            }
        }

        return $found;
    }
}
