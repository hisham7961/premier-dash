<?php

declare(strict_types=1);

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Mirror of res.currency. decimal_places drives every rounding decision (KWD/BHD/OMR = 3).
 */
class Currency extends Model
{
    use HasFactory;

    protected $table = 'currencies';

    protected $guarded = ['id'];

    /**
     * The validation rules a currency code has to pass, in one place.
     *
     * Eight request classes validated a reporting currency by **shape** alone — three letters —
     * and nothing checked that the code named a currency this installation has ever heard of
     * (MCC-10). `ZZZ` passed every one of them. No figure came back wrong, because no exchange
     * rate exists for an invented code and every money metric answered
     * `unavailable / missing_exchange_rate` — but the answer was still *labelled* `ZZZ`, and
     * `CurrencyPrecision::for('ZZZ')` falls back to two decimals, so a dinar figure in that
     * answer would have rendered to two places rather than three.
     *
     * The membership check is against the mirror's own table, which is the only list of
     * currencies that means anything here: a code Odoo does not have is a code no document in
     * this database is denominated in. Cached for a minute, because this runs on every
     * analytics request and the table changes when Odoo is synchronised, not between requests.
     *
     * Presence is the caller's business — `required`, `sometimes`, `nullable` — so this returns
     * the shape and the membership and nothing else, and a caller spreads it into its own list.
     *
     * The membership test folds case rather than listing both forms. `AnalyticsRequest::context()`
     * upper-cases the value *after* validation, so `?currency=kwd` has always been a working
     * request and a rule that rejected it would be a regression dressed as a fix.
     *
     * @return list<mixed>
     */
    public static function codeRules(): array
    {
        return [
            'string',
            'size:3',
            'alpha',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! in_array(mb_strtoupper((string) $value), self::codes(), true)) {
                    $fail('The :attribute is not a currency this installation has synchronised.');
                }
            },
        ];
    }

    /**
     * Every currency code this installation knows, upper-cased.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        /** @var list<string> $codes */
        $codes = Cache::remember(
            'currency_codes',
            now()->addMinute(),
            static fn (): array => self::query()
                ->orderBy('code')
                ->pluck('code')
                ->map(static fn (string $code): string => mb_strtoupper($code))
                ->all(),
        );

        return $codes;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'decimal_places' => 'integer',
            'rounding' => 'decimal:10',
            'synced_at' => 'datetime',
        ];
    }
}
