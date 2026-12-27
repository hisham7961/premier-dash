<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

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

    /** One time of the clock for the whole country, though the list of zones holds more than one. */
    private const ONE_CLOCK = ['CN' => 'Asia/Shanghai'];

    /**
     * @param  list<array<string, mixed>>  $events  each with `at`, `word`, `country` and `city`, in any order
     * @param  array{fetched?: list<string>, tried?: list<string>, handed?: list<string>, turned?: list<string>, over?: list<string>}  $means
     * @param  ?string  $word  the state as the carrier tells it by itself, or the word of the last thing that happened
     * @return array<string, mixed> `@events`, `@made`, `@picked`, `@first_try`, `@tries`, `@delivered`, `@closed` and `@now`
     */
    public static function of(array $events, array $means, ?string $word = null): array
    {
        $events = array_values(array_filter($events, static fn (array $one): bool => is_string($one['at'] ?? null) && is_string($one['word'] ?? null)));
        usort($events, static fn (array $one, array $other): int => CarbonImmutable::parse($one['at']) <=> CarbonImmutable::parse($other['at']));
        [$isBack, $first, $tries] = [false, [], 0];

        foreach ($events as $nth => $one) {
            $isOne = static fn (string $what): bool => in_array($one['word'], $means[$what] ?? [], true);
            $isBack = $isBack || $isOne('turned');
            $events[$nth]['word'] = $isBack ? self::BACK.$one['word'] : $one['word'];

            foreach (['fetched' => $isOne('fetched'), 'tried' => ! $isBack && ($isOne('tried') || $isOne('handed')), 'handed' => ! $isBack && $isOne('handed'), 'over' => $isOne('over') || $isOne('handed')] as $what => $is) {
                $is && $first[$what] ??= $one['at'];
            }

            $tries += $isBack || ! ($isOne('tried') || $isOne('handed')) ? 0 : 1;
        }

        $last = array_last($events);
        $word ??= $last === null ? null : (string) preg_replace('/^'.self::BACK.'/', '', (string) $last['word']);
        $isOver = $word !== null && in_array($word, [...$means['handed'] ?? [], ...$means['over'] ?? []], true);

        return [
            '@events' => $events, '@made' => $events[0]['at'] ?? null, '@picked' => $first['fetched'] ?? null, '@first_try' => $first['tried'] ?? null, '@tries' => $tries === 0 ? null : $tries,
            '@delivered' => $first['handed'] ?? null, '@closed' => $isOver ? self::lastOf($events, $word) : null, '@now' => $word === null ? null : ($isBack ? self::BACK : '').$word,
        ];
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

        // A weight of nought is one nobody took.
        if ($grams === null || (Amounts::sign($weight) ?? 0) <= 0) {
            return null;
        }

        $all = Amounts::number($weight)->multipliedBy($grams)->toScale(0, RoundingMode::HalfUp);

        // More than a thousand tons is no parcel but another unit, or a slip.
        return $all->isGreaterThan(1_000_000_000) ? null : $all->toInt();
    }

    /**
     * A moment as told, or as the clock of the place showed it where it comes without a zone. A country with several
     * clocks says nothing: an hour nobody knows is not told as known.
     */
    public static function moment(mixed $at, mixed $country = null): ?string
    {
        if (! is_string($at) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/D', $at, $met) !== 1) {
            return null;
        }

        if (isset($met[1])) {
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
