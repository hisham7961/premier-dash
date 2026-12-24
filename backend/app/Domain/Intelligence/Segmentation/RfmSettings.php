<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Segmentation;

use App\Domain\Analytics\KpiCacheVersion;
use App\Models\AppSetting;
use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * The thresholds that decide which band a customer falls into.
 *
 * Segmentation is only as defensible as the numbers behind it, so none of them is buried in
 * code. The owner sets four cut points for each of recency, frequency and monetary value, and
 * the engine reports the band boundaries alongside every score it awards. Changing a cut point
 * changes the segments on the next read; nothing is stored per customer, so there is no stale
 * label to reconcile.
 *
 * The monetary cut points are declared IN A NAMED CURRENCY, not in whatever currency the
 * reader happens to be viewing. A band that means 50,000 to one reader and 50,000 of a
 * different unit to another is not a threshold, it is a coincidence, so the engine converts
 * each customer's revenue into this currency before comparing, and says which currency the
 * bands are in wherever it shows them.
 */
final class RfmSettings implements JsonSerializable
{
    public const KEY = 'segmentation.rfm';

    /** Below this many orders in the window a customer cannot be scored at all. */
    public const MIN_ORDERS = 1;

    /**
     * @param  list<int>  $recencyDays  Four ascending day counts; fewer days is a better score.
     * @param  list<int>  $frequencyOrders  Four ascending order counts; more orders is a better score.
     * @param  list<string>  $monetaryAmounts  Four ascending amounts in `currency`; more is a better score.
     */
    private function __construct(
        public readonly int $windowDays,
        public readonly array $recencyDays,
        public readonly array $frequencyOrders,
        public readonly array $monetaryAmounts,
        public readonly string $currency,
        public readonly ?string $updatedAt,
        public readonly ?string $updatedBy,
    ) {}

    /**
     * The defaults. Deliberately round numbers: an owner reading "90 days" knows what it
     * means, and a default that looks derived invites the belief that it was derived from
     * this business's own data, which it was not.
     */
    public static function defaults(): self
    {
        return new self(
            windowDays: 365,
            recencyDays: [30, 60, 120, 240],
            frequencyOrders: [1, 2, 4, 8],
            monetaryAmounts: ['1000', '5000', '20000', '50000'],
            currency: (string) config('premier.default_reporting_currency', 'KWD'),
            updatedAt: null,
            updatedBy: null,
        );
    }

