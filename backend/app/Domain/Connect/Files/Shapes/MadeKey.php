<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Shapes;

use App\Domain\Fabric\Datasets\Datasets;
use Brick\Math\BigDecimal;

/**
 * A number for a row that its source gives none: made of what makes it itself, and of its place among those that say
 * the same. Two statements that share a week meet in it, whichever of them comes first and whatever order it is in.
 */
final class MadeKey
{
    /** @param  array<string, mixed>  $values */
    public static function of(string $dataset, array $values): string
    {
        $parts = [];

        foreach (Shape::NATURAL[$dataset] as $field) {
            $parts[] = self::plain($values[$field] ?? null, in_array(Datasets::get($dataset)->fields[$field]->type, ['money', 'decimal', 'quantity', 'rate'], true));
        }

        // Without a reference the words of the bank are what tells two of a day apart.
        if ($dataset === 'movements' && ($values['reference'] ?? null) === null) {
            $parts[] = self::plain($values['about'] ?? null);
        }

        return 'f:'.substr(hash('sha256', implode("\x1f", $parts)), 0, 40);
    }

    /**
     * The number of a movement whose source gave its number to another one too: the amount and the day tell them apart,
     * whichever comes first.
     *
     * @param  array<string, mixed>  $values
     */
    public static function apart(string $number, array $values): string
    {
        return mb_substr($number, 0, 150).':'.self::plain($values['amount'] ?? null, true).':'.($values['booked_on'] ?? '');
    }

    public static function placed(string $made, int $place): string
    {
        return $place === 1 ? $made : $made.'#'.$place;
    }

    private static function plain(mixed $value, bool $isAFigure = false): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            // `12.50` in one file and `12.5` in the next are one amount.
            $isAFigure && is_string($value) => (string) BigDecimal::of($value)->strippedOfTrailingZeros(),
            is_scalar($value) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value))),
            default => '',
        };
    }
}
