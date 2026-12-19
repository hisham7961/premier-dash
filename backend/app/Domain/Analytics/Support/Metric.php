<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * One figure, with an honest state.
 *
 * A metric is `ok`, `estimated` or `unavailable`. There is no fourth state that quietly
 * means zero: a genuine zero is `ok` with a value of zero, and a figure that could not be
 * computed is `unavailable` with a reason. The frontend renders the three states
 * differently, so nothing on screen can pass off a gap as a number.
 */
final class Metric implements JsonSerializable
{
    public const OK = 'ok';

    public const ESTIMATED = 'estimated';

    public const UNAVAILABLE = 'unavailable';

    private function __construct(
        public readonly string $state,
        public readonly Money|BigDecimal|int|null $value,
        public readonly ?string $reason = null,
        public readonly ?string $detail = null,
        /** @var array<string, mixed> */
        public readonly array $meta = [],
        /**
         * The detail in Arabic. Same reason as `basisAr` below: Arabic is the product's default
         * language, so a reason that exists only in English is a reason an Arabic reader does
         * not get. Null falls back to the English sentence rather than to silence — see
         * {@see Unavailable::describe()} for why that is the lesser of the two.
         */
        public readonly ?string $detailAr = null,
        /** How the value was arrived at, shown on estimated figures. */
        public readonly ?string $basis = null,
        /** The same sentence in Arabic. Arabic is the product's default language, not a translation layer. */
        public readonly ?string $basisAr = null,
    ) {}

    /** @param array<string, mixed> $meta */
    public static function ok(Money|BigDecimal|int $value, array $meta = []): self
    {
        return new self(self::OK, $value, meta: $meta);
    }

    /**
     * A figure derived from an approximation — for example margin from current standard
     * cost rather than the cost recorded at the time of sale. Always carries its basis, and
     * the UI always badges it.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function estimated(Money|BigDecimal|int $value, string $basis, array $meta = [], ?string $basisAr = null): self
    {
        return new self(self::ESTIMATED, $value, basis: $basis, meta: $meta, basisAr: $basisAr);
    }

    /** @param array<string, mixed> $meta */
    public static function unavailable(string $reason, ?string $detail = null, array $meta = [], ?string $detailAr = null): self
    {
        return new self(self::UNAVAILABLE, null, $reason, $detail, $meta, detailAr: $detailAr);
    }

    public function isAvailable(): bool
    {
        return $this->state !== self::UNAVAILABLE;
    }

    public function isEstimated(): bool
    {
        return $this->state === self::ESTIMATED;
    }

    public function money(): ?Money
    {
        return $this->value instanceof Money ? $this->value : null;
    }

    /** The numeric value as a decimal string, or null when unavailable. */
    public function decimal(): ?string
    {
        return match (true) {
            $this->value instanceof Money => $this->value->toResponseString(),
            $this->value instanceof BigDecimal => (string) $this->value,
            is_int($this->value) => (string) $this->value,
            default => null,
        };
    }

    /**
     * The same figure carrying more meta, and nothing else changed.
     *
     * Named arguments past the meta, which is not a style preference. Positionally,
     * `$this->basis` landed in `detailAr` and `$this->basisAr` in `basis`, and `basisAr` was
     * dropped: an unavailable figure lost its Arabic reason and fell back to the English
     * sentence, and an estimated figure's English basis was replaced by its Arabic one. It is
     * reached in production through `MetricRegistry::costState()` and its valuation and
     * subscription siblings, and through `UnitBasis` and `InventoryMetrics`.
     *
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): self
    {
        return new self(
            $this->state,
            $this->value,
            $this->reason,
            $this->detail,
            [...$this->meta, ...$meta],
            detailAr: $this->detailAr,
            basis: $this->basis,
            basisAr: $this->basisAr,
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = ['state' => $this->state];

        if ($this->value instanceof Money) {
            $payload['value'] = $this->value->toResponseString();
            $payload['currency'] = $this->value->currency;
            $payload['decimals'] = CurrencyPrecision::for($this->value->currency);
        } elseif ($this->value instanceof BigDecimal) {
            $payload['value'] = (string) $this->value;
        } elseif (is_int($this->value)) {
            $payload['value'] = $this->value;
        } else {
            $payload['value'] = null;
        }

        if ($this->state === self::UNAVAILABLE) {
            $payload['reason'] = $this->reason;
            $described = Unavailable::describe((string) $this->reason, $this->detail, $this->detailAr);
            $payload['detail'] = $described['en'];
            $payload['detail_ar'] = $described['ar'];
        }

        if ($this->basis !== null) {
            $payload['basis'] = $this->basis;
            $payload['basis_ar'] = $this->basisAr ?? $this->basis;
        }

        if ($this->meta !== []) {
            $payload['meta'] = $this->meta;
        }

        return $payload;
    }
}