    public static function current(): self
    {
        $stored = AppSetting::get(self::KEY);

        if (! is_array($stored)) {
            return self::defaults();
        }

        $defaults = self::defaults();

        try {
            return self::fromArray($stored, $defaults)
                ->withAudit(
                    is_string($stored['updated_at'] ?? null) ? $stored['updated_at'] : null,
                    is_string($stored['updated_by'] ?? null) ? $stored['updated_by'] : null,
                );
        } catch (InvalidThresholds) {
            // A stored row that no longer validates — a currency removed, say — must not take
            // the customer page down with it. The defaults answer instead, and the engine
            // reports which thresholds it used, so the substitution is visible rather than
            // silent.
            return $defaults;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws InvalidThresholds
     */
    public static function fromArray(array $input, ?self $fallback = null): self
    {
        $fallback ??= self::defaults();

        $window = isset($input['window_days']) ? (int) $input['window_days'] : $fallback->windowDays;

        if ($window < 30 || $window > 3650) {
            throw new InvalidThresholds('window_days', 'The window must be between 30 and 3650 days.', 'يجب أن تكون الفترة بين 30 و3650 يوماً.');
        }

        $currency = strtoupper((string) ($input['currency'] ?? $fallback->currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidThresholds('currency', 'Name the currency as a three-letter code.', 'اكتب رمز العملة بثلاثة حروف.');
        }

        return new self(
            windowDays: $window,
            recencyDays: self::integerCuts($input['recency_days'] ?? $fallback->recencyDays, 'recency_days'),
            frequencyOrders: self::integerCuts($input['frequency_orders'] ?? $fallback->frequencyOrders, 'frequency_orders'),
            monetaryAmounts: self::decimalCuts($input['monetary_amounts'] ?? $fallback->monetaryAmounts, 'monetary_amounts'),
            currency: $currency,
            updatedAt: null,
            updatedBy: null,
        );
    }

    public function save(?string $actor = null): self
    {
        $saved = $this->withAudit(now()->toIso8601String(), $actor);

        AppSetting::set(self::KEY, $saved->toArray(), 'segmentation');
        KpiCacheVersion::bump();

        return $saved;
    }

    /** Where a value sits on a five-band scale, 1 (worst) to 5 (best). */
    public function recencyScore(int $daysSince): int
    {
        foreach ($this->recencyDays as $index => $cut) {
            if ($daysSince <= $cut) {
                return 5 - $index;
            }
        }

        return 1;
    }

    public function frequencyScore(int $orders): int
    {
        return self::ascendingScore((string) $orders, array_map(strval(...), $this->frequencyOrders));
    }

    public function monetaryScore(string $amount): int
    {
        return self::ascendingScore($amount, $this->monetaryAmounts);
    }

    /**
     * The boundaries of one band, so a score can be shown with the rule that produced it
     * rather than as a bare number between one and five.
     *
     * `from_exclusive` matters: days are counted in whole numbers so a recency band can name
     * its own first day, while an amount band cannot — there is always another fils between
     * 1,000.000 and the next value a customer could have reached — so the money and order
     * bands read as "above this, up to that".
     *
     * @return array{score: int, from: ?string, to: ?string, unit: string, from_exclusive: bool}
     */
    public function recencyBand(int $score): array
    {
        $cuts = $this->recencyDays;
        $index = 5 - $score;

        return [
            'score' => $score,
            // Recency runs the other way: band 5 is "at most the first cut point", band 1 is
            // "more than the last".
            'from' => $index === 0 ? '0' : (string) ($cuts[$index - 1] + 1),
            'to' => $index >= count($cuts) ? null : (string) $cuts[$index],
            'unit' => 'days',
            'from_exclusive' => false,
        ];
    }

    /** @return array{score: int, from: ?string, to: ?string, unit: string, from_exclusive: bool} */
    public function frequencyBand(int $score): array
    {
        return self::ascendingBand($score, array_map(strval(...), $this->frequencyOrders), 'orders');
    }

    /** @return array{score: int, from: ?string, to: ?string, unit: string, from_exclusive: bool} */
    public function monetaryBand(int $score): array
    {
        return self::ascendingBand($score, $this->monetaryAmounts, $this->currency);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'window_days' => $this->windowDays,
            'recency_days' => $this->recencyDays,
            'frequency_orders' => $this->frequencyOrders,
            'monetary_amounts' => $this->monetaryAmounts,
            'currency' => $this->currency,
            'updated_at' => $this->updatedAt,
            'updated_by' => $this->updatedBy,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function isDefault(): bool
    {
        $defaults = self::defaults();

        return $this->windowDays === $defaults->windowDays
            && $this->recencyDays === $defaults->recencyDays
            && $this->frequencyOrders === $defaults->frequencyOrders
            && $this->monetaryAmounts === $defaults->monetaryAmounts
            && $this->currency === $defaults->currency;
    }

    private function withAudit(?string $at, ?string $by): self
    {
        return new self(
            $this->windowDays,
            $this->recencyDays,
            $this->frequencyOrders,
            $this->monetaryAmounts,
            $this->currency,
            $at,
            $by,
        );
    }

    /**
     * @param  list<string>  $cuts
     */
    private static function ascendingScore(string $value, array $cuts): int
    {
        $amount = BigDecimal::of($value);
        $score = 1;

        foreach ($cuts as $index => $cut) {
            if ($amount->isGreaterThan(BigDecimal::of($cut))) {
                $score = $index + 2;
            }
        }

        return min(5, $score);
    }

    /**
     * @param  list<string>  $cuts
     * @return array{score: int, from: ?string, to: ?string, unit: string, from_exclusive: bool}
     */
    private static function ascendingBand(int $score, array $cuts, string $unit): array
    {
        return [
            'score' => $score,
            'from' => $score === 1 ? null : $cuts[$score - 2],
            'to' => $score === 5 ? null : $cuts[$score - 1],
            'unit' => $unit,
            'from_exclusive' => true,
        ];
    }

    /**
     * @return list<int>
     *
     * @throws InvalidThresholds
     */
    private static function integerCuts(mixed $value, string $field): array
    {
        $cuts = self::decimalCuts($value, $field);

        foreach ($cuts as $cut) {
            if (! preg_match('/^\d+$/', $cut)) {
                throw new InvalidThresholds($field, 'Each cut point must be a whole number.', 'يجب أن يكون كل حد عدداً صحيحاً.');
            }
        }

        return array_map(intval(...), $cuts);
    }

    /**
     * @return list<string>
     *
     * @throws InvalidThresholds
     */
    private static function decimalCuts(mixed $value, string $field): array
    {
        if (! is_array($value) || count($value) !== 4) {
            throw new InvalidThresholds($field, 'Give exactly four cut points.', 'أدخل أربعة حدود بالضبط.');
        }

        $cuts = [];
        $previous = null;

        foreach (array_values($value) as $raw) {
            if (! is_scalar($raw)) {
                throw new InvalidThresholds($field, 'Each cut point must be a number.', 'يجب أن يكون كل حد رقماً.');
            }

            try {
                $cut = BigDecimal::of((string) $raw);
            } catch (\Throwable) {
                throw new InvalidThresholds($field, 'Each cut point must be a number.', 'يجب أن يكون كل حد رقماً.');
            }

            if ($cut->isNegative()) {
                throw new InvalidThresholds($field, 'A cut point cannot be negative.', 'لا يجوز أن يكون الحد سالباً.');
            }

            if ($previous !== null && $cut->isLessThanOrEqualTo($previous)) {
                throw new InvalidThresholds($field, 'Cut points must rise, each above the one before it.', 'يجب أن تتصاعد الحدود، كل حد أكبر من الذي قبله.');
            }

            $previous = $cut;
            $cuts[] = (string) $cut;
        }

        return $cuts;
    }
}
