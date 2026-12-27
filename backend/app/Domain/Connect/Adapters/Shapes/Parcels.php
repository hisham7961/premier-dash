<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonTimeZone;
use DateTimeZone;

/**
 * What every carrier tells in his own words and in the same way: things that happened to a parcel, one after the other.
 * Which of his words mean that it was fetched, tried, handed over or turned round is told by each carrier's own shape,
 * and what its state is stays with the manifest.
 */
final class Parcels
{
    /** What stands before a word once the parcel was on its way back: handed over then means back at the sender. */
    public const BACK = 'back:';

    /** A hundred tons, in grams. */
    private const HEAVIEST = 100_000_000;

    /** One time of the clock for the whole country, though the list of zones holds more than one. */
    private const ONE_CLOCK = ['CN' => 'Asia/Shanghai'];

    /** The last thing that happened has no moment that can be read, so nobody knows whether it was the last. */
    public const WITHOUT_A_MOMENT = 'without-a-moment';

    /**
     * `turned` sends a parcel on its way back, and what is handed over then is back at the sender. Only a word of
     * `receiver` ends that way, because it names who got it. A word of `settled` closes the books on what came before and
     * leaves an end as it was.
     *
     * @param  list<array<string, mixed>>  $events  each with `at`, `word`, `country` and `city`, in any order
     * @param  array{fetched?: list<string>, tried?: list<string>, handed?: list<string>, receiver?: list<string>, turned?: list<string>, over?: list<string>, settled?: list<string>}  $means
     * @param  ?string  $word  the state as the carrier tells it by itself, or the word of the last thing that happened
     * @return array<string, mixed> `@events`, `@made`, `@picked`, `@first_try`, `@tries`, `@delivered`, `@closed` and `@now`
     */
    public static function of(array $events, array $means, ?string $word = null): array
    {
        $means += ['fetched' => [], 'tried' => [], 'handed' => [], 'receiver' => [], 'turned' => [], 'over' => [], 'settled' => []];
        $ends = [...$means['handed'], ...$means['over']];
        $events = array_filter($events, static fn (array $one): bool => is_string($one['word'] ?? null));
        $isUnsure = array_any($events, static fn (array $one): bool => ! is_string($one['at'] ?? null));
        $events = self::inOrder(array_filter($events, static fn (array $one): bool => is_string($one['at'] ?? null)), $ends);
        [$isBack, $isHanded, $isUncounted, $first, $tries, $bare] = [false, false, false, [], 0, array_column($events, 'word')];

        foreach ($events as $nth => $one) {
            $is = array_map(static fn (array $words): bool => in_array($one['word'], $words, true), $means);

            if ($isBack && $is['receiver']) {
                // It went out once more. A try nobody told of came before, where none was counted.
                $isUncounted = $isUncounted || $tries === 0;
                [$isBack, $isHanded] = [false, false];
                unset($first['handed']);
            }

            $isBack = $isBack || $is['turned'];
            $events[$nth]['word'] = $isBack ? self::BACK.$one['word'] : $one['word'];

            foreach (['fetched' => $is['fetched'], 'tried' => ! $isBack && ($is['tried'] || $is['handed']), 'handed' => ! $isBack && $is['handed']] as $what => $isSo) {
                $isSo && $first[$what] ??= $one['at'];
            }

            // Told twice that it was handed over is one try.
            $tries += ! $isBack && ($is['tried'] || ($is['handed'] && ! $isHanded)) ? 1 : 0;
            $isHanded = ! $is['tried'] && ($isHanded || (! $isBack && $is['handed']));
        }

        if ($word === null && $isUnsure) {
            $word = self::WITHOUT_A_MOMENT;
            $isBack = false;
        }

        $last = array_find_key(array_reverse($bare, true), static fn (string $one): bool => ! in_array($one, $means['settled'], true));
        $word ??= $last !== null && in_array($bare[$last], $ends, true) ? $bare[$last] : array_last($bare);
        $isUncounted = $isUncounted || $tries === 0;

        return [
            '@events' => $events, '@made' => $events[0]['at'] ?? null, '@picked' => $first['fetched'] ?? null, '@first_try' => $isUncounted ? null : $first['tried'] ?? null, '@tries' => $isUncounted ? null : $tries,
            '@delivered' => $first['handed'] ?? null, '@closed' => $word !== null && in_array($word, $ends, true) ? self::lastOf($events, $word) : null, '@now' => $word === null ? null : ($isBack ? self::BACK : '').$word,
        ];
    }

