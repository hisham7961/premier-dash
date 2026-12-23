<?php

declare(strict_types=1);

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One exchange rate as an authority printed it: so many of one currency are so many of another, from
 * one day to another.
 */
class LegalExchangeRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['holds_from' => 'date', 'holds_to' => 'date', 'stands' => 'boolean'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(LegalExchangeRateList::class, 'legal_exchange_rate_list_id');
    }

    /** A number of it without the noughts the column pads it with. */
    public static function plain(string $number): string
    {
        $exact = BigDecimal::of($number)->strippedOfTrailingZeros();

        return (string) ($exact->getScale() < 0 ? $exact->toScale(0) : $exact);
    }

    /** The pair whichever way round it was printed. */
    public static function pairOf(string $one, string $other): string
    {
        $pair = [strtoupper($one), strtoupper($other)];
        sort($pair);

        return implode('/', $pair);
    }

    /** @return array{of_amount: string, of_currency: string, in_amount: string, in_currency: string, holds_from: string, holds_to: string} */
    public function printed(): array
    {
        return [
            'of_amount' => self::plain((string) $this->of_amount),
            'of_currency' => (string) $this->of_currency,
            'in_amount' => self::plain((string) $this->in_amount),
            'in_currency' => (string) $this->in_currency,
            'holds_from' => $this->holds_from->toDateString(),
            'holds_to' => $this->holds_to->toDateString(),
        ];
    }
}
