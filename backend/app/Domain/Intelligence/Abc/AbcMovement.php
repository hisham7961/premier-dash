<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

/**
 * What happened to an entity's class between two periods.
 *
 * The movement is a *letter* movement and nothing else. An entity that was dormant and is now
 * negative has genuinely moved, but not between classes a threshold put it in, and calling that
 * a decline would invite a reader to look for a fall in contribution that is not there. So the
 * movement is null in that case and both classes are reported as they are — the letters answer
 * the question the letters can answer, and the classes answer the rest.
 */
final class AbcMovement
{
    /** Into a better letter: C to B, B to A. */
    public const IMPROVED = 'improved';

    /** Into a worse one. */
    public const DECLINED = 'declined';

    /** The same letter in both periods. */
    public const UNCHANGED = 'unchanged';

    /** Classified now, and not in a letter before — new, or back after a quiet period. */
    public const ENTERED = 'entered';

    /** Classified before, and not in a letter now. The row an owner most wants to see. */
    public const LEFT = 'left';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::IMPROVED, self::DECLINED, self::UNCHANGED, self::ENTERED, self::LEFT];
    }

    /**
     * The movement between two classes, or null where neither period put the entity in a letter.
     */
    public static function between(?string $before, ?string $now): ?string
    {
        $wasRanked = $before !== null && AbcClass::isRanked($before);
        $isRanked = $now !== null && AbcClass::isRanked($now);

        return match (true) {
            $wasRanked && $isRanked => self::compare($before, $now),
            $isRanked => self::ENTERED,
            $wasRanked => self::LEFT,
            default => null,
        };
    }

    private static function compare(string $before, string $now): string
    {
        $rank = static fn (string $class): int => (int) array_search($class, AbcClass::RANKED, true);

        return match (true) {
            $rank($now) < $rank($before) => self::IMPROVED,
            $rank($now) > $rank($before) => self::DECLINED,
            default => self::UNCHANGED,
        };
    }

    /** @return array{en: string, ar: string} */
    public static function label(string $movement): array
    {
        return match ($movement) {
            self::IMPROVED => ['en' => 'Moved up a class', 'ar' => 'ارتقى فئة'],
            self::DECLINED => ['en' => 'Moved down a class', 'ar' => 'هبط فئة'],
            self::UNCHANGED => ['en' => 'Same class', 'ar' => 'الفئة نفسها'],
            self::ENTERED => ['en' => 'Newly classified', 'ar' => 'مُصنَّف حديثاً'],
            self::LEFT => ['en' => 'No longer classified', 'ar' => 'لم يعد مصنَّفاً'],
            default => ['en' => $movement, 'ar' => $movement],
        };
    }

    /** @return list<array<string, string>> */
    public static function catalogue(): array
    {
        return array_map(static fn (string $movement): array => [
            'movement' => $movement,
            'label' => self::label($movement)['en'],
            'label_ar' => self::label($movement)['ar'],
        ], self::all());
    }
}