    /**
     * In the order they happened. Of one moment the list itself knows which came first, once it is seen from which end it
     * is told; where it does not show that, an end comes after what is no end.
     *
     * @param  array<array-key, array<string, mixed>>  $events
     * @param  list<string>  $ends
     * @return list<array<string, mixed>>
     */
    private static function inOrder(array $events, array $ends): array
    {
        $events = array_map(static fn (array $one): array => [CarbonImmutable::parse($one['at']), $one], array_values($events));
        $way = $events === [] ? 0 : $events[0][0] <=> array_last($events)[0];
        $events = $way > 0 ? array_reverse($events) : $events;
        $end = static fn (array $one): int => $way === 0 && in_array($one[1]['word'], $ends, true) ? 1 : 0;
        usort($events, static fn (array $one, array $other): int => [$one[0], $end($one)] <=> [$other[0], $end($other)]);

        return array_column($events, 1);
    }

    /**
     * The state of a word when the parcel goes back: handed over is back at the sender, over stays what it is, and
     * everything else is the way back.
     *
     * @param  array<string, string>  $states
     * @return array<string, string>
     */
    public static function alsoBack(array $states): array
    {
        foreach ($states as $word => $state) {
            $states[self::BACK.$word] = match ($state) {
                'delivered', 'returned' => 'returned',
                'lost', 'cancelled', 'unknown' => $state,
                default => 'returning',
            };
        }

        return $states;
    }

    public static function grams(mixed $weight, mixed $unit): ?int
    {
        $grams = ['kg' => '1000', 'kgs' => '1000', 'g' => '1', 'lb' => '453.59237', 'lbs' => '453.59237'][is_string($unit) ? strtolower(trim($unit)) : ''] ?? null;

        $weight = is_int($weight) || is_float($weight) ? (string) $weight : (is_string($weight) ? trim($weight) : '');

        // What is no plain number, or more than anything that is sent, says nothing. A weight of nought is one nobody took.
        if ($grams === null || preg_match('/^\d{1,7}(?:\.\d{1,12})?$/D', $weight) !== 1) {
            return null;
        }

        $grams = BigDecimal::of($weight)->multipliedBy($grams)->toScale(0, RoundingMode::HalfUp)->toInt();

        return $grams > 0 && $grams <= self::HEAVIEST ? $grams : null;
    }

    /**
     * A moment as told, or as the clock of the place showed it where it comes without a zone. A country with several
     * clocks says nothing: an hour nobody knows is not told as known.
     */
    public static function moment(mixed $at, mixed $country = null): ?string
    {
        $form = '/^(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,9})?)?(Z|[+-](?:0\d|1[0-4]):?[0-5]\d)?$/D';

        // A day the calendar does not have would be read as another one.
        if (! is_string($at) || preg_match($form, $at, $met) !== 1 || ! checkdate((int) $met[2], (int) $met[3], (int) $met[1])) {
            return null;
        }

        if (isset($met[4])) {
            return $at;
        }

        $zone = self::zone($country, $at);

        return $zone === null ? null : CarbonImmutable::parse($at, $zone)->toIso8601String();
    }

    /** The one clock of a country on that day, if there is one. */
    public static function zone(mixed $country, string $at): ?string
    {
        if (! is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            return null;
        }

        if (isset(self::ONE_CLOCK[$country])) {
            return self::ONE_CLOCK[$country];
        }

        $zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country);
        $offsets = array_unique(array_map(static fn (string $zone): int => CarbonImmutable::parse($at, new CarbonTimeZone($zone))->offset, $zones));

        return count($offsets) === 1 ? $zones[0] : null;
    }

    /** @param  list<array<string, mixed>>  $events */
    private static function lastOf(array $events, string $word): ?string
    {
        $these = array_filter($events, static fn (array $one): bool => in_array($one['word'], [$word, self::BACK.$word], true));

        return array_last($these)['at'] ?? null;
    }
}
